<?php
/**
 * Notification Model
 *
 * Stores and retrieves in-app actionable notifications for swaps, offers,
 * and reviews.
 */

declare(strict_types=1);

class Notification
{
    /**
     * Insert a notification within an existing PDO transaction/connection.
     */
    public static function push(
        PDO $pdo,
        int $userId,
        string $type,
        string $message,
        string $link = ''
    ): void {
        if ($userId <= 0) {
            return;
        }

        $cleanType = mb_substr(trim($type), 0, 50, 'UTF-8');
        $cleanMessage = mb_substr(trim($message), 0, 255, 'UTF-8');
        $cleanLink = mb_substr(trim($link), 0, 255, 'UTF-8');
        if ($cleanType === '' || $cleanMessage === '') {
            return;
        }

        $stmt = $pdo->prepare(
            'INSERT INTO notifications (user_id, type, message, link)
             VALUES (?, ?, ?, ?)'
        );
        $stmt->execute([$userId, $cleanType, $cleanMessage, $cleanLink]);
    }

    /**
     * Count unread notifications for a user.
     */
    public static function unreadCount(int $userId): int
    {
        if ($userId <= 0) {
            return 0;
        }
        $stmt = Database::pdo()->prepare(
            'SELECT COUNT(*) FROM notifications WHERE user_id = ? AND is_read = 0'
        );
        $stmt->execute([$userId]);
        return (int) $stmt->fetchColumn();
    }

    /**
     * Fetch latest notifications and unread count for a user.
     *
     * @return array{items: array<int, array<string, mixed>>, unread_count: int}
     */
    public static function listForUser(int $userId, int $limit = 10): array
    {
        $limit = max(1, min(50, $limit));
        $pdo = Database::pdo();

        $stmt = $pdo->prepare(
            "SELECT id, type, message, link, is_read, created_at
             FROM notifications
             WHERE user_id = ?
             ORDER BY id DESC
             LIMIT {$limit}"
        );
        $stmt->execute([$userId]);
        $rows = $stmt->fetchAll();

        $items = [];
        foreach ($rows as $row) {
            $items[] = [
                'id'         => (int) $row['id'],
                'type'       => (string) $row['type'],
                'message'    => (string) $row['message'],
                'link'       => (string) $row['link'],
                'is_read'    => ((int) $row['is_read'] === 1),
                'created_at' => (string) $row['created_at'],
            ];
        }

        return [
            'items'        => $items,
            'unread_count' => self::unreadCount($userId),
        ];
    }

    /**
     * Mark one notification (or all unread if $notificationId is null) as read.
     */
    public static function markRead(int $userId, ?int $notificationId = null): int
    {
        $pdo = Database::pdo();
        if ($notificationId !== null && $notificationId > 0) {
            $stmt = $pdo->prepare(
                'UPDATE notifications
                 SET is_read = 1
                 WHERE id = ? AND user_id = ? AND is_read = 0'
            );
            $stmt->execute([$notificationId, $userId]);
            return $stmt->rowCount();
        }

        $stmt = $pdo->prepare(
            'UPDATE notifications
             SET is_read = 1
             WHERE user_id = ? AND is_read = 0'
        );
        $stmt->execute([$userId]);
        return $stmt->rowCount();
    }
}
