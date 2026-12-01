<?php
/**
 * Database Configuration
 *
 * Returns the MySQL connection settings used by Database::pdo().
 * Default values match a standard XAMPP installation.
 */

declare(strict_types=1);

$testDb = getenv('BOOKSWAP_TEST_DB');

return [
    'host' => '127.0.0.1',
    'name' => (is_string($testDb) && $testDb !== '') ? $testDb : 'bookswap',
    'user' => 'root',
    'pass' => '',
];
