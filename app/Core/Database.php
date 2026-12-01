<?php
/**
 * Database Connection Singleton (PDO)
 *
 * Marked final so it cannot be subclassed. Provides one shared PDO instance
 * per request with exceptions, associative fetches, and real prepared statements.
 */

declare(strict_types=1);

final class Database
{
    private static ?PDO $instance = null;

    /**
     * Private constructor prevents creating Database objects directly.
     */
    private function __construct()
    {
    }

    /**
     * Private clone prevents duplicating the singleton instance.
     */
    private function __clone()
    {
    }

    /**
     * Return the shared PDO connection, creating it on the first call.
     */
    public static function pdo(): PDO
    {
        if (self::$instance !== null) {
            return self::$instance;
        }

        $cfg = require APP_ROOT . DIRECTORY_SEPARATOR . 'config' . DIRECTORY_SEPARATOR . 'database.php';

        $dsn = sprintf(
            'mysql:host=%s;dbname=%s;charset=utf8mb4',
            $cfg['host'],
            $cfg['name']
        );

        self::$instance = new PDO(
            $dsn,
            $cfg['user'],
            $cfg['pass'],
            [
                // Throw PDOException on SQL errors so transactions can roll back safely
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                // Fetch rows as associative arrays like $row['title']
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                // Use native MySQL prepared statements for stronger SQL injection defense
                PDO::ATTR_EMULATE_PREPARES   => false,
            ]
        );

        // Keep MySQL NOW() / TIMESTAMP session functions in Asia/Dhaka (+06:00)
        self::$instance->exec("SET time_zone = '+06:00'");

        return self::$instance;
    }

    /**
     * Execute a callback inside a PDO transaction, returning [bool ok, string message].
     *
     * Rolls back and returns [false, $e->getMessage()] on business RuntimeException,
     * or rolls back and rethrows on PDOException / any other Throwable.
     *
     * @param callable(PDO): array{0: bool, 1: string} $fn
     * @return array{0: bool, 1: string}
     */
    public static function transaction(callable $fn): array
    {
        $pdo = self::pdo();
        $pdo->beginTransaction();

        try {
            $result = $fn($pdo);
            $pdo->commit();
            return $result;
        } catch (PDOException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        } catch (RuntimeException $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            return [false, $e->getMessage()];
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }
}
