<?php
/**
 * Google OAuth 2.0 Callback Handler
 *
 * Verifies state, exchanges the authorization code for an access token,
 * fetches the user's Google profile, and logs in or routes to role selection.
 */

declare(strict_types=1);

require_once __DIR__ . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'bootstrap.php';
require_once __DIR__ . DIRECTORY_SEPARATOR . 'config' . DIRECTORY_SEPARATOR . 'google.php';

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

function oauth_fail(string $where, string $detail): void
{
    error_log("GOOGLE_DEBUG FAIL at $where: $detail");
    if (defined('GOOGLE_OAUTH_DEBUG') && GOOGLE_OAUTH_DEBUG) {
        http_response_code(500);
        echo '<pre style="padding:20px;white-space:pre-wrap;">';
        echo "OAuth failed at: " . htmlspecialchars($where) . "\n\n";
        echo htmlspecialchars($detail);
        echo '</pre>';
        exit;
    }
    header('Location: login.php?error=google');
    exit;
}

try {
    if (isset($_GET['error'])) {
        oauth_fail('google_error_param', print_r($_GET, true));
    }

    if (!isset($_GET['code']) || !is_string($_GET['code']) || $_GET['code'] === '') {
        oauth_fail('no_code', print_r($_GET, true));
    }

    $expectedState = $_SESSION['google_oauth_state'] ?? null;
    if (!isset($_GET['state']) || !is_string($_GET['state']) || !is_string($expectedState) || !hash_equals($expectedState, $_GET['state'])) {
        oauth_fail(
            'state_mismatch',
            'got=' . (is_string($_GET['state'] ?? null) ? $_GET['state'] : 'none')
            . ' expected=' . (is_string($expectedState) ? $expectedState : 'none')
        );
    }

    unset($_SESSION['google_oauth_state']);

    if (!function_exists('curl_init')) {
        oauth_fail('no_curl', 'The PHP cURL extension is not enabled.');
    }

    // Exchange authorization code for access token
    $ch = curl_init('https://oauth2.googleapis.com/token');
    if ($ch === false) {
        oauth_fail('token_curl_init', 'curl_init() returned false.');
    }

    curl_setopt_array($ch, [
        CURLOPT_POST           => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 15,
        CURLOPT_CAINFO         => __DIR__ . '/config/cacert.pem',
        CURLOPT_HTTPHEADER     => ['Content-Type: application/x-www-form-urlencoded'],
        CURLOPT_POSTFIELDS     => http_build_query([
            'code'          => $_GET['code'],
            'client_id'     => GOOGLE_CLIENT_ID,
            'client_secret' => GOOGLE_CLIENT_SECRET,
            'redirect_uri'  => GOOGLE_REDIRECT_URI,
            'grant_type'    => 'authorization_code',
        ]),
    ]);

    $tokenResponseBody = curl_exec($ch);
    if (curl_errno($ch)) {
        $err = curl_error($ch);
        curl_close($ch);
        oauth_fail('token_curl_error', $err);
    }

    $tokenHttpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($tokenHttpCode !== 200) {
        oauth_fail('token_http_' . $tokenHttpCode, (string) $tokenResponseBody);
    }

    $tokenData = json_decode((string) $tokenResponseBody, true);
    if (!is_array($tokenData) || empty($tokenData['access_token']) || !is_string($tokenData['access_token'])) {
        oauth_fail('token_json_invalid', (string) $tokenResponseBody);
    }

    // Fetch authenticated user's profile from Google
    $chUser = curl_init('https://www.googleapis.com/oauth2/v3/userinfo');
    if ($chUser === false) {
        oauth_fail('userinfo_curl_init', 'curl_init() returned false.');
    }

    curl_setopt_array($chUser, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 15,
        CURLOPT_CAINFO         => __DIR__ . '/config/cacert.pem',
        CURLOPT_HTTPHEADER     => [
            'Authorization: Bearer ' . $tokenData['access_token'],
        ],
    ]);

    $userResponseBody = curl_exec($chUser);
    if (curl_errno($chUser)) {
        $err = curl_error($chUser);
        curl_close($chUser);
        oauth_fail('userinfo_curl_error', $err);
    }

    $userHttpCode = (int) curl_getinfo($chUser, CURLINFO_HTTP_CODE);
    curl_close($chUser);

    if ($userHttpCode !== 200) {
        oauth_fail('userinfo_http_' . $userHttpCode, (string) $userResponseBody);
    }

    $userInfo = json_decode((string) $userResponseBody, true);
    if (!is_array($userInfo)) {
        oauth_fail('userinfo_json_invalid', (string) $userResponseBody);
    }

    $googleId = trim((string) ($userInfo['sub'] ?? ''));
    $email = strtolower(trim((string) ($userInfo['email'] ?? '')));
    $name = trim((string) ($userInfo['name'] ?? ''));

    if ($googleId === '' || $email === '') {
        oauth_fail('userinfo_missing_fields', (string) $userResponseBody);
    }

    if (isset($userInfo['email_verified']) && $userInfo['email_verified'] !== true) {
        oauth_fail('email_not_verified', (string) $userResponseBody);
    }

    // Match existing Google-linked user or link by email
    $user = User::findByGoogleId($googleId);

    if ($user === null) {
        $existingByEmail = User::findByEmail($email);
        if ($existingByEmail !== null) {
            if (User::isLocked($existingByEmail)) {
                oauth_fail('account_locked', 'Account ID ' . (string) $existingByEmail['id'] . ' is locked.');
            }
            User::linkGoogleId((int) $existingByEmail['id'], $googleId);
            $user = User::find((int) $existingByEmail['id']);
        }
    }

    if ($user !== null) {
        if (User::isLocked($user)) {
            oauth_fail('account_locked', 'Account ID ' . (string) $user['id'] . ' is locked.');
        }
        Auth::login($user);
        flash('success', 'Welcome back, ' . $user['name'] . '!');
        redirect($user['role'] === 'admin' ? 'admin.php' : 'index.php');
    }

    // New user: store pending Google profile in session and prompt for role selection
    $_SESSION['google_pending'] = [
        'google_id' => $googleId,
        'email'     => $email,
        'name'      => $name !== '' ? $name : 'Student',
    ];

    redirect('choose-role.php');
} catch (\Throwable $e) {
    oauth_fail('exception', $e->getMessage() . "\n" . $e->getTraceAsString());
}
