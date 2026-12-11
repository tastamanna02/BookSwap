<?php
/**
 * Google OAuth 2.0 Initiation Endpoint
 *
 * Generates a cryptographic state token in $_SESSION and redirects the user
 * to Google's OAuth 2.0 authorization screen.
 */

declare(strict_types=1);

require_once __DIR__ . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'bootstrap.php';

Auth::requireGuest();

$configPath = APP_ROOT . DIRECTORY_SEPARATOR . 'config' . DIRECTORY_SEPARATOR . 'google.php';
if (!is_file($configPath)) {
    flash('danger', 'Google sign-in is not configured on this server.');
    redirect('login.php');
}

require_once $configPath;

if (
    !defined('GOOGLE_CLIENT_ID') || trim((string) GOOGLE_CLIENT_ID) === ''
    || !defined('GOOGLE_CLIENT_SECRET') || trim((string) GOOGLE_CLIENT_SECRET) === ''
    || !defined('GOOGLE_REDIRECT_URI') || trim((string) GOOGLE_REDIRECT_URI) === ''
) {
    flash('danger', 'Google sign-in configuration is incomplete.');
    redirect('login.php');
}

$state = bin2hex(random_bytes(32));
$_SESSION['google_oauth_state'] = $state;
$_SESSION['google_oauth_state_expires'] = time() + 600;

$params = [
    'client_id'     => GOOGLE_CLIENT_ID,
    'redirect_uri'  => GOOGLE_REDIRECT_URI,
    'response_type' => 'code',
    'scope'         => 'openid email profile',
    'state'         => $state,
    'prompt'        => 'select_account',
];

$authUrl = 'https://accounts.google.com/o/oauth2/v2/auth?' . http_build_query($params, '', '&', PHP_QUERY_RFC3986);
header('Location: ' . $authUrl);
exit;
