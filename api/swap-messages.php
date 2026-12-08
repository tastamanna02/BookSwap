<?php
/**
 * API Endpoint: Swap Negotiation Chat Messages (GET / POST)
 *
 * GET  ?swap_id=&after_id= -> returns messages newer than after_id for participants.
 * POST { swap_id, message } -> adds a 1-500 char message (CSRF + 20 msgs / 10 min limit).
 * Only the swap's requester or owner may read/write, and only while status is pending or accepted.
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
    $swapId  = filter_input(INPUT_GET, 'swap_id', FILTER_VALIDATE_INT);
    $afterId = filter_input(INPUT_GET, 'after_id', FILTER_VALIDATE_INT);
    $swapId  = ($swapId !== false && $swapId !== null) ? $swapId : 0;
    $afterId = ($afterId !== false && $afterId !== null && $afterId >= 0) ? $afterId : 0;

    if ($swapId <= 0) {
        json_out(['ok' => false, 'message' => 'Invalid swap ID.'], 400);
    }

    $swapStmt = $pdo->prepare(
        'SELECT id, requester_id, owner_id, status
         FROM swap_requests
         WHERE id = ?
         LIMIT 1'
    );
    $swapStmt->execute([$swapId]);
    $swap = $swapStmt->fetch();

    if ($swap === false) {
        json_out(['ok' => false, 'message' => 'Swap request not found.'], 404);
    }

    if ((int) $swap['requester_id'] !== $userId && (int) $swap['owner_id'] !== $userId) {
        json_out(['ok' => false, 'message' => 'You do not have permission to view these messages.'], 403);
    }

    if (!in_array((string) $swap['status'], ['pending', 'accepted'], true)) {
        json_out(['ok' => false, 'message' => 'Chat is only available for pending or accepted swaps.'], 422);
    }

    $msgStmt = $pdo->prepare(
        'SELECT sm.id, sm.sender_id, u.name AS sender_name, sm.message, sm.created_at
         FROM swap_messages sm
         INNER JOIN users u ON sm.sender_id = u.id
         WHERE sm.swap_id = ? AND sm.id > ?
         ORDER BY sm.id ASC'
    );
    $msgStmt->execute([$swapId, $afterId]);
    $rows = $msgStmt->fetchAll();

    $messages = [];
    foreach ($rows as $row) {
        $sid = (int) $row['sender_id'];
        $messages[] = [
            'id'          => (int) $row['id'],
            'sender_id'   => $sid,
            'sender_name' => (string) $row['sender_name'],
            'message'     => (string) $row['message'],
            'created_at'  => (string) $row['created_at'],
            'mine'        => ($sid === $userId),
        ];
    }

    json_out([
        'ok'       => true,
        'messages' => $messages,
    ]);
}

// POST: add a new message
$input  = api_input();
$swapId = isset($input['swap_id']) ? (int) $input['swap_id'] : 0;
$rawMsg = '';
if (isset($input['message']) && is_string($input['message'])) {
    $rawMsg = $input['message'];
} elseif (isset($input['body']) && is_string($input['body'])) {
    $rawMsg = $input['body'];
}

if ($swapId <= 0) {
    json_out(['ok' => false, 'message' => 'Invalid swap ID.'], 400);
}

// Preserve \n (normalizing \r\n/\r and collapsing >2 blank lines) while stripping other control chars
$cleanMessage = str_replace(["\r\n", "\r"], "\n", $rawMsg);
$cleanMessage = preg_replace('/[\x00-\x09\x0B\x0C\x0E-\x1F\x7F]+/u', ' ', $cleanMessage) ?? '';
$cleanMessage = preg_replace('/\n{3,}/', "\n\n", $cleanMessage) ?? $cleanMessage;
$cleanMessage = mb_substr(trim($cleanMessage), 0, 500, 'UTF-8');
if ($cleanMessage === '') {
    json_out(['ok' => false, 'message' => 'Message must be between 1 and 500 characters.'], 422);
}

$pdo->beginTransaction();
try {
    // Lock the swap_requests row FOR UPDATE so parallel POSTs serialize
    $swapStmt = $pdo->prepare(
        'SELECT id, requester_id, owner_id, status
         FROM swap_requests
         WHERE id = ?
         LIMIT 1
         FOR UPDATE'
    );
    $swapStmt->execute([$swapId]);
    $swap = $swapStmt->fetch();

    if ($swap === false) {
        $pdo->rollBack();
        json_out(['ok' => false, 'message' => 'Swap request not found.'], 404);
    }

    if ((int) $swap['requester_id'] !== $userId && (int) $swap['owner_id'] !== $userId) {
        $pdo->rollBack();
        json_out(['ok' => false, 'message' => 'You do not have permission to send messages on this swap.'], 403);
    }

    if (!in_array((string) $swap['status'], ['pending', 'accepted'], true)) {
        $pdo->rollBack();
        json_out(['ok' => false, 'message' => 'Chat is only available for pending or accepted swaps.'], 422);
    }

    // MySQL-based rate limit: max 20 messages per user per 10 minutes
    $rateStmt = $pdo->prepare(
        'SELECT COUNT(*)
         FROM swap_messages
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
        'INSERT INTO swap_messages (swap_id, sender_id, message)
         VALUES (?, ?, ?)'
    );
    $insertStmt->execute([$swapId, $userId, $cleanMessage]);
    $newId = (int) $pdo->lastInsertId();

    $pdo->commit();
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    throw $e;
}

$fetchStmt = $pdo->prepare(
    'SELECT sm.id, sm.sender_id, u.name AS sender_name, sm.message, sm.created_at
     FROM swap_messages sm
     INNER JOIN users u ON sm.sender_id = u.id
     WHERE sm.id = ?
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
        'message'     => (string) ($created['message'] ?? $cleanMessage),
        'created_at'  => (string) ($created['created_at'] ?? date('Y-m-d H:i:s')),
        'mine'        => true,
    ],
]);
