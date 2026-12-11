<?php
/**
 * Single Book Details, Buy/Offer & Swap Request Page (book.php?id=)
 *
 * Shows 404 if missing. Displays cover/placeholder, title, author, category,
 * condition, price, description, owner name, and listing date, plus separate
 * Buy (fixed or bargaining offer) and Swap cards.
 */

declare(strict_types=1);

require_once __DIR__ . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'bootstrap.php';

$bookId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
if ($bookId === false || $bookId === null || $bookId <= 0) {
    show_404();
}

$book = Book::find($bookId);
if ($book === null) {
    show_404();
}

$currentUserId = Auth::id();
$isOwner = ($currentUserId !== null && (int) $book['owner_id'] === $currentUserId);
$isAvailable = ($book['status'] === 'available');
$formattedPrice = Book::formatPrice($book['price'] ?? null);

$openOfferId = ($currentUserId !== null && !$isOwner && $isAvailable && $formattedPrice !== null)
    ? Offer::openOfferIdForBuyer($currentUserId, $bookId)
    : null;

$myAvailableBooks = ($currentUserId !== null && !$isOwner && $isAvailable)
    ? Book::byOwner($currentUserId, true)
    : [];

$listedDate = date('M j, Y', strtotime((string) $book['created_at']));
$ownerRating = Review::summaryForUser((int) $book['owner_id']);

$galleryImages = [];
if (!empty($book['image'])) {
    $galleryImages[] = (string) $book['image'];
}
foreach (Book::imagesForBook($bookId) as $extraImg) {
    if ($extraImg !== '' && !in_array($extraImg, $galleryImages, true)) {
        $galleryImages[] = $extraImg;
    }
}

$title = $book['title'];
$pageScripts = ['assets/js/book.js', 'assets/js/buy.js'];
require __DIR__ . DIRECTORY_SEPARATOR . 'includes' . DIRECTORY_SEPARATOR . 'header.php';
?>

<nav aria-label="breadcrumb" class="mb-3">
    <ol class="breadcrumb small">
        <li class="breadcrumb-item"><a href="<?= e(url('index.php')) ?>">Browse Books</a></li>
        <li class="breadcrumb-item active" aria-current="page"><?= e($book['title']) ?></li>
    </ol>
</nav>

<div class="row g-4">
    <div class="col-md-4">
        <div class="card border-0 shadow-sm p-3">
            <?php if (!empty($galleryImages)): ?>
                <button type="button"
                        id="book-cover-zoom-btn"
                        class="btn p-0 border-0 w-100 text-start"
                        style="cursor: zoom-in;"
                        aria-label="Zoom book cover image">
                    <img id="book-main-cover"
                         src="<?= e(url('uploads/' . rawurlencode($galleryImages[0]))) ?>"
                         class="book-detail-cover"
                         alt="<?= e($book['title']) ?>">
                </button>
                <?php if (count($galleryImages) > 1): ?>
                    <div id="book-thumb-strip" class="d-flex flex-wrap gap-2 mt-2">
                        <?php foreach ($galleryImages as $idx => $imgFile): ?>
                            <?php $imgUrl = url('uploads/' . rawurlencode($imgFile)); ?>
                            <button type="button"
                                    class="btn p-0 rounded overflow-hidden js-book-thumb <?= $idx === 0 ? 'border border-2 border-primary' : 'border' ?>"
                                    data-full-src="<?= e($imgUrl) ?>"
                                    aria-label="View image <?= e((string) ($idx + 1)) ?>"
                                    aria-pressed="<?= $idx === 0 ? 'true' : 'false' ?>">
                                <img src="<?= e($imgUrl) ?>"
                                     alt="<?= e($book['title']) ?> thumbnail <?= e((string) ($idx + 1)) ?>"
                                     style="width: 56px; height: 70px; object-fit: cover; display: block;">
                            </button>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            <?php else: ?>
                <div class="book-cover-box rounded">
                    <div class="book-cover-placeholder fs-5"><?= e($book['title']) ?></div>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <div class="col-md-8">
        <div class="card border-0 shadow-sm p-4 mb-4">
            <div class="d-flex flex-wrap gap-2 mb-2">
                <span class="badge bg-light text-dark border"><?= e($book['category_name']) ?></span>
                <span class="badge bg-info text-dark">
                    <?= e(Book::CONDITIONS[$book['book_condition']] ?? ucfirst($book['book_condition'])) ?>
                </span>
                <?php
                if ($book['status'] === 'available') {
                    $statusLabel = 'Available';
                    $statusClass = 'bg-success';
                } elseif ($book['status'] === 'unlisted') {
                    $statusLabel = 'Unlisted';
                    $statusClass = 'bg-secondary';
                } elseif ($book['status'] === 'sold') {
                    $statusLabel = 'Sold';
                    $statusClass = 'bg-dark';
                } else {
                    $statusLabel = 'Reserved';
                    $statusClass = 'bg-warning text-dark';
                }
                ?>
                <span class="badge <?= e($statusClass) ?>">
                    <?= e($statusLabel) ?>
                </span>
            </div>

            <h1 class="h3 fw-bold text-primary mb-1"><?= e($book['title']) ?></h1>
            <p class="text-muted mb-2">by <?= e($book['author']) ?></p>

            <div class="mb-3">
                <?php if ($formattedPrice !== null): ?>
                    <?php [$priceLabel, $priceBadgeClass] = Book::priceBadge($book['price_type'] ?? 'fixed'); ?>
                    <div class="d-flex flex-wrap align-items-center gap-2">
                        <span class="h4 fw-bold text-primary mb-0">Tk <?= e($formattedPrice) ?></span>
                        <span class="badge fs-6 <?= e($priceBadgeClass) ?>">
                            <?= e($priceLabel) ?>
                        </span>
                    </div>
                    <?php if (($book['price_type'] ?? 'fixed') === 'bargaining'): ?>
                        <div class="small text-muted mt-1">Price is negotiable, send an offer to the seller</div>
                    <?php endif; ?>
                <?php else: ?>
                    <span class="badge fs-6 bg-secondary">Swap only</span>
                <?php endif; ?>
            </div>

            <p class="mb-3">
                <?= !empty($book['description'])
                    ? nl2br(e($book['description']))
                    : '<span class="text-muted">No extra description provided.</span>' ?>
            </p>

            <hr>
            <div class="d-flex flex-wrap justify-content-between small text-muted gap-2">
                <span>
                    <strong>Owner:</strong> <?= e($book['owner_name']) ?>
                    <?php if (!empty($book['owner_university'])): ?>
                        <span class="badge bg-light text-dark border ms-1"><?= e((string) $book['owner_university']) ?></span>
                    <?php endif; ?>
                    <?php if ($ownerRating['count'] > 0 && $ownerRating['avg'] !== null): ?>
                        <span class="ms-1 text-warning-emphasis fw-semibold">
                            &#9733; <?= e(number_format($ownerRating['avg'], 1)) ?>
                        </span>
                        <span>(<?= e((string) $ownerRating['count']) ?>)</span>
                    <?php else: ?>
                        <span class="ms-1">(No reviews yet)</span>
                    <?php endif; ?>
                </span>
                <span><strong>Listed:</strong> <?= e($listedDate) ?></span>
            </div>
        </div>

        <?php if ($isOwner): ?>
            <div class="card border-0 shadow-sm p-4">
                <p class="text-muted mb-3">This is your own listing.</p>
                <div>
                    <a href="<?= e(url('book-form.php?id=' . (int) $book['id'])) ?>" class="btn btn-primary btn-sm">Edit Book</a>
                </div>
            </div>

        <?php elseif ($currentUserId === null): ?>
            <div class="card border-0 shadow-sm p-4">
                <p class="text-muted mb-3">Log in to buy or swap this book.</p>
                <div>
                    <a href="<?= e(url('login.php')) ?>" class="btn btn-primary btn-sm">Log In</a>
                </div>
            </div>

        <?php elseif (!$isAvailable): ?>
            <div class="alert alert-info mb-0" role="alert">
                <?php if ($book['status'] === 'unlisted'): ?>
                    This book is currently unlisted.
                <?php else: ?>
                    This book is <?= e($book['status'] === 'sold' ? 'sold' : 'reserved') ?>.
                <?php endif; ?>
            </div>

        <?php else: ?>
            <?php if ($formattedPrice !== null): ?>
                <div class="card border-0 shadow-sm p-4 mb-4">
                    <h2 class="h5 fw-bold mb-3">Buy This Book</h2>

                    <?php if ($openOfferId !== null): ?>
                        <p class="text-muted mb-3">You already have an open offer for this book.</p>
                        <div>
                            <a href="<?= e(url('offers.php#offer-' . $openOfferId)) ?>" class="btn btn-outline-primary btn-sm">View your offer</a>
                        </div>
                    <?php else: ?>
                        <div id="buy-form-alert" class="d-none mb-3" role="alert"></div>

                        <form id="buy-form"
                              data-book-id="<?= e((string) $book['id']) ?>"
                              data-price-type="<?= e((string) ($book['price_type'] ?? 'fixed')) ?>"
                              data-asking-price="<?= e((string) $book['price']) ?>"
                              data-asking-label="<?= e($formattedPrice) ?>"
                              novalidate>
                            <?php if (($book['price_type'] ?? 'fixed') === 'fixed'): ?>
                                <p class="text-muted small mb-3">
                                    Fixed price listing. Send a purchase request at the asking price and confirm after meetup.
                                </p>
                                <button type="submit" id="buy-submit-btn" class="btn btn-primary">
                                    Buy now for Tk <?= e($formattedPrice) ?>
                                </button>
                            <?php else: ?>
                                <p class="text-muted small mb-3">
                                    This seller accepts offers up to Tk <?= e($formattedPrice) ?>.
                                </p>
                                <button type="button" id="toggle-offer-btn" class="btn btn-primary mb-3">
                                    Make an offer
                                </button>
                                <div id="bargain-offer-panel" class="d-none border-top pt-3">
                                    <div class="mb-3">
                                        <label for="offer-amount" class="form-label">Your offer (Tk) <span class="text-danger" aria-hidden="true">*</span></label>
                                        <input type="number"
                                               id="offer-amount"
                                               name="amount"
                                               class="form-control"
                                               min="1"
                                               max="<?= e((string) $book['price']) ?>"
                                               step="0.01"
                                               required
                                               placeholder="Enter amount up to Tk <?= e($formattedPrice) ?>">
                                    </div>
                                    <div class="mb-3">
                                        <div class="d-flex justify-content-between align-items-center">
                                            <label for="offer-message" class="form-label mb-1">Message <span class="text-muted small">(optional)</span></label>
                                            <small id="offer-message-count" class="text-muted">0 / 500</small>
                                        </div>
                                        <textarea id="offer-message"
                                                  name="message"
                                                  class="form-control"
                                                  rows="2"
                                                  maxlength="500"
                                                  placeholder="Suggested meetup time or question for the seller..."></textarea>
                                    </div>
                                    <div class="form-text mb-3">The seller can accept, decline or counter your offer.</div>
                                    <button type="submit" id="buy-submit-btn" class="btn btn-primary">Send offer</button>
                                </div>
                            <?php endif; ?>
                        </form>
                    <?php endif; ?>
                </div>
            <?php endif; ?>

            <div class="card border-0 shadow-sm p-4">
                <h2 class="h5 fw-bold mb-3"><?= $formattedPrice !== null ? 'Propose a swap instead' : 'Swap Options' ?></h2>

                <?php if (empty($myAvailableBooks)): ?>
                    <?php if (Auth::isSeller()): ?>
                        <p class="text-muted mb-3">
                            You need at least one available book of your own to offer in exchange.
                        </p>
                        <div>
                            <a href="<?= e(url('book-form.php')) ?>" class="btn btn-outline-primary btn-sm">+ List a Book</a>
                        </div>
                    <?php else: ?>
                        <p class="text-muted mb-0">
                            Swapping requires a seller account with at least one listed book. You can buy this book above or switch to Seller in your <a href="<?= e(url('profile.php')) ?>">profile</a>.
                        </p>
                    <?php endif; ?>
                <?php else: ?>
                    <div id="swap-form-alert" class="d-none mb-3" role="alert"></div>

                    <form id="swap-form" data-book-id="<?= e((string) $book['id']) ?>" novalidate>
                        <div class="mb-3">
                            <label for="offered_book_id" class="form-label">Select One of Your Available Books to Offer</label>
                            <select id="offered_book_id" name="offered_book_id" class="form-select" required>
                                <option value="">-- Choose your book --</option>
                                <?php foreach ($myAvailableBooks as $myBook): ?>
                                    <option value="<?= e((string) $myBook['id']) ?>">
                                        <?= e($myBook['title'] . ' by ' . $myBook['author'] . ' (' . (Book::CONDITIONS[$myBook['book_condition']] ?? ucfirst($myBook['book_condition'])) . ')') ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <button type="submit" id="swap-submit-btn" class="btn btn-primary">Send Swap Request</button>
                    </form>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    </div>
</div>

<?php if (!empty($galleryImages)): ?>
<div class="modal fade" id="bookCoverModal" tabindex="-1" aria-labelledby="bookCoverModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h2 class="modal-title h6 fw-bold mb-0" id="bookCoverModalLabel"><?= e($book['title']) ?></h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body text-center p-3">
                <img id="book-lightbox-img"
                     src="<?= e(url('uploads/' . rawurlencode($galleryImages[0]))) ?>"
                     alt="<?= e($book['title']) ?>"
                     class="img-fluid rounded mx-auto d-block"
                     style="max-height: 80vh;">
            </div>
        </div>
    </div>
</div>
<?php endif; ?>

<?php require __DIR__ . DIRECTORY_SEPARATOR . 'includes' . DIRECTORY_SEPARATOR . 'footer.php'; ?>
