<?php
/**
 * CLI One-Off Seed Script: Fixed-Price Buy-Now Seller (scripts/add-buy-seller.php)
 *
 * Usage: php scripts/add-buy-seller.php
 * Idempotent: skips creating the seller if email already exists, skips any book
 * already present for that seller with the same title, and never touches other rows.
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("This script can only be run from the command line.\n");
}

require_once dirname(__DIR__) . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'bootstrap.php';

$pdo = Database::pdo();

$sellerName = 'Shahriar Kabir';
$sellerEmail = 'shahriar.kabir@demo.bookswap.test';
$sellerPassword = 'Demo@12345';

$existing = User::findByEmail($sellerEmail);
if ($existing !== null) {
    $sellerId = (int) $existing['id'];
    $accountStatus = 'already existed';
} else {
    $sellerId = User::create($sellerName, $sellerEmail, $sellerPassword, 'seller');
    $accountStatus = 'created';
}

// Resolve 'Fiction' category case-insensitively with safe fallback
$catRows = $pdo->query('SELECT id, name FROM categories')->fetchAll();
$categoryMap = [];
foreach ($catRows as $row) {
    $categoryMap[strtolower(trim((string) $row['name']))] = (int) $row['id'];
}
$fictionCategoryId = $categoryMap['fiction']
    ?? $categoryMap['literature']
    ?? $categoryMap['other']
    ?? (!empty($catRows) ? (int) $catRows[0]['id'] : null);

$buyBooks = [
    ['title' => 'Devdas',         'author' => 'Sarat Chandra Chattopadhyay',  'price' => '180.00'],
    ['title' => 'Shrikanta',      'author' => 'Sarat Chandra Chattopadhyay',  'price' => '220.00'],
    ['title' => 'Shesher Kobita', 'author' => 'Rabindranath Tagore',          'price' => '150.00'],
    ['title' => 'Aranyak',        'author' => 'Bibhutibhushan Bandyopadhyay', 'price' => '200.00'],
    ['title' => 'Kapalkundala',   'author' => 'Bankim Chandra Chattopadhyay', 'price' => '170.00'],
    ['title' => 'Lalsalu',        'author' => 'Syed Waliullah',               'price' => '190.00'],
    ['title' => 'Deshe Bideshe',  'author' => 'Syed Mujtaba Ali',             'price' => '210.00'],
];

$conditions = ['new', 'good', 'fair'];
$existsStmt = $pdo->prepare('SELECT id FROM books WHERE owner_id = ? AND title = ? LIMIT 1');
$insertStmt = $pdo->prepare(
    'INSERT INTO books
     (owner_id, category_id, title, author, book_condition, description, image, status, price, price_type)
     VALUES (?, ?, ?, ?, ?, NULL, NULL, ?, ?, ?)'
);

$inserted = 0;
foreach ($buyBooks as $book) {
    $existsStmt->execute([$sellerId, $book['title']]);
    if ($existsStmt->fetchColumn() !== false) {
        continue;
    }

    $condition = $conditions[random_int(0, 2)];

    $insertStmt->execute([
        $sellerId,
        $fictionCategoryId,
        $book['title'],
        $book['author'],
        $condition,
        'available',
        $book['price'],
        'fixed',
    ]);
    $inserted++;
}

echo "Seller user id : {$sellerId} ({$accountStatus})\n";
echo "Seller email   : {$sellerEmail}\n";
echo "Seller password: {$sellerPassword}\n";
echo "Books inserted : {$inserted}\n";
