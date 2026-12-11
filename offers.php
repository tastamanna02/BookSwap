<?php
/**
 * My Offers Page (offers.php)
 *
 * Loads Offer::forUser() and splits offers into four nav-pill tabs:
 * incoming (seller pending), my (buyer pending), active (accepted), and
 * history (completed, declined, cancelled). Actions are handled by offers.js.
 */

declare(strict_types=1);

require_once __DIR__ . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'bootstrap.php';

Auth::requireLogin();

$userId = (int) Auth::id();
$allOffers = Offer::forUser($userId);

$groups = [
    'incoming' => [],
    'my'       => [],
    'active'   => [],
    'history'  => [],
];

$completedOfferIds = [];
foreach ($allOffers as $offer) {
    $status = (string) $offer['status'];

    if ($status === 'pending') {
        if ((int) $offer['seller_id'] === $userId) {
            $groups['incoming'][] = $offer;
        } else {
            $groups['my'][] = $offer;
        }
    } elseif ($status === 'accepted') {
        $groups['active'][] = $offer;
    } else {
        $groups['history'][] = $offer;
        if ($status === 'completed') {
            $completedOfferIds[] = (int) $offer['id'];
        }
    }
}

$myOfferReviews = Review::myRatingsForSources($userId, 'offer', $completedOfferIds);

/**
 * Render a single offer card with all user-supplied text escaped via e().
 */
$renderOfferCard = static function (array $offer, string $group) use ($userId, $myOfferReviews): string {
    $offerId       = (int) $offer['id'];
    $bookId        = (int) $offer['book_id'];
    $isBuyer       = ((int) $offer['buyer_id'] === $userId);
    $myRole        = $isBuyer ? 'buyer' : 'seller';
    $otherName     = $isBuyer ? (string) $offer['seller_name'] : (string) $offer['buyer_name'];
    $lastOfferBy   = (string) $offer['last_offer_by'];
    $isMyTurn      = ($lastOfferBy !== $myRole);
    $status        = (string) $offer['status'];
    $priceType     = (string) ($offer['price_type'] ?? 'fixed');

    $askingRaw     = (string) ($offer['asking_price'] ?? '0');
    $askingFmt     = Book::formatPrice($askingRaw) ?? $askingRaw;
    $currentRaw    = (string) $offer['amount'];
    $currentFmt    = Book::formatPrice($currentRaw) ?? $currentRaw;
    $offerMaker    = ($lastOfferBy === $myRole) ? 'you' : $otherName;

    // Contact details are only populated by SQL when status = 'accepted'
    $otherEmail = ($status === 'accepted')
        ? (string) ($isBuyer ? ($offer['seller_email'] ?? '') : ($offer['buyer_email'] ?? ''))
        : '';
    $otherPhone = ($status === 'accepted')
        ? trim((string) ($isBuyer ? ($offer['seller_phone'] ?? '') : ($offer['buyer_phone'] ?? '')))
        : '';

    $rawDate       = !empty($offer['completed_at']) ? (string) $offer['completed_at'] : (string) $offer['created_at'];
    $dateLabel     = !empty($offer['completed_at']) ? 'Completed' : 'Created';
    $formattedDate = date('M j, Y', strtotime($rawDate));

    $iConfirmed    = $isBuyer ? ((int) $offer['buyer_confirmed'] === 1) : ((int) $offer['seller_confirmed'] === 1);
    $theyConfirmed = $isBuyer ? ((int) $offer['seller_confirmed'] === 1) : ((int) $offer['buyer_confirmed'] === 1);

    $counterCount  = (int) ($offer['counter_count'] ?? 0);
    $counterMinRaw = (string) ($offer['buyer_last_offer'] ?? $currentRaw);
    $counterMaxRaw = $isBuyer
        ? (string) ($offer['seller_last_offer'] ?? $askingRaw)
        : $askingRaw;
    $counterMinFmt = Book::formatPrice($counterMinRaw) ?? $counterMinRaw;
    $counterMaxFmt = Book::formatPrice($counterMaxRaw) ?? $counterMaxRaw;

    ob_start();
    ?>
    <div id="offer-<?= e((string) $offerId) ?>" class="card border-0 shadow-sm mb-3 timeline-card">
        <div class="card-body">
            <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-2">
                <div>
                    <h3 class="h6 fw-bold mb-1">
                        <a href="<?= e(url('book.php?id=' . $bookId)) ?>" class="text-decoration-none">
                            <?= e((string) $offer['book_title']) ?>
                        </a>
                    </h3>
                    <div class="small text-muted">
                        <span><strong>Asking price:</strong> Tk <?= e($askingFmt) ?></span>
                        <span class="mx-2">&bull;</span>
                        <span><strong>Current offer:</strong> Tk <?= e($currentFmt) ?> (by <?= e($offerMaker) ?>)</span>
                    </div>
                </div>
                <span class="badge text-uppercase <?= e(statusBadgeClass($status)) ?>">
                    <?= e($status) ?>
                </span>
            </div>

            <div class="small text-muted mb-3">
                <span><strong><?= e($isBuyer ? 'Seller' : 'Buyer') ?>:</strong> <?= e($otherName) ?></span>
                <span class="mx-2">&bull;</span>
                <span><strong><?= e($dateLabel) ?>:</strong> <?= e($formattedDate) ?></span>
            </div>

            <?php if ($status === 'completed'): ?>
                <div class="alert alert-success py-2 px-3 small mb-0">
                    <strong>Sold for Tk <?= e($currentFmt) ?></strong>
                </div>
            <?php elseif ($group === 'active' && $status === 'accepted'): ?>
                <?php
                $contactCopyParts = [$otherName];
                if ($otherEmail !== '') {
                    $contactCopyParts[] = $otherEmail;
                }
                if ($otherPhone !== '') {
                    $contactCopyParts[] = $otherPhone;
                }
                $contactCopyText = implode(' | ', $contactCopyParts);
                ?>
                <div class="alert alert-light border py-2 px-3 small mb-3">
                    <div class="d-flex flex-wrap justify-content-between align-items-start gap-2">
                        <div class="text-break">
                            <div class="fw-semibold text-dark mb-1">Contact <?= e($otherName) ?></div>
                            <?php if ($otherEmail !== ''): ?>
                                <div><strong>Email:</strong> <?= e($otherEmail) ?></div>
                            <?php endif; ?>
                            <?php if ($otherPhone !== ''): ?>
                                <div><strong>Phone:</strong> <?= e($otherPhone) ?></div>
                            <?php endif; ?>
                        </div>
                        <button type="button"
                                class="btn btn-outline-primary btn-sm"
                                data-copy-text="<?= e($contactCopyText) ?>">
                            Copy
                        </button>
                    </div>
                    <div class="text-muted mt-2 pt-2 border-top">
                        Meet in a public place
                    </div>
                </div>

                <div class="alert alert-info py-2 px-3 small mb-3 d-flex flex-wrap gap-3">
                    <span>
                        <?= $iConfirmed ? '&#10004;' : '&#9203;' ?>
                        <strong>You:</strong> <?= $iConfirmed ? 'Confirmed' : 'Pending' ?>
                    </span>
                    <span>
                        <?= $theyConfirmed ? '&#10004;' : '&#9203;' ?>
                        <strong><?= e($otherName) ?>:</strong> <?= $theyConfirmed ? 'Confirmed' : 'Pending' ?>
                    </span>
                </div>
            <?php endif; ?>

            <div class="d-flex flex-wrap align-items-center gap-2">
                <?php if ($status === 'pending'): ?>
                    <?php if ($isMyTurn): ?>
                        <button type="button"
                                class="btn btn-success btn-sm"
                                data-offer="<?= e((string) $offerId) ?>"
                                data-do="accept"
                                data-ask="Accept this offer for Tk <?= e($currentFmt) ?>?">
                            Accept
                        </button>
                        <button type="button"
                                class="btn btn-outline-danger btn-sm"
                                data-offer="<?= e((string) $offerId) ?>"
                                data-do="decline"
                                data-ask="Decline this offer?">
                            Decline
                        </button>
                        <?php if ($priceType === 'bargaining' && $counterCount < 6): ?>
                            <button type="button"
                                    class="btn btn-outline-primary btn-sm"
                                    data-offer="<?= e((string) $offerId) ?>"
                                    data-do="counter"
                                    data-min="<?= e($counterMinRaw) ?>"
                                    data-max="<?= e($counterMaxRaw) ?>"
                                    data-min-label="<?= e($counterMinFmt) ?>"
                                    data-max-label="<?= e($counterMaxFmt) ?>">
                                Counter
                            </button>
                        <?php endif; ?>
                    <?php else: ?>
                        <span class="small text-muted me-2">Waiting for <?= e($otherName) ?></span>
                        <?php if ($isBuyer): ?>
                            <button type="button"
                                    class="btn btn-outline-secondary btn-sm"
                                    data-offer="<?= e((string) $offerId) ?>"
                                    data-do="cancel"
                                    data-ask="Cancel this pending offer?">
                                Cancel
                            </button>
                        <?php endif; ?>
                    <?php endif; ?>
                <?php elseif ($group === 'active' && $status === 'accepted'): ?>
                    <?php if (!$iConfirmed): ?>
                        <button type="button"
                                class="btn btn-primary btn-sm"
                                data-offer="<?= e((string) $offerId) ?>"
                                data-do="confirm"
                                data-ask="Confirm payment &amp; handover done?">
                            Confirm payment &amp; handover done
                        </button>
                    <?php endif; ?>
                    <button type="button"
                            class="btn btn-outline-danger btn-sm"
                            data-offer="<?= e((string) $offerId) ?>"
                            data-do="cancel"
                            data-ask="Cancel this accepted offer? The book will become available again.">
                        Cancel
                    </button>
                <?php endif; ?>
                <button type="button"
                        class="btn btn-outline-secondary btn-sm"
                        data-offer-chat="<?= e((string) $offerId) ?>"
                        data-offer-title="<?= e((string) $offer['book_title']) ?>"
                        data-offer-with="<?= e($otherName) ?>">
                    Messages
                </button>
            </div>

            <?php if ($status === 'completed'): ?>
                <?php if (isset($myOfferReviews[$offerId])): ?>
                    <?php $myStars = (int) $myOfferReviews[$offerId]; ?>
                    <div class="small text-success fw-semibold mt-2">
                        You rated <?= e((string) $myStars) ?> <?= e($myStars === 1 ? 'star' : 'stars') ?>
                    </div>
                <?php else: ?>
                    <form class="border-top pt-3 mt-3"
                          data-review-form
                          data-source-type="offer"
                          data-source-id="<?= e((string) $offerId) ?>"
                          novalidate>
                        <div class="row g-2 align-items-end">
                            <div class="col-12 col-sm-4">
                                <label class="form-label small mb-1" for="offer-rating-<?= e((string) $offerId) ?>">Rate <?= e($otherName) ?></label>
                                <select id="offer-rating-<?= e((string) $offerId) ?>" name="rating" class="form-select form-select-sm" required>
                                    <option value="">Choose stars...</option>
                                    <option value="5">5 stars - Excellent</option>
                                    <option value="4">4 stars - Good</option>
                                    <option value="3">3 stars - Okay</option>
                                    <option value="2">2 stars - Poor</option>
                                    <option value="1">1 star - Bad</option>
                                </select>
                            </div>
                            <div class="col-12 col-sm-5">
                                <label class="form-label small mb-1" for="offer-comment-<?= e((string) $offerId) ?>">Comment <span class="text-muted">(optional)</span></label>
                                <textarea id="offer-comment-<?= e((string) $offerId) ?>" name="comment" class="form-control form-control-sm" rows="1" maxlength="300" placeholder="Short feedback..."></textarea>
                            </div>
                            <div class="col-12 col-sm-3 d-grid">
                                <button type="submit" class="btn btn-outline-primary btn-sm">Submit review</button>
                            </div>
                        </div>
                    </form>
                <?php endif; ?>
            <?php endif; ?>
        </div>
    </div>
    <?php
    return (string) ob_get_clean();
};

$title = 'My Offers';
$pageScripts = ['assets/js/offers.js', 'assets/js/offer-chat.js', 'assets/js/review.js'];
require __DIR__ . DIRECTORY_SEPARATOR . 'includes' . DIRECTORY_SEPARATOR . 'header.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
    <div>
        <h1 class="h3 fw-bold text-primary mb-1">My Offers</h1>
        <p class="text-muted small mb-0">
            Negotiate prices, accept or counter offers, and confirm book handovers.
        </p>
    </div>
    <div class="d-flex flex-wrap gap-2">
        <a href="<?= e(url('export.php')) ?>" class="btn btn-outline-success btn-sm">Download my history (CSV)</a>
        <a href="<?= e(url('index.php')) ?>" class="btn btn-outline-primary btn-sm">Browse Books</a>
    </div>
</div>

<?php if (empty($allOffers)): ?>
    <div class="card border-0 shadow-sm p-5 text-center">
        <div class="empty-state-icon mx-auto mb-3">
            <svg width="28" height="28" viewBox="0 0 16 16" fill="currentColor" aria-hidden="true">
                <path d="M2 2a1 1 0 0 1 1-1h4.586a1 1 0 0 1 .707.293l7 7a1 1 0 0 1 0 1.414l-4.586 4.586a1 1 0 0 1-1.414 0l-7-7A1 1 0 0 1 2 6.586zm3.5 4a1.5 1.5 0 1 0 0-3 1.5 1.5 0 0 0 0 3"/>
            </svg>
        </div>
        <h2 class="h5 fw-bold mb-2">No offers yet</h2>
        <p class="text-muted mb-3">
            <?= Auth::isSeller()
                ? 'List a book for sale or browse books from other students to make an offer.'
                : 'Browse available books and send your first purchase offer to a seller.' ?>
        </p>
        <div>
            <?php if (Auth::isSeller()): ?>
                <a href="<?= e(url('book-form.php')) ?>" class="btn btn-primary">List a Book</a>
            <?php else: ?>
                <a href="<?= e(url('index.php')) ?>" class="btn btn-primary">Browse Books</a>
            <?php endif; ?>
        </div>
    </div>
<?php else: ?>
<ul class="nav nav-pills mb-4 gap-2" id="offers-tabs" role="tablist">
    <li class="nav-item" role="presentation">
        <button class="nav-link active"
                id="tab-btn-incoming"
                data-bs-toggle="pill"
                data-bs-target="#tab-incoming"
                data-tab-hash="incoming"
                type="button"
                role="tab"
                aria-controls="tab-incoming"
                aria-selected="true">
            Incoming offers
            <span class="badge bg-danger ms-1"><?= e((string) count($groups['incoming'])) ?></span>
        </button>
    </li>
    <li class="nav-item" role="presentation">
        <button class="nav-link"
                id="tab-btn-my"
                data-bs-toggle="pill"
                data-bs-target="#tab-my"
                data-tab-hash="my"
                type="button"
                role="tab"
                aria-controls="tab-my"
                aria-selected="false">
            My offers
            <span class="badge bg-secondary ms-1"><?= e((string) count($groups['my'])) ?></span>
        </button>
    </li>
    <li class="nav-item" role="presentation">
        <button class="nav-link"
                id="tab-btn-active"
                data-bs-toggle="pill"
                data-bs-target="#tab-active"
                data-tab-hash="active"
                type="button"
                role="tab"
                aria-controls="tab-active"
                aria-selected="false">
            Active
            <span class="badge bg-primary ms-1"><?= e((string) count($groups['active'])) ?></span>
        </button>
    </li>
    <li class="nav-item" role="presentation">
        <button class="nav-link"
                id="tab-btn-history"
                data-bs-toggle="pill"
                data-bs-target="#tab-history"
                data-tab-hash="history"
                type="button"
                role="tab"
                aria-controls="tab-history"
                aria-selected="false">
            History
            <span class="badge bg-success ms-1"><?= e((string) count($groups['history'])) ?></span>
        </button>
    </li>
</ul>

<div class="tab-content" id="offers-tab-content">
    <div class="tab-pane fade show active" id="tab-incoming" role="tabpanel" aria-labelledby="tab-btn-incoming">
        <?php if (empty($groups['incoming'])): ?>
            <div class="card border-0 shadow-sm p-4 text-muted small">No incoming pending offers.</div>
        <?php else: ?>
            <?php foreach ($groups['incoming'] as $offer): ?>
                <?= $renderOfferCard($offer, 'incoming') ?>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>

    <div class="tab-pane fade" id="tab-my" role="tabpanel" aria-labelledby="tab-btn-my">
        <?php if (empty($groups['my'])): ?>
            <div class="card border-0 shadow-sm p-4 text-muted small">You have no pending buyer offers.</div>
        <?php else: ?>
            <?php foreach ($groups['my'] as $offer): ?>
                <?= $renderOfferCard($offer, 'my') ?>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>

    <div class="tab-pane fade" id="tab-active" role="tabpanel" aria-labelledby="tab-btn-active">
        <?php if (empty($groups['active'])): ?>
            <div class="card border-0 shadow-sm p-4 text-muted small">No accepted offers awaiting handover confirmation.</div>
        <?php else: ?>
            <?php foreach ($groups['active'] as $offer): ?>
                <?= $renderOfferCard($offer, 'active') ?>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>

    <div class="tab-pane fade" id="tab-history" role="tabpanel" aria-labelledby="tab-btn-history">
        <?php if (empty($groups['history'])): ?>
            <div class="card border-0 shadow-sm p-4 text-muted small">Completed, declined, and cancelled offers will appear here.</div>
        <?php else: ?>
            <?php foreach ($groups['history'] as $offer): ?>
                <?= $renderOfferCard($offer, 'history') ?>
            <?php endforeach; ?>
        <?php endif; ?>
    </div>
</div>
<?php endif; ?>

<!-- Confirm Action Modal -->
<div class="modal fade" id="confirmOfferModal" tabindex="-1" aria-labelledby="confirmOfferModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h2 class="modal-title h5" id="confirmOfferModalLabel">Confirm Action</h2>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body" id="confirmOfferModalBody"></div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-primary btn-sm" id="confirmOfferSubmitBtn">Confirm</button>
            </div>
        </div>
    </div>
</div>

<!-- Counter Offer Modal -->
<div class="modal fade" id="counterOfferModal" tabindex="-1" aria-labelledby="counterOfferModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <form id="counterOfferForm" novalidate>
                <div class="modal-header">
                    <h2 class="modal-title h5" id="counterOfferModalLabel">Send Counter Offer</h2>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div id="counterOfferAlert" class="d-none mb-3" role="alert"></div>
                    <div class="mb-2">
                        <label for="counterAmountInput" class="form-label">Counter amount (Tk)</label>
                        <input type="number"
                               id="counterAmountInput"
                               class="form-control"
                               step="0.01"
                               required>
                        <div class="form-text" id="counterAmountHelp"></div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary btn-sm" data-bs-dismiss="modal">Close</button>
                    <button type="submit" class="btn btn-primary btn-sm" id="counterOfferSubmitBtn">Send Counter</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Offer Negotiation Chat Offcanvas -->
<div class="offcanvas offcanvas-end" tabindex="-1" id="offerChatOffcanvas" aria-labelledby="offerChatTitle">
    <div class="offcanvas-header border-bottom">
        <div>
            <h2 class="offcanvas-title h5 mb-0" id="offerChatTitle">Offer Messages</h2>
            <div class="small text-muted" id="offerChatSubtitle"></div>
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="offcanvas" aria-label="Close"></button>
    </div>
    <div class="offcanvas-body d-flex flex-column p-3">
        <div id="offerChatError" class="alert alert-danger small py-2 d-none" role="alert"></div>
        <div id="offerChatReadOnly" class="alert alert-secondary small py-2 d-none">
            This offer is closed and read-only.
        </div>
        <div id="offerChatMessages" class="flex-grow-1 overflow-auto pe-1 mb-3" style="min-height: 200px;"></div>
        <form id="offerChatForm" class="border-top pt-3" novalidate>
            <div class="mb-2">
                <label for="offerChatInput" class="visually-hidden">Message</label>
                <textarea id="offerChatInput"
                          class="form-control form-control-sm"
                          rows="2"
                          maxlength="500"
                          placeholder="Write a message... (Enter to send, Shift+Enter for new line)"></textarea>
            </div>
            <div class="d-flex justify-content-end">
                <button type="submit" id="offerChatSendBtn" class="btn btn-primary btn-sm">Send</button>
            </div>
        </form>
    </div>
</div>

<?php require __DIR__ . DIRECTORY_SEPARATOR . 'includes' . DIRECTORY_SEPARATOR . 'footer.php'; ?>
