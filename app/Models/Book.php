<?php
/**
 * Book Model
 *
 * Manages book listings, categories lookup, search/filtering, secure image
 * uploads (finfo MIME inspection + 24-hex filenames), and transactional deletes.
 */

declare(strict_types=1);

class Book
{
    /**
     * Allowed condition values mapped to human-friendly labels.
     */
    public const CONDITIONS = [
        'new'  => 'Like new',
        'good' => 'Good',
        'fair' => 'Fair',
        'worn' => 'Worn',
    ];

    /**
     * Allowed price_type values mapped to human-friendly labels.
     */
    public const PRICE_TYPES = [
        'fixed'      => 'Fixed price',
        'bargaining' => 'Bargaining allowed',
    ];

    private const MAX_UPLOAD_BYTES = 2 * 1024 * 1024; // 2 MB
    private const MAX_PRICE = 9999999.99;

    /**
     * Validate and normalize optional book price and price_type.
     * Empty price clears price_type back to 'fixed' and returns no error.
     * Returns ['price' => ?string, 'price_type' => string, 'error' => ?string].
     */
    public static function validatePrice($rawPrice, $rawPriceType = 'fixed'): array
    {
        if ($rawPrice === null) {
            return ['price' => null, 'price_type' => 'fixed', 'error' => null];
        }

        if (!is_scalar($rawPrice) || is_bool($rawPrice)) {
            return ['price' => null, 'price_type' => 'fixed', 'error' => 'Price must be a valid number.'];
        }

        $priceStr = trim((string) $rawPrice);
        if ($priceStr === '') {
            return ['price' => null, 'price_type' => 'fixed', 'error' => null];
        }

        // Accept decimal numbers only (blocks scientific notation such as 1e5)
        if (!is_numeric($priceStr) || !preg_match('/^-?(?:\d+(?:\.\d+)?|\.\d+)$/', $priceStr)) {
            return ['price' => null, 'price_type' => 'fixed', 'error' => 'Price must be a valid number.'];
        }

        $numericPrice = (float) $priceStr;
        if ($numericPrice <= 0) {
            return ['price' => null, 'price_type' => 'fixed', 'error' => 'Price must be greater than 0.'];
        }

        if (preg_match('/\.(\d+)$/', $priceStr, $matches) && strlen($matches[1]) > 2) {
            return ['price' => null, 'price_type' => 'fixed', 'error' => 'Price can have at most 2 decimal places.'];
        }

        if ($numericPrice > self::MAX_PRICE) {
            return ['price' => null, 'price_type' => 'fixed', 'error' => 'Price cannot exceed 9999999.99.'];
        }

        $priceType = is_scalar($rawPriceType) && !is_bool($rawPriceType)
            ? trim((string) $rawPriceType)
            : '';
        if (!array_key_exists($priceType, self::PRICE_TYPES)) {
            return ['price' => null, 'price_type' => 'fixed', 'error' => 'Price type must be fixed or bargaining.'];
        }

        return [
            'price'      => number_format($numericPrice, 2, '.', ''),
            'price_type' => $priceType,
            'error'      => null,
        ];
    }

    /**
     * Format an optional price with thousands separators, hiding decimals for
     * whole numbers (e.g. 450.00 -> "450", 1250.50 -> "1,250.50").
     */
    public static function formatPrice($rawPrice): ?string
    {
        if ($rawPrice === null || $rawPrice === '' || !is_numeric((string) $rawPrice)) {
            return null;
        }

        $amount = (float) $rawPrice;
        if ($amount <= 0) {
            return null;
        }

        $formatted = number_format($amount, 2, '.', ',');
        return substr($formatted, -3) === '.00' ? substr($formatted, 0, -3) : $formatted;
    }

    /**
     * Return [label, bootstrapBadgeClass] for a book's price_type.
     */
    public static function priceBadge(?string $priceType): array
    {
        if ($priceType === 'bargaining') {
            return ['Negotiable', 'bg-warning text-dark'];
        }

        return ['Fixed', 'bg-success'];
    }

    /**
     * Escape SQL LIKE wildcard characters so user searches match literal text.
     */
    private static function escapeLike(string $value): string
    {
        return str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $value);
    }

    /**
     * Return all book categories ordered by ID.
     */
    public static function categories(): array
    {
        $pdo = Database::pdo();
        $stmt = $pdo->query('SELECT id, name FROM categories ORDER BY id ASC');
        return $stmt->fetchAll();
    }

    /**
     * Verify that a given category_id exists in the categories table.
     */
    public static function categoryExists(int $categoryId): bool
    {
        $pdo = Database::pdo();
        $stmt = $pdo->prepare('SELECT 1 FROM categories WHERE id = ? LIMIT 1');
        $stmt->execute([$categoryId]);
        return $stmt->fetchColumn() !== false;
    }

    /**
     * Find a single book joined with its owner name and category name.
     */
    public static function find(int $id): ?array
    {
        $pdo = Database::pdo();
        $stmt = $pdo->prepare(
            "SELECT b.id, b.owner_id, b.category_id, b.title, b.author,
                    b.book_condition, b.description, b.image, b.status,
                    b.price, b.price_type, b.created_at,
                    u.name AS owner_name,
                    u.university AS owner_university,
                    COALESCE(c.name, 'Uncategorized') AS category_name
             FROM books b
             INNER JOIN users u ON b.owner_id = u.id
             LEFT JOIN categories c ON b.category_id = c.id
             WHERE b.id = ?
             LIMIT 1"
        );
        $stmt->execute([$id]);
        $book = $stmt->fetch();

        return $book !== false ? $book : null;
    }

    /**
     * List books owned by a given user; optionally filter to 'available' only.
     */
    public static function byOwner(int $ownerId, bool $onlyAvailable = false): array
    {
        $pdo = Database::pdo();

        $sql = "SELECT b.id, b.owner_id, b.category_id, b.title, b.author,
                       b.book_condition, b.description, b.image, b.status,
                       b.price, b.price_type, b.created_at,
                       COALESCE(c.name, 'Uncategorized') AS category_name,
                       EXISTS(
                           SELECT 1 FROM swap_requests sr
                           WHERE sr.status = 'completed'
                             AND (sr.requested_book_id = b.id OR sr.offered_book_id = b.id)
                       ) AS is_swapped
                FROM books b
                LEFT JOIN categories c ON b.category_id = c.id
                WHERE b.owner_id = ?";

        $params = [$ownerId];

        if ($onlyAvailable) {
            $sql .= ' AND b.status = ?';
            $params[] = 'available';
        }

        $sql .= " ORDER BY FIELD(b.status, 'available', 'reserved'), b.created_at DESC, b.id DESC";

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);

        return $stmt->fetchAll();
    }

    /**
     * Create a new book listing owned by the given user.
     */
    public static function create(int $ownerId, array $data): int
    {
        $priceCheck = self::validatePrice($data['price'] ?? null, $data['price_type'] ?? 'fixed');
        if ($priceCheck['error'] !== null) {
            throw new InvalidArgumentException($priceCheck['error']);
        }

        $pdo = Database::pdo();
        $stmt = $pdo->prepare(
            'INSERT INTO books
             (owner_id, category_id, title, author, book_condition, description, image, status, price, price_type)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([
            $ownerId,
            $data['category_id'],
            $data['title'],
            $data['author'],
            $data['book_condition'],
            $data['description'] !== '' ? $data['description'] : null,
            $data['image'] ?? null,
            'available',
            $priceCheck['price'],
            $priceCheck['price_type'],
        ]);

        return (int) $pdo->lastInsertId();
    }

    /**
     * Update editable book columns for the given book ID.
     */
    public static function update(int $id, array $data): bool
    {
        $priceCheck = self::validatePrice($data['price'] ?? null, $data['price_type'] ?? 'fixed');
        if ($priceCheck['error'] !== null) {
            throw new InvalidArgumentException($priceCheck['error']);
        }

        $pdo = Database::pdo();
        $allowedStatuses = ['available', 'unlisted'];
        $hasStatus = isset($data['status']) && in_array($data['status'], $allowedStatuses, true);

        $sql = 'UPDATE books
                SET category_id = ?, title = ?, author = ?,
                    book_condition = ?, description = ?, image = ?,
                    price = ?, price_type = ?'
            . ($hasStatus ? ', status = ?' : '')
            . ' WHERE id = ?';

        $params = [
            $data['category_id'],
            $data['title'],
            $data['author'],
            $data['book_condition'],
            $data['description'] !== '' ? $data['description'] : null,
            $data['image'] ?? null,
            $priceCheck['price'],
            $priceCheck['price_type'],
        ];
        if ($hasStatus) {
            $params[] = $data['status'];
        }
        $params[] = $id;

        $stmt = $pdo->prepare($sql);
        return $stmt->execute($params);
    }

    /**
     * Delete a book inside a transaction, freeing any partner book reserved
     * in an accepted swap, and remove its uploaded image file.
     */
    public static function delete(int $id): bool
    {
        $pdo = Database::pdo();
        $pdo->beginTransaction();

        try {
            $stmt = $pdo->prepare('SELECT id, image FROM books WHERE id = ? FOR UPDATE');
            $stmt->execute([$id]);
            $book = $stmt->fetch();

            if ($book === false) {
                $pdo->rollBack();
                return false;
            }

            // Un-reserve partner books if this book was part of an accepted swap
            $swapStmt = $pdo->prepare(
                "SELECT requested_book_id, offered_book_id
                 FROM swap_requests
                 WHERE status = 'accepted'
                   AND (requested_book_id = :b1 OR offered_book_id = :b2)
                 FOR UPDATE"
            );
            $swapStmt->execute([':b1' => $id, ':b2' => $id]);

            $partnerIds = [];
            foreach ($swapStmt->fetchAll() as $swap) {
                $reqId = (int) $swap['requested_book_id'];
                $offId = (int) $swap['offered_book_id'];
                if ($reqId !== $id) {
                    $partnerIds[] = $reqId;
                }
                if ($offId !== $id) {
                    $partnerIds[] = $offId;
                }
            }

            if (!empty($partnerIds)) {
                $partnerIds = array_values(array_unique($partnerIds));
                $placeholders = implode(',', array_fill(0, count($partnerIds), '?'));
                $releaseStmt = $pdo->prepare(
                    "UPDATE books
                     SET status = 'available'
                     WHERE status = 'reserved' AND id IN ($placeholders)"
                );
                $releaseStmt->execute($partnerIds);
            }

            $del = $pdo->prepare('DELETE FROM books WHERE id = ?');
            $del->execute([$id]);

            $pdo->commit();
            self::deleteImage($book['image']);

            return true;
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Fetch the most recently listed books (optionally filtered to available only).
     */
    public static function recent(int $limit = 12, bool $onlyAvailable = true): array
    {
        $pdo = Database::pdo();
        $where = $onlyAvailable ? "WHERE b.status = 'available'" : '';
        $stmt = $pdo->prepare(
            "SELECT b.id, b.owner_id, b.category_id, b.title, b.author,
                    b.book_condition, b.description, b.image, b.status,
                    b.price, b.price_type, b.created_at,
                    u.name AS owner_name,
                    u.university AS owner_university,
                    COALESCE(c.name, 'Uncategorized') AS category_name
             FROM books b
             INNER JOIN users u ON b.owner_id = u.id
             LEFT JOIN categories c ON b.category_id = c.id
             $where
             ORDER BY b.created_at DESC, b.id DESC
             LIMIT ?"
        );
        $stmt->bindValue(1, max(1, $limit), PDO::PARAM_INT);
        $stmt->execute();

        return $stmt->fetchAll();
    }

    /**
     * Return aggregate book counts (total, available, and reserved).
     */
    public static function counts(): array
    {
        $pdo = Database::pdo();
        $stmt = $pdo->query(
            "SELECT
                COUNT(*) AS total,
                SUM(CASE WHEN status = 'available' THEN 1 ELSE 0 END) AS available,
                SUM(CASE WHEN status = 'reserved' THEN 1 ELSE 0 END) AS reserved
             FROM books"
        );
        $row = $stmt->fetch();

        return [
            'total'     => (int) ($row['total'] ?? 0),
            'available' => (int) ($row['available'] ?? 0),
            'reserved'  => (int) ($row['reserved'] ?? 0),
        ];
    }

    /**
     * Validate and save an uploaded cover image using finfo MIME inspection.
     * Returns [filename, errorMessage] (returns [null, null] when no file was sent).
     */
    public static function handleUpload(array $file): array
    {
        if (empty($file) || !isset($file['error']) || $file['error'] === UPLOAD_ERR_NO_FILE) {
            return [null, null];
        }

        if ($file['error'] !== UPLOAD_ERR_OK) {
            return [null, 'Could not upload the cover image. Please try again.'];
        }

        if ((int) ($file['size'] ?? 0) > self::MAX_UPLOAD_BYTES) {
            return [null, 'Cover image must be 2 MB or smaller.'];
        }

        $tmpPath = (string) ($file['tmp_name'] ?? '');
        if ($tmpPath === '' || !is_file($tmpPath)) {
            return [null, 'Invalid uploaded file.'];
        }

        // Detect real MIME type from file bytes via finfo (never trust extension or browser type)
        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $mime = $finfo->file($tmpPath);
        $mimeMap = [
            'image/jpeg' => 'jpg',
            'image/png'  => 'png',
            'image/webp' => 'webp',
        ];

        if (!is_string($mime) || !isset($mimeMap[$mime])) {
            return [null, 'Cover image must be a real JPG, PNG, or WebP file.'];
        }

        if (@getimagesize($tmpPath) === false) {
            return [null, 'Cover image appears corrupted or invalid.'];
        }

        if (!is_dir(UPLOAD_DIR)) {
            mkdir(UPLOAD_DIR, 0755, true);
        }

        // 12 random bytes -> 24 hex characters + safe extension from MIME map
        $filename = bin2hex(random_bytes(12)) . '.' . $mimeMap[$mime];
        $destination = UPLOAD_DIR . DIRECTORY_SEPARATOR . $filename;

        if (!move_uploaded_file($tmpPath, $destination)) {
            return [null, 'Could not save the uploaded image. Please try again.'];
        }

        return [$filename, null];
    }

    /**
     * Validate and save up to $maxFiles uploaded images (reusing handleUpload).
     *
     * @return array{0: array<int, string>, 1: ?string}
     */
    public static function handleMultiUpload(array $files, int $maxFiles = 3): array
    {
        if (empty($files) || !isset($files['name'])) {
            return [[], null];
        }

        // Normalize single-file or multi-file $_FILES shape into a list
        $normalized = [];
        if (is_array($files['name'])) {
            $count = count($files['name']);
            for ($i = 0; $i < $count; $i++) {
                $err = $files['error'][$i] ?? UPLOAD_ERR_NO_FILE;
                if ($err === UPLOAD_ERR_NO_FILE) {
                    continue;
                }
                $normalized[] = [
                    'name'     => $files['name'][$i] ?? '',
                    'type'     => $files['type'][$i] ?? '',
                    'tmp_name' => $files['tmp_name'][$i] ?? '',
                    'error'    => $err,
                    'size'     => $files['size'][$i] ?? 0,
                ];
            }
        } else {
            if (($files['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
                $normalized[] = $files;
            }
        }

        if (empty($normalized)) {
            return [[], null];
        }

        if (count($normalized) > $maxFiles) {
            return [[], 'You can upload at most ' . $maxFiles . ' images per book.'];
        }

        $saved = [];
        foreach ($normalized as $single) {
            [$filename, $error] = self::handleUpload($single);
            if ($error !== null) {
                foreach ($saved as $toDelete) {
                    self::deleteImage($toDelete);
                }
                return [[], $error];
            }
            if ($filename !== null) {
                $saved[] = $filename;
            }
        }

        return [$saved, null];
    }

    /**
     * Fetch extra gallery image filenames for a book ordered by sort_order.
     *
     * @return array<int, string>
     */
    public static function imagesForBook(int $bookId): array
    {
        $stmt = Database::pdo()->prepare(
            'SELECT filename
             FROM book_images
             WHERE book_id = ?
             ORDER BY sort_order ASC, id ASC'
        );
        $stmt->execute([$bookId]);
        return array_values(array_map('strval', $stmt->fetchAll(PDO::FETCH_COLUMN)));
    }

    /**
     * Store extra gallery filenames in book_images for a book.
     *
     * @param array<int, string> $filenames
     */
    public static function saveExtraImages(int $bookId, array $filenames): void
    {
        if ($bookId <= 0 || empty($filenames)) {
            return;
        }

        $pdo = Database::pdo();
        $maxStmt = $pdo->prepare('SELECT COALESCE(MAX(sort_order), 0) FROM book_images WHERE book_id = ?');
        $maxStmt->execute([$bookId]);
        $sortOrder = (int) $maxStmt->fetchColumn();

        $ins = $pdo->prepare(
            'INSERT INTO book_images (book_id, filename, sort_order) VALUES (?, ?, ?)'
        );
        foreach ($filenames as $filename) {
            $clean = basename(trim((string) $filename));
            if ($clean === '') {
                continue;
            }
            $sortOrder++;
            $ins->execute([$bookId, $clean, $sortOrder]);
        }
    }

    /**
     * Safely remove an uploaded image file from uploads/.
     */
    public static function deleteImage(?string $name): void
    {
        if ($name === null || $name === '') {
            return;
        }

        // basename() prevents directory traversal like ../../config/database.php
        $safeName = basename($name);
        $fullPath = UPLOAD_DIR . DIRECTORY_SEPARATOR . $safeName;
        if (is_file($fullPath)) {
            @unlink($fullPath);
        }
    }

    /**
     * Paginated search for available books by title/author, category, and optional price filters.
     * Returns ['items', 'total', 'page', 'pages'].
     */
    public static function search(
        string $q = '',
        int $categoryId = 0,
        int $page = 1,
        int $perPage = 8,
        ?float $priceMax = null,
        bool $swapOnly = false,
        string $sort = 'newest'
    ): array {
        $pdo = Database::pdo();

        $conditions = ["b.status = 'available'"];
        $trimmed = trim($q);
        $like = '';
        $boundPriceMax = null;

        if ($trimmed !== '') {
            $like = '%' . self::escapeLike($trimmed) . '%';
            // Two distinct named placeholders because PDO::ATTR_EMULATE_PREPARES is false
            $conditions[] = '(b.title LIKE :q1 OR b.author LIKE :q2)';
        }

        if ($categoryId > 0) {
            $conditions[] = 'b.category_id = :category_id';
        }

        if ($swapOnly) {
            $conditions[] = 'b.price IS NULL';
        } elseif ($priceMax !== null && is_finite($priceMax) && $priceMax > 0 && $priceMax <= self::MAX_PRICE) {
            $boundPriceMax = number_format($priceMax, 2, '.', '');
            $conditions[] = 'b.price IS NOT NULL AND b.price <= :price_max';
        }

        $whereSql = implode(' AND ', $conditions);

        $bindFilters = static function (PDOStatement $stmt) use ($trimmed, $like, $categoryId, $boundPriceMax): void {
            if ($trimmed !== '') {
                $stmt->bindValue(':q1', $like, PDO::PARAM_STR);
                $stmt->bindValue(':q2', $like, PDO::PARAM_STR);
            }
            if ($categoryId > 0) {
                $stmt->bindValue(':category_id', $categoryId, PDO::PARAM_INT);
            }
            if ($boundPriceMax !== null) {
                $stmt->bindValue(':price_max', $boundPriceMax, PDO::PARAM_STR);
            }
        };

        // 1. Count total matching available books first
        $countStmt = $pdo->prepare("SELECT COUNT(*) FROM books b WHERE $whereSql");
        $bindFilters($countStmt);
        $countStmt->execute();
        $total = (int) $countStmt->fetchColumn();

        // 2. Clamp page between 1 and total pages
        $perPage = max(1, min(50, $perPage));
        $pages = max(1, (int) ceil($total / $perPage));
        $page = max(1, min($page, $pages));
        $offset = ($page - 1) * $perPage;

        $orderSql = match ($sort) {
            'price_asc'  => '(b.price IS NULL) ASC, b.price ASC, b.id DESC',
            'price_desc' => '(b.price IS NULL) ASC, b.price DESC, b.id DESC',
            default      => 'b.created_at DESC, b.id DESC',
        };

        // 3. Fetch paginated items with owner name, category name, and owner rating summary
        $selectSql = "SELECT b.id, b.owner_id, b.category_id, b.title, b.author,
                             b.book_condition, b.description, b.image, b.status,
                             b.price, b.price_type, b.created_at,
                             u.name AS owner_name,
                             COALESCE(c.name, 'Uncategorized') AS category_name,
                             r.owner_rating_avg,
                             COALESCE(r.owner_rating_count, 0) AS owner_rating_count
                      FROM books b
                      INNER JOIN users u ON b.owner_id = u.id
                      LEFT JOIN categories c ON b.category_id = c.id
                      LEFT JOIN (
                          SELECT reviewee_id,
                                 ROUND(AVG(rating), 1) AS owner_rating_avg,
                                 COUNT(*) AS owner_rating_count
                          FROM reviews
                          GROUP BY reviewee_id
                      ) r ON r.reviewee_id = b.owner_id
                      WHERE $whereSql
                      ORDER BY $orderSql
                      LIMIT :limit OFFSET :offset";

        $stmt = $pdo->prepare($selectSql);
        $bindFilters($stmt);
        $stmt->bindValue(':limit', $perPage, PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $stmt->execute();

        $items = $stmt->fetchAll();
        foreach ($items as &$row) {
            $count = (int) ($row['owner_rating_count'] ?? 0);
            $row['owner_rating_count'] = $count;
            $row['owner_rating_avg'] = ($count > 0 && $row['owner_rating_avg'] !== null)
                ? (float) $row['owner_rating_avg']
                : null;
        }
        unset($row);

        return [
            'items' => $items,
            'total' => $total,
            'page'  => $page,
            'pages' => $pages,
        ];
    }

    /**
     * Delete an owner's available book safely (used by JSON delete endpoints).
     */
    public static function deleteByOwner(int $bookId, int $ownerId): array
    {
        $pdo = Database::pdo();
        $pdo->beginTransaction();

        try {
            $stmt = $pdo->prepare(
                'SELECT id, owner_id, status, image
                 FROM books
                 WHERE id = ?
                 FOR UPDATE'
            );
            $stmt->execute([$bookId]);
            $book = $stmt->fetch();

            if ($book === false) {
                $pdo->rollBack();
                return ['ok' => false, 'message' => 'Book not found.'];
            }

            if ((int) $book['owner_id'] !== $ownerId) {
                $pdo->rollBack();
                return ['ok' => false, 'message' => 'You do not have permission to delete this book.'];
            }

            if ($book['status'] !== 'available') {
                $pdo->rollBack();
                return ['ok' => false, 'message' => 'Reserved or swapped books cannot be deleted.'];
            }

            $del = $pdo->prepare('DELETE FROM books WHERE id = ? AND owner_id = ?');
            $del->execute([$bookId, $ownerId]);

            $pdo->commit();
            self::deleteImage($book['image']);

            return ['ok' => true, 'message' => 'Book deleted successfully.'];
        } catch (Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Admin deletion wrapper returning a JSON-ready status array.
     */
    public static function deleteByAdmin(int $bookId): array
    {
        $deleted = self::delete($bookId);
        return $deleted
            ? ['ok' => true, 'message' => 'Book removed by admin.']
            : ['ok' => false, 'message' => 'Book not found.'];
    }

    /**
     * List all books across all users for the admin dashboard.
     */
    public static function listAllForAdmin(string $query = ''): array
    {
        $pdo = Database::pdo();

        $sql = "SELECT b.id, b.title, b.author, b.book_condition, b.status,
                       b.price, b.price_type, b.created_at,
                       COALESCE(c.name, 'Uncategorized') AS category_name,
                       u.name AS owner_name, u.email AS owner_email
                FROM books b
                INNER JOIN users u ON b.owner_id = u.id
                LEFT JOIN categories c ON b.category_id = c.id";
        $params = [];

        $trimmed = trim($query);
        if ($trimmed !== '') {
            $like = '%' . self::escapeLike($trimmed) . '%';
            $sql .= ' WHERE (b.title LIKE :q1 OR b.author LIKE :q2 OR u.name LIKE :q3 OR u.email LIKE :q4)';
            $params = [':q1' => $like, ':q2' => $like, ':q3' => $like, ':q4' => $like];
        }

        $sql .= ' ORDER BY b.created_at DESC, b.id DESC';

        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);

        return $stmt->fetchAll();
    }

    /**
     * Count total, available, and reserved books listed by one user.
     */
    public static function getStatsForOwner(int $ownerId): array
    {
        $pdo = Database::pdo();
        $stmt = $pdo->prepare(
            "SELECT
                COUNT(*) AS total,
                SUM(CASE WHEN status = 'available' THEN 1 ELSE 0 END) AS available,
                SUM(CASE WHEN status = 'reserved' THEN 1 ELSE 0 END) AS reserved
             FROM books
             WHERE owner_id = ?"
        );
        $stmt->execute([$ownerId]);
        $row = $stmt->fetch();

        return [
            'total'     => (int) ($row['total'] ?? 0),
            'available' => (int) ($row['available'] ?? 0),
            'reserved'  => (int) ($row['reserved'] ?? 0),
        ];
    }
}
