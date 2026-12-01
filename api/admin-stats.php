<?php
/**
 * API Endpoint: Admin Analytics Stats (GET, admin-only)
 *
 * Protected by api_guard('GET', true) + Auth::isAdmin().
 * Returns completed swaps & offers per week for the last 8 weeks and
 * book counts per category as JSON.
 */

declare(strict_types=1);

define('BOOKSWAP_API', true);
require_once dirname(__DIR__) . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'bootstrap.php';

api_guard('GET', true);

if (!Auth::isAdmin()) {
    json_out(['ok' => false, 'message' => 'Admin access required.'], 403);
}

$pdo = Database::pdo();

// Build 8 consecutive Monday-start week buckets (oldest -> current week)
$weekKeys = [];
$weekLabels = [];
$mondayThisWeek = strtotime('monday this week');
for ($i = 7; $i >= 0; $i--) {
    $ts = strtotime("-{$i} weeks", $mondayThisWeek);
    $key = date('Y-m-d', $ts);
    $weekKeys[] = $key;
    $weekLabels[] = date('M j', $ts);
}
$earliestWeek = $weekKeys[0];

$swapStmt = $pdo->prepare(
    "SELECT DATE_SUB(DATE(completed_at), INTERVAL WEEKDAY(completed_at) DAY) AS week_start,
            COUNT(*) AS cnt
     FROM swap_requests
     WHERE status = 'completed' AND completed_at >= ?
     GROUP BY week_start"
);
$swapStmt->execute([$earliestWeek . ' 00:00:00']);
$swapMap = [];
foreach ($swapStmt->fetchAll() as $row) {
    $swapMap[(string) $row['week_start']] = (int) $row['cnt'];
}

$offerStmt = $pdo->prepare(
    "SELECT DATE_SUB(DATE(completed_at), INTERVAL WEEKDAY(completed_at) DAY) AS week_start,
            COUNT(*) AS cnt
     FROM offers
     WHERE status = 'completed' AND completed_at >= ?
     GROUP BY week_start"
);
$offerStmt->execute([$earliestWeek . ' 00:00:00']);
$offerMap = [];
foreach ($offerStmt->fetchAll() as $row) {
    $offerMap[(string) $row['week_start']] = (int) $row['cnt'];
}

$swapsSeries = [];
$offersSeries = [];
foreach ($weekKeys as $k) {
    $swapsSeries[] = $swapMap[$k] ?? 0;
    $offersSeries[] = $offerMap[$k] ?? 0;
}

$catStmt = $pdo->prepare(
    "SELECT c.name AS category_name, COUNT(b.id) AS cnt
     FROM categories c
     LEFT JOIN books b ON b.category_id = c.id
     GROUP BY c.id, c.name
     ORDER BY c.id ASC"
);
$catStmt->execute();
$catLabels = [];
$catCounts = [];
foreach ($catStmt->fetchAll() as $row) {
    $catLabels[] = (string) $row['category_name'];
    $catCounts[] = (int) $row['cnt'];
}

json_out([
    'ok'     => true,
    'weekly' => [
        'labels' => $weekLabels,
        'swaps'  => $swapsSeries,
        'offers' => $offersSeries,
    ],
    'categories' => [
        'labels' => $catLabels,
        'counts' => $catCounts,
    ],
]);
