<?php
/**
 * CLI Seed Script: Demo Sellers & Books (scripts/seed-demo-data.php)
 *
 * Usage: php scripts/seed-demo-data.php
 * Idempotent: skips existing demo emails and existing demo books; never modifies
 * existing real users or books.
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("This script can only be run from the command line.\n");
}

require_once dirname(__DIR__) . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'bootstrap.php';

$pdo = Database::pdo();

$demoSellers = [
    ['name' => 'Rafiul Islam',   'email' => 'rafiul.islam@demo.bookswap.test',   'password' => 'Demo@12345'],
    ['name' => 'Tasnim Ahmed',   'email' => 'tasnim.ahmed@demo.bookswap.test',   'password' => 'Demo@12345'],
    ['name' => 'Sadia Rahman',   'email' => 'sadia.rahman@demo.bookswap.test',   'password' => 'Demo@12345'],
    ['name' => 'Mehedi Hasan',   'email' => 'mehedi.hasan@demo.bookswap.test',   'password' => 'Demo@12345'],
    ['name' => 'Nusrat Jahan',   'email' => 'nusrat.jahan@demo.bookswap.test',   'password' => 'Demo@12345'],
    ['name' => 'Arafat Hossain', 'email' => 'arafat.hossain@demo.bookswap.test', 'password' => 'Demo@12345'],
    ['name' => 'Farzana Akter',  'email' => 'farzana.akter@demo.bookswap.test',  'password' => 'Demo@12345'],
    ['name' => 'Imran Kabir',    'email' => 'imran.kabir@demo.bookswap.test',    'password' => 'Demo@12345'],
];

$sellerIds = [];
$sellersCreated = 0;

foreach ($demoSellers as $seller) {
    $existing = User::findByEmail($seller['email']);
    if ($existing !== null) {
        $sellerIds[] = (int) $existing['id'];
        continue;
    }

    $sellerIds[] = User::create($seller['name'], $seller['email'], $seller['password'], 'seller');
    $sellersCreated++;
}

// Build case-insensitive category name -> id map from `categories` table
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
    $aliases = [
        'science and tech' => 'science & tech',
        'nonfiction'       => 'non-fiction',
        'self help'        => 'self-help',
        'textbooks'        => 'textbook',
    ];
    if (isset($aliases[$key], $categoryMap[$aliases[$key]])) {
        return $categoryMap[$aliases[$key]];
    }
    return $fallbackCategoryId;
};

$catalog = [
    'Textbook' => [
        ['Calculus', 'James Stewart'],
        ['Introduction to Algorithms', 'Thomas H. Cormen, Charles E. Leiserson, Ronald L. Rivest, Clifford Stein'],
        ['Fundamentals of Physics', 'David Halliday, Robert Resnick, Jearl Walker'],
        ['Principles of Economics', 'N. Gregory Mankiw'],
        ['Database System Concepts', 'Abraham Silberschatz, Henry F. Korth, S. Sudarshan'],
        ['Organic Chemistry', 'Paula Yurkanis Bruice'],
        ['Operating System Concepts', 'Abraham Silberschatz, Peter B. Galvin, Greg Gagne'],
    ],
    'Fiction' => [
        ['1984', 'George Orwell'],
        ['To Kill a Mockingbird', 'Harper Lee'],
        ['The Kite Runner', 'Khaled Hosseini'],
        ['The Alchemist', 'Paulo Coelho'],
        ['The Catcher in the Rye', 'J.D. Salinger'],
        ['Life of Pi', 'Yann Martel'],
        ['The Da Vinci Code', 'Dan Brown'],
    ],
    'Non-fiction' => [
        ['Sapiens: A Brief History of Humankind', 'Yuval Noah Harari'],
        ['Educated', 'Tara Westover'],
        ['The Diary of a Young Girl', 'Anne Frank'],
        ['Thinking, Fast and Slow', 'Daniel Kahneman'],
        ['Freakonomics', 'Steven D. Levitt, Stephen J. Dubner'],
        ['Outliers', 'Malcolm Gladwell'],
        ['A Brief History of Time', 'Stephen Hawking'],
    ],
    'Science & Tech' => [
        ['Clean Code', 'Robert C. Martin'],
        ['The Pragmatic Programmer', 'David Thomas, Andrew Hunt'],
        ['Computer Networking: A Top-Down Approach', 'James Kurose, Keith Ross'],
        ['Artificial Intelligence: A Modern Approach', 'Stuart Russell, Peter Norvig'],
        ['The Selfish Gene', 'Richard Dawkins'],
        ['Cosmos', 'Carl Sagan'],
        ['Design Patterns', 'Erich Gamma, Richard Helm, Ralph Johnson, John Vlissides'],
    ],
    'Literature' => [
        ['Pride and Prejudice', 'Jane Austen'],
        ['The Great Gatsby', 'F. Scott Fitzgerald'],
        ['Crime and Punishment', 'Fyodor Dostoevsky'],
        ['Wuthering Heights', 'Emily Brontë'],
        ['One Hundred Years of Solitude', 'Gabriel García Márquez'],
        ['Jane Eyre', 'Charlotte Brontë'],
        ['Anna Karenina', 'Leo Tolstoy'],
    ],
    'Self-help' => [
        ['Atomic Habits', 'James Clear'],
        ['The 7 Habits of Highly Effective People', 'Stephen R. Covey'],
        ['How to Win Friends and Influence People', 'Dale Carnegie'],
        ["Can't Hurt Me", 'David Goggins'],
        ['The Power of Now', 'Eckhart Tolle'],
        ['Deep Work', 'Cal Newport'],
        ['Rich Dad Poor Dad', 'Robert T. Kiyosaki'],
    ],
    'Children' => [
        ["Harry Potter and the Philosopher's Stone", 'J.K. Rowling'],
        ['Charlie and the Chocolate Factory', 'Roald Dahl'],
        ['The Lion, the Witch and the Wardrobe', 'C.S. Lewis'],
        ['Matilda', 'Roald Dahl'],
        ['The Wonderful Wizard of Oz', 'L. Frank Baum'],
        ["Charlotte's Web", 'E.B. White'],
        ['Percy Jackson and the Olympians: The Lightning Thief', 'Rick Riordan'],
    ],
    'Other' => [
        ['The Official SAT Study Guide', 'College Board'],
        ["Oxford Advanced Learner's Dictionary", 'A.S. Hornby (Oxford University Press)'],
        ['The Joy of Cooking', 'Irma S. Rombauer'],
        ['Guinness World Records 2024', 'Guinness World Records Ltd.'],
        ['Lonely Planet Bangladesh', 'Lonely Planet'],
        ['501 Essential Vocabulary Words', 'Vocabulary.com editors'],
        ['IELTS Practice Tests', 'Cambridge University Press'],
    ],
];

$conditions = ['new', 'good', 'fair'];
$sellerPlaceholders = implode(',', array_fill(0, count($sellerIds), '?'));
$existsStmt = $pdo->prepare(
    "SELECT id FROM books WHERE title = ? AND author = ? AND owner_id IN ({$sellerPlaceholders}) LIMIT 1"
);
$insertStmt = $pdo->prepare(
    'INSERT INTO books
     (owner_id, category_id, title, author, book_condition, description, image, status, price, price_type)
     VALUES (?, ?, ?, ?, ?, NULL, NULL, ?, ?, ?)'
);

$booksInserted = 0;
$bookIndex = 0;
$sellerCount = count($sellerIds);

foreach ($catalog as $categoryName => $entries) {
    $categoryId = $resolveCategoryId($categoryName);
    foreach ($entries as [$title, $author]) {
        $ownerId = $sellerIds[$bookIndex % $sellerCount];
        $bookIndex++;

        $existsStmt->execute(array_merge([$title, $author], $sellerIds));
        if ($existsStmt->fetchColumn() !== false) {
            continue;
        }

        $condition = $conditions[random_int(0, 2)];
        $price = number_format((float) random_int(150, 900), 2, '.', '');
        $priceType = (random_int(1, 100) <= 70) ? 'fixed' : 'bargaining';

        $insertStmt->execute([
            $ownerId,
            $categoryId,
            $title,
            $author,
            $condition,
            'available',
            $price,
            $priceType,
        ]);
        $booksInserted++;
    }
}

echo "Seed complete: {$sellersCreated} sellers created, {$booksInserted} books inserted.\n";
