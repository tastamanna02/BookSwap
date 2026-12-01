<?php
/**
 * API Endpoint: Ratings & Reviews (POST)
 *
 * Protected by api_guard('POST', true).
 * - action 'create' (default): submits a 1-5 star review on a completed swap/offer.
 * - action 'delete': admin-only deletion of an abusive review.
 */

declare(strict_types=1);

define('BOOKSWAP_API', true);
require_once dirname(__DIR__) . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'bootstrap.php';

api_guard('POST', true);

$body   = api_input();
$action = isset($body['action']) && is_string($body['action']) ? trim($body['action']) : 'create';
$userId = (int) Auth::id();

if ($action === 'delete') {
    if (!Auth::isAdmin()) {
        json_out(['ok' => false, 'message' => 'Only admins can delete reviews.'], 403);
    }

    $reviewId = isset($body['id']) ? (int) $body['id'] : 0;
    if (!Review::delete($reviewId)) {
        json_out(['ok' => false, 'message' => 'Review not found.'], 404);
    }

    json_out(['ok' => true, 'message' => 'Review deleted.']);
}

$sourceType = isset($body['source_type']) && is_string($body['source_type']) ? trim($body['source_type']) : '';
$sourceId   = isset($body['source_id']) ? (int) $body['source_id'] : 0;
$rating     = isset($body['rating']) ? (int) $body['rating'] : 0;
$comment    = isset($body['comment']) && is_string($body['comment']) ? $body['comment'] : null;

[$ok, $msg] = Review::create($userId, $sourceType, $sourceId, $rating, $comment);

json_out([
    'ok'      => $ok,
    'message' => $msg,
], $ok ? 200 : 422);
