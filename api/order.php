<?php
/**
 * Order API
 *
 * Handles placing an order from a wishlist item (`action=create`) and
 * marking an order completed by the seller (`action=complete`).
 */

declare(strict_types=1);

require_once dirname(__DIR__) . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'bootstrap.php';

api_guard('POST', true);

$data = api_input();
$action = trim((string) ($data['action'] ?? 'create'));
$userId = (int) Auth::id();

if ($action === 'create') {
    $wishlistId = (int) ($data['wishlist_id'] ?? 0);
    $paymentMethod = trim((string) ($data['payment_method'] ?? ''));
    $paymentReference = isset($data['payment_reference']) ? (string) $data['payment_reference'] : null;

    [$ok, $msg, $payload] = Order::createFromWishlist($userId, $wishlistId, $paymentMethod, $paymentReference);
    if (!$ok) {
        json_out(['ok' => false, 'error' => $msg], 422);
    }

    json_out([
        'ok'      => true,
        'message' => $msg,
        'order'   => $payload,
    ]);
}

if ($action === 'complete') {
    $orderId = (int) ($data['order_id'] ?? 0);
    [$ok, $msg] = Order::complete($userId, $orderId);
    if (!$ok) {
        json_out(['ok' => false, 'error' => $msg], 422);
    }

    json_out([
        'ok'      => true,
        'message' => $msg,
    ]);
}

json_out(['ok' => false, 'error' => 'Invalid order action.'], 422);
