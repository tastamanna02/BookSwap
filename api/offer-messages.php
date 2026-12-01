<?php
/**
 * API Endpoint: Offer Negotiation Chat Messages (GET / POST)
 *
 * GET  ?offer_id=&after_id= -> returns messages newer than after_id for participants.
 * POST { offer_id, body }   -> adds a 1-500 char message (CSRF + 20 msgs / 10 min limit).
 */

declare(strict_types=1);

define('BOOKSWAP_API', true);
require_once dirname(__DIR__) . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'bootstrap.php';

$method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
if ($method !== 'GET' && $method !== 'POST') {
    json_out(['ok' => false, 'message' => 'Method not allowed.'], 405);
}

api_guard($method, true);
$userId = (int) Auth::id();
$pdo = Database::pdo();

if ($method === 'GET') {
    $offerId = filter_input(INPUT_GET, 'offer_id', FILTER_VALIDATE_INT);
    $afterId = filter_input(INPUT_GET, 'after_id', FILTER_VALIDATE_INT);
    $offerId = ($offerId !== false && $offerId !== null) ? $offerId : 0;
    $afterId = ($afterId !== false && $afterId !== null && $afterId >= 0) ? $afterId : 0;

    if ($offerId <= 0) {
        json_out(['ok' => false, 'message' => 'Invalid offer ID.'], 400);
    }

    $offerStmt = $pdo->prepare(
        "SELECT id, buyer_id, seller_id, status,
                (status IN ('cancelled', 'declined') AND updated_at < DATE_SUB(NOW(), INTERVAL 7 DAY)) AS is_read_only
         FROM offers
         WHERE id = ?
         LIMIT 1"
    );
    $offerStmt->execute([$offerId]);
    $offer = $offerStmt->fetch();

    if ($offer === false) {
        json_out(['ok' => false, 'message' => 'Offer not found.'], 404);
    }

    if ((int) $offer['buyer_id'] !== $userId && (int) $offer['seller_id'] !== $userId) {
        json_out(['ok' => false, 'message' => 'You do not have permission to view these messages.'], 403);
    }

    $msgStmt = $pdo->prepare(
        'SELECT om.id, om.sender_id, u.name AS sender_name, om.body, om.created_at
         FROM offer_messages om
         INNER JOIN users u ON om.sender_id = u.id
         WHERE om.offer_id = ? AND om.id > ?
         ORDER BY om.id ASC'
    );
    $msgStmt->execute([$offerId, $afterId]);
    $rows = $msgStmt->fetchAll();

    $messages = [];
    foreach ($rows as $row) {
        $sid = (int) $row['sender_id'];
        $messages[] = [
            'id'          => (int) $row['id'],
            'sender_id'   => $sid,
            'sender_name' => (string) $row['sender_name'],
            'body'        => (string) $row['body'],
            'created_at'  => (string) $row['created_at'],
            'mine'        => ($sid === $userId),
        ];
    }

    json_out([
        'ok'        => true,
        'read_only' => ((int) $offer['is_read_only'] === 1),
        'messages'  => $messages,
    ]);
}

// POST: add a new message
$input   = api_input();
$offerId = isset($input['offer_id']) ? (int) $input['offer_id'] : 0;
$rawBody = isset($input['body']) && is_string($input['body']) ? $input['body'] : '';

if ($offerId <= 0) {
    json_out(['ok' => false, 'message' => 'Invalid offer ID.'], 400);
}

// Preserve \n (normalizing \r\n/\r and collapsing >2 blank lines) while stripping other control chars
$cleanBody = str_replace(["\r\n", "\r"], "\n", $rawBody);
$cleanBody = preg_replace('/[\x00-\x09\x0B\x0C\x0E-\x1F\x7F]+/u', ' ', $cleanBody) ?? '';
$cleanBody = preg_replace('/\n{3,}/', "\n\n", $cleanBody) ?? $cleanBody;
$cleanBody = mb_substr(trim($cleanBody), 0, 500, 'UTF-8');
if ($cleanBody === '') {
    json_out(['ok' => false, 'message' => 'Message must be between 1 and 500 characters.'], 422);
}

$pdo->beginTransaction();
try {
    // Lock the offer row FOR UPDATE so parallel POSTs serialize before counting
    $offerStmt = $pdo->prepare(
        "SELECT id, buyer_id, seller_id, status,
                (status IN ('cancelled', 'declined') AND updated_at < DATE_SUB(NOW(), INTERVAL 7 DAY)) AS is_read_only
         FROM offers
         WHERE id = ?
         LIMIT 1
         FOR UPDATE"
    );
    $offerStmt->execute([$offerId]);
    $offer = $offerStmt->fetch();

    if ($offer === false) {
        $pdo->rollBack();
        json_out(['ok' => false, 'message' => 'Offer not found.'], 404);
    }

    if ((int) $offer['buyer_id'] !== $userId && (int) $offer['seller_id'] !== $userId) {
        $pdo->rollBack();
        json_out(['ok' => false, 'message' => 'You do not have permission to send messages on this offer.'], 403);
    }

    if ((int) $offer['is_read_only'] === 1) {
        $pdo->rollBack();
        json_out(['ok' => false, 'message' => 'This offer is closed and read-only.'], 422);
    }

    // MySQL-based rate limit: max 20 messages per user per 10 minutes
    $rateStmt = $pdo->prepare(
        'SELECT COUNT(*)
         FROM offer_messages
         WHERE sender_id = ?
           AND created_at >= DATE_SUB(NOW(), INTERVAL 10 MINUTE)'
    );
    $rateStmt->execute([$userId]);
    if ((int) $rateStmt->fetchColumn() >= 20) {
        $pdo->rollBack();
        json_out([
            'ok'      => false,
            'message' => 'You are sending messages too quickly. Please wait a few minutes and try again.',
        ], 429);
    }

    $insertStmt = $pdo->prepare(
        'INSERT INTO offer_messages (offer_id, sender_id, body)
         VALUES (?, ?, ?)'
    );
    $insertStmt->execute([$offerId, $userId, $cleanBody]);
    $newId = (int) $pdo->lastInsertId();

    $pdo->commit();
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    throw $e;
}

$fetchStmt = $pdo->prepare(
    'SELECT om.id, om.sender_id, u.name AS sender_name, om.body, om.created_at
     FROM offer_messages om
     INNER JOIN users u ON om.sender_id = u.id
     WHERE om.id = ?
     LIMIT 1'
);
$fetchStmt->execute([$newId]);
$created = $fetchStmt->fetch();

json_out([
    'ok'      => true,
    'message' => [
        'id'          => (int) ($created['id'] ?? $newId),
        'sender_id'   => $userId,
        'sender_name' => (string) ($created['sender_name'] ?? (Auth::user()['name'] ?? 'You')),
        'body'        => (string) ($created['body'] ?? $cleanBody),
        'created_at'  => (string) ($created['created_at'] ?? date('Y-m-d H:i:s')),
        'mine'        => true,
    ],
]);
