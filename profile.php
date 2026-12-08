<?php
/**
 * User Profile Page
 *
 * Allows authenticated users to view their activity summary, update their
 * display name, and change their password safely with CSRF and password_verify().
 */

declare(strict_types=1);

require_once __DIR__ . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'bootstrap.php';

Auth::requireLogin();

$authUser = Auth::user();
$userId = (int) $authUser['id'];
// Fetch full user row (ID, name, email, role, password_hash) for verification
$user = User::findByEmail((string) $authUser['email']) ?? $authUser;

$profileErrors = [];
$passwordErrors = [];

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    if (!Csrf::check($_POST['csrf_token'] ?? null)) {
        flash('danger', 'Security token expired. Please try again.');
        redirect('profile.php');
    }

    if (isset($_POST['update_profile']) || isset($_POST['update_name'])) {
        $name = trim((string) ($_POST['name'] ?? ''));
        $rawPhone = (string) ($_POST['phone'] ?? '');
        $phoneCheck = User::validatePhone($rawPhone);
        $uniCheck = User::validateUniversity($_POST['university'] ?? '');
        $newRole = null;
        if (($user['role'] ?? '') !== 'admin' && isset($_POST['role']) && is_string($_POST['role'])) {
            $candidateRole = trim($_POST['role']);
            if (in_array($candidateRole, ['buyer', 'seller'], true)) {
                $newRole = $candidateRole;
            }
        }

        if (empty($name) || mb_strlen($name) > 100) {
            $profileErrors[] = 'Name is required and must be 100 characters or fewer.';
        }
        if ($phoneCheck['error'] !== null) {
            $profileErrors[] = $phoneCheck['error'];
        }
        if ($uniCheck['error'] !== null) {
            $profileErrors[] = $uniCheck['error'];
        }

        if (empty($profileErrors)) {
            User::updateProfile($userId, $name, $phoneCheck['phone'], $newRole, $uniCheck['university']);
            // Keep session copy synced if present; Auth::user() also reloads from DB on redirect
            $_SESSION['user_name'] = $name;
            flash('success', 'Profile updated successfully.');
            redirect('profile.php');
        }

        $user['name'] = $name;
        $user['phone'] = trim($rawPhone);
    } elseif (isset($_POST['update_password'])) {
        $currentPassword = (string) ($_POST['current_password'] ?? '');
        $newPassword = (string) ($_POST['new_password'] ?? '');
        $confirmPassword = (string) ($_POST['confirm_password'] ?? '');

        if ($currentPassword === '' || !password_verify($currentPassword, (string) ($user['password_hash'] ?? ''))) {
            $passwordErrors[] = 'Your current password is incorrect.';
        }

        if (strlen($newPassword) < 8) {
            $passwordErrors[] = 'New password must be at least 8 characters long.';
        } elseif ($newPassword !== $confirmPassword) {
            $passwordErrors[] = 'New password and confirmation do not match.';
        }

        if (empty($passwordErrors)) {
            User::updatePassword($userId, $newPassword);
            flash('success', 'Password updated successfully.');
            redirect('profile.php');
        }
    }
}

$bookStats = Book::getStatsForOwner($userId);
$completedSwaps = Swap::completedCount($userId);
$ratingSummary = Review::summaryForUser($userId);
$recentReviews = Review::forUser($userId, 5);
$sellerOrders = Order::pendingForSeller($userId);

$title = 'My Profile';
$pageScripts = ['assets/js/orders.js'];
require __DIR__ . DIRECTORY_SEPARATOR . 'partials' . DIRECTORY_SEPARATOR . 'header.php';
?>

<div class="row g-4">
    <div class="col-lg-4">
        <div class="card border-0 shadow-sm p-4 mb-4">
            <h1 class="h4 fw-bold text-primary mb-1"><?= e($user['name']) ?></h1>
            <p class="text-muted small mb-1"><?= e($user['email']) ?></p>
            <?php if (!empty($user['phone'])): ?>
                <p class="text-muted small mb-1"><?= e($user['phone']) ?></p>
            <?php endif; ?>
            <?php if (!empty($user['university'])): ?>
                <p class="small text-muted mb-2">
                    University: <span class="badge bg-light text-dark border"><?= e((string) $user['university']) ?></span>
                </p>
            <?php endif; ?>
            <p class="small text-muted mb-1">
                Role: <span class="badge bg-secondary text-uppercase"><?= e($user['role']) ?></span>
            </p>
            <p class="small text-muted mb-0">
                Rating:
                <?php if ($ratingSummary['count'] > 0 && $ratingSummary['avg'] !== null): ?>
                    <strong class="text-dark">&#9733; <?= e(number_format($ratingSummary['avg'], 1)) ?></strong>
                    <span>(<?= e((string) $ratingSummary['count']) ?> <?= e($ratingSummary['count'] === 1 ? 'review' : 'reviews') ?>)</span>
                <?php else: ?>
                    <span>No reviews yet</span>
                <?php endif; ?>
            </p>
        </div>

        <div class="card border-0 shadow-sm p-4">
            <h2 class="h6 fw-bold mb-3">Your Activity Summary</h2>
            <ul class="list-group list-group-flush small">
                <li class="list-group-item d-flex justify-content-between px-0">
                    <span>Books Listed</span>
                    <strong><?= e((string) $bookStats['total']) ?></strong>
                </li>
                <li class="list-group-item d-flex justify-content-between px-0">
                    <span>Currently Available</span>
                    <strong><?= e((string) $bookStats['available']) ?></strong>
                </li>
                <li class="list-group-item d-flex justify-content-between px-0">
                    <span>Completed Swaps</span>
                    <strong><?= e((string) $completedSwaps) ?></strong>
                </li>
            </ul>
            <div class="d-grid gap-2 mt-3">
                <a href="<?= e(url('my-books.php')) ?>" class="btn btn-outline-primary btn-sm">Manage My Books</a>
                <a href="<?= e(url('swaps.php')) ?>" class="btn btn-outline-secondary btn-sm">View Swap History</a>
            </div>
        </div>
    </div>

    <div class="col-lg-8">
        <div class="card border-0 shadow-sm p-4 mb-4">
            <h2 class="h5 fw-bold mb-3">Edit Profile</h2>

            <?php if (!empty($profileErrors)): ?>
                <div class="alert alert-danger">
                    <ul class="mb-0 ps-3">
                        <?php foreach ($profileErrors as $err): ?>
                            <li><?= e($err) ?></li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            <?php endif; ?>

            <form method="POST" action="<?= e(url('profile.php')) ?>" class="needs-check" novalidate>
                <?= Csrf::field() ?>

                <div class="mb-3">
                    <label for="name" class="form-label">Full Name <span class="text-danger" aria-hidden="true">*</span></label>
                    <input type="text"
                           id="name"
                           name="name"
                           class="form-control"
                           required
                           maxlength="100"
                           value="<?= e($user['name']) ?>">
                    <div class="invalid-feedback"></div>
                </div>

                <div class="mb-3">
                    <label for="phone" class="form-label">Phone Number <span class="text-muted small">(optional)</span></label>
                    <input type="text"
                           id="phone"
                           name="phone"
                           class="form-control"
                           maxlength="20"
                           placeholder="e.g. +880 1712 345678"
                           value="<?= e($user['phone'] ?? '') ?>">
                    <div class="form-text">Digits, +, and spaces only (shared only after a swap is accepted).</div>
                    <div class="invalid-feedback"></div>
                </div>

                <div class="mb-3">
                    <label for="university" class="form-label">University <span class="text-muted small">(optional)</span></label>
                    <input type="text"
                           id="university"
                           name="university"
                           class="form-control"
                           maxlength="150"
                           placeholder="e.g. Dhaka University, BUET, NSU"
                           value="<?= e((string) ($user['university'] ?? '')) ?>">
                    <div class="invalid-feedback"></div>
                </div>

                <div class="mb-3">
                    <label class="form-label">Email Address</label>
                    <input type="email" class="form-control" value="<?= e($user['email']) ?>" disabled>
                </div>

                <?php if (($user['role'] ?? '') !== 'admin'): ?>
                    <div class="mb-3">
                        <label for="role" class="form-label">Account Type</label>
                        <select id="role" name="role" class="form-select">
                            <option value="buyer" <?= ($user['role'] ?? '') === 'buyer' ? 'selected' : '' ?>>Buyer (browse &amp; send offers)</option>
                            <option value="seller" <?= ($user['role'] ?? '') === 'seller' ? 'selected' : '' ?>>Seller (list books, sell &amp; swap)</option>
                        </select>
                    </div>
                <?php endif; ?>

                <button type="submit" name="update_profile" value="1" class="btn btn-primary">Save Profile</button>
            </form>
        </div>

        <div class="card border-0 shadow-sm p-4">
            <h2 class="h5 fw-bold mb-3">Change Password</h2>

            <?php if (!empty($passwordErrors)): ?>
                <div class="alert alert-danger">
                    <ul class="mb-0 ps-3">
                        <?php foreach ($passwordErrors as $err): ?>
                            <li><?= e($err) ?></li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            <?php endif; ?>

            <form method="POST" action="<?= e(url('profile.php')) ?>" class="needs-check" novalidate>
                <?= Csrf::field() ?>

                <div class="mb-3">
                    <label for="current_password" class="form-label">Current Password</label>
                    <input type="password" id="current_password" name="current_password" class="form-control" required>
                    <div class="invalid-feedback"></div>
                </div>

                <div class="mb-3">
                    <label for="new_password" class="form-label">New Password</label>
                    <input type="password" id="new_password" name="new_password" class="form-control" required minlength="8">
                    <div class="invalid-feedback"></div>
                </div>

                <div class="mb-3">
                    <label for="confirm_password" class="form-label">Confirm New Password</label>
                    <input type="password" id="confirm_password" name="confirm_password" class="form-control" data-match="#new_password" required minlength="8">
                    <div class="invalid-feedback"></div>
                </div>

                <button type="submit" name="update_password" value="1" class="btn btn-outline-primary">Update Password</button>
            </form>
        </div>

        <div class="card border-0 shadow-sm p-4 mt-4">
            <h2 class="h5 fw-bold mb-3">Recent Reviews</h2>
            <?php if (empty($recentReviews)): ?>
                <p class="text-muted small mb-0">No reviews received yet.</p>
            <?php else: ?>
                <div class="list-group list-group-flush">
                    <?php foreach ($recentReviews as $rev): ?>
                        <div class="list-group-item px-0">
                            <div class="d-flex justify-content-between align-items-center mb-1">
                                <strong class="small"><?= e((string) $rev['reviewer_name']) ?></strong>
                                <span class="small text-muted"><?= e(date('M j, Y', strtotime((string) $rev['created_at']))) ?></span>
                            </div>
                            <div class="small text-warning-emphasis fw-semibold mb-1">
                                &#9733; <?= e((string) ((int) $rev['rating'])) ?> / 5
                                <span class="badge bg-light text-dark border ms-1"><?= e((string) $rev['source_type']) ?></span>
                            </div>
                            <?php if (!empty($rev['comment'])): ?>
                                <p class="small text-muted mb-0 text-break"><?= e((string) $rev['comment']) ?></p>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>

        <?php if (!empty($sellerOrders) || Auth::isSeller()): ?>
            <div class="card border-0 shadow-sm p-4 mt-4">
                <div class="d-flex justify-content-between align-items-center mb-3">
                    <h2 class="h5 fw-bold mb-0">Pending Orders (Seller)</h2>
                    <span class="badge bg-primary rounded-pill"><?= e((string) count($sellerOrders)) ?></span>
                </div>
                <?php if (empty($sellerOrders)): ?>
                    <p class="text-muted small mb-0">No pending buyer orders right now.</p>
                <?php else: ?>
                    <div class="list-group list-group-flush">
                        <?php foreach ($sellerOrders as $ord): ?>
                            <div class="list-group-item px-0 py-3">
                                <div class="d-flex flex-wrap justify-content-between align-items-start gap-2">
                                    <div>
                                        <div class="fw-bold"><?= e((string) $ord['book_title']) ?></div>
                                        <div class="small text-muted">
                                            Buyer: <strong><?= e((string) $ord['buyer_name']) ?></strong>
                                            <?php if (!empty($ord['buyer_phone'])): ?>
                                                &middot; <?= e((string) $ord['buyer_phone']) ?>
                                            <?php endif; ?>
                                        </div>
                                        <div class="small mt-1">
                                            <span class="fw-semibold text-primary">&#2547;<?= e(number_format((float) $ord['amount'], 2)) ?></span>
                                            &middot;
                                            <span><?= e(Order::paymentMethodLabel((string) $ord['payment_method'])) ?></span>
                                            <?php if (!empty($ord['payment_reference'])): ?>
                                                &middot; TrxID: <code><?= e((string) $ord['payment_reference']) ?></code>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                    <div class="d-flex align-items-center gap-2">
                                        <span class="badge <?= e(statusBadgeClass((string) $ord['status'])) ?>">
                                            <?= e(ucfirst(str_replace('_', ' ', (string) $ord['status']))) ?>
                                        </span>
                                        <button type="button"
                                                class="btn btn-sm btn-success js-complete-order"
                                                data-order-id="<?= e((string) ((int) $ord['id'])) ?>">
                                            Mark as completed
                                        </button>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    </div>
</div>

<?php require __DIR__ . DIRECTORY_SEPARATOR . 'partials' . DIRECTORY_SEPARATOR . 'footer.php'; ?>
