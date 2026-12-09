<?php
/**
 * My Wishlist & Checkout Page
 *
 * Lists books queued from accepted offers and lets the buyer complete
 * checkout using Cash on meetup, manual bKash, or manual Nagad.
 */

declare(strict_types=1);

require_once __DIR__ . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'bootstrap.php';

Auth::requireLogin();

$userId = (int) Auth::id();
$items = Order::wishlistForUser($userId);

$title = 'My Wishlist';
$pageScripts = ['assets/js/wishlist.js'];
require __DIR__ . DIRECTORY_SEPARATOR . 'partials' . DIRECTORY_SEPARATOR . 'header.php';
?>

<div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-4">
    <div>
        <h1 class="h3 fw-bold mb-1">My Wishlist</h1>
        <p class="text-muted small mb-0">Accepted offers ready for checkout and handover.</p>
    </div>
    <a href="<?= e(url('offers.php')) ?>" class="btn btn-outline-secondary btn-sm">Back to Offers</a>
</div>

<?php if (empty($items)): ?>
    <div class="card border-0 shadow-sm p-5 text-center">
        <div class="empty-state-icon mx-auto mb-3">
            <svg width="28" height="28" viewBox="0 0 16 16" fill="currentColor" aria-hidden="true">
                <path d="M8 14.25S1.5 9.8 1.5 5.25A3.4 3.4 0 0 1 4.9 1.85c1.3 0 2.45.72 3.1 1.8.65-1.08 1.8-1.8 3.1-1.8a3.4 3.4 0 0 1 3.4 3.4C14.5 9.8 8 14.25 8 14.25Z"/>
            </svg>
        </div>
        <h2 class="h5 fw-bold mb-2">Your wishlist is empty</h2>
        <p class="text-muted mb-3">When a seller accepts your offer on a book, it appears here so you can place your order.</p>
        <div>
            <a href="<?= e(url('index.php')) ?>" class="btn btn-primary">Browse Books</a>
        </div>
    </div>
<?php else: ?>
    <div class="row g-3">
        <?php foreach ($items as $item): ?>
            <?php
            $agreedPrice = $item['offer_amount'] !== null
                ? (float) $item['offer_amount']
                : (float) ($item['book_price'] ?? 0);
            $wishStatus = (string) $item['status'];
            $badgeClass = match ($wishStatus) {
                'pending_purchase' => 'bg-warning text-dark',
                'purchased'        => 'bg-success',
                default            => 'bg-secondary',
            };
            $statusLabel = match ($wishStatus) {
                'pending_purchase' => 'Pending purchase',
                'purchased'        => 'Purchased',
                'cancelled'        => 'Cancelled',
                default            => ucfirst($wishStatus),
            };
            ?>
            <div class="col-sm-6 col-lg-4 col-xl-3">
                <div class="card h-100 shadow-sm book-card">
                    <div class="book-cover-box">
                        <?php if (!empty($item['cover_image'])): ?>
                            <img src="<?= e(url('uploads/' . rawurlencode((string) $item['cover_image']))) ?>"
                                 alt="<?= e((string) $item['book_title']) ?>"
                                 class="book-cover-img">
                        <?php else: ?>
                            <div class="book-cover-placeholder">
                                <?= e((string) $item['book_title']) ?>
                            </div>
                        <?php endif; ?>
                    </div>

                    <div class="card-body d-flex flex-column">
                        <div class="d-flex justify-content-between align-items-start gap-2 mb-2">
                            <h2 class="h6 fw-bold mb-0">
                                <a href="<?= e(url('book.php?id=' . (int) $item['book_id'])) ?>"
                                   class="text-decoration-none text-reset">
                                    <?= e((string) $item['book_title']) ?>
                                </a>
                            </h2>
                            <span class="badge <?= e($badgeClass) ?>"><?= e($statusLabel) ?></span>
                        </div>

                        <p class="text-muted small mb-2">by <?= e((string) $item['book_author']) ?></p>

                        <div class="small mb-2">
                            <span class="text-muted">Seller:</span>
                            <strong><?= e((string) $item['seller_name']) ?></strong>
                        </div>

                        <div class="fs-5 fw-bold text-primary mb-3">
                            &#2547;<?= e(number_format($agreedPrice, 2)) ?>
                        </div>

                        <?php if ($wishStatus === 'purchased' && !empty($item['order_id'])): ?>
                            <div class="alert alert-light border small py-2 px-3 mb-0 mt-auto">
                                <div>
                                    <strong>Method:</strong>
                                    <?= e(Order::paymentMethodLabel((string) $item['payment_method'])) ?>
                                </div>
                                <?php if (!empty($item['payment_reference'])): ?>
                                    <div>
                                        <strong>TrxID:</strong>
                                        <code><?= e((string) $item['payment_reference']) ?></code>
                                    </div>
                                <?php endif; ?>
                                <div>
                                    <strong>Order Status:</strong>
                                    <span class="badge <?= e(statusBadgeClass((string) $item['order_status'])) ?>">
                                        <?= e(ucfirst(str_replace('_', ' ', (string) $item['order_status']))) ?>
                                    </span>
                                </div>
                            </div>
                        <?php elseif ($wishStatus === 'pending_purchase'): ?>
                            <div class="mt-auto">
                                <button type="button"
                                        class="btn btn-primary w-100 js-open-checkout"
                                        data-wishlist-id="<?= e((string) ((int) $item['id'])) ?>"
                                        data-book-title="<?= e((string) $item['book_title']) ?>"
                                        data-amount="<?= e(number_format($agreedPrice, 2, '.', '')) ?>">
                                    Buy now
                                </button>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
<?php endif; ?>

<div class="modal fade" id="checkoutModal" tabindex="-1" aria-labelledby="checkoutModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <form id="checkout-form" novalidate>
                <div class="modal-header">
                    <h2 class="modal-title h5 fw-bold" id="checkoutModalLabel">Complete Purchase</h2>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <input type="hidden" id="checkout-wishlist-id" name="wishlist_id" value="">

                    <div class="p-3 rounded border mb-3 bg-body-tertiary">
                        <div class="small text-muted">Book</div>
                        <div class="fw-bold mb-2" id="checkout-book-title"></div>
                        <div class="small text-muted">Agreed Price</div>
                        <div class="fs-5 fw-bold text-primary" id="checkout-amount-label"></div>
                    </div>

                    <div class="mb-3">
                        <label for="payment_method" class="form-label fw-semibold">Payment Method</label>
                        <select id="payment_method" name="payment_method" class="form-select" required>
                            <option value="cash_on_meetup">Cash on meetup</option>
                            <option value="bkash_manual">bKash (manual)</option>
                            <option value="nagad_manual">Nagad (manual)</option>
                        </select>
                    </div>

                    <div id="manual-payment-box" class="d-none">
                        <div class="alert alert-info small py-2 mb-3" id="manual-payment-instruction"></div>
                        <div class="mb-2">
                            <label for="payment_reference" class="form-label fw-semibold">Transaction ID</label>
                            <input type="text"
                                   id="payment_reference"
                                   name="payment_reference"
                                   class="form-control"
                                   maxlength="100"
                                   placeholder="e.g. 9G7H2K1M4P">
                            <div class="invalid-feedback" id="payment-reference-error"></div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" id="checkout-submit-btn" class="btn btn-primary">
                        Place Order
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<?php require __DIR__ . DIRECTORY_SEPARATOR . 'partials' . DIRECTORY_SEPARATOR . 'footer.php'; ?>
