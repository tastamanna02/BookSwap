<?php
/**
 * Login Page
 *
 * Verifies CSRF, checks lockout via User::isLocked(), authenticates with
 * password_verify(), tracks failed attempts via User::recordFailure(), and
 * resets failures + regenerates session ID on success.
 */

declare(strict_types=1);

require_once __DIR__ . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'bootstrap.php';

Auth::requireGuest();

$error = '';
$email = '';

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    if (!Csrf::check($_POST['csrf_token'] ?? null)) {
        $error = 'Your security token expired. Please try logging in again.';
    } else {
        $email = trim((string) ($_POST['email'] ?? ''));
        $password = (string) ($_POST['password'] ?? '');

        if (!filter_var($email, FILTER_VALIDATE_EMAIL) || $password === '') {
            $error = 'Wrong email or password';
        } else {
            $user = User::findByEmail($email);

            if ($user !== null && User::isLocked($user)) {
                $error = 'Too many failed attempts. Your account is temporarily locked. Please try again later.';
            } elseif ($user === null || !password_verify($password, $user['password_hash'])) {
                if ($user !== null) {
                    User::recordFailure($user);
                }
                // Generic error avoids revealing whether the email or password was wrong
                $error = 'Wrong email or password';
            } else {
                // Rehash transparently if PHP's default hashing algorithm/cost changes
                if (password_needs_rehash($user['password_hash'], PASSWORD_DEFAULT)) {
                    User::updatePassword((int) $user['id'], $password);
                }

                User::resetFailures((int) $user['id']);
                Auth::login($user);
                flash('success', 'Welcome back, ' . $user['name'] . '!');
                redirect($user['role'] === 'admin' ? 'admin.php' : 'index.php');
            }
        }
    }
}

$title = 'Log In';
require __DIR__ . DIRECTORY_SEPARATOR . 'includes' . DIRECTORY_SEPARATOR . 'header.php';
?>

<div class="row justify-content-center">
    <div class="col-md-6 col-lg-4">
        <div class="card border-0 shadow-sm p-4">
            <h1 class="h4 fw-bold text-primary mb-1">Log In</h1>
            <p class="text-muted small mb-4">Sign in to manage your books and swap requests.</p>

            <?php if ($error !== ''): ?>
                <div class="alert alert-danger"><?= e($error) ?></div>
            <?php endif; ?>

            <form method="POST" action="<?= e(url('login.php')) ?>" class="needs-check" novalidate>
                <?= Csrf::field() ?>

                <div class="mb-3">
                    <label for="email" class="form-label">Email Address <span class="text-danger" aria-hidden="true">*</span></label>
                    <input type="email"
                           id="email"
                           name="email"
                           class="form-control"
                           required
                           value="<?= e($email) ?>">
                    <div class="invalid-feedback"></div>
                </div>

                <div class="mb-4">
                    <label for="password" class="form-label">Password <span class="text-danger" aria-hidden="true">*</span></label>
                    <input type="password"
                           id="password"
                           name="password"
                           class="form-control"
                           required>
                    <div class="invalid-feedback"></div>
                </div>

                <button type="submit" class="btn btn-primary w-100">Log In</button>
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
                New to BookSwap? <a href="<?= e(url('signup.php')) ?>">Create an account</a>.
            </p>
        </div>
    </div>
</div>

<?php require __DIR__ . DIRECTORY_SEPARATOR . 'includes' . DIRECTORY_SEPARATOR . 'footer.php'; ?>
