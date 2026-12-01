<?php
/**
 * User History CSV Export (export.php)
 *
 * Requires login. Exports only the logged-in user's swaps and offers as
 * UTF-8 CSV with BOM for Excel, neutralizing formula-injection prefixes.
 */

declare(strict_types=1);

require_once __DIR__ . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'bootstrap.php';

Auth::requireLogin();

$userId = (int) Auth::id();
$swaps  = Swap::forUser($userId);
$offers = Offer::forUser($userId);

/**
 * Prefix cells starting with =, +, -, @, tab, or CR with a single quote
 * so Excel/Sheets cannot execute them as formulas (CSV injection defense).
 */
function csvSafeCell(?string $value): string
{
    $str = (string) ($value ?? '');
    if ($str !== '' && preg_match('/^[=+\-@\t\r]/', $str) === 1) {
        return "'" . $str;
    }
    return $str;
}

header('Content-Type: text/csv; charset=UTF-8');
header('Content-Disposition: attachment; filename="bookswap-history.csv"');
header('X-Content-Type-Options: nosniff');

$out = fopen('php://output', 'wb');
if ($out === false) {
    exit;
}

// UTF-8 BOM so Microsoft Excel opens Unicode text cleanly
fwrite($out, "\xEF\xBB\xBF");

fputcsv($out, [
    'Type',
    'ID',
    'Role',
    'Book',
    'Counterpart / Asking',
    'Offer Amount (Tk)',
    'Other User',
    'Status',
    'Created At',
    'Completed At',
]);

foreach ($swaps as $swap) {
    $isOwner = ((int) $swap['owner_id'] === $userId);
    fputcsv($out, [
        'swap',
        (string) ((int) $swap['id']),
        $isOwner ? 'owner' : 'requester',
        csvSafeCell($isOwner ? (string) $swap['requested_book_title'] : (string) $swap['offered_book_title']),
        csvSafeCell($isOwner ? (string) $swap['offered_book_title'] : (string) $swap['requested_book_title']),
        '',
        csvSafeCell($isOwner ? (string) $swap['requester_name'] : (string) $swap['owner_name']),
        csvSafeCell((string) $swap['status']),
        csvSafeCell((string) $swap['created_at']),
        csvSafeCell((string) ($swap['completed_at'] ?? '')),
    ]);
}

foreach ($offers as $offer) {
    $isBuyer = ((int) $offer['buyer_id'] === $userId);
    fputcsv($out, [
        'offer',
        (string) ((int) $offer['id']),
        $isBuyer ? 'buyer' : 'seller',
        csvSafeCell((string) $offer['book_title']),
        csvSafeCell('Tk ' . (string) ($offer['asking_price'] ?? '')),
        csvSafeCell((string) $offer['amount']),
        csvSafeCell($isBuyer ? (string) $offer['seller_name'] : (string) $offer['buyer_name']),
        csvSafeCell((string) $offer['status']),
        csvSafeCell((string) $offer['created_at']),
        csvSafeCell((string) ($offer['completed_at'] ?? '')),
    ]);
}

fclose($out);
exit;
