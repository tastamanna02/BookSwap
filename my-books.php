<?php
/**
 * My Books Page
 *
 * Requires login. Displays a responsive Bootstrap table of the logged-in
 * user's listed books with Edit and Fetch-powered Delete actions.
 */

declare(strict_types=1);

require_once __DIR__ . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'bootstrap.php';

Auth::requireSeller();

$books = Book::byOwner((int) Auth::id());

$title = 'My Books';
require __DIR__ . DIRECTORY_SEPARATOR . 'partials' . DIRECTORY_SEPARATOR . 'header.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
    <div>
        <h1 class="h3 fw-bold text-primary mb-1">My Books</h1>
        <p class="text-muted small mb-0">Manage the books you have listed for student swaps.</p>
    </div>
    <a href="<?= e(url('book-form.php')) ?>" class="btn btn-primary">+ Add New Book</a>
</div>

<div id="my-books-container">
    <?php if (empty($books)): ?>
        <div class="card border-0 shadow-sm p-5 text-center text-muted">
            <h2 class="h5 text-dark mb-2">No books listed yet</h2>
            <p class="mb-3">Share a textbook or novel you have finished so other students can propose a swap.</p>
            <div>
                <a href="<?= e(url('book-form.php')) ?>" class="btn btn-primary btn-sm">Add Your First Book</a>
            </div>
        </div>
    <?php else: ?>
        <div class="card border-0 shadow-sm">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>Title &amp; Author</th>
                            <th class="d-none d-md-table-cell">Category</th>
                            <th class="d-none d-md-table-cell">Price</th>
                            <th>Status</th>
                            <th class="text-end">Actions</th>
                        </tr>
                    </thead>
                    <tbody id="my-books-tbody">
                        <?php foreach ($books as $book): ?>
                            <?php
                            $bookStatus = (string) $book['status'];
                            if ($bookStatus === 'available') {
                                $badgeClass = 'bg-success';
                                $badgeLabel = 'Available';
                            } elseif ($bookStatus === 'unlisted') {
                                $badgeClass = 'bg-secondary';
                                $badgeLabel = 'Unlisted';
                            } elseif ($bookStatus === 'sold') {
                                $badgeClass = 'bg-dark';
                                $badgeLabel = 'Sold';
                            } else {
                                $badgeClass = 'bg-warning text-dark';
                                $badgeLabel = 'Reserved';
                            }
                            $rowId = 'book-' . (int) $book['id'];
                            ?>
                            <tr id="<?= e($rowId) ?>">
                                <td class="text-break">
                                    <a href="<?= e(url('book.php?id=' . (int) $book['id'])) ?>"
                                       class="fw-semibold text-decoration-none">
                                        <?= e($book['title']) ?>
                                    </a>
                                    <div class="small text-muted">by <?= e($book['author']) ?></div>
                                </td>
                                <td class="d-none d-md-table-cell">
                                    <?= e($book['category_name']) ?>
                                </td>
                                <td class="d-none d-md-table-cell">
                                    <?php $formattedPrice = Book::formatPrice($book['price'] ?? null); ?>
                                    <?php if ($formattedPrice !== null): ?>
                                        <?php [$priceLabel, $priceBadgeClass] = Book::priceBadge($book['price_type'] ?? 'fixed'); ?>
                                        <div class="d-flex flex-wrap align-items-center gap-1">
                                            <span class="fw-semibold">Tk <?= e($formattedPrice) ?></span>
                                            <span class="badge <?= e($priceBadgeClass) ?>">
                                                <?= e($priceLabel) ?>
                                            </span>
                                        </div>
                                    <?php else: ?>
                                        <span class="badge bg-secondary">Swap only</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <span class="badge <?= e($badgeClass) ?>">
                                        <?= e($badgeLabel) ?>
                                    </span>
                                </td>
                                <td class="text-end">
                                    <div class="d-flex flex-wrap justify-content-end gap-1">
                                        <?php if ($bookStatus === 'unlisted'): ?>
                                            <a href="<?= e(url('book-form.php?id=' . (int) $book['id'])) ?>"
                                               class="btn btn-primary btn-sm">
                                                List this book
                                            </a>
                                        <?php elseif ($bookStatus === 'available'): ?>
                                            <a href="<?= e(url('book-form.php?id=' . (int) $book['id'])) ?>"
                                               class="btn btn-outline-primary btn-sm">
                                                Edit
                                            </a>
                                        <?php endif; ?>
                                        <button type="button"
                                                class="btn btn-outline-danger btn-sm"
                                                data-delete-book="<?= e((string) $book['id']) ?>"
                                                data-row="<?= e($rowId) ?>">
                                            Delete
                                        </button>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    <?php endif; ?>
</div>

<?php require __DIR__ . DIRECTORY_SEPARATOR . 'partials' . DIRECTORY_SEPARATOR . 'footer.php'; ?>
