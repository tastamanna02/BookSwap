-- BookSwap Database Schema (MySQL / MariaDB - InnoDB, utf8mb4)
-- Safe to run multiple times thanks to IF NOT EXISTS and INSERT IGNORE.

CREATE DATABASE IF NOT EXISTS bookswap
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;

USE bookswap;

-- ---------------------------------------------------------------------------
-- 1. users: registered students and admin accounts, plus login lockout fields
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS users (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    email VARCHAR(150) NOT NULL UNIQUE,
    google_id VARCHAR(255) NULL UNIQUE,
    phone VARCHAR(20) NULL DEFAULT NULL,
    university VARCHAR(150) NULL DEFAULT NULL,
    password_hash VARCHAR(255) NOT NULL,
    role ENUM('buyer', 'seller', 'admin') NOT NULL DEFAULT 'seller',
    failed_attempts TINYINT NOT NULL DEFAULT 0,
    locked_until DATETIME NULL DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- 2. categories: lookup table for book genres/subjects
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS categories (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(80) NOT NULL UNIQUE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- 3. books: books listed by users for exchange
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS books (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    owner_id INT UNSIGNED NOT NULL,
    category_id INT UNSIGNED NULL DEFAULT NULL,
    title VARCHAR(200) NOT NULL,
    author VARCHAR(150) NOT NULL,
    book_condition ENUM('new', 'good', 'fair', 'worn') NOT NULL DEFAULT 'good',
    description TEXT NULL,
    image VARCHAR(255) NULL DEFAULT NULL,
    status ENUM('available', 'reserved', 'sold', 'unlisted') NOT NULL DEFAULT 'available',
    price DECIMAL(10,2) NULL DEFAULT NULL,
    price_type ENUM('fixed', 'bargaining') NOT NULL DEFAULT 'fixed',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,

    -- Indexes speed up search and browse queries on index.php
    INDEX idx_books_status (status),
    INDEX idx_books_title (title),
    INDEX idx_books_author (author),

    -- Delete a user's books automatically if their account is deleted
    CONSTRAINT fk_books_owner
        FOREIGN KEY (owner_id) REFERENCES users(id)
        ON DELETE CASCADE,

    -- Keep the book if a category is ever deleted; just set category_id to NULL
    CONSTRAINT fk_books_category
        FOREIGN KEY (category_id) REFERENCES categories(id)
        ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- 4. swap_requests: tracks book-for-book proposals and dual confirmation
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS swap_requests (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    requester_id INT UNSIGNED NOT NULL,
    owner_id INT UNSIGNED NOT NULL,
    requested_book_id INT UNSIGNED NOT NULL,
    offered_book_id INT UNSIGNED NOT NULL,
    status ENUM('pending', 'accepted', 'declined', 'cancelled', 'completed') NOT NULL DEFAULT 'pending',
    requester_confirmed TINYINT(1) NOT NULL DEFAULT 0,
    owner_confirmed TINYINT(1) NOT NULL DEFAULT 0,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    completed_at DATETIME NULL DEFAULT NULL,

    -- Both participants must exist in users; cascade removes requests if a user is deleted
    CONSTRAINT fk_swap_requester
        FOREIGN KEY (requester_id) REFERENCES users(id)
        ON DELETE CASCADE,
    CONSTRAINT fk_swap_owner
        FOREIGN KEY (owner_id) REFERENCES users(id)
        ON DELETE CASCADE,

    -- Both books in the swap must exist in books; cascade removes requests if a book is deleted
    CONSTRAINT fk_swap_requested_book
        FOREIGN KEY (requested_book_id) REFERENCES books(id)
        ON DELETE CASCADE,
    CONSTRAINT fk_swap_offered_book
        FOREIGN KEY (offered_book_id) REFERENCES books(id)
        ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- 5. Seed the 8 default categories without duplicating rows on re-import
-- ---------------------------------------------------------------------------
INSERT IGNORE INTO categories (name) VALUES
('Textbook'),
('Fiction'),
('Non-fiction'),
('Science & Tech'),
('Literature'),
('Self-help'),
('Children'),
('Other');

-- ---------------------------------------------------------------------------
-- 6. ai_usage: atomic per-hour AI rate limiting + global daily budget tracking
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS ai_usage (
    scope VARCHAR(20) NOT NULL,
    subject VARCHAR(64) NOT NULL,
    window_start DATETIME NOT NULL,
    count INT UNSIGNED NOT NULL DEFAULT 1,
    PRIMARY KEY (scope, subject, window_start),
    INDEX idx_ai_usage_window (window_start)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- 7. ai_cache: 24-hour cache for normalized AI search filter extractions
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS ai_cache (
    cache_key CHAR(64) PRIMARY KEY,
    filters_json TEXT NOT NULL,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- 8. offers: tracks cash/bargain purchase offers, counters, and dual confirm
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS offers (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    book_id INT UNSIGNED NOT NULL,
    buyer_id INT UNSIGNED NOT NULL,
    seller_id INT UNSIGNED NOT NULL,
    amount DECIMAL(10,2) NOT NULL,
    buyer_last_offer DECIMAL(10,2) NULL DEFAULT NULL,
    seller_last_offer DECIMAL(10,2) NULL DEFAULT NULL,
    last_offer_by ENUM('buyer', 'seller') NOT NULL,
    counter_count TINYINT UNSIGNED NOT NULL DEFAULT 0,
    status ENUM('pending', 'accepted', 'declined', 'cancelled', 'completed') NOT NULL DEFAULT 'pending',
    buyer_confirmed TINYINT(1) NOT NULL DEFAULT 0,
    seller_confirmed TINYINT(1) NOT NULL DEFAULT 0,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    completed_at DATETIME NULL DEFAULT NULL,

    INDEX idx_offers_book_status (book_id, status),
    INDEX idx_offers_buyer (buyer_id),
    INDEX idx_offers_seller (seller_id),

    CONSTRAINT fk_offers_book
        FOREIGN KEY (book_id) REFERENCES books(id)
        ON DELETE CASCADE,
    CONSTRAINT fk_offers_buyer
        FOREIGN KEY (buyer_id) REFERENCES users(id)
        ON DELETE CASCADE,
    CONSTRAINT fk_offers_seller
        FOREIGN KEY (seller_id) REFERENCES users(id)
        ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- 9. offer_messages: negotiation notes tied to an offer thread
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS offer_messages (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    offer_id INT UNSIGNED NOT NULL,
    sender_id INT UNSIGNED NOT NULL,
    body VARCHAR(500) NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,

    INDEX idx_offer_messages_offer_id (offer_id, id),

    CONSTRAINT fk_offer_messages_offer
        FOREIGN KEY (offer_id) REFERENCES offers(id)
        ON DELETE CASCADE,
    CONSTRAINT fk_offer_messages_sender
        FOREIGN KEY (sender_id) REFERENCES users(id)
        ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- 10. reviews: post-completion ratings & comments for swaps and offers
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS reviews (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    reviewer_id INT UNSIGNED NOT NULL,
    reviewee_id INT UNSIGNED NOT NULL,
    source_type ENUM('swap', 'offer') NOT NULL,
    source_id INT UNSIGNED NOT NULL,
    rating TINYINT UNSIGNED NOT NULL,
    comment VARCHAR(300) NULL DEFAULT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,

    UNIQUE KEY uniq_review_per_tx (reviewer_id, source_type, source_id),
    INDEX idx_reviews_reviewee (reviewee_id, id),

    CONSTRAINT fk_reviews_reviewer
        FOREIGN KEY (reviewer_id) REFERENCES users(id)
        ON DELETE CASCADE,
    CONSTRAINT fk_reviews_reviewee
        FOREIGN KEY (reviewee_id) REFERENCES users(id)
        ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- 11. wishlist: accepted offers queued for buyer purchase
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS wishlist (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NOT NULL,
    book_id INT UNSIGNED NOT NULL,
    offer_id INT UNSIGNED NULL DEFAULT NULL,
    status ENUM('pending_purchase', 'purchased', 'cancelled') NOT NULL DEFAULT 'pending_purchase',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,

    UNIQUE KEY uniq_wishlist_offer (offer_id),
    INDEX idx_wishlist_user_status (user_id, status),
    INDEX idx_wishlist_book_id (book_id),

    CONSTRAINT fk_wishlist_user
        FOREIGN KEY (user_id) REFERENCES users(id)
        ON DELETE CASCADE,
    CONSTRAINT fk_wishlist_book
        FOREIGN KEY (book_id) REFERENCES books(id)
        ON DELETE CASCADE,
    CONSTRAINT fk_wishlist_offer
        FOREIGN KEY (offer_id) REFERENCES offers(id)
        ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- 12. orders: checkout & payment records created from wishlist purchases
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS orders (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    wishlist_id INT UNSIGNED NULL DEFAULT NULL,
    buyer_id INT UNSIGNED NOT NULL,
    seller_id INT UNSIGNED NOT NULL,
    book_id INT UNSIGNED NOT NULL,
    amount DECIMAL(10, 2) NOT NULL,
    payment_method ENUM('cash_on_meetup', 'bkash_manual', 'nagad_manual') NOT NULL,
    payment_reference VARCHAR(100) NULL DEFAULT NULL,
    status ENUM('awaiting_payment', 'paid', 'completed', 'cancelled') NOT NULL DEFAULT 'awaiting_payment',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,

    UNIQUE KEY uniq_orders_wishlist (wishlist_id),
    INDEX idx_orders_buyer_status (buyer_id, status),
    INDEX idx_orders_seller_status (seller_id, status),
    INDEX idx_orders_book_id (book_id),

    CONSTRAINT fk_orders_wishlist
        FOREIGN KEY (wishlist_id) REFERENCES wishlist(id)
        ON DELETE SET NULL,
    CONSTRAINT fk_orders_buyer
        FOREIGN KEY (buyer_id) REFERENCES users(id)
        ON DELETE CASCADE,
    CONSTRAINT fk_orders_seller
        FOREIGN KEY (seller_id) REFERENCES users(id)
        ON DELETE CASCADE,
    CONSTRAINT fk_orders_book
        FOREIGN KEY (book_id) REFERENCES books(id)
        ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- 13. swap_messages: per-swap negotiation & meetup chat messages
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS swap_messages (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    swap_id INT UNSIGNED NOT NULL,
    sender_id INT UNSIGNED NOT NULL,
    message VARCHAR(500) NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,

    INDEX idx_swap_messages_swap_id (swap_id, id),
    INDEX idx_swap_messages_sender_created (sender_id, created_at),

    CONSTRAINT fk_swap_messages_swap
        FOREIGN KEY (swap_id) REFERENCES swap_requests(id)
        ON DELETE CASCADE,
    CONSTRAINT fk_swap_messages_sender
        FOREIGN KEY (sender_id) REFERENCES users(id)
        ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- 14. saved_books: user bookmarks / saved listings
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS saved_books (
    user_id INT UNSIGNED NOT NULL,
    book_id INT UNSIGNED NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,

    PRIMARY KEY (user_id, book_id),
    INDEX idx_saved_books_book_id (book_id),

    CONSTRAINT fk_saved_books_user
        FOREIGN KEY (user_id) REFERENCES users(id)
        ON DELETE CASCADE,
    CONSTRAINT fk_saved_books_book
        FOREIGN KEY (book_id) REFERENCES books(id)
        ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- 15. notifications: in-app actionable event feed for logged-in users
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS notifications (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NOT NULL,
    type VARCHAR(50) NOT NULL,
    message VARCHAR(255) NOT NULL,
    link VARCHAR(255) NOT NULL DEFAULT '',
    is_read TINYINT(1) NOT NULL DEFAULT 0,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,

    INDEX idx_notifications_user_read_id (user_id, is_read, id),

    CONSTRAINT fk_notifications_user
        FOREIGN KEY (user_id) REFERENCES users(id)
        ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- 16. book_images: optional extra gallery images for new book listings
-- ---------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS book_images (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    book_id INT UNSIGNED NOT NULL,
    filename VARCHAR(255) NOT NULL,
    sort_order TINYINT UNSIGNED NOT NULL DEFAULT 0,

    INDEX idx_book_images_book_sort (book_id, sort_order, id),

    CONSTRAINT fk_book_images_book
        FOREIGN KEY (book_id) REFERENCES books(id)
        ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------------
-- 17. Idempotent upgrade: add users.google_id for Google OAuth sign-in
-- ---------------------------------------------------------------------------
SET @has_google_id := (
    SELECT COUNT(*)
    FROM INFORMATION_SCHEMA.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME = 'users'
      AND COLUMN_NAME = 'google_id'
);
SET @sql_add_google_id := IF(
    @has_google_id = 0,
    'ALTER TABLE users ADD COLUMN google_id VARCHAR(255) NULL UNIQUE AFTER email',
    'SELECT 1'
);
PREPARE stmt_add_google_id FROM @sql_add_google_id;
EXECUTE stmt_add_google_id;
DEALLOCATE PREPARE stmt_add_google_id;
