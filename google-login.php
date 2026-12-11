<?php
/**
 * Google OAuth 2.0 Login Initiation
 *
 * Generates a cryptographic state token, stores it in the session,
 * and redirects the user to Google's OAuth 2.0 authorization endpoint.
 */

declare(strict_types=1);

require_once __DIR__ . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'bootstrap.php';

$reqId = uniqid('oauth_');

try {
    if (session_status() !== PHP_SESSION_ACTIVE) {
        session_start();
    }

    error_log("[$reqId] google-login start session_id=" . session_id() . ' session_status=' . session_status());

    require_once __DIR__ . DIRECTORY_SEPARATOR . 'config' . DIRECTORY_SEPARATOR . 'google.php';
    error_log("[$reqId] google-login loaded config/google.php GOOGLE_OAUTH_DEBUG=" . (defined('GOOGLE_OAUTH_DEBUG') && GOOGLE_OAUTH_DEBUG ? 'true' : 'false'));

    $state = bin2hex(random_bytes(16));
    $_SESSION['google_oauth_state'] = $state;
    $_SESSION['google_oauth_req_id'] = $reqId;

    $readBackState = $_SESSION['google_oauth_state'] ?? null;
    error_log("[$reqId] google-login generated_state=$state read_back_session_state=" . (is_string($readBackState) ? $readBackState : 'MISSING') . ' match=' . ($readBackState === $state ? 'true' : 'false'));

    $params = [
        'client_id'     => GOOGLE_CLIENT_ID,
        'redirect_uri'  => GOOGLE_REDIRECT_URI,
        'response_type' => 'code',
        'scope'         => 'openid email profile',
        'state'         => $state,
        'prompt'        => 'select_account',
    ];

    $authUrl = 'https://accounts.google.com/o/oauth2/v2/auth?' . http_build_query($params);

    error_log("[$reqId] google-login redirecting Location: $authUrl");

    header('Location: ' . $authUrl);
    exit;
} catch (\Throwable $e) {
    error_log("[$reqId] google-login EXCEPTION: " . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine());
    if (defined('GOOGLE_OAUTH_DEBUG') && GOOGLE_OAUTH_DEBUG) {
        http_response_code(500);
        error_log("[$reqId] google-login exit HTTP 500 debug output");
        echo '<pre style="padding:20px;white-space:pre-wrap;">';
        echo "OAuth failed at: google-login\n\n";
        echo htmlspecialchars($e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine() . "\n\n" . $e->getTraceAsString());
        echo '</pre>';
        exit;
    }
    $fallbackLocation = 'login.php?error=google';
    error_log("[$reqId] google-login exit Location: $fallbackLocation");
    header('Location: ' . $fallbackLocation);
    exit;
}
