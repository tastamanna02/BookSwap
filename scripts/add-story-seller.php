<?php
/**
 * CLI One-Off Seed Script: Story Books Seller (scripts/add-story-seller.php)
 *
 * Usage: php scripts/add-story-seller.php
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

$sellerName = 'Rakibul Hasan';
$sellerEmail = 'rakibul.hasan@demo.bookswap.test';
$sellerPassword = 'Demo@12345';

$existing = User::findByEmail($sellerEmail);
if ($existing !== null) {
    $sellerId = (int) $existing['id'];
    $accountStatus = 'already existed';
} else {
    $sellerId = User::create($sellerName, $sellerEmail, $sellerPassword, 'seller');
    $accountStatus = 'created';
}

// Build case-insensitive category map from `categories` table
$catRows = $pdo->query('SELECT id, name FROM categories')->fetchAll();
$categoryMap = [];
foreach ($catRows as $row) {
    $categoryMap[strtolower(trim((string) $row['name']))] = (int) $row['id'];
}
$fallbackCategoryId = $categoryMap['other'] ?? (!empty($catRows) ? (int) $catRows[0]['id'] : null);

$resolveCategoryId = static function (string $name) use ($categoryMap, $fallbackCategoryId): ?int {
    $key = strtolower(trim($name));
    if (isset($categoryMap[$key])) {
        return $categoryMap[$key];
    }
    if ($key === 'children' && isset($categoryMap['fiction'])) {
        return $categoryMap['fiction'];
    }
    return $fallbackCategoryId;
};

$storyBooks = [
    ['title' => 'Himu',                  'author' => 'Humayun Ahmed',                'category' => 'Fiction',  'price_type' => 'fixed'],
    ['title' => 'Feluda Samagra',        'author' => 'Satyajit Ray',                 'category' => 'Fiction',  'price_type' => 'fixed'],
    ['title' => 'Pagla Dashu',           'author' => 'Sukumar Ray',                  'category' => 'Children', 'price_type' => 'bargaining'],
    ['title' => 'Chander Pahar',         'author' => 'Bibhutibhushan Bandyopadhyay', 'category' => 'Fiction',  'price_type' => 'fixed'],
    ['title' => 'Thakurmar Jhuli',       'author' => 'Dakshinaranjan Mitra Majumder','category' => 'Children', 'price_type' => 'fixed'],
    ['title' => 'Pather Panchali',       'author' => 'Bibhutibhushan Bandyopadhyay', 'category' => 'Fiction',  'price_type' => 'bargaining'],
    ['title' => 'Goopy Gyne Bagha Byne', 'author' => 'Upendrakishore Ray Chowdhury', 'category' => 'Children', 'price_type' => 'fixed'],
];

$conditions = ['new', 'good', 'fair'];
$existsStmt = $pdo->prepare('SELECT id FROM books WHERE owner_id = ? AND title = ? LIMIT 1');
$insertStmt = $pdo->prepare(
    'INSERT INTO books
     (owner_id, category_id, title, author, book_condition, description, image, status, price, price_type)
     VALUES (?, ?, ?, ?, ?, NULL, NULL, ?, ?, ?)'
);

$inserted = 0;
foreach ($storyBooks as $book) {
    $existsStmt->execute([$sellerId, $book['title']]);
    if ($existsStmt->fetchColumn() !== false) {
        continue;
    }

    $categoryId = $resolveCategoryId($book['category']);
    $condition = $conditions[random_int(0, 2)];
    $price = number_format((float) random_int(120, 400), 2, '.', '');

    $insertStmt->execute([
        $sellerId,
        $categoryId,
        $book['title'],
        $book['author'],
        $condition,
        'available',
        $price,
        $book['price_type'],
    ]);
    $inserted++;
}

echo "Seller user id : {$sellerId} ({$accountStatus})\n";
echo "Seller email   : {$sellerEmail}\n";
echo "Seller password: {$sellerPassword}\n";
echo "Books inserted : {$inserted}\n";
