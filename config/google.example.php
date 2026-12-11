<?php
/**
 * Google OAuth 2.0 Configuration (Template)
 *
 * Copy this file to config/google.php and fill in your real credentials
 * from Google Cloud Console. config/google.php is git-ignored so secrets
 * are never committed.
 */

declare(strict_types=1);

define('GOOGLE_CLIENT_ID', 'your-google-client-id.apps.googleusercontent.com');
define('GOOGLE_CLIENT_SECRET', 'your-google-client-secret');
define('GOOGLE_REDIRECT_URI', 'http://127.0.0.1:8000/google-callback.php');
