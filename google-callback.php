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

$reqId = is_string($_SESSION['google_oauth_req_id'] ?? null) && $_SESSION['google_oauth_req_id'] !== ''
    ? $_SESSION['google_oauth_req_id']
    : uniqid('oauth_cb_');

error_log(
    "[$reqId] google-callback start session_id=" . session_id()
    . ' has_req_id_in_session=' . (isset($_SESSION['google_oauth_req_id']) ? 'true' : 'false')
    . ' session_keys=' . implode(',', array_keys($_SESSION))
);

function oauth_fail(string $where, string $detail, string $reqId): void
{
    error_log("[$reqId] google-callback FAIL at $where: $detail");
    if (defined('GOOGLE_OAUTH_DEBUG') && GOOGLE_OAUTH_DEBUG) {
        error_log("[$reqId] google-callback exit HTTP 500 debug output");
        http_response_code(500);
        echo '<pre style="padding:20px;white-space:pre-wrap;">';
        echo "OAuth failed at: " . htmlspecialchars($where) . "\n\n";
        echo htmlspecialchars($detail);
        echo '</pre>';
        exit;
    }
    $location = 'login.php?error=google';
    error_log("[$reqId] google-callback exit Location: $location");
    header('Location: ' . $location);
    exit;
}

try {
    if (isset($_GET['error'])) {
        oauth_fail('google_error_param', print_r($_GET, true), $reqId);
    }

    if (!isset($_GET['code']) || !is_string($_GET['code']) || $_GET['code'] === '') {
        oauth_fail('no_code', print_r($_GET, true), $reqId);
    }

    $hasSessionStateKey = array_key_exists('google_oauth_state', $_SESSION);
    $expectedState = $_SESSION['google_oauth_state'] ?? null;
    $gotState = $_GET['state'] ?? null;
    error_log(
        "[$reqId] google-callback state_check has_session_key=" . ($hasSessionStateKey ? 'true' : 'false')
        . ' got=' . (is_string($gotState) ? $gotState : 'NONE')
        . ' expected=' . (is_string($expectedState) ? $expectedState : 'NONE')
    );

    if (!isset($_GET['state']) || !is_string($_GET['state']) || !is_string($expectedState) || !hash_equals($expectedState, $_GET['state'])) {
        oauth_fail(
            'state_mismatch',
            'got=' . (is_string($_GET['state'] ?? null) ? $_GET['state'] : 'none')
            . ' expected=' . (is_string($expectedState) ? $expectedState : 'none'),
            $reqId
        );
    }

    unset($_SESSION['google_oauth_state'], $_SESSION['google_oauth_req_id']);

    if (!function_exists('curl_init')) {
        oauth_fail('no_curl', 'The PHP cURL extension is not enabled.', $reqId);
    }

    // Exchange authorization code for access token
    $ch = curl_init('https://oauth2.googleapis.com/token');
    if ($ch === false) {
        oauth_fail('token_curl_init', 'curl_init() returned false.', $reqId);
    }

    curl_setopt_array($ch, [
        CURLOPT_POST           => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 15,
        CURLOPT_PROXY          => '',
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
    $tokenCurlErrno = curl_errno($ch);
    $tokenCurlErr = $tokenCurlErrno ? curl_error($ch) : '';
    $tokenHttpCode = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    $tokenDecodedForLog = is_string($tokenResponseBody) ? json_decode($tokenResponseBody, true) : null;
    $tokenJsonErr = is_array($tokenDecodedForLog) && isset($tokenDecodedForLog['error'])
        ? (string) $tokenDecodedForLog['error'] . (isset($tokenDecodedForLog['error_description']) ? ' (' . (string) $tokenDecodedForLog['error_description'] . ')' : '')
        : 'none';
    error_log("[$reqId] google-callback token_response http_status=$tokenHttpCode curl_errno=$tokenCurlErrno curl_err=$tokenCurlErr json_error=$tokenJsonErr");

    if ($tokenCurlErrno) {
        oauth_fail('token_curl_error', $tokenCurlErr, $reqId);
    }

    if ($tokenHttpCode !== 200) {
        oauth_fail('token_http_' . $tokenHttpCode, (string) $tokenResponseBody, $reqId);
    }

    $tokenData = is_array($tokenDecodedForLog) ? $tokenDecodedForLog : json_decode((string) $tokenResponseBody, true);
    if (!is_array($tokenData) || empty($tokenData['access_token']) || !is_string($tokenData['access_token'])) {
        oauth_fail('token_json_invalid', (string) $tokenResponseBody, $reqId);
    }

    // Fetch authenticated user's profile from Google
    $chUser = curl_init('https://www.googleapis.com/oauth2/v3/userinfo');
    if ($chUser === false) {
        oauth_fail('userinfo_curl_init', 'curl_init() returned false.', $reqId);
    }

    curl_setopt_array($chUser, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 15,
        CURLOPT_PROXY          => '',
        CURLOPT_CAINFO         => __DIR__ . '/config/cacert.pem',
        CURLOPT_HTTPHEADER     => [
            'Authorization: Bearer ' . $tokenData['access_token'],
        ],
    ]);

    $userResponseBody = curl_exec($chUser);
    $userCurlErrno = curl_errno($chUser);
    $userCurlErr = $userCurlErrno ? curl_error($chUser) : '';
    $userHttpCode = (int) curl_getinfo($chUser, CURLINFO_HTTP_CODE);
    curl_close($chUser);

    $userDecodedForLog = is_string($userResponseBody) ? json_decode($userResponseBody, true) : null;
    $logEmail = is_array($userDecodedForLog) ? (string) ($userDecodedForLog['email'] ?? 'NONE') : 'NONE';
    $logSub = is_array($userDecodedForLog) ? (string) ($userDecodedForLog['sub'] ?? 'NONE') : 'NONE';
    error_log("[$reqId] google-callback userinfo_response http_status=$userHttpCode curl_errno=$userCurlErrno curl_err=$userCurlErr email=$logEmail sub=$logSub");

    if ($userCurlErrno) {
        oauth_fail('userinfo_curl_error', $userCurlErr, $reqId);
    }

    if ($userHttpCode !== 200) {
        oauth_fail('userinfo_http_' . $userHttpCode, (string) $userResponseBody, $reqId);
    }

    $userInfo = is_array($userDecodedForLog) ? $userDecodedForLog : json_decode((string) $userResponseBody, true);
    if (!is_array($userInfo)) {
        oauth_fail('userinfo_json_invalid', (string) $userResponseBody, $reqId);
    }

    $googleId = trim((string) ($userInfo['sub'] ?? ''));
    $email = strtolower(trim((string) ($userInfo['email'] ?? '')));
    $name = trim((string) ($userInfo['name'] ?? ''));

    if ($googleId === '' || $email === '') {
        oauth_fail('userinfo_missing_fields', (string) $userResponseBody, $reqId);
    }

    if (isset($userInfo['email_verified']) && $userInfo['email_verified'] !== true) {
        oauth_fail('email_not_verified', (string) $userResponseBody, $reqId);
    }

    // Match existing Google-linked user or link by email
    $user = User::findByGoogleId($googleId);
    $branch = $user !== null ? 'findByGoogleId hit' : 'findByGoogleId miss';

    if ($user === null) {
        $existingByEmail = User::findByEmail($email);
        if ($existingByEmail !== null) {
            $branch = 'email-link';
            if (User::isLocked($existingByEmail)) {
                error_log("[$reqId] google-callback branch=$branch account_locked id=" . (string) $existingByEmail['id']);
                oauth_fail('account_locked', 'Account ID ' . (string) $existingByEmail['id'] . ' is locked.', $reqId);
            }
            User::linkGoogleId((int) $existingByEmail['id'], $googleId);
            $user = User::find((int) $existingByEmail['id']);
        } else {
            $branch = 'new-account';
        }
    }

    error_log("[$reqId] google-callback branch=$branch matched_user_id=" . ($user !== null ? (string) $user['id'] : 'NONE'));

    if ($user !== null) {
        if (User::isLocked($user)) {
            oauth_fail('account_locked', 'Account ID ' . (string) $user['id'] . ' is locked.', $reqId);
        }
        Auth::login($user);
        flash('success', 'Welcome back, ' . $user['name'] . '!');
        $targetPath = $user['role'] === 'admin' ? 'admin.php' : 'index.php';
        $location = url($targetPath);
        error_log("[$reqId] google-callback exit Location: $location");
        header('Location: ' . $location);
        exit;
    }

    // New user: store pending Google profile in session and prompt for role selection
    $_SESSION['google_pending'] = [
        'google_id' => $googleId,
        'email'     => $email,
        'name'      => $name !== '' ? $name : 'Student',
    ];

    $location = url('choose-role.php');
    error_log("[$reqId] google-callback exit Location: $location");
    header('Location: ' . $location);
    exit;
} catch (\Throwable $e) {
    oauth_fail('exception', $e->getMessage() . "\n" . $e->getTraceAsString(), $reqId);
}
