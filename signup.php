<?php
/**
 * Student Sign Up Page
 *
 * Validates registration input server-side and client-side (.needs-check),
 * verifies CSRF, creates the user with password_hash(), logs them in,
 * flashes a welcome message, and redirects to my-books.php.
 */

declare(strict_types=1);

require_once __DIR__ . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'bootstrap.php';

Auth::requireGuest();

$errors = [];
$old = [
    'name'       => '',
    'email'      => '',
    'university' => '',
    'role'       => 'buyer',
];

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    if (!Csrf::check($_POST['csrf_token'] ?? null)) {
        $errors[] = 'Your security token expired. Please try submitting the form again.';
    } else {
        $old['name'] = trim((string) ($_POST['name'] ?? ''));
        $old['email'] = trim((string) ($_POST['email'] ?? ''));
        $old['university'] = trim((string) ($_POST['university'] ?? ''));
        $old['role'] = trim((string) ($_POST['role'] ?? ''));
        $password = (string) ($_POST['password'] ?? '');
        $confirmPassword = (string) ($_POST['confirm_password'] ?? '');

        if ($old['name'] === '' || mb_strlen($old['name']) > 100) {
            $errors[] = 'Full name is required and must be 100 characters or fewer.';
        }

        if (!in_array($old['role'], ['buyer', 'seller'], true)) {
            $errors[] = 'Please choose whether you want to sign up as a Buyer or Seller.';
        }

        if (!filter_var($old['email'], FILTER_VALIDATE_EMAIL) || mb_strlen($old['email']) > 150) {
            $errors[] = 'Please enter a valid email address.';
        } elseif (User::findByEmail($old['email']) !== null) {
            $errors[] = 'An account with that email already exists.';
        }

        if (strlen($password) < 8) {
            $errors[] = 'Password must be at least 8 characters long.';
        } elseif ($password !== $confirmPassword) {
            $errors[] = 'Passwords do not match.';
        }

        $uniCheck = User::validateUniversity($old['university']);
        if ($uniCheck['error'] !== null) {
            $errors[] = $uniCheck['error'];
        }

        if (empty($errors)) {
            $newId = User::create($old['name'], $old['email'], $password, $old['role'], $uniCheck['university']);
            $newUser = User::find($newId);
            if ($newUser !== null) {
                Auth::login($newUser);
                if ($old['role'] === 'seller') {
                    flash('success', 'Welcome to BookSwap, ' . $newUser['name'] . '! Start by listing your first book.');
                    redirect('my-books.php');
                }
                flash('success', 'Welcome to BookSwap, ' . $newUser['name'] . '! Browse books and send offers.');
                redirect('index.php');
            }
            $errors[] = 'Something went wrong, try again.';
        }
    }
}

$title = 'Sign Up';
require __DIR__ . DIRECTORY_SEPARATOR . 'includes' . DIRECTORY_SEPARATOR . 'header.php';
?>

<div class="row justify-content-center">
    <div class="col-md-7 col-lg-5">
        <div class="card border-0 shadow-sm p-4">
            <h1 class="h4 fw-bold text-primary mb-1">Create Your Student Account</h1>
            <p class="text-muted small mb-4">Join BookSwap to list your books and exchange with peers.</p>

            <?php if (!empty($errors)): ?>
                <div class="alert alert-danger">
                    <ul class="mb-0 ps-3">
                        <?php foreach ($errors as $error): ?>
                            <li><?= e($error) ?></li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            <?php endif; ?>

            <form method="POST" action="<?= e(url('signup.php')) ?>" class="needs-check" novalidate>
                <?= Csrf::field() ?>

                <div class="mb-3">
                    <label for="name" class="form-label">Full Name <span class="text-danger" aria-hidden="true">*</span></label>
                    <input type="text"
                           id="name"
                           name="name"
                           class="form-control"
                           required
                           maxlength="100"
                           value="<?= e($old['name']) ?>">
                    <div class="invalid-feedback"></div>
                </div>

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
                                   <?= $old['role'] !== 'seller' ? 'checked' : '' ?>>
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
                                   <?= $old['role'] === 'seller' ? 'checked' : '' ?>>
                            <label class="btn btn-outline-primary w-100 text-start p-2 h-100" for="role_seller">
                                <span class="d-block fw-semibold">Seller</span>
                                <small class="text-muted">List books &amp; swap</small>
                            </label>
                        </div>
                    </div>
                </div>

                <div class="mb-3">
                    <label for="email" class="form-label">Email Address <span class="text-danger" aria-hidden="true">*</span></label>
                    <input type="email"
                           id="email"
                           name="email"
                           class="form-control"
                           required
                           maxlength="150"
                           value="<?= e($old['email']) ?>">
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
                           value="<?= e($old['university']) ?>">
                    <div class="invalid-feedback"></div>
                </div>

                <div class="mb-3">
                    <label for="password" class="form-label">Password <span class="text-danger" aria-hidden="true">*</span></label>
                    <input type="password"
                           id="password"
                           name="password"
                           class="form-control"
                           required
                           minlength="8">
                    <div class="form-text">Minimum 8 characters.</div>
                    <div class="invalid-feedback"></div>
                </div>

                <div class="mb-4">
                    <label for="confirm_password" class="form-label">Confirm Password <span class="text-danger" aria-hidden="true">*</span></label>
                    <input type="password"
                           id="confirm_password"
                           name="confirm_password"
                           class="form-control"
                           data-match="#password"
                           required
                           minlength="8">
                    <div class="invalid-feedback"></div>
                </div>

                <button type="submit" class="btn btn-primary w-100">Sign Up</button>
            </form>

            <div class="d-flex align-items-center my-3" aria-hidden="true">
                <hr class="flex-grow-1 m-0">
                <span class="px-2 small text-muted">or</span>
                <hr class="flex-grow-1 m-0">
            </div>

            <a href="<?= e(url('google-login.php')) ?>"
               class="btn btn-outline-primary w-100 d-inline-flex align-items-center justify-content-center gap-2">
                <svg width="18" height="18" viewBox="0 0 24 24" aria-hidden="true" focusable="false">
                    <path fill="#4285F4" d="M23.745 12.27c0-.7-.06-1.4-.19-2.07H12v4.51h6.6c-.29 1.52-1.14 2.82-2.4 3.68v3.05h3.88c2.27-2.09 3.665-5.17 3.665-9.17z"/>
                    <path fill="#34A853" d="M12 24c3.24 0 5.95-1.08 7.93-2.91l-3.88-3.05c-1.08.72-2.45 1.16-4.05 1.16-3.12 0-5.77-2.11-6.72-4.96H1.29v3.14C3.26 21.3 7.31 24 12 24z"/>
                    <path fill="#FBBC05" d="M5.28 14.24c-.24-.72-.38-1.49-.38-2.24s.14-1.52.38-2.24V6.62H1.29C.47 8.24 0 10.06 0 12s.47 3.76 1.29 5.38l3.99-3.14z"/>
                    <path fill="#EA4335" d="M12 4.75c1.77 0 3.35.61 4.6 1.8l3.42-3.42C17.95 1.19 15.24 0 12 0 7.31 0 3.26 2.7 1.29 6.62l3.99 3.14c.95-2.85 3.6-4.96 6.72-4.96z"/>
                </svg>
                <span>Continue with Google</span>
            </a>

            <p class="text-center small text-muted mt-3 mb-0">
                Already have an account? <a href="<?= e(url('login.php')) ?>">Log in here</a>.
            </p>
        </div>
    </div>
</div>

<?php require __DIR__ . DIRECTORY_SEPARATOR . 'includes' . DIRECTORY_SEPARATOR . 'footer.php'; ?>
