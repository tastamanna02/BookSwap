<?php
/**
 * Add / Edit Book Form Page
 *
 * Supports creating a new listing or editing an existing one (?id=).
 * Enforces login, ownership (show_404() if missing or not owned), CSRF check,
 * category validation, and finfo-verified cover uploads via Book::handleUpload().
 */

declare(strict_types=1);

require_once __DIR__ . DIRECTORY_SEPARATOR . 'app' . DIRECTORY_SEPARATOR . 'bootstrap.php';

Auth::requireSeller();

$userId = (int) Auth::id();
$bookId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST' && isset($_POST['book_id'])) {
    $postedId = filter_var($_POST['book_id'], FILTER_VALIDATE_INT);
    if ($postedId !== false && $postedId > 0) {
        $bookId = $postedId;
    }
}

$isEdit = ($bookId !== false && $bookId !== null && $bookId > 0);
$existingBook = null;

if ($isEdit) {
    $existingBook = Book::find((int) $bookId);
    // Only allow editing if the book exists AND belongs to the logged-in user
    if ($existingBook === null || (int) $existingBook['owner_id'] !== $userId) {
        show_404();
    }

    if (!in_array($existingBook['status'], ['available', 'unlisted'], true)) {
        flash('warning', 'Reserved or sold books cannot be edited.');
        redirect('my-books.php');
    }
}

$categories = Book::categories();
$priceLockedByOffer = $isEdit && Offer::bookHasOpenOffer((int) $bookId);

$form = [
    'title'          => $existingBook['title'] ?? '',
    'author'         => $existingBook['author'] ?? '',
    'category_id'    => isset($existingBook['category_id']) ? (int) $existingBook['category_id'] : 0,
    'book_condition' => $existingBook['book_condition'] ?? 'good',
    'price'          => isset($existingBook['price']) && $existingBook['price'] !== null ? (string) $existingBook['price'] : '',
    'price_type'     => $existingBook['price_type'] ?? 'fixed',
    'description'    => $existingBook['description'] ?? '',
    'image'          => $existingBook['image'] ?? null,
    'is_listed'      => $isEdit ? ($existingBook['status'] === 'available') : true,
];

$errors = [];

if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    if (!Csrf::check($_POST['csrf_token'] ?? null)) {
        $errors[] = 'Your security token expired. Please submit the form again.';
    } else {
        $form['title'] = trim((string) ($_POST['title'] ?? ''));
        $form['author'] = trim((string) ($_POST['author'] ?? ''));
        $form['category_id'] = isset($_POST['category_id']) ? (int) $_POST['category_id'] : 0;
        $form['book_condition'] = trim((string) ($_POST['book_condition'] ?? ''));
        $rawPrice = trim((string) ($_POST['price'] ?? ''));
        $rawPriceType = isset($_POST['price_type']) && is_string($_POST['price_type'])
            ? trim($_POST['price_type'])
            : 'fixed';
        $form['price'] = $rawPrice;
        $form['price_type'] = array_key_exists($rawPriceType, Book::PRICE_TYPES) ? $rawPriceType : 'fixed';
        $form['description'] = trim((string) ($_POST['description'] ?? ''));
        $removeImage = isset($_POST['remove_image']) && $_POST['remove_image'] === '1';
        $form['is_listed'] = !$isEdit || (isset($_POST['is_listed']) && $_POST['is_listed'] === '1');

        if ($form['title'] === '' || mb_strlen($form['title']) > 200) {
            $errors[] = 'Book title is required and must be 200 characters or fewer.';
        }
        if ($form['author'] === '' || mb_strlen($form['author']) > 150) {
            $errors[] = 'Author name is required and must be 150 characters or fewer.';
        }
        if ($form['category_id'] <= 0 || !Book::categoryExists($form['category_id'])) {
            $errors[] = 'Please choose a valid book category.';
        }
        if (!array_key_exists($form['book_condition'], Book::CONDITIONS)) {
            $errors[] = 'Please choose a valid book condition.';
        }
        $priceCheck = Book::validatePrice($rawPrice, $rawPriceType);
        if ($priceCheck['error'] !== null) {
            $errors[] = $priceCheck['error'];
        } elseif ($priceLockedByOffer) {
            $existingPrice = isset($existingBook['price']) && $existingBook['price'] !== null
                ? number_format((float) $existingBook['price'], 2, '.', '')
                : null;
            $existingType = (string) ($existingBook['price_type'] ?? 'fixed');
            if ($priceCheck['price'] !== $existingPrice || ($existingPrice !== null && $priceCheck['price_type'] !== $existingType)) {
                $errors[] = 'Price and price type cannot be changed while this book has a pending or accepted offer.';
            }
        }
        if (mb_strlen($form['description']) > 2000) {
            $errors[] = 'Description must be 2000 characters or fewer.';
        }

        // Validate and move up to 3 uploaded images (finfo + getimagesize + 2 MB per file)
        $rawFiles = $_FILES['images'] ?? ($_FILES['image'] ?? []);
        [$uploadedFilenames, $uploadError] = Book::handleMultiUpload($rawFiles, 3);
        if ($uploadError !== null) {
            $errors[] = $uploadError;
        }

        if (empty($errors)) {
            $oldImage = $form['image'];
            $imageToSave = $oldImage;
            $extraImages = [];

            if (!empty($uploadedFilenames)) {
                $imageToSave = $uploadedFilenames[0];
                $extraImages = array_slice($uploadedFilenames, 1);
            } elseif ($removeImage) {
                $imageToSave = null;
            }

            $payload = [
                'category_id'    => $form['category_id'],
                'title'          => $form['title'],
                'author'         => $form['author'],
                'book_condition' => $form['book_condition'],
                'price'          => $priceCheck['price'],
                'price_type'     => $priceCheck['price_type'],
                'description'    => $form['description'],
                'image'          => $imageToSave,
            ];

            if ($isEdit) {
                $payload['status'] = $form['is_listed'] ? 'available' : 'unlisted';
                Book::update((int) $bookId, $payload);
                // Delete old cover image only when replaced or removed
                if ($imageToSave !== $oldImage) {
                    Book::deleteImage($oldImage);
                }
                Book::saveExtraImages((int) $bookId, $extraImages);
                flash('success', 'Book updated successfully.');
            } else {
                $createdBookId = Book::create($userId, $payload);
                Book::saveExtraImages($createdBookId, $extraImages);
                flash('success', 'Your book has been listed for swaps!');
            }

            redirect('my-books.php');
        } else {
            // Remove newly uploaded images if form validation failed
            foreach ($uploadedFilenames as $uploadedName) {
                Book::deleteImage($uploadedName);
            }
        }
    }
}

$title = $isEdit ? 'Edit Book' : 'Add New Book';
require __DIR__ . DIRECTORY_SEPARATOR . 'includes' . DIRECTORY_SEPARATOR . 'header.php';
?>

<div class="row justify-content-center">
    <div class="col-lg-8">
        <div class="card border-0 shadow-sm p-4">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <h1 class="h4 fw-bold text-primary mb-0"><?= $isEdit ? 'Edit Book Listing' : 'List a Book for Swap' ?></h1>
                <a href="<?= e(url('my-books.php')) ?>" class="btn btn-outline-secondary btn-sm">Back to My Books</a>
            </div>

            <?php if (!empty($errors)): ?>
                <div class="alert alert-danger">
                    <ul class="mb-0 ps-3">
                        <?php foreach ($errors as $error): ?>
                            <li><?= e($error) ?></li>
                        <?php endforeach; ?>
                    </ul>
                </div>
            <?php endif; ?>

            <form method="POST"
                  action="<?= e(url($isEdit ? 'book-form.php?id=' . (int) $bookId : 'book-form.php')) ?>"
                  enctype="multipart/form-data"
                  class="needs-check"
                  novalidate>
                <?= Csrf::field() ?>
                <?php if ($isEdit): ?>
                    <input type="hidden" name="book_id" value="<?= e((string) $bookId) ?>">
                <?php endif; ?>

                <div class="row g-3">
                    <div class="col-md-6">
                        <label for="title" class="form-label">Book Title <span class="text-danger" aria-hidden="true">*</span></label>
                        <input type="text"
                               id="title"
                               name="title"
                               class="form-control"
                               required
                               maxlength="200"
                               value="<?= e($form['title']) ?>">
                        <div class="invalid-feedback"></div>
                    </div>

                    <div class="col-md-6">
                        <label for="author" class="form-label">Author <span class="text-danger" aria-hidden="true">*</span></label>
                        <input type="text"
                               id="author"
                               name="author"
                               class="form-control"
                               required
                               maxlength="150"
                               value="<?= e($form['author']) ?>">
                        <div class="invalid-feedback"></div>
                    </div>

                    <div class="col-md-6">
                        <label for="category_id" class="form-label">Category <span class="text-danger" aria-hidden="true">*</span></label>
                        <select id="category_id" name="category_id" class="form-select" required>
                            <option value="">Choose...</option>
                            <?php foreach ($categories as $cat): ?>
                                <option value="<?= e((string) $cat['id']) ?>"
                                    <?= $form['category_id'] === (int) $cat['id'] ? 'selected' : '' ?>>
                                    <?= e($cat['name']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <div class="invalid-feedback"></div>
                    </div>

                    <div class="col-md-6">
                        <label for="book_condition" class="form-label">Condition <span class="text-danger" aria-hidden="true">*</span></label>
                        <select id="book_condition" name="book_condition" class="form-select" required>
                            <?php foreach (Book::CONDITIONS as $condValue => $condLabel): ?>
                                <option value="<?= e($condValue) ?>" <?= $form['book_condition'] === $condValue ? 'selected' : '' ?>>
                                    <?= e($condLabel) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                        <div class="invalid-feedback"></div>
                    </div>

                    <div class="col-md-6">
                        <label for="price" class="form-label">Price (Tk) <span class="text-muted small">(optional)</span></label>
                        <input type="number"
                               id="price"
                               name="price"
                               class="form-control"
                               min="1"
                               step="0.01"
                               placeholder="Leave empty for swap only"
                               <?= $priceLockedByOffer ? 'readonly data-locked="1"' : '' ?>
                               value="<?= e($form['price']) ?>">
                        <?php if ($priceLockedByOffer): ?>
                            <div class="form-text text-warning-emphasis">Price cannot be changed while an offer is pending or accepted.</div>
                        <?php endif; ?>
                        <div class="invalid-feedback"></div>
                    </div>

                    <div class="col-md-6">
                        <span class="form-label d-block">Price type</span>
                        <?php if ($priceLockedByOffer): ?>
                            <input type="hidden" name="price_type" value="<?= e($form['price_type']) ?>">
                        <?php endif; ?>
                        <div class="d-flex flex-wrap gap-2" role="group" aria-label="Price type" id="price-type-group">
                            <input type="radio"
                                   class="btn-check"
                                   name="price_type"
                                   id="price_type_fixed"
                                   value="fixed"
                                   autocomplete="off"
                                   <?= $form['price_type'] !== 'bargaining' ? 'checked' : '' ?>
                                   <?= ($form['price'] === '' || $priceLockedByOffer) ? 'disabled' : '' ?>>
                            <label class="btn btn-outline-primary flex-fill" for="price_type_fixed">Fixed price</label>

                            <input type="radio"
                                   class="btn-check"
                                   name="price_type"
                                   id="price_type_bargaining"
                                   value="bargaining"
                                   autocomplete="off"
                                   <?= $form['price_type'] === 'bargaining' ? 'checked' : '' ?>
                                   <?= ($form['price'] === '' || $priceLockedByOffer) ? 'disabled' : '' ?>>
                            <label class="btn btn-outline-primary flex-fill" for="price_type_bargaining">Bargaining price</label>
                        </div>
                        <div class="form-text">Fixed = the price is final. Bargaining = buyers can negotiate.</div>
                    </div>

                    <div class="col-12">
                        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-1">
                            <label for="description" class="form-label mb-0">Description &amp; Notes <span class="text-muted small">(optional)</span></label>
                            <button type="button"
                                    id="ai-suggest-btn"
                                    class="btn btn-outline-primary btn-sm"
                                    disabled>
                                Suggest description &amp; category
                            </button>
                        </div>
                        <textarea id="description"
                                  name="description"
                                  rows="3"
                                  maxlength="2000"
                                  class="form-control"
                                  placeholder="Edition details, highlighting notes, or preferred campus meetup spot..."><?= e($form['description'] ?? '') ?></textarea>
                        <div id="ai-suggest-note" class="form-text d-none"></div>
                        <div class="invalid-feedback"></div>
                    </div>

                    <div class="col-12">
                        <label for="image" class="form-label">Book Images <span class="text-muted small">(JPG, PNG, WebP, max 2 MB each, up to 3 images)</span></label>
                        <input type="file"
                               id="image"
                               name="images[]"
                               class="form-control"
                               data-max-mb="2"
                               accept="image/jpeg,image/png,image/webp"
                               multiple>
                        <div class="invalid-feedback"></div>

                        <?php if ($isEdit && !empty($form['image'])): ?>
                            <div class="mt-2 d-flex align-items-center gap-3">
                                <img src="<?= e(url('uploads/' . rawurlencode((string) $form['image']))) ?>"
                                     alt="Current book cover"
                                     class="rounded border"
                                     style="height: 70px; width: 55px; object-fit: cover;">
                                <div class="form-check">
                                    <input class="form-check-input" type="checkbox" value="1" id="remove_image" name="remove_image">
                                    <label class="form-check-label small" for="remove_image">Remove current cover image</label>
                                </div>
                            </div>
                        <?php endif; ?>
                    </div>
                    <?php if ($isEdit): ?>
                        <div class="col-12">
                            <div class="form-check">
                                <input class="form-check-input"
                                       type="checkbox"
                                       value="1"
                                       id="is_listed"
                                       name="is_listed"
                                       <?= $form['is_listed'] ? 'checked' : '' ?>>
                                <label class="form-check-label" for="is_listed">
                                    Show this book publicly
                                </label>
                                <div class="form-text">Uncheck to keep this book unlisted in your inventory without showing it in Browse.</div>
                            </div>
                        </div>
                    <?php endif; ?>
                </div>

                <div class="mt-4 d-flex gap-2">
                    <button type="submit" class="btn btn-primary"><?= $isEdit ? 'Save Changes' : 'Publish Book' ?></button>
                    <a href="<?= e(url('my-books.php')) ?>" class="btn btn-outline-secondary">Cancel</a>
                </div>
            </form>
        </div>
    </div>
</div>

<?php require __DIR__ . DIRECTORY_SEPARATOR . 'includes' . DIRECTORY_SEPARATOR . 'footer.php'; ?>
