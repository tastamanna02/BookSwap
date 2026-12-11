<?php
/**
 * Built-in PHP Development Server Router
 *
 * Used optionally with `php -S 127.0.0.1:8000 router.php`.
 * Serves real files directly and falls through to 404.php for missing paths
 * without affecting Apache/XAMPP (.htaccess) behavior.
 */

declare(strict_types=1);

if (PHP_SAPI === 'cli-server') {
    $path = parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);
    $file = __DIR__ . DIRECTORY_SEPARATOR . ltrim(str_replace('/', DIRECTORY_SEPARATOR, (string) $path), DIRECTORY_SEPARATOR);

    if ($path !== '/' && is_file($file)) {
        return false;
    }

    if ($path === '/' || $path === '') {
        require __DIR__ . DIRECTORY_SEPARATOR . 'index.php';
        return true;
    }
}

require __DIR__ . DIRECTORY_SEPARATOR . '404.php';
return true;
