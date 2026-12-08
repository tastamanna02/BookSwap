<?php
/**
 * Home Page: Browse & Search Available Books
 *
 * Accessible to guests and logged-in users. Renders the hero section, search
 * form (#q, #category), result counter (#count), loading spinner (#spinner),
 * card container (#grid), and pagination list (#pager) driven by browse.js.
 */

declare(strict_types=1);

require_once __DIR__ . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'bootstrap.php';

$q = isset($_GET['q']) && is_string($_GET['q']) ? mb_substr(trim($_GET['q']), 0, 100) : '';
$categoryId = isset($_GET['category']) ? (int) $_GET['category'] : (int) ($_GET['category_id'] ?? 0);
$priceMaxInput = isset($_GET['price_max']) && is_string($_GET['price_max']) ? trim($_GET['price_max']) : '';
if ($priceMaxInput !== '' && (!is_numeric($priceMaxInput) || (float) $priceMaxInput < 0)) {
    $priceMaxInput = '';
}
$rawSwapOnly = $_GET['swap_only'] ?? ($_GET['swap-only'] ?? '');
$swapOnly = is_string($rawSwapOnly)
    && in_array(strtolower(trim($rawSwapOnly)), ['1', 'true', 'yes', 'on'], true);
$rawSort = isset($_GET['sort']) && is_string($_GET['sort']) ? trim($_GET['sort']) : 'newest';
$sort = in_array($rawSort, ['newest', 'price_asc', 'price_desc'], true) ? $rawSort : 'newest';
$categories = Book::categories();
$currentUserId = Auth::id() ?? 0;

$title = 'Browse Books';
$pageScript = 'assets/js/browse.js';
require __DIR__ . DIRECTORY_SEPARATOR . 'partials' . DIRECTORY_SEPARATOR . 'header.php';
?>

<section class="p-3 p-md-5 mb-4 rounded-3 bg-white border shadow-sm hero-card">
    <div class="row align-items-center g-3">
        <div class="col-lg-7">
            <h1 class="h2 fw-bold text-primary mb-2">Swap Textbooks &amp; Novels with Fellow Students</h1>
            <p class="text-muted mb-0">
                List books you have finished reading, browse what other students offer, and arrange
                a free book-for-book exchange. A swap completes only when both students confirm.
            </p>
        </div>
        <div class="col-lg-5 d-flex flex-wrap align-items-center gap-3 justify-content-lg-end">
            <div class="d-flex flex-wrap gap-2">
                <?php if ($currentUserId > 0): ?>
                    <?php if (Auth::isSeller()): ?>
                        <a href="<?= e(url('book-form.php')) ?>" class="btn btn-primary">+ List a Book</a>
                        <a href="<?= e(url('my-books.php')) ?>" class="btn btn-outline-primary">My Books</a>
                    <?php else: ?>
                        <a href="<?= e(url('offers.php')) ?>" class="btn btn-primary">My Offers</a>
                        <a href="<?= e(url('swaps.php')) ?>" class="btn btn-outline-primary">My Swaps</a>
                    <?php endif; ?>
                <?php else: ?>
                    <a href="<?= e(url('signup.php')) ?>" class="btn btn-primary">Create Account</a>
                    <a href="<?= e(url('login.php')) ?>" class="btn btn-outline-primary">Log In</a>
                <?php endif; ?>
            </div>
            <svg class="d-none d-lg-block hero-illustration"
                 width="84"
                 height="84"
                 viewBox="0 0 84 84"
                 fill="none"
                 aria-hidden="true">
                <rect x="12" y="52" width="60" height="14" rx="3" fill="currentColor" fill-opacity="0.16" stroke="currentColor" stroke-width="2"/>
                <line x1="22" y1="59" x2="54" y2="59" stroke="currentColor" stroke-width="2" stroke-linecap="round"/>
                <rect x="16" y="34" width="52" height="14" rx="3" fill="currentColor" fill-opacity="0.24" stroke="currentColor" stroke-width="2"/>
                <line x1="26" y1="41" x2="52" y2="41" stroke="currentColor" stroke-width="2" stroke-linecap="round"/>
                <rect x="20" y="16" width="44" height="14" rx="3" fill="currentColor" fill-opacity="0.34" stroke="currentColor" stroke-width="2"/>
                <line x1="29" y1="23" x2="48" y2="23" stroke="currentColor" stroke-width="2" stroke-linecap="round"/>
            </svg>
        </div>
    </div>
</section>

<section class="card border-0 shadow-sm p-3 mb-3">
    <form id="ai-search-form" class="row g-2 align-items-end">
        <div class="col-12 col-md-9">
            <label for="ai-query" class="form-label small fw-semibold mb-1">Describe the book you need (AI Search)</label>
            <input type="text"
                   id="ai-query"
                   name="ai_query"
                   maxlength="200"
                   class="form-control"
                   placeholder="e.g. cheap software engineering textbook under 500 taka">
        </div>
        <div class="col-12 col-md-3 d-grid">
            <button type="submit" id="ai-search-btn" class="btn btn-outline-primary">Ask AI</button>
        </div>
    </form>
    <div id="ai-chips" class="d-flex flex-wrap gap-2 mt-2 d-none" aria-live="polite"></div>
</section>

<form id="search-form" method="GET" action="<?= e(url('index.php')) ?>" class="card border-0 shadow-sm p-3 mb-4 browse-filter-bar">
    <div class="row g-2 align-items-end">
        <div class="col-12 col-md-4">
            <label for="q" class="form-label small fw-semibold mb-1">Search Title or Author</label>
            <input type="text"
                   id="q"
                   name="q"
                   maxlength="100"
                   class="form-control"
                   placeholder="e.g. Clean Code, Mankiw..."
                   value="<?= e($q) ?>">
        </div>
        <div class="col-6 col-md-2">
            <label for="price_max" class="form-label small fw-semibold mb-1">Max price (Tk)</label>
            <input type="number"
                   id="price_max"
                   name="price_max"
                   min="1"
                   step="0.01"
                   class="form-control"
                   placeholder="Any"
                   value="<?= e($priceMaxInput) ?>"
                   <?= $swapOnly ? 'disabled' : '' ?>>
        </div>
        <div class="col-6 col-md-3">
            <label for="sort" class="form-label small fw-semibold mb-1">Sort</label>
            <select id="sort" name="sort" class="form-select">
                <option value="newest" <?= $sort === 'newest' ? 'selected' : '' ?>>Newest first</option>
                <option value="price_asc" <?= $sort === 'price_asc' ? 'selected' : '' ?>>Price: Low to High</option>
                <option value="price_desc" <?= $sort === 'price_desc' ? 'selected' : '' ?>>Price: High to Low</option>
            </select>
        </div>
        <div class="col-6 col-md-auto d-flex align-items-center pb-md-2">
            <div class="form-check mb-0">
                <input class="form-check-input"
                       type="checkbox"
                       id="swap_only"
                       name="swap_only"
                       value="1"
                       <?= $swapOnly ? 'checked' : '' ?>>
                <label class="form-check-label small fw-semibold" for="swap_only">
                    Swap only
                </label>
            </div>
        </div>
        <div class="col-12 col-md d-grid">
            <button type="submit" class="btn btn-primary">Search</button>
        </div>
        <div class="col-12 pt-1">
            <input type="hidden" id="category" name="category" value="<?= e((string) $categoryId) ?>">
            <div id="category-chips" class="d-flex flex-wrap gap-2" role="group" aria-label="Filter by category">
                <button type="button"
                        class="btn btn-sm rounded-pill category-chip <?= $categoryId === 0 ? 'btn-primary active' : 'btn-outline-secondary' ?>"
                        data-id="0"
                        aria-pressed="<?= $categoryId === 0 ? 'true' : 'false' ?>">
                    All
                </button>
                <?php foreach ($categories as $cat): ?>
                    <?php $catIdInt = (int) $cat['id']; ?>
                    <button type="button"
                            class="btn btn-sm rounded-pill category-chip <?= $categoryId === $catIdInt ? 'btn-primary active' : 'btn-outline-secondary' ?>"
                            data-id="<?= e((string) $catIdInt) ?>"
                            aria-pressed="<?= $categoryId === $catIdInt ? 'true' : 'false' ?>">
                        <?= e($cat['name']) ?>
                    </button>
                <?php endforeach; ?>
            </div>
        </div>
    </div>
</form>

<div class="d-flex justify-content-between align-items-center mb-3">
    <div class="d-flex align-items-center gap-2">
        <h2 class="h5 mb-0">Available Books</h2>
        <div id="spinner" class="spinner-border spinner-border-sm text-primary d-none" role="status">
            <span class="visually-hidden">Loading...</span>
        </div>
    </div>
    <span id="count" class="text-muted small"></span>
</div>

<div id="grid" class="row g-3" data-current-user-id="<?= e((string) $currentUserId) ?>"></div>

<nav aria-label="Books pagination" class="mt-4">
    <ul id="pager" class="pagination justify-content-center mb-0"></ul>
</nav>

<?php require __DIR__ . DIRECTORY_SEPARATOR . 'partials' . DIRECTORY_SEPARATOR . 'footer.php'; ?>
