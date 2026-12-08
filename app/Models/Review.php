<?php
/**
 * Review Model
 *
 * Manages 1-5 star ratings and optional comments (max 300 chars) for completed
 * swaps and offers, plus user rating summaries and admin moderation.
 */

declare(strict_types=1);

final class Review
{
    private const MAX_COMMENT_LEN = 300;

    /**
     * Create a review for a completed swap or offer inside a transaction.
     *
     * @return array{0: bool, 1: string}
     */
    public static function create(
        int $reviewerId,
        string $sourceType,
        int $sourceId,
        int $rating,
        ?string $comment = null
    ): array {
        return Database::transaction(static function (PDO $pdo) use ($reviewerId, $sourceType, $sourceId, $rating, $comment): array {
            if (!in_array($sourceType, ['swap', 'offer'], true) || $sourceId <= 0) {
                throw new RuntimeException('Invalid transaction reference.');
            }

            if ($rating < 1 || $rating > 5) {
                throw new RuntimeException('Rating must be between 1 and 5 stars.');
            }

            $cleanComment = null;
            if ($comment !== null) {
                $trimmed = preg_replace('/[\x00-\x1F\x7F]+/u', ' ', trim($comment)) ?? '';
                $trimmed = mb_substr(trim($trimmed), 0, self::MAX_COMMENT_LEN, 'UTF-8');
                if ($trimmed !== '') {
                    $cleanComment = $trimmed;
                }
            }

            if ($sourceType === 'swap') {
                $stmt = $pdo->prepare(
                    'SELECT id, requester_id, owner_id, status
                     FROM swap_requests
                     WHERE id = ?
                     LIMIT 1
                     FOR UPDATE'
                );
                $stmt->execute([$sourceId]);
                $tx = $stmt->fetch();

                if ($tx === false) {
                    throw new RuntimeException('Swap not found.');
                }
                if ($tx['status'] !== 'completed') {
                    throw new RuntimeException('You can only review completed swaps.');
                }

                $p1 = (int) $tx['requester_id'];
                $p2 = (int) $tx['owner_id'];
            } else {
                $stmt = $pdo->prepare(
                    'SELECT id, buyer_id, seller_id, status
                     FROM offers
                     WHERE id = ?
                     LIMIT 1
                     FOR UPDATE'
                );
                $stmt->execute([$sourceId]);
                $tx = $stmt->fetch();

                if ($tx === false) {
                    throw new RuntimeException('Offer not found.');
                }
                if ($tx['status'] !== 'completed') {
                    throw new RuntimeException('You can only review completed offers.');
                }

                $p1 = (int) $tx['buyer_id'];
                $p2 = (int) $tx['seller_id'];
            }

            if ($reviewerId !== $p1 && $reviewerId !== $p2) {
                throw new RuntimeException('You cannot review a transaction you were not part of.');
            }

            $revieweeId = ($reviewerId === $p1) ? $p2 : $p1;

            $dupStmt = $pdo->prepare(
                'SELECT id
                 FROM reviews
                 WHERE reviewer_id = ? AND source_type = ? AND source_id = ?
                 LIMIT 1'
            );
            $dupStmt->execute([$reviewerId, $sourceType, $sourceId]);
            if ($dupStmt->fetchColumn() !== false) {
                throw new RuntimeException('You have already reviewed this transaction.');
            }

            $ins = $pdo->prepare(
                'INSERT INTO reviews (reviewer_id, reviewee_id, source_type, source_id, rating, comment)
                 VALUES (?, ?, ?, ?, ?, ?)'
            );
            $ins->execute([$reviewerId, $revieweeId, $sourceType, $sourceId, $rating, $cleanComment]);

            Notification::push(
                $pdo,
                $revieweeId,
                'review_received',
                'You received a ' . $rating . '-star review on a completed ' . $sourceType . '.',
                'profile.php'
            );

            return [true, 'Review submitted! Thank you for your feedback.'];
        });
    }

    /**
     * Return ['avg' => ?float, 'count' => int] for a user's received reviews.
     */
    public static function summaryForUser(int $userId): array
    {
        $pdo = Database::pdo();
        $stmt = $pdo->prepare(
            'SELECT ROUND(AVG(rating), 1) AS avg_rating, COUNT(*) AS total_count
             FROM reviews
             WHERE reviewee_id = ?'
        );
        $stmt->execute([$userId]);
        $row = $stmt->fetch();

        $count = (int) ($row['total_count'] ?? 0);
        return [
            'avg'   => ($count > 0 && $row['avg_rating'] !== null) ? (float) $row['avg_rating'] : null,
            'count' => $count,
        ];
    }

    /**
     * Return the most recent reviews received by a user.
     */
    public static function forUser(int $userId, int $limit = 5): array
    {
        $pdo = Database::pdo();
        $stmt = $pdo->prepare(
            'SELECT r.id, r.reviewer_id, r.source_type, r.source_id, r.rating, r.comment, r.created_at,
                    u.name AS reviewer_name
             FROM reviews r
             INNER JOIN users u ON r.reviewer_id = u.id
             WHERE r.reviewee_id = ?
             ORDER BY r.created_at DESC, r.id DESC
             LIMIT ?'
        );
        $stmt->bindValue(1, $userId, PDO::PARAM_INT);
        $stmt->bindValue(2, max(1, $limit), PDO::PARAM_INT);
        $stmt->execute();

        return $stmt->fetchAll();
    }

    /**
     * Return [source_id => rating] for a reviewer across a list of source IDs.
     *
     * @param array<int, int> $sourceIds
     * @return array<int, int>
     */
    public static function myRatingsForSources(int $reviewerId, string $sourceType, array $sourceIds): array
    {
        $ids = array_values(array_unique(array_filter(array_map('intval', $sourceIds), static fn(int $id): bool => $id > 0)));
        if (empty($ids) || !in_array($sourceType, ['swap', 'offer'], true)) {
            return [];
        }

        $pdo = Database::pdo();
        $placeholders = implode(',', array_fill(0, count($ids), '?'));
        $stmt = $pdo->prepare(
            "SELECT source_id, rating
             FROM reviews
             WHERE reviewer_id = ? AND source_type = ? AND source_id IN ($placeholders)"
        );
        $stmt->execute(array_merge([$reviewerId, $sourceType], $ids));

        $map = [];
        foreach ($stmt->fetchAll() as $row) {
            $map[(int) $row['source_id']] = (int) $row['rating'];
        }
        return $map;
    }

    /**
     * List all reviews for admin moderation, newest first.
     */
    public static function listAllForAdmin(int $limit = 50): array
    {
        $pdo = Database::pdo();
        $stmt = $pdo->prepare(
            'SELECT r.id, r.source_type, r.source_id, r.rating, r.comment, r.created_at,
                    rev.name AS reviewer_name,
                    ree.name AS reviewee_name
             FROM reviews r
             INNER JOIN users rev ON r.reviewer_id = rev.id
             INNER JOIN users ree ON r.reviewee_id = ree.id
             ORDER BY r.created_at DESC, r.id DESC
             LIMIT ?'
        );
        $stmt->bindValue(1, max(1, $limit), PDO::PARAM_INT);
        $stmt->execute();

        return $stmt->fetchAll();
    }

    /**
     * Delete a review by ID (admin moderation).
     */
    public static function delete(int $reviewId): bool
    {
        if ($reviewId <= 0) {
            return false;
        }
        $pdo = Database::pdo();
        $stmt = $pdo->prepare('DELETE FROM reviews WHERE id = ?');
        $stmt->execute([$reviewId]);
        return $stmt->rowCount() > 0;
    }
}
