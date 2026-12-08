<?php
/**
 * API Endpoint: Saved Books (GET / POST)
 *
 * GET  -> returns saved book IDs for the currently logged-in user.
 * POST -> toggles save/unsave for a given book_id (CSRF + login required).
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
    $stmt = $pdo->prepare(
        'SELECT book_id
         FROM saved_books
         WHERE user_id = ?
         ORDER BY created_at DESC'
    );
    $stmt->execute([$userId]);
    $ids = array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));

    json_out([
        'ok'       => true,
        'book_ids' => $ids,
    ]);
}

// POST: toggle save/unsave for book_id
$input = api_input();
$bookId = isset($input['book_id']) ? (int) $input['book_id'] : 0;
if ($bookId <= 0) {
    json_out(['ok' => false, 'message' => 'Invalid book ID.'], 400);
}

$bookStmt = $pdo->prepare('SELECT id FROM books WHERE id = ? LIMIT 1');
$bookStmt->execute([$bookId]);
if ($bookStmt->fetchColumn() === false) {
    json_out(['ok' => false, 'message' => 'Book not found.'], 404);
}

$checkStmt = $pdo->prepare('SELECT 1 FROM saved_books WHERE user_id = ? AND book_id = ? LIMIT 1');
$checkStmt->execute([$userId, $bookId]);

if ($checkStmt->fetchColumn() !== false) {
    $delStmt = $pdo->prepare('DELETE FROM saved_books WHERE user_id = ? AND book_id = ?');
    $delStmt->execute([$userId, $bookId]);

    json_out([
        'ok'      => true,
        'book_id' => $bookId,
        'saved'   => false,
        'message' => 'Removed from Saved Books.',
    ]);
}

$insStmt = $pdo->prepare('INSERT INTO saved_books (user_id, book_id) VALUES (?, ?)');
$insStmt->execute([$userId, $bookId]);

json_out([
    'ok'      => true,
    'book_id' => $bookId,
    'saved'   => true,
    'message' => 'Saved to your Saved Books.',
]);
