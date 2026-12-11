<?php
/**
 * Role Selection Page for New Google OAuth Users
 *
 * Requires a verified Google profile stored in $_SESSION['google_pending'],
 * enforces CSRF protection, and uses standard radio inputs for role choice.
 */

declare(strict_types=1);

require_once __DIR__ . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'bootstrap.php';

Auth::requireGuest();

$pending = $_SESSION['google_pending'] ?? null;
if (!is_array($pending) || empty($pending['google_id']) || empty($pending['email'])) {
    flash('warning', 'Your Google sign-in session expired. Please try again.');
    redirect('login.php');
}

$error = '';
$selectedRole = 'buyer';

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    if (!Csrf::check($_POST['csrf_token'] ?? null)) {
        $error = 'Your security token expired. Please try again.';
    } else {
        $role = (string) ($_POST['role'] ?? '');
        if (!in_array($role, ['buyer', 'seller'], true)) {
            $error = 'Please choose either Buyer or Seller to continue.';
        } else {
            $selectedRole = $role;

            // Guard against duplicate creation if user refreshes or double-submits
            $existing = User::findByGoogleId((string) $pending['google_id'])
                ?? User::findByEmail((string) $pending['email']);

            if ($existing !== null) {
                if (empty($existing['google_id'])) {
                    User::linkGoogleId((int) $existing['id'], (string) $pending['google_id']);
                }
                $user = User::find((int) $existing['id']);
            } else {
                $userId = User::createFromGoogle(
                    (string) ($pending['name'] ?? 'Student'),
                    (string) $pending['email'],
                    (string) $pending['google_id'],
                    $role
                );
                $user = User::find($userId);
            }

            if ($user === null) {
                $error = 'Could not create your account. Please try again.';
            } else {
                unset($_SESSION['google_pending']);
                Auth::login($user);
                flash('success', 'Welcome to BookSwap, ' . $user['name'] . '!');
                redirect('index.php');
            }
        }
    }
}

$title = 'Choose Your Role';
require __DIR__ . DIRECTORY_SEPARATOR . 'includes' . DIRECTORY_SEPARATOR . 'header.php';
?>

<div class="row justify-content-center">
    <div class="col-md-7 col-lg-5">
        <div class="card border-0 shadow-sm p-4">
            <h1 class="h4 fw-bold text-primary mb-1">Welcome to BookSwap</h1>
            <p class="text-muted small mb-4">
                Signed in as <strong><?= e((string) $pending['email']) ?></strong>. Choose how you want to use BookSwap.
            </p>

            <?php if ($error !== ''): ?>
                <div class="alert alert-danger"><?= e($error) ?></div>
            <?php endif; ?>

            <form method="POST" action="<?= e(url('choose-role.php')) ?>">
                <?= Csrf::field() ?>

                <div class="mb-3">
                    <div class="form-check border rounded p-3 mb-2">
                        <input class="form-check-input ms-0 me-2"
                               type="radio"
                               name="role"
                               id="roleBuyer"
                               value="buyer"
                               <?= $selectedRole === 'buyer' ? 'checked' : '' ?>
                               required>
                        <label class="form-check-label d-inline-block" for="roleBuyer">
                            <span class="fw-semibold d-block">Buyer</span>
                            <span class="text-muted small">Browse books, send swap requests, and make offers.</span>
                        </label>
                    </div>

                    <div class="form-check border rounded p-3">
                        <input class="form-check-input ms-0 me-2"
                               type="radio"
                               name="role"
                               id="roleSeller"
                               value="seller"
                               <?= $selectedRole === 'seller' ? 'checked' : '' ?>
                               required>
                        <label class="form-check-label d-inline-block" for="roleSeller">
                            <span class="fw-semibold d-block">Seller</span>
                            <span class="text-muted small">List books to sell or swap, plus browse and buy.</span>
                        </label>
                    </div>
                </div>

                <button type="submit" class="btn btn-primary w-100">Continue</button>
            </form>
        </div>
    </div>
</div>

<?php require __DIR__ . DIRECTORY_SEPARATOR . 'includes' . DIRECTORY_SEPARATOR . 'footer.php'; ?>
