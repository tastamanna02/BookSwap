<?php
/**
 * Choose Role Page (Google OAuth First-Time Signup)
 *
 * Completes registration for a brand-new Google user by letting them choose
 * Buyer (default) or Seller (never Admin) and optionally enter a phone number.
 */

declare(strict_types=1);

require_once __DIR__ . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'bootstrap.php';

Auth::requireGuest();

$pending = $_SESSION['pending_google_signup'] ?? null;
$isValidPending = is_array($pending)
    && isset($pending['google_id'], $pending['email'], $pending['name'], $pending['expires_at'], $pending['sig'])
    && is_string($pending['google_id']) && $pending['google_id'] !== ''
    && is_string($pending['email']) && filter_var($pending['email'], FILTER_VALIDATE_EMAIL)
    && is_string($pending['name'])
    && (int) $pending['expires_at'] >= time()
    && is_string($pending['sig'])
    && hash_equals(
        hash_hmac(
            'sha256',
            $pending['google_id'] . '|' . $pending['email'] . '|' . (int) $pending['expires_at'],
            Csrf::token()
        ),
        $pending['sig']
    );

if (!$isValidPending) {
    unset($_SESSION['pending_google_signup']);
    flash('warning', 'Your Google sign-up session expired. Please continue with Google again.');
    redirect('login.php');
}

$errors = [];
$selectedRole = 'buyer';
$phoneInput = '';

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    if (!Csrf::check($_POST['csrf_token'] ?? null)) {
        $errors[] = 'Your security token expired. Please try again.';
    } else {
        $rawRole = (string) ($_POST['role'] ?? 'buyer');
        $selectedRole = $rawRole === 'seller' ? 'seller' : 'buyer';
        $phoneInput = trim((string) ($_POST['phone'] ?? ''));

        $phoneCheck = User::validatePhone($phoneInput);
        if ($phoneCheck['error'] !== null) {
            $errors[] = $phoneCheck['error'];
        }

        if (empty($errors)) {
            $existing = User::findByGoogleId($pending['google_id']) ?? User::findByEmail($pending['email']);
            if ($existing !== null) {
                User::linkGoogleId((int) $existing['id'], $pending['google_id']);
                unset($_SESSION['pending_google_signup']);
                Auth::login($existing);
                flash('success', 'Welcome back, ' . $existing['name'] . '!');
                redirect($existing['role'] === 'admin' ? 'admin.php' : 'index.php');
            }

            $newId = User::createFromGoogle(
                $pending['name'],
                $pending['email'],
                $pending['google_id'],
                $selectedRole,
                $phoneCheck['phone']
            );
            unset($_SESSION['pending_google_signup']);

            $newUser = User::find($newId);
            if ($newUser !== null) {
                Auth::login($newUser);
                flash('success', 'Welcome to BookSwap, ' . $newUser['name'] . '!');
            }
            redirect('index.php');
        }
    }
}

$title = 'Complete Your Account';
require __DIR__ . DIRECTORY_SEPARATOR . 'includes' . DIRECTORY_SEPARATOR . 'header.php';
?>

<div class="row justify-content-center">
    <div class="col-md-6 col-lg-5">
        <div class="card border-0 shadow-sm p-4">
            <h1 class="h4 fw-bold text-primary mb-1">Choose Your Account Type</h1>
            <p class="text-muted small mb-3">
                Signed in with Google as <strong><?= e($pending['name']) ?></strong>
                (<?= e($pending['email']) ?>).
            </p>

            <?php if (!empty($errors)): ?>
                <div class="alert alert-danger">
                    <ul class="mb-0 ps-3">
                        <?php foreach ($errors as $err): ?>
                            <li><?= e($err) ?></li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            <?php endif; ?>

            <form method="POST" action="<?= e(url('choose-role.php')) ?>" class="needs-check" novalidate>
                <?= Csrf::field() ?>

                <div class="mb-3">
                    <span class="form-label d-block">Account Type</span>
                    <div class="row g-2" role="group" aria-label="Account type">
                        <div class="col-6">
                            <input type="radio"
                                   class="btn-check"
                                   name="role"
                                   id="role_buyer"
                                   value="buyer"
                                   autocomplete="off"
                                   <?= $selectedRole !== 'seller' ? 'checked' : '' ?>>
                            <label class="btn btn-outline-primary w-100 text-start p-2 h-100" for="role_buyer">
                                <span class="d-block fw-semibold">Buyer</span>
                                <small class="text-muted">Browse &amp; send offers</small>
                            </label>
                        </div>
                        <div class="col-6">
                            <input type="radio"
                                   class="btn-check"
                                   name="role"
                                   id="role_seller"
                                   value="seller"
                                   autocomplete="off"
                                   <?= $selectedRole === 'seller' ? 'checked' : '' ?>>
                            <label class="btn btn-outline-primary w-100 text-start p-2 h-100" for="role_seller">
                                <span class="d-block fw-semibold">Seller</span>
                                <small class="text-muted">List books &amp; swap</small>
                            </label>
                        </div>
                    </div>
                </div>

                <div class="mb-4">
                    <label for="phone" class="form-label">Phone Number <span class="text-muted small">(optional)</span></label>
                    <input type="text"
                           id="phone"
                           name="phone"
                           class="form-control"
                           maxlength="20"
                           placeholder="e.g. 01712345678"
                           value="<?= e($phoneInput) ?>">
                    <div class="form-text">Only shared after a swap or offer is accepted.</div>
                    <div class="invalid-feedback"></div>
                </div>

                <button type="submit" class="btn btn-primary w-100">Finish Sign Up</button>
            </form>
        </div>
    </div>
</div>

<?php require __DIR__ . DIRECTORY_SEPARATOR . 'includes' . DIRECTORY_SEPARATOR . 'footer.php'; ?>
