<?php
/**
 * My Swaps & Swap History Page
 *
 * Loads Swap::forUser() and splits swaps into four groups:
 * incoming (pending owner), outgoing (pending requester), active (accepted),
 * and history (completed, declined, cancelled). Actions are handled by swaps.js.
 */

declare(strict_types=1);

require_once __DIR__ . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'bootstrap.php';

Auth::requireLogin();

$userId = (int) Auth::id();
$allSwaps = Swap::forUser($userId);

$groups = [
    'incoming' => [],
    'outgoing' => [],
    'active'   => [],
    'history'  => [],
];

$completedSwapIds = [];
foreach ($allSwaps as $swap) {
    $status = (string) $swap['status'];

    if ($status === 'pending') {
        if ((int) $swap['owner_id'] === $userId) {
            $groups['incoming'][] = $swap;
        } else {
            $groups['outgoing'][] = $swap;
        }
    } elseif ($status === 'accepted') {
        $groups['active'][] = $swap;
    } else {
        $groups['history'][] = $swap;
        if ($status === 'completed') {
            $completedSwapIds[] = (int) $swap['id'];
        }
    }
}

$mySwapReviews = Review::myRatingsForSources($userId, 'swap', $completedSwapIds);

/**
 * Render a single swap card cleanly with all user data escaped via e().
 */
$renderSwapCard = static function (array $swap, string $group) use ($userId, $mySwapReviews): string {
    $isOwner = ((int) $swap['owner_id'] === $userId);
    $giveBook = $isOwner ? (string) $swap['requested_book_title'] : (string) $swap['offered_book_title'];
    $getBook = $isOwner ? (string) $swap['offered_book_title'] : (string) $swap['requested_book_title'];
    $otherName = $isOwner ? (string) $swap['requester_name'] : (string) $swap['owner_name'];
    $status = (string) $swap['status'];
    $otherEmail = ($status === 'accepted')
        ? (string) ($isOwner ? ($swap['requester_email'] ?? '') : ($swap['owner_email'] ?? ''))
        : '';
    $otherPhone = ($status === 'accepted')
        ? trim((string) ($isOwner ? ($swap['requester_phone'] ?? '') : ($swap['owner_phone'] ?? '')))
        : '';
    $rawDate = !empty($swap['completed_at']) ? (string) $swap['completed_at'] : (string) $swap['created_at'];
    $dateLabel = !empty($swap['completed_at']) ? 'Completed' : 'Requested';
    $formattedDate = date('M j, Y', strtotime($rawDate));

    $swapId = (int) $swap['id'];
    $iConfirmed = $isOwner ? ((int) $swap['owner_confirmed'] === 1) : ((int) $swap['requester_confirmed'] === 1);
    $theyConfirmed = $isOwner ? ((int) $swap['requester_confirmed'] === 1) : ((int) $swap['owner_confirmed'] === 1);

    ob_start();
    ?>
    <div class="card border-0 shadow-sm mb-3 timeline-card">
        <div class="card-body">
            <div class="d-flex flex-wrap justify-content-between align-items-start gap-2 mb-2">
                <h3 class="h6 fw-bold mb-0">
                    You give <span class="text-primary"><?= e($giveBook) ?></span>
                    &harr;
                    you get <span class="text-success"><?= e($getBook) ?></span>
                </h3>
                <?php if ($group === 'history'): ?>
                    <span class="badge text-uppercase <?= e(statusBadgeClass($status)) ?>">
                        <?= e($status) ?>
                    </span>
                <?php else: ?>
                    <span class="badge text-uppercase <?= e(statusBadgeClass($status)) ?>">
                        <?= e($status) ?>
                    </span>
                <?php endif; ?>
            </div>

            <div class="small text-muted mb-3">
                <span><strong>With:</strong> <?= e($otherName) ?></span>
                <span class="mx-2">&bull;</span>
                <span><strong><?= e($dateLabel) ?>:</strong> <?= e($formattedDate) ?></span>
            </div>

            <?php if ($group === 'active' && $status === 'accepted'): ?>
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
                        Meet in a public place like the campus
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

            <div class="d-flex flex-wrap gap-2">
                <?php if ($group === 'incoming'): ?>
                    <button type="button"
                            class="btn btn-success btn-sm"
                            data-swap="<?= e((string) $swapId) ?>"
                            data-do="accept">
                        Accept
                    </button>
                    <button type="button"
                            class="btn btn-outline-danger btn-sm"
                            data-swap="<?= e((string) $swapId) ?>"
                            data-do="decline"
                            data-ask="Decline this swap request?">
                        Decline
                    </button>
                <?php elseif ($group === 'outgoing'): ?>
                    <button type="button"
                            class="btn btn-outline-secondary btn-sm"
                            data-swap="<?= e((string) $swapId) ?>"
                            data-do="cancel"
                            data-ask="Cancel this pending swap request?">
                        Cancel
                    </button>
                <?php elseif ($group === 'active'): ?>
                    <?php if (!$iConfirmed): ?>
                        <button type="button"
                                class="btn btn-primary btn-sm"
                                data-swap="<?= e((string) $swapId) ?>"
                                data-do="confirm"
                                data-ask="Confirm that both books have been exchanged?">
                            Confirm swap done
                        </button>
                    <?php endif; ?>
                    <button type="button"
                            class="btn btn-outline-danger btn-sm"
                            data-swap="<?= e((string) $swapId) ?>"
                            data-do="cancel"
                            data-ask="Cancel this accepted swap? Both books will become available again.">
                        Cancel
                    </button>
                <?php endif; ?>
                <?php if ($status === 'pending' || $status === 'accepted'): ?>
                    <button type="button"
                            class="btn btn-outline-primary btn-sm"
                            data-swap-chat="<?= e((string) $swapId) ?>"
                            data-swap-title="<?= e($giveBook . ' <-> ' . $getBook) ?>"
                            data-swap-with="<?= e($otherName) ?>">
                        Messages
                    </button>
                <?php endif; ?>
            </div>

            <?php if ($group === 'history' && $status === 'completed'): ?>
                <?php if (isset($mySwapReviews[$swapId])): ?>
                    <?php $myStars = (int) $mySwapReviews[$swapId]; ?>
                    <div class="small text-success fw-semibold mt-2">
                        You rated <?= e((string) $myStars) ?> <?= e($myStars === 1 ? 'star' : 'stars') ?>
                    </div>
                <?php else: ?>
                    <form class="border-top pt-3 mt-3"
                          data-review-form
                          data-source-type="swap"
                          data-source-id="<?= e((string) $swapId) ?>"
                          novalidate>
                        <div class="row g-2 align-items-end">
                            <div class="col-12 col-sm-4">
                                <label class="form-label small mb-1" for="swap-rating-<?= e((string) $swapId) ?>">Rate <?= e($otherName) ?></label>
                                <select id="swap-rating-<?= e((string) $swapId) ?>" name="rating" class="form-select form-select-sm" required>
                                    <option value="">Choose stars...</option>
                                    <option value="5">5 stars - Excellent</option>
                                    <option value="4">4 stars - Good</option>
                                    <option value="3">3 stars - Okay</option>
                                    <option value="2">2 stars - Poor</option>
                                    <option value="1">1 star - Bad</option>
                                </select>
                            </div>
                            <div class="col-12 col-sm-5">
                                <label class="form-label small mb-1" for="swap-comment-<?= e((string) $swapId) ?>">Comment <span class="text-muted">(optional)</span></label>
                                <textarea id="swap-comment-<?= e((string) $swapId) ?>" name="comment" class="form-control form-control-sm" rows="1" maxlength="300" placeholder="Short feedback..."></textarea>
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

$title = 'My Swaps';
$pageScripts = ['assets/js/swaps.js', 'assets/js/swap-chat.js', 'assets/js/review.js'];
require __DIR__ . DIRECTORY_SEPARATOR . 'partials' . DIRECTORY_SEPARATOR . 'header.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
    <div>
        <h1 class="h3 fw-bold text-primary mb-1">My Swaps</h1>
        <p class="text-muted small mb-0">
            Manage incoming requests, track outgoing proposals, and confirm completed exchanges.
        </p>
    </div>
    <div class="d-flex flex-wrap gap-2">
        <a href="<?= e(url('export.php')) ?>" class="btn btn-outline-success btn-sm">Download my history (CSV)</a>
        <a href="<?= e(url('index.php')) ?>" class="btn btn-outline-primary btn-sm">Browse Books</a>
    </div>
</div>

<?php if (empty($allSwaps)): ?>
    <div class="card border-0 shadow-sm p-5 text-center">
        <div class="empty-state-icon mx-auto mb-3">
            <svg width="28" height="28" viewBox="0 0 16 16" fill="currentColor" aria-hidden="true">
                <path fill-rule="evenodd" d="M1 11.5a.5.5 0 0 0 .5.5h11.793l-3.147 3.146a.5.5 0 0 0 .708.708l4-4a.5.5 0 0 0 0-.708l-4-4a.5.5 0 0 0-.708.708L13.293 11H1.5a.5.5 0 0 0-.5.5m14-7a.5.5 0 0 1-.5.5H2.707l3.147 3.146a.5.5 0 1 1-.708.708l-4-4a.5.5 0 0 1 0-.708l4-4a.5.5 0 1 1 .708.708L2.707 4H14.5a.5.5 0 0 1 .5.5"/>
            </svg>
        </div>
        <h2 class="h5 fw-bold mb-2">No swaps yet</h2>
        <p class="text-muted mb-3">Browse books listed by other students and propose your first book-for-book exchange.</p>
        <div>
            <a href="<?= e(url('index.php')) ?>" class="btn btn-primary">Browse Books</a>
        </div>
    </div>
<?php else: ?>
    <div id="swaps-root" class="row g-4">
        <div class="col-12">
            <h2 class="h5 fw-bold mb-3">
                Incoming Requests
                <span class="badge bg-danger ms-1"><?= e((string) count($groups['incoming'])) ?></span>
            </h2>
            <?php if (empty($groups['incoming'])): ?>
                <div class="card border-0 shadow-sm p-3 text-muted small">No incoming pending requests.</div>
            <?php else: ?>
                <?php foreach ($groups['incoming'] as $swap): ?>
                    <?= $renderSwapCard($swap, 'incoming') ?>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>

        <div class="col-12">
            <h2 class="h5 fw-bold mb-3">
                Active Swaps
                <span class="badge bg-primary ms-1"><?= e((string) count($groups['active'])) ?></span>
            </h2>
            <?php if (empty($groups['active'])): ?>
                <div class="card border-0 shadow-sm p-3 text-muted small">No accepted swaps awaiting confirmation.</div>
            <?php else: ?>
                <?php foreach ($groups['active'] as $swap): ?>
                    <?= $renderSwapCard($swap, 'active') ?>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>

        <div class="col-12">
            <h2 class="h5 fw-bold mb-3">
                Outgoing Requests
                <span class="badge bg-secondary ms-1"><?= e((string) count($groups['outgoing'])) ?></span>
            </h2>
            <?php if (empty($groups['outgoing'])): ?>
                <div class="card border-0 shadow-sm p-3 text-muted small">You have no pending outgoing requests.</div>
            <?php else: ?>
                <?php foreach ($groups['outgoing'] as $swap): ?>
                    <?= $renderSwapCard($swap, 'outgoing') ?>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>

        <div class="col-12">
            <h2 class="h5 fw-bold mb-3">
                Swap History
                <span class="badge bg-success ms-1"><?= e((string) count($groups['history'])) ?></span>
            </h2>
            <?php if (empty($groups['history'])): ?>
                <div class="card border-0 shadow-sm p-3 text-muted small">Completed, declined, and cancelled swaps will appear here.</div>
            <?php else: ?>
                <?php foreach ($groups['history'] as $swap): ?>
                    <?= $renderSwapCard($swap, 'history') ?>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </div>
<?php endif; ?>

<!-- Swap Negotiation Chat Offcanvas -->
<div class="offcanvas offcanvas-end" tabindex="-1" id="swapChatOffcanvas" aria-labelledby="swapChatTitle">
    <div class="offcanvas-header border-bottom">
        <div>
            <h2 class="offcanvas-title h5 mb-0" id="swapChatTitle">Swap Messages</h2>
            <div class="small text-muted" id="swapChatSubtitle"></div>
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="offcanvas" aria-label="Close"></button>
    </div>
    <div class="offcanvas-body d-flex flex-column p-3">
        <div id="swapChatError" class="alert alert-danger small py-2 d-none" role="alert"></div>
        <div id="swapChatMessages" class="flex-grow-1 overflow-auto pe-1 mb-3" style="min-height: 200px;"></div>
        <form id="swapChatForm" class="border-top pt-3" novalidate>
            <div class="mb-2">
                <label for="swapChatInput" class="visually-hidden">Message</label>
                <textarea id="swapChatInput"
                          class="form-control form-control-sm"
                          rows="2"
                          maxlength="500"
                          placeholder="Write a message... (Enter to send, Shift+Enter for new line)"></textarea>
            </div>
            <div class="d-flex justify-content-end">
                <button type="submit" id="swapChatSendBtn" class="btn btn-primary btn-sm">Send</button>
            </div>
        </form>
    </div>
</div>

<?php require __DIR__ . DIRECTORY_SEPARATOR . 'partials' . DIRECTORY_SEPARATOR . 'footer.php'; ?>
