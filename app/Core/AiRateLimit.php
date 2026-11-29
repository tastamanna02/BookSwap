<?php
/**
 * Database-Backed Atomic AI Rate Limiter
 *
 * Uses a single atomic INSERT ... ON DUPLICATE KEY UPDATE on `ai_usage` to
 * enforce per-subject hourly limits and a configurable global daily cap
 * without session-reset bypasses or file-lock race conditions.
 */

declare(strict_types=1);

final class AiRateLimit
{
    private const DEFAULT_DAILY_CAP = 300;

    /**
     * Atomically record one AI call for ($scope, $subject) in the current hour
     * and verify both the per-hour subject limit and the global daily cap.
     *
     * @return array{allowed: bool, message: string}
     */
    public static function hit(
        string $scope,
        string $subject,
        int $maxPerHour,
        ?int $maxPerDayGlobal = null
    ): array {
        $pdo = Database::pdo();
        $nowTs = time();
        $windowStart = date('Y-m-d H:00:00', $nowTs);
        $dayStart    = date('Y-m-d 00:00:00', $nowTs);
        $dayEnd      = date('Y-m-d 00:00:00', strtotime('+1 day', $nowTs));

        $cleanScope   = mb_substr(trim($scope), 0, 20);
        $cleanSubject = mb_substr(trim($subject), 0, 64);

        // Single atomic increment so concurrent requests cannot bypass the counter
        $upsert = $pdo->prepare(
            'INSERT INTO ai_usage (scope, subject, window_start, count)
             VALUES (?, ?, ?, 1)
             ON DUPLICATE KEY UPDATE count = count + 1'
        );
        $upsert->execute([$cleanScope, $cleanSubject, $windowStart]);

        $hourStmt = $pdo->prepare(
            'SELECT count
             FROM ai_usage
             WHERE scope = ? AND subject = ? AND window_start = ?
             LIMIT 1'
        );
        $hourStmt->execute([$cleanScope, $cleanSubject, $windowStart]);
        $hourCount = (int) ($hourStmt->fetchColumn() ?: 0);

        $dailyCap = $maxPerDayGlobal !== null && $maxPerDayGlobal > 0
            ? $maxPerDayGlobal
            : self::dailyCapFromConfig();

        $dayStmt = $pdo->prepare(
            'SELECT COALESCE(SUM(count), 0)
             FROM ai_usage
             WHERE window_start >= ? AND window_start < ?'
        );
        $dayStmt->execute([$dayStart, $dayEnd]);
        $dailyTotal = (int) ($dayStmt->fetchColumn() ?: 0);

        if ($dailyTotal > $dailyCap) {
            return [
                'allowed' => false,
                'message' => 'Daily AI usage limit reached. Please try again tomorrow.',
            ];
        }

        if ($hourCount > $maxPerHour) {
            $friendly = $cleanScope === 'search'
                ? 'Too many AI searches this hour. Showing normal keyword search instead.'
                : sprintf('You have reached the hourly limit of %d AI suggestions. Please try again later or fill it in manually.', $maxPerHour);

            return [
                'allowed' => false,
                'message' => $friendly,
            ];
        }

        return ['allowed' => true, 'message' => ''];
    }

    /**
     * Read max_per_day_global from config/ai.php (falling back to ai.example.php or 300).
     */
    public static function dailyCapFromConfig(): int
    {
        $root = defined('APP_ROOT') ? APP_ROOT : dirname(__DIR__, 2);
        $localPath   = $root . DIRECTORY_SEPARATOR . 'config' . DIRECTORY_SEPARATOR . 'ai.php';
        $examplePath = $root . DIRECTORY_SEPARATOR . 'config' . DIRECTORY_SEPARATOR . 'ai.example.php';
        $path = is_file($localPath) ? $localPath : (is_file($examplePath) ? $examplePath : null);

        if ($path === null) {
            return self::DEFAULT_DAILY_CAP;
        }

        $cfg = require $path;
        if (!is_array($cfg)) {
            return self::DEFAULT_DAILY_CAP;
        }

        $cap = (int) ($cfg['max_per_day_global'] ?? self::DEFAULT_DAILY_CAP);
        return $cap > 0 ? $cap : self::DEFAULT_DAILY_CAP;
    }
}
