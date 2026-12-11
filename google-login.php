<?php
/**
 * Google OAuth 2.0 Login Initiation
 *
 * Generates a cryptographic state token, stores it in the session,
 * and redirects the user to Google's OAuth 2.0 authorization endpoint.
 */

declare(strict_types=1);

require_once __DIR__ . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'bootstrap.php';

try {
    require_once __DIR__ . DIRECTORY_SEPARATOR . 'config' . DIRECTORY_SEPARATOR . 'google.php';

    if (session_status() !== PHP_SESSION_ACTIVE) {
        session_start();
    }

    $state = bin2hex(random_bytes(16));
    $_SESSION['google_oauth_state'] = $state;

    $params = [
        'client_id'     => GOOGLE_CLIENT_ID,
        'redirect_uri'  => GOOGLE_REDIRECT_URI,
        'response_type' => 'code',
        'scope'         => 'openid email profile',
        'state'         => $state,
        'prompt'        => 'select_account',
    ];

    $authUrl = 'https://accounts.google.com/o/oauth2/v2/auth?' . http_build_query($params);

    error_log('GOOGLE_DEBUG step1 redirecting to: ' . $authUrl);

    header('Location: ' . $authUrl);
    exit;
} catch (\Throwable $e) {
    error_log('GOOGLE_DEBUG FAIL at google-login: ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine());
    if (defined('GOOGLE_OAUTH_DEBUG') && GOOGLE_OAUTH_DEBUG) {
        http_response_code(500);
        echo '<pre style="padding:20px;white-space:pre-wrap;">';
        echo "OAuth failed at: google-login\n\n";
        echo htmlspecialchars($e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine() . "\n\n" . $e->getTraceAsString());
        echo '</pre>';
        exit;
    }
    header('Location: login.php?error=google');
    exit;
}
