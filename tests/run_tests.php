<?php
/**
 * BookSwap Integration & Unit Test Runner (Plain PHP, no PHPUnit)
 *
 * Run with: php tests/run_tests.php
 * Optional: set BOOKSWAP_TEST_DB=bookswap_test to isolate against a test DB.
 * Creates temporary @test.local users and cleans them up via ON DELETE CASCADE.
 */

declare(strict_types=1);

define('APP_ROOT', dirname(__DIR__));
require_once APP_ROOT . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'Core' . DIRECTORY_SEPARATOR . 'Database.php';
require_once APP_ROOT . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'Models' . DIRECTORY_SEPARATOR . 'Book.php';
require_once APP_ROOT . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'Models' . DIRECTORY_SEPARATOR . 'Swap.php';
require_once APP_ROOT . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'Models' . DIRECTORY_SEPARATOR . 'Offer.php';
require_once APP_ROOT . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'Models' . DIRECTORY_SEPARATOR . 'Notification.php';

$pdo = Database::pdo();
$passed = 0;
$failed = 0;

$runTest = static function (string $name, callable $fn) use (&$passed, &$failed): void {
    try {
        $fn();
        $passed++;
        echo "[PASS] $name\n";
    } catch (Throwable $e) {
        $failed++;
        echo "[FAIL] $name — " . $e->getMessage() . "\n";
    }
};

$assert = static function (bool $cond, string $msg): void {
    if (!$cond) {
        throw new RuntimeException($msg);
    }
};

// Provision isolated test users (never touch real users such as id=1)
$hash = password_hash('SuiteTest123!', PASSWORD_DEFAULT);
$userStmt = $pdo->prepare("INSERT INTO users (name, email, password_hash, role) VALUES (?, ?, ?, ?)");
$userStmt->execute(['Suite Alice', 'suite-alice-' . uniqid() . '@test.local', $hash, 'seller']);
$aliceId = (int) $pdo->lastInsertId();
$userStmt->execute(['Suite Bob', 'suite-bob-' . uniqid() . '@test.local', $hash, 'buyer']);
$bobId = (int) $pdo->lastInsertId();
$userStmt->execute(['Suite Carol', 'suite-carol-' . uniqid() . '@test.local', $hash, 'buyer']);
$carolId = (int) $pdo->lastInsertId();

try {
    // 1. Offer::validateAmount() edge cases
    $runTest('Offer::validateAmount rejects -5, abc, 1e5, 10.999 and accepts 250.50', static function () use ($assert): void {
        foreach (['-5', 'abc', '1e5', '10.999', '0', ''] as $bad) {
            $threw = false;
            try {
                Offer::validateAmount($bad);
            } catch (RuntimeException $e) {
                $threw = true;
            }
            $assert($threw, "Expected rejection for '$bad'");
        }
        $assert(Offer::validateAmount('250.50') === '250.50', 'Expected 250.50 to be accepted');
    });

    // 2. Swap::create rules (own book, unavailable book, duplicate pending)
    $runTest('Swap::create enforces own-book, availability, and duplicate pending rules', static function () use ($pdo, $aliceId, $bobId, $assert): void {
        $a1 = Book::create($aliceId, ['category_id' => 1, 'title' => 'S_A1', 'author' => 'A', 'book_condition' => 'good', 'price' => null, 'price_type' => 'fixed', 'description' => '', 'image' => null]);
        $a2 = Book::create($aliceId, ['category_id' => 1, 'title' => 'S_A2', 'author' => 'A', 'book_condition' => 'good', 'price' => null, 'price_type' => 'fixed', 'description' => '', 'image' => null]);
        $b1 = Book::create($bobId, ['category_id' => 1, 'title' => 'S_B1', 'author' => 'B', 'book_condition' => 'good', 'price' => null, 'price_type' => 'fixed', 'description' => '', 'image' => null]);

        [$ok, ] = Swap::create($aliceId, $a1, $a2);
        $assert(!$ok, 'Own book swap must fail');

        $pdo->prepare("UPDATE books SET status = 'reserved' WHERE id = ?")->execute([$a1]);
        [$ok, ] = Swap::create($bobId, $a1, $b1);
        $assert(!$ok, 'Unavailable book swap must fail');
        $pdo->prepare("UPDATE books SET status = 'available' WHERE id = ?")->execute([$a1]);

        [$ok, ] = Swap::create($bobId, $a1, $b1);
        $assert($ok, 'First valid swap must succeed');

        [$ok, ] = Swap::create($bobId, $a1, $b1);
        $assert(!$ok, 'Duplicate pending swap must fail');
    });

    // 3. Swap accept (reserves both books, declines competing swaps & offers)
    $runTest('Swap::act(accept) reserves both books and declines competing swaps & offers', static function () use ($pdo, $aliceId, $bobId, $carolId, $assert): void {
        $aBook = Book::create($aliceId, ['category_id' => 1, 'title' => 'SA_A', 'author' => 'A', 'book_condition' => 'good', 'price' => '300', 'price_type' => 'bargaining', 'description' => '', 'image' => null]);
        $bBook = Book::create($bobId, ['category_id' => 1, 'title' => 'SA_B', 'author' => 'B', 'book_condition' => 'good', 'price' => null, 'price_type' => 'fixed', 'description' => '', 'image' => null]);
        $cBook = Book::create($carolId, ['category_id' => 1, 'title' => 'SA_C', 'author' => 'C', 'book_condition' => 'good', 'price' => null, 'price_type' => 'fixed', 'description' => '', 'image' => null]);

        Swap::create($bobId, $aBook, $bBook);
        $swapBob = (int) $pdo->query("SELECT id FROM swap_requests WHERE requested_book_id = $aBook AND requester_id = $bobId")->fetchColumn();
        Swap::create($carolId, $aBook, $cBook);
        $swapCarol = (int) $pdo->query("SELECT id FROM swap_requests WHERE requested_book_id = $aBook AND requester_id = $carolId")->fetchColumn();
        Offer::create($carolId, $aBook, 250);
        $offerCarol = (int) $pdo->query("SELECT id FROM offers WHERE book_id = $aBook AND buyer_id = $carolId")->fetchColumn();

        [$ok, ] = Swap::act($swapBob, $aliceId, 'accept');
        $assert($ok, 'Swap accept must succeed');
        $assert($pdo->query("SELECT status FROM books WHERE id = $aBook")->fetchColumn() === 'reserved', 'Alice book reserved');
        $assert($pdo->query("SELECT status FROM books WHERE id = $bBook")->fetchColumn() === 'reserved', 'Bob book reserved');
        $assert($pdo->query("SELECT status FROM swap_requests WHERE id = $swapCarol")->fetchColumn() === 'declined', 'Competing swap declined');
        $assert($pdo->query("SELECT status FROM offers WHERE id = $offerCarol")->fetchColumn() === 'declined', 'Competing offer declined');

        // 4. Cancel while accepted releases both books
        [$ok, ] = Swap::act($swapBob, $bobId, 'cancel');
        $assert($ok, 'Cancel while accepted must succeed');
        $assert($pdo->query("SELECT status FROM books WHERE id = $aBook")->fetchColumn() === 'available', 'Alice book released');
        $assert($pdo->query("SELECT status FROM books WHERE id = $bBook")->fetchColumn() === 'available', 'Bob book released');
    });

    // 5. Swap confirm by both transfers ownership
    $runTest('Swap::act(confirm) by both parties transfers ownership', static function () use ($pdo, $aliceId, $bobId, $assert): void {
        $aBook = Book::create($aliceId, ['category_id' => 1, 'title' => 'SC_A', 'author' => 'A', 'book_condition' => 'good', 'price' => null, 'price_type' => 'fixed', 'description' => '', 'image' => null]);
        $bBook = Book::create($bobId, ['category_id' => 1, 'title' => 'SC_B', 'author' => 'B', 'book_condition' => 'good', 'price' => null, 'price_type' => 'fixed', 'description' => '', 'image' => null]);

        Swap::create($bobId, $aBook, $bBook);
        $swapId = (int) $pdo->query("SELECT id FROM swap_requests WHERE requested_book_id = $aBook")->fetchColumn();
        Swap::act($swapId, $aliceId, 'accept');
        Swap::act($swapId, $bobId, 'confirm');
        [$ok, ] = Swap::act($swapId, $aliceId, 'confirm');
        $assert($ok, 'Second confirm completes swap');
        $assert((int) $pdo->query("SELECT owner_id FROM books WHERE id = $aBook")->fetchColumn() === $bobId, 'Alice book now owned by Bob');
        $assert((int) $pdo->query("SELECT owner_id FROM books WHERE id = $bBook")->fetchColumn() === $aliceId, 'Bob book now owned by Alice');
    });

    // 6. Offer::create rules (fixed vs bargaining, own book, 5-offer limit)
    $runTest('Offer::create enforces fixed forcing, own book, and 5-offer limit', static function () use ($pdo, $aliceId, $bobId, $assert): void {
        $fixedBook = Book::create($aliceId, ['category_id' => 1, 'title' => 'OF_Fix', 'author' => 'A', 'book_condition' => 'good', 'price' => '400', 'price_type' => 'fixed', 'description' => '', 'image' => null]);
        $bargBook  = Book::create($aliceId, ['category_id' => 1, 'title' => 'OF_Brg', 'author' => 'A', 'book_condition' => 'good', 'price' => '500', 'price_type' => 'bargaining', 'description' => '', 'image' => null]);

        [$ok, ] = Offer::create($aliceId, $fixedBook, 400);
        $assert(!$ok, 'Own book offer must fail');

        [$ok, ] = Offer::create($bobId, $fixedBook, 100);
        $assert($ok, 'Fixed offer succeeds');
        $amt = $pdo->query("SELECT amount FROM offers WHERE book_id = $fixedBook AND buyer_id = $bobId")->fetchColumn();
        $assert($amt === '400.00', 'Fixed offer forced to asking price 400.00');

        [$ok, ] = Offer::create($bobId, $bargBook, 600);
        $assert(!$ok, 'Bargaining > asking must fail');

        for ($i = 1; $i <= 5; $i++) {
            [$ok, ] = Offer::create($bobId, $bargBook, 300);
            $assert($ok, "Offer #$i of 5 allowed");
            $oid = (int) $pdo->query("SELECT id FROM offers WHERE book_id = $bargBook AND buyer_id = $bobId AND status = 'pending'")->fetchColumn();
            Offer::respond($oid, $aliceId, 'decline');
        }
        [$ok, ] = Offer::create($bobId, $bargBook, 300);
        $assert(!$ok, '6th non-cancelled offer must fail');
    });

    // 7. Offer counter rules + 6-counter limit
    $runTest('Offer::respond(counter) enforces bounds and 6-counter limit', static function () use ($pdo, $aliceId, $bobId, $assert): void {
        $book = Book::create($aliceId, ['category_id' => 1, 'title' => 'OC_Book', 'author' => 'A', 'book_condition' => 'good', 'price' => '500', 'price_type' => 'bargaining', 'description' => '', 'image' => null]);
        Offer::create($bobId, $book, 200);
        $oid = (int) $pdo->query("SELECT id FROM offers WHERE book_id = $book")->fetchColumn();

        [$ok, ] = Offer::respond($oid, $aliceId, 'counter', 150);
        $assert(!$ok, 'Seller counter < buyer_last_offer rejected');
        [$ok, ] = Offer::respond($oid, $aliceId, 'counter', 450);
        $assert($ok, 'Counter 1 (seller 450)');

        [$ok, ] = Offer::respond($oid, $bobId, 'counter', 480);
        $assert(!$ok, 'Buyer counter > seller_last_offer rejected');
        [$ok, ] = Offer::respond($oid, $bobId, 'counter', 180);
        $assert(!$ok, 'Buyer counter < buyer_last_offer rejected');

        $assert(Offer::respond($oid, $bobId, 'counter', 300)[0], 'Counter 2 (buyer 300)');
        $assert(Offer::respond($oid, $aliceId, 'counter', 400)[0], 'Counter 3 (seller 400)');
        $assert(Offer::respond($oid, $bobId, 'counter', 330)[0], 'Counter 4 (buyer 330)');
        $assert(Offer::respond($oid, $aliceId, 'counter', 380)[0], 'Counter 5 (seller 380)');
        $assert(Offer::respond($oid, $bobId, 'counter', 350)[0], 'Counter 6 (buyer 350)');
        $assert(!Offer::respond($oid, $aliceId, 'counter', 360)[0], 'Counter 7 blocked');
    });

    // 8. Offer accept + confirm -> unlisted + cleared price + owner transfer
    $runTest('Offer accept & dual confirm sets book unlisted, clears price, transfers owner', static function () use ($pdo, $aliceId, $bobId, $assert): void {
        $book = Book::create($aliceId, ['category_id' => 1, 'title' => 'OAC_Book', 'author' => 'A', 'book_condition' => 'good', 'price' => '350', 'price_type' => 'bargaining', 'description' => '', 'image' => null]);
        Offer::create($bobId, $book, 300);
        $oid = (int) $pdo->query("SELECT id FROM offers WHERE book_id = $book")->fetchColumn();

        $assert(Offer::respond($oid, $aliceId, 'accept')[0], 'Offer accept succeeds');
        $assert(Offer::respond($oid, $bobId, 'confirm')[0], 'Buyer confirm succeeds');
        $assert(Offer::respond($oid, $aliceId, 'confirm')[0], 'Seller confirm completes offer');

        $row = $pdo->query("SELECT status, owner_id, price, price_type FROM books WHERE id = $book")->fetch(PDO::FETCH_ASSOC);
        $assert($row['status'] === 'unlisted' && (int) $row['owner_id'] === $bobId && $row['price'] === null && $row['price_type'] === 'fixed', 'Book unlisted with cleared price and new owner');
    });

    // 9. Double accept race simulation
    $runTest('Double accept simulation allows only one winning offer', static function () use ($pdo, $aliceId, $bobId, $carolId, $assert): void {
        $book = Book::create($aliceId, ['category_id' => 1, 'title' => 'Race_Book', 'author' => 'A', 'book_condition' => 'good', 'price' => '300', 'price_type' => 'bargaining', 'description' => '', 'image' => null]);
        Offer::create($bobId, $book, 250);
        Offer::create($carolId, $book, 280);
        $oBob   = (int) $pdo->query("SELECT id FROM offers WHERE book_id = $book AND buyer_id = $bobId")->fetchColumn();
        $oCarol = (int) $pdo->query("SELECT id FROM offers WHERE book_id = $book AND buyer_id = $carolId")->fetchColumn();

        [$ok1, ] = Offer::respond($oBob, $aliceId, 'accept');
        [$ok2, ] = Offer::respond($oCarol, $aliceId, 'accept');
        $assert($ok1 && !$ok2, 'Only first accept succeeds; second fails');
        $acceptedCount = (int) $pdo->query("SELECT COUNT(*) FROM offers WHERE book_id = $book AND status = 'accepted'")->fetchColumn();
        $assert($acceptedCount === 1, 'Exactly 1 accepted offer exists');
    });
} finally {
    $pdo->prepare('DELETE FROM users WHERE id IN (?, ?, ?)')->execute([$aliceId, $bobId, $carolId]);
}

echo "\nSummary: $passed passed, $failed failed\n";
exit($failed > 0 ? 1 : 0);
