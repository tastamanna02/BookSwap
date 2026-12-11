<?php
/**
 * Saved Books Page
 *
 * Lists the logged-in user's bookmarked/saved books using the same card markup
 * as index.php and allows instant unsave via api/saved.php.
 */

declare(strict_types=1);

require_once __DIR__ . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'bootstrap.php';

Auth::requireLogin();

$userId = (int) Auth::id();
$stmt = Database::pdo()->prepare(
    'SELECT b.id,
            b.owner_id,
            b.title,
            b.author,
            b.book_condition,
            b.image,
            b.price,
            b.price_type,
            b.status,
            c.name AS category_name,
            u.name AS owner_name,
            sb.created_at AS saved_at
     FROM saved_books sb
     INNER JOIN books b ON b.id = sb.book_id
     LEFT JOIN categories c ON c.id = b.category_id
     INNER JOIN users u ON u.id = b.owner_id
     WHERE sb.user_id = ?
     ORDER BY sb.created_at DESC'
);
$stmt->execute([$userId]);
$savedBooks = $stmt->fetchAll();

$conditionLabels = [
    'new'  => 'Like new',
    'good' => 'Good',
    'fair' => 'Fair',
    'worn' => 'Worn',
];

$title = 'Saved Books';
$pageScripts = ['assets/js/saved-books.js'];
require __DIR__ . DIRECTORY_SEPARATOR . 'includes' . DIRECTORY_SEPARATOR . 'header.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
    <div>
        <h1 class="h3 fw-bold text-primary mb-1">
            Saved Books
            <span id="saved-count-badge" class="badge bg-primary ms-1"><?= e((string) count($savedBooks)) ?></span>
        </h1>
        <p class="text-muted small mb-0">Books you bookmarked while browsing.</p>
    </div>
    <a href="<?= e(url('index.php')) ?>" class="btn btn-outline-primary btn-sm">Browse Books</a>
</div>

<div id="saved-empty-state" class="card border-0 shadow-sm p-5 text-center text-muted<?= empty($savedBooks) ? '' : ' d-none' ?>">
    <h2 class="h5 text-dark mb-2">No saved books yet</h2>
    <p class="mb-3">Tap the heart icon on any book card while browsing to save it here for later.</p>
    <div>
        <a href="<?= e(url('index.php')) ?>" class="btn btn-primary btn-sm">Browse Books</a>
    </div>
</div>

<?php if (!empty($savedBooks)): ?>
    <div id="saved-grid" class="row g-3">
        <?php foreach ($savedBooks as $book): ?>
            <?php
            $bookId = (int) $book['id'];
            $condKey = (string) ($book['book_condition'] ?? '');
            $condLabel = $conditionLabels[$condKey] ?? ucfirst($condKey);
            $rawPrice = $book['price'];
            $priceNum = ($rawPrice !== null && $rawPrice !== '') ? (float) $rawPrice : 0.0;
            $hasPrice = $priceNum > 0;
            $isWhole = $hasPrice && str_ends_with(number_format($priceNum, 2, '.', ''), '.00');
            $formattedPrice = $hasPrice
                ? number_format($priceNum, $isWhole ? 0 : 2)
                : '';
            $isBargaining = (($book['price_type'] ?? '') === 'bargaining');
            ?>
            <div class="col-sm-6 col-lg-4 col-xl-3" data-saved-card="<?= e((string) $bookId) ?>">
                <div class="card h-100 shadow-sm book-card">
                    <div class="book-cover-box">
                        <?php if (!empty($book['image'])): ?>
                            <img class="book-cover-img"
                                 loading="lazy"
                                 src="<?= e(url('uploads/' . rawurlencode((string) $book['image']))) ?>"
                                 alt="<?= e((string) $book['title']) ?>">
                        <?php else: ?>
                            <div class="book-cover-placeholder"><?= e((string) $book['title']) ?></div>
                        <?php endif; ?>
                    </div>

                    <div class="card-body d-flex flex-column">
                        <div class="d-flex flex-wrap gap-1 mb-2">
                            <span class="badge bg-light text-dark border">
                                <?= e((string) ($book['category_name'] ?? 'Uncategorized')) ?>
                            </span>
                            <span class="badge bg-info text-dark">
                                <?= e($condLabel) ?>
                            </span>
                            <?php if ((int) $book['owner_id'] === $userId): ?>
                                <span class="badge bg-secondary">Your Listing</span>
                            <?php endif; ?>
                        </div>

                        <h3 class="h6 card-title mb-1"><?= e((string) $book['title']) ?></h3>
                        <p class="text-muted small mb-2">by <?= e((string) $book['author']) ?></p>

                        <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
                            <?php if ($hasPrice): ?>
                                <span class="fw-bold text-primary">Tk <?= e($formattedPrice) ?></span>
                                <span class="badge <?= e($isBargaining ? 'bg-warning text-dark' : 'bg-success') ?>">
                                    <?= e($isBargaining ? 'Negotiable' : 'Buy now') ?>
                                </span>
                            <?php else: ?>
                                <span class="badge bg-secondary">Swap only</span>
                            <?php endif; ?>
                        </div>

                        <p class="small text-secondary mb-3 mt-auto">
                            Listed by <?= e((string) $book['owner_name']) ?>
                        </p>

                        <div class="d-flex gap-2 align-items-center">
                            <a class="btn btn-outline-primary btn-sm flex-grow-1"
                               href="<?= e(url('book.php?id=' . $bookId)) ?>">
                                View Details
                            </a>
                            <button type="button"
                                    class="btn btn-danger btn-sm"
                                    data-unsave-book-id="<?= e((string) $bookId) ?>"
                                    aria-pressed="true"
                                    aria-label="Remove from saved books"
                                    title="Remove from Saved Books">
                                <svg width="16" height="16" viewBox="0 0 16 16" fill="currentColor" stroke="currentColor" stroke-width="1.4" aria-hidden="true">
                                    <path d="M8 14.25S1.5 9.8 1.5 5.25A3.4 3.4 0 0 1 4.9 1.85c1.3 0 2.45.72 3.1 1.8.65-1.08 1.8-1.8 3.1-1.8a3.4 3.4 0 0 1 3.4 3.4C14.5 9.8 8 14.25 8 14.25Z"></path>
                                </svg>
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<?php require __DIR__ . DIRECTORY_SEPARATOR . 'includes' . DIRECTORY_SEPARATOR . 'footer.php'; ?>
