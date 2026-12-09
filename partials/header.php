<?php
/**
 * Shared Header Partial
 *
 * Outputs HTML5 head, CSRF meta tag, Bootstrap 5.3 CDN CSS, custom CSS,
 * dark responsive navbar with active highlighting & incoming swap badge,
 * and opens <main> with an #alerts container for dismissible flash messages.
 */

declare(strict_types=1);

$currentUser = Auth::user();
$flash = flash();
$currentPage = basename($_SERVER['SCRIPT_NAME'] ?? 'index.php');
$fullTitle = isset($title) && is_string($title) && $title !== ''
    ? $title . ' - BookSwap'
    : 'BookSwap - Student Book Exchange';
$pendingIncoming = $currentUser !== null ? Swap::pendingIncoming((int) $currentUser['id']) : 0;
$awaitingOffers = $currentUser !== null ? Offer::awaitingMyReply((int) $currentUser['id']) : 0;
$unreadNotifications = $currentUser !== null ? Notification::unreadCount((int) $currentUser['id']) : 0;
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <!-- CSRF token & base URL read by assets/js/app.js for Fetch requests -->
    <meta name="csrf" content="<?= e(Csrf::token()) ?>">
    <meta name="base-url" content="<?= e(BASE_URL) ?>">
    <title><?= e($fullTitle) ?></title>
    <link rel="icon" type="image/svg+xml" href="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 16 16'%3E%3Crect width='16' height='16' rx='3' fill='%2317130F'/%3E%3Cpath fill='%23D4A24C' d='M3 3.5A1.5 1.5 0 0 1 4.5 2H12v10H4.5a1.5 1.5 0 0 0-1.5 1.5zM4.5 13H12v1H4.5a.5.5 0 0 1 0-1'/%3E%3C/svg%3E">
    <script>
        (function () {
            try {
                var saved = localStorage.getItem('bookswap_theme');
                if (saved === 'dark' || saved === 'light') {
                    document.documentElement.setAttribute('data-bs-theme', saved);
                } else if (window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches) {
                    document.documentElement.setAttribute('data-bs-theme', 'dark');
                }
            } catch (e) {}
        })();
    </script>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css"
          rel="stylesheet"
          integrity="sha384-QWTKZyjpPEjISv5WaRU9OFeRpok6YctnYmDr5pNlyT2bRjXh0JMhjY6hW+ALEwIH"
          crossorigin="anonymous">
    <link rel="stylesheet" href="<?= e(url('assets/css/style.css')) ?>">
</head>
<body class="d-flex flex-column min-vh-100 bg-light">
<a class="visually-hidden-focusable skip-link" href="#main-content">Skip to main content</a>
<nav class="navbar navbar-expand-lg navbar-dark bg-dark shadow-sm">
    <div class="container">
        <a class="navbar-brand fw-bold" href="<?= e(url('index.php')) ?>">BookSwap</a>
        <button class="navbar-toggler"
                type="button"
                data-bs-toggle="collapse"
                data-bs-target="#mainNav"
                aria-controls="mainNav"
                aria-expanded="false"
                aria-label="Toggle navigation">
            <span class="navbar-toggler-icon"></span>
        </button>

        <div class="collapse navbar-collapse" id="mainNav">
            <ul class="navbar-nav me-auto mb-2 mb-lg-0">
                <li class="nav-item">
                    <a class="nav-link<?= e($currentPage === 'index.php' ? ' active fw-semibold' : '') ?>"
                       aria-current="<?= e($currentPage === 'index.php' ? 'page' : 'false') ?>"
                       href="<?= e(url('index.php')) ?>">Browse</a>
                </li>
                <?php if ($currentUser !== null): ?>
                    <?php
                    $morePages = ['wishlist.php', 'saved-books.php'];
                    if (Auth::isSeller()) {
                        $morePages[] = 'my-books.php';
                    }
                    if (Auth::isAdmin()) {
                        $morePages[] = 'admin.php';
                    }
                    $moreActive = in_array($currentPage, $morePages, true);
                    ?>
                    <li class="nav-item">
                        <a class="nav-link<?= e($currentPage === 'swaps.php' ? ' active fw-semibold' : '') ?>"
                           aria-current="<?= e($currentPage === 'swaps.php' ? 'page' : 'false') ?>"
                           href="<?= e(url('swaps.php')) ?>">
                            Swaps
                            <span id="nav-pending-badge"
                                  class="badge rounded-pill bg-danger ms-1<?= e($pendingIncoming > 0 ? '' : ' d-none') ?>">
                                <?= e((string) $pendingIncoming) ?>
                            </span>
                        </a>
                    </li>
                    <li class="nav-item">
                        <a class="nav-link<?= e($currentPage === 'offers.php' ? ' active fw-semibold' : '') ?>"
                           aria-current="<?= e($currentPage === 'offers.php' ? 'page' : 'false') ?>"
                           href="<?= e(url('offers.php')) ?>">
                            Offers
                            <span id="nav-offers-badge"
                                  class="badge rounded-pill bg-danger ms-1<?= e($awaitingOffers > 0 ? '' : ' d-none') ?>">
                                <?= e((string) $awaitingOffers) ?>
                            </span>
                        </a>
                    </li>
                    <li class="nav-item dropdown">
                        <a class="nav-link dropdown-toggle<?= e($moreActive ? ' active fw-semibold' : '') ?>"
                           href="#"
                           id="navMoreDropdown"
                           role="button"
                           data-bs-toggle="dropdown"
                           aria-expanded="false">More</a>
                        <ul class="dropdown-menu" aria-labelledby="navMoreDropdown">
                            <?php if (Auth::isSeller()): ?>
                                <li>
                                    <a class="dropdown-item<?= e($currentPage === 'my-books.php' ? ' active fw-semibold' : '') ?>"
                                       aria-current="<?= e($currentPage === 'my-books.php' ? 'page' : 'false') ?>"
                                       href="<?= e(url('my-books.php')) ?>">My Books</a>
                                </li>
                            <?php endif; ?>
                            <li>
                                <a class="dropdown-item<?= e($currentPage === 'wishlist.php' ? ' active fw-semibold' : '') ?>"
                                   aria-current="<?= e($currentPage === 'wishlist.php' ? 'page' : 'false') ?>"
                                   href="<?= e(url('wishlist.php')) ?>">Wishlist</a>
                            </li>
                            <li>
                                <a class="dropdown-item<?= e($currentPage === 'saved-books.php' ? ' active fw-semibold' : '') ?>"
                                   aria-current="<?= e($currentPage === 'saved-books.php' ? 'page' : 'false') ?>"
                                   href="<?= e(url('saved-books.php')) ?>">Saved Books</a>
                            </li>
                            <?php if (Auth::isAdmin()): ?>
                                <li><hr class="dropdown-divider"></li>
                                <li>
                                    <a class="dropdown-item<?= e($currentPage === 'admin.php' ? ' active fw-semibold' : '') ?>"
                                       aria-current="<?= e($currentPage === 'admin.php' ? 'page' : 'false') ?>"
                                       href="<?= e(url('admin.php')) ?>">Admin</a>
                                </li>
                            <?php endif; ?>
                        </ul>
                    </li>
                    <li class="nav-item dropdown" id="nav-notifications">
                        <button type="button"
                                id="notifications-bell-btn"
                                class="nav-link btn btn-link position-relative d-inline-flex align-items-center gap-1"
                                data-bs-toggle="dropdown"
                                aria-expanded="false"
                                aria-label="Notifications">
                            <svg width="16" height="16" viewBox="0 0 16 16" fill="currentColor" aria-hidden="true">
                                <path d="M8 16a2 2 0 0 0 1.985-1.75H6.015A2 2 0 0 0 8 16M8 1.918l-.797.161A4 4 0 0 0 4 6c0 .628-.134 2.197-.459 3.742-.16.767-.376 1.566-.663 2.258h10.244c-.287-.692-.502-1.49-.663-2.258C12.134 8.197 12 6.628 12 6a4 4 0 0 0-3.203-3.92zM14.22 12c.223.447.481.801.78 1H1c.299-.199.557-.553.78-1C2.68 10.2 3 6.88 3 6c0-2.42 1.72-4.44 4.005-4.901a1 1 0 1 1 1.99 0A5 5 0 0 1 13 6c0 .88.32 4.2 1.22 6"></path>
                            </svg>
                            <span id="nav-notifications-badge"
                                  class="badge rounded-pill bg-danger<?= e($unreadNotifications > 0 ? '' : ' d-none') ?>">
                                <?= e((string) $unreadNotifications) ?>
                            </span>
                        </button>
                        <div class="dropdown-menu dropdown-menu-end shadow-sm p-0"
                             id="notifications-menu"
                             style="min-width: 300px; max-width: 360px;"
                             aria-labelledby="notifications-bell-btn">
                            <div class="d-flex justify-content-between align-items-center px-3 py-2 border-bottom">
                                <span class="fw-semibold small">Notifications</span>
                                <button type="button"
                                        id="notifications-mark-all"
                                        class="btn btn-link btn-sm p-0 text-decoration-none">
                                    Mark all read
                                </button>
                            </div>
                            <div id="notifications-list"
                                 class="list-group list-group-flush"
                                 style="max-height: 320px; overflow-y: auto;">
                                <div class="px-3 py-3 text-muted small text-center">Loading...</div>
                            </div>
                        </div>
                    </li>
                <?php endif; ?>
            </ul>

            <ul class="navbar-nav ms-auto align-items-lg-center gap-lg-2">
                <li class="nav-item">
                    <button type="button"
                            id="theme-toggle"
                            class="btn btn-outline-light btn-sm"
                            aria-label="Toggle color theme">
                        Theme
                    </button>
                </li>
                <?php if ($currentUser !== null): ?>
                    <li class="nav-item">
                        <a class="nav-link<?= e($currentPage === 'profile.php' ? ' active fw-semibold' : '') ?>"
                           aria-current="<?= e($currentPage === 'profile.php' ? 'page' : 'false') ?>"
                           href="<?= e(url('profile.php')) ?>">
                            <?= e($currentUser['name']) ?>
                            <?php if (Auth::isAdmin()): ?>
                                <span class="badge bg-warning text-dark ms-1">Admin</span>
                            <?php elseif (Auth::isSeller()): ?>
                                <span class="badge bg-info text-dark ms-1">Seller</span>
                            <?php else: ?>
                                <span class="badge bg-secondary ms-1">Buyer</span>
                            <?php endif; ?>
                        </a>
                    </li>
                    <li class="nav-item">
                        <!-- Logout uses POST + CSRF field so external sites cannot log users out -->
                        <form method="POST" action="<?= e(url('logout.php')) ?>" class="d-inline">
                            <?= Csrf::field() ?>
                            <button type="submit" class="btn btn-outline-light btn-sm">Log out</button>
                        </form>
                    </li>
                <?php else: ?>
                    <li class="nav-item">
                        <a class="nav-link<?= e($currentPage === 'login.php' ? ' active fw-semibold' : '') ?>"
                           aria-current="<?= e($currentPage === 'login.php' ? 'page' : 'false') ?>"
                           href="<?= e(url('login.php')) ?>">Log in</a>
                    </li>
                    <li class="nav-item">
                        <a class="btn btn-primary btn-sm fw-semibold<?= e($currentPage === 'signup.php' ? ' active' : '') ?>"
                           aria-current="<?= e($currentPage === 'signup.php' ? 'page' : 'false') ?>"
                           href="<?= e(url('signup.php')) ?>">Sign up</a>
                    </li>
                <?php endif; ?>
            </ul>
        </div>
    </div>
</nav>

<main id="main-content" tabindex="-1" class="container py-4 flex-grow-1">
    <div id="alerts" aria-live="polite">
        <?php if ($flash !== null): ?>
            <div class="alert alert-<?= e($flash['type']) ?> alert-dismissible fade show" role="alert">
                <?= e($flash['msg']) ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
            </div>
        <?php endif; ?>
    </div>
