<?php
/**
 * Google OAuth 2.0 Callback Endpoint
 *
 * Verifies the state token, exchanges the authorization code for an access
 * token via cURL, fetches the Google profile, verifies email_verified, and
 * either logs in an existing user (linking google_id if needed) or routes
 * brand-new signups to choose-role.php.
 */

declare(strict_types=1);

require_once __DIR__ . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'bootstrap.php';

Auth::requireGuest();

$failToLogin = static function (string $message): void {
    flash('danger', $message);
    redirect('login.php');
};

if (isset($_GET['error'])) {
    $failToLogin('Google sign-in was cancelled or denied.');
}

// 1. Verify OAuth state (CSRF protection)
$returnedState = isset($_GET['state']) && is_string($_GET['state']) ? $_GET['state'] : '';
$expectedState = isset($_SESSION['google_oauth_state']) && is_string($_SESSION['google_oauth_state'])
    ? $_SESSION['google_oauth_state']
    : '';
$stateExpires = (int) ($_SESSION['google_oauth_state_expires'] ?? 0);

unset($_SESSION['google_oauth_state'], $_SESSION['google_oauth_state_expires']);

if (
    $returnedState === ''
    || $expectedState === ''
    || $stateExpires < time()
    || !hash_equals($expectedState, $returnedState)
) {
    $failToLogin('Google sign-in security check failed. Please try again.');
}

$code = isset($_GET['code']) && is_string($_GET['code']) ? trim($_GET['code']) : '';
if ($code === '') {
    $failToLogin('Missing Google authorization code. Please try again.');
}

$configPath = APP_ROOT . DIRECTORY_SEPARATOR . 'config' . DIRECTORY_SEPARATOR . 'google.php';
if (!is_file($configPath)) {
    $failToLogin('Google sign-in is not configured on this server.');
}
require_once $configPath;

if (!function_exists('curl_init')) {
    $failToLogin('Server cURL support is required for Google sign-in.');
}

$caBundle = APP_ROOT . DIRECTORY_SEPARATOR . 'config' . DIRECTORY_SEPARATOR . 'cacert.pem';
$caOpts = is_file($caBundle) ? [CURLOPT_CAINFO => $caBundle] : [];

// 2. Exchange authorization code for an access token
$ch = curl_init('https://oauth2.googleapis.com/token');
curl_setopt_array($ch, $caOpts + [
    CURLOPT_POST           => true,
    CURLOPT_POSTFIELDS     => http_build_query([
        'code'          => $code,
        'client_id'     => GOOGLE_CLIENT_ID,
        'client_secret' => GOOGLE_CLIENT_SECRET,
        'redirect_uri'  => GOOGLE_REDIRECT_URI,
        'grant_type'    => 'authorization_code',
    ]),
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_TIMEOUT        => 15,
    CURLOPT_CONNECTTIMEOUT => 10,
    CURLOPT_HTTPHEADER     => ['Accept: application/json'],
]);

$tokenRaw = curl_exec($ch);
$tokenHttp = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
$tokenErrno = curl_errno($ch);
$tokenErr = curl_error($ch);
curl_close($ch);

$tokenData = is_string($tokenRaw) ? json_decode($tokenRaw, true) : null;
if ($tokenRaw === false || $tokenHttp !== 200) {
    $gErr = is_array($tokenData) ? (string) ($tokenData['error'] ?? '') : '';
    $gDesc = is_array($tokenData) ? (string) ($tokenData['error_description'] ?? '') : '';
    error_log(sprintf(
        'BookSwap Google token exchange failed: HTTP %d errno=%d err=%s google_error=%s (%s)',
        $tokenHttp,
        $tokenErrno,
        $tokenErr,
        $gErr,
        $gDesc
    ));
    $failToLogin('Could not complete Google sign-in. Please try again.');
}

$accessToken = is_array($tokenData) && isset($tokenData['access_token']) && is_string($tokenData['access_token'])
    ? $tokenData['access_token']
    : '';

if ($accessToken === '') {
    error_log('BookSwap Google token response missing access_token.');
    $failToLogin('Could not verify your Google session. Please try again.');
}

// 3. Fetch verified profile from Google UserInfo endpoint
$chInfo = curl_init('https://www.googleapis.com/oauth2/v3/userinfo');
curl_setopt_array($chInfo, $caOpts + [
    CURLOPT_RETURNTRANSFER => true,
    CURLOPT_TIMEOUT        => 15,
    CURLOPT_CONNECTTIMEOUT => 10,
    CURLOPT_HTTPHEADER     => [
        'Authorization: Bearer ' . $accessToken,
        'Accept: application/json',
    ],
]);

$infoRaw = curl_exec($chInfo);
$infoHttp = (int) curl_getinfo($chInfo, CURLINFO_HTTP_CODE);
$infoErr = curl_error($chInfo);
curl_close($chInfo);

if ($infoRaw === false || $infoHttp !== 200) {
    error_log('BookSwap Google userinfo fetch failed: HTTP ' . $infoHttp . ($infoErr !== '' ? ' - ' . $infoErr : ''));
    $failToLogin('Could not retrieve your Google profile. Please try again.');
}

$profile = json_decode($infoRaw, true);
if (!is_array($profile)) {
    $failToLogin('Invalid response received from Google.');
}

$emailVerified = $profile['email_verified'] ?? false;
if ($emailVerified !== true && $emailVerified !== 'true' && $emailVerified !== 1) {
    $failToLogin('Your Google email address must be verified before signing in.');
}

$googleId = isset($profile['sub']) && is_string($profile['sub']) ? trim($profile['sub']) : '';
$email    = isset($profile['email']) && is_string($profile['email']) ? strtolower(trim($profile['email'])) : '';
$name     = isset($profile['name']) && is_string($profile['name']) ? trim($profile['name']) : '';

if ($googleId === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    $failToLogin('Google did not return a valid account identifier or email.');
}

if ($name === '') {
    $name = strstr($email, '@', true) ?: 'Student';
}

// 4. Lookup order: google_id first, then email (link existing account), else choose-role.php
$user = User::findByGoogleId($googleId);

if ($user === null) {
    $existing = User::findByEmail($email);
    if ($existing !== null) {
        if (User::isLocked($existing)) {
            $failToLogin('Too many failed attempts. Your account is temporarily locked. Please try again later.');
        }
        User::linkGoogleId((int) $existing['id'], $googleId);
        $user = $existing;
    }
}

if ($user !== null) {
    User::resetFailures((int) $user['id']);
    Auth::login($user);
    flash('success', 'Welcome back, ' . $user['name'] . '!');
    redirect($user['role'] === 'admin' ? 'admin.php' : 'index.php');
}

// Brand-new Google signup: pass short-lived signed session payload to choose-role.php
$expiresAt = time() + 600;
$payload = [
    'google_id'  => $googleId,
    'email'      => $email,
    'name'       => mb_substr($name, 0, 100, 'UTF-8'),
    'expires_at' => $expiresAt,
];
$payload['sig'] = hash_hmac(
    'sha256',
    $payload['google_id'] . '|' . $payload['email'] . '|' . $payload['expires_at'],
    Csrf::token()
);
$_SESSION['pending_google_signup'] = $payload;

redirect('choose-role.php');
