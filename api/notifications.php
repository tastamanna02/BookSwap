<?php
/**
 * API Endpoint: User Notifications (GET / POST)
 *
 * GET  -> returns latest 10 notifications and unread count for logged-in user.
 * POST -> marks one notification (id) or all notifications as read (CSRF + login).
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

if ($method === 'GET') {
    $data = Notification::listForUser($userId, 10);
    json_out([
        'ok'            => true,
        'unread_count'  => $data['unread_count'],
        'notifications' => $data['items'],
    ]);
}

// POST: mark one or all notifications as read
$input = api_input();
$notifId = isset($input['id']) ? (int) $input['id'] : 0;
$updated = Notification::markRead($userId, $notifId > 0 ? $notifId : null);

json_out([
    'ok'           => true,
    'updated'      => $updated,
    'unread_count' => Notification::unreadCount($userId),
]);
