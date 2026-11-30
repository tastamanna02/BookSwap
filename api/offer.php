<?php
/**
 * API Endpoint: Unified Offers Endpoint (POST)
 *
 * Protected by api_guard('POST', true). Routes 'create' actions to Offer::create()
 * and lifecycle actions (accept, decline, counter, cancel, confirm) to
 * Offer::respond(), returning JSON { ok, message } with HTTP 200 or 422.
 */

declare(strict_types=1);

define('BOOKSWAP_API', true);
require_once dirname(__DIR__) . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'bootstrap.php';

api_guard('POST', true);

$body    = api_input();
$action  = isset($body['action']) && is_string($body['action']) ? trim($body['action']) : '';
$userId  = (int) Auth::id();
$rawAmt  = $body['amount'] ?? null;

// Validate amount format when provided (required for counter, and for create on bargaining books)
if ($rawAmt !== null && $rawAmt !== '') {
    try {
        Offer::validateAmount($rawAmt);
    } catch (RuntimeException $e) {
        json_out(['ok' => false, 'message' => $e->getMessage()], 422);
    }
}

if ($action === 'create') {
    $bookId  = isset($body['book_id']) ? (int) $body['book_id'] : 0;
    $message = isset($body['message']) && is_string($body['message']) ? $body['message'] : null;
    [$ok, $msg] = Offer::create($userId, $bookId, $rawAmt, $message);
} else {
    $offerId = isset($body['offer_id']) ? (int) $body['offer_id'] : (int) ($body['id'] ?? 0);
    [$ok, $msg] = Offer::respond($offerId, $userId, $action, $rawAmt);
}

json_out([
    'ok'      => $ok,
    'message' => $msg,
], $ok ? 200 : 422);
