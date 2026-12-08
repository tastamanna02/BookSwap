<?php
/**
 * Offer Model
 *
 * Manages cash/bargain purchase offers on priced books inside atomic MySQL
 * transactions with FOR UPDATE row locks:
 * pending (buyer/seller counters via last_offer_by) -> accepted (reserves book,
 * declines competing offers & swaps) -> completed (dual confirm marks book 'sold'
 * and transfers ownership), or declined / cancelled.
 */

declare(strict_types=1);

final class Offer
{
    private const MAX_PRICE = 9999999.99;
    private const MAX_OFFERS_PER_BOOK = 5;
    private const MAX_COUNTERS = 6;

    /**
     * Validate a positive decimal amount with at most 2 decimal places.
     *
     * @param mixed $rawAmount
     * @throws RuntimeException
     */
    public static function validateAmount($rawAmount): string
    {
        if (!is_scalar($rawAmount) || is_bool($rawAmount)) {
            throw new RuntimeException('Please enter a valid offer amount.');
        }

        $str = trim((string) $rawAmount);
        if ($str === '' || !preg_match('/^(?:\d+(?:\.\d{1,2})?|\.\d{1,2})$/', $str)) {
            throw new RuntimeException('Offer amount must be a valid number with at most 2 decimal places.');
        }

        $val = (float) $str;
        if (!is_finite($val) || $val <= 0 || $val > self::MAX_PRICE) {
            throw new RuntimeException('Offer amount must be greater than 0 and at most 9999999.99.');
        }

        return number_format($val, 2, '.', '');
    }

    /**
     * Create a new 'pending' purchase offer for a priced, available book.
     *
     * @param mixed $amount
     * @return array{0: bool, 1: string}
     */
    public static function create(int $buyerId, int $bookId, $amount, ?string $message = null): array
    {
        return Database::transaction(static function (PDO $pdo) use ($buyerId, $bookId, $amount, $message): array {
            if ($bookId <= 0) {
                throw new RuntimeException('Please select a valid book.');
            }

            $book = self::lockBook($pdo, $bookId);
            if ($book === null) {
                throw new RuntimeException('Book not found.');
            }

            if ($book['status'] !== 'available') {
                throw new RuntimeException('This book is no longer available.');
            }

            if ($book['price'] === null || (float) $book['price'] <= 0) {
                throw new RuntimeException('This book is swap-only and does not accept cash offers.');
            }

            $sellerId = (int) $book['owner_id'];
            if ($sellerId === $buyerId) {
                throw new RuntimeException('You cannot make an offer on your own book.');
            }

            $asking = (float) $book['price'];
            if ($book['price_type'] === 'fixed') {
                $finalAmount = number_format($asking, 2, '.', '');
            } else {
                $finalAmount = self::validateAmount($amount);
                if ((float) $finalAmount > $asking) {
                    throw new RuntimeException('Offer amount cannot exceed the asking price.');
                }
            }

            // Enforce max 5 non-cancelled offers per buyer per book
            $countStmt = $pdo->prepare(
                "SELECT COUNT(*)
                 FROM offers
                 WHERE book_id = ? AND buyer_id = ? AND status <> 'cancelled'"
            );
            $countStmt->execute([$bookId, $buyerId]);
            if ((int) $countStmt->fetchColumn() >= self::MAX_OFFERS_PER_BOOK) {
                throw new RuntimeException('You have reached the maximum of 5 offers for this book.');
            }

            // Prevent a second pending offer by the same buyer on the same book
            $dupStmt = $pdo->prepare(
                "SELECT id
                 FROM offers
                 WHERE book_id = ? AND buyer_id = ? AND status = 'pending'
                 LIMIT 1"
            );
            $dupStmt->execute([$bookId, $buyerId]);
            if ($dupStmt->fetchColumn() !== false) {
                throw new RuntimeException('You already have a pending offer for this book.');
            }

            $insert = $pdo->prepare(
                "INSERT INTO offers
                 (book_id, buyer_id, seller_id, amount, buyer_last_offer, last_offer_by, counter_count, status)
                 VALUES (?, ?, ?, ?, ?, 'buyer', 0, 'pending')"
            );
            $insert->execute([$bookId, $buyerId, $sellerId, $finalAmount, $finalAmount]);
            $offerId = (int) $pdo->lastInsertId();

            $cleanMsg = $message !== null ? mb_substr(trim($message), 0, 500, 'UTF-8') : '';
            if ($cleanMsg !== '') {
                $msgStmt = $pdo->prepare(
                    'INSERT INTO offer_messages (offer_id, sender_id, body)
                     VALUES (?, ?, ?)'
                );
                $msgStmt->execute([$offerId, $buyerId, $cleanMsg]);
            }

            return [true, 'Offer sent! You can track it on your offers page.'];
        });
    }

    /**
     * Transition an offer (accept, decline, counter, cancel, confirm) atomically.
     *
     * @param mixed $amount
     * @return array{0: bool, 1: string}
     */
    public static function respond(int $offerId, int $userId, string $action, $amount = null): array
    {
        return Database::transaction(static function (PDO $pdo) use ($offerId, $userId, $action, $amount): array {
            if ($offerId <= 0) {
                throw new RuntimeException('Invalid offer.');
            }

            $stmt = $pdo->prepare('SELECT * FROM offers WHERE id = ? FOR UPDATE');
            $stmt->execute([$offerId]);
            $offer = $stmt->fetch();

            if ($offer === false) {
                throw new RuntimeException('Offer not found.');
            }

            $buyerId  = (int) $offer['buyer_id'];
            $sellerId = (int) $offer['seller_id'];
            $isBuyer  = ($buyerId === $userId);
            $isSeller = ($sellerId === $userId);

            if (!$isBuyer && !$isSeller) {
                throw new RuntimeException('You do not have permission to modify this offer.');
            }

            $actorRole = $isBuyer ? 'buyer' : 'seller';
            $bookId    = (int) $offer['book_id'];
            $msg       = '';

            if ($action === 'accept') {
                if ($offer['status'] !== 'pending') {
                    throw new RuntimeException('Only pending offers can be accepted.');
                }
                if ($offer['last_offer_by'] === $actorRole) {
                    throw new RuntimeException('Waiting for the other party to respond to your offer.');
                }

                $book = self::lockBook($pdo, $bookId);
                if ($book === null) {
                    throw new RuntimeException('The book for this offer no longer exists.');
                }
                if ($book['status'] !== 'available') {
                    throw new RuntimeException('This book is no longer available.');
                }

                $pdo->prepare("UPDATE books SET status = 'reserved' WHERE id = ?")->execute([$bookId]);
                $pdo->prepare("UPDATE offers SET status = 'accepted' WHERE id = ?")->execute([$offerId]);

                // Queue accepted purchase offer in buyer's wishlist (no duplicate per offer)
                $pdo->prepare(
                    "INSERT INTO wishlist (user_id, book_id, offer_id, status)
                     SELECT ?, ?, ?, 'pending_purchase'
                     WHERE NOT EXISTS (SELECT 1 FROM wishlist WHERE offer_id = ?)"
                )->execute([$buyerId, $bookId, $offerId, $offerId]);

                // Decline all other pending offers on this book
                $pdo->prepare(
                    "UPDATE offers
                     SET status = 'declined'
                     WHERE book_id = ? AND id <> ? AND status = 'pending'"
                )->execute([$bookId, $offerId]);

                // Auto-decline any pending swap requests involving this book
                $pdo->prepare(
                    "UPDATE swap_requests
                     SET status = 'declined'
                     WHERE status = 'pending'
                       AND (requested_book_id = :b1 OR offered_book_id = :b2)"
                )->execute([':b1' => $bookId, ':b2' => $bookId]);

                Notification::push(
                    $pdo,
                    $buyerId,
                    'offer_accepted',
                    'Your offer on "' . (string) ($book['title'] ?? 'a book') . '" was accepted!',
                    'offers.php'
                );

                $msg = 'Offer accepted! Both buyer and seller must confirm once the handoff is complete.';
            } elseif ($action === 'decline') {
                if ($offer['status'] !== 'pending') {
                    throw new RuntimeException('Only pending offers can be declined.');
                }
                if ($offer['last_offer_by'] === $actorRole) {
                    throw new RuntimeException('You cannot decline your own last offer; cancel it instead.');
                }

                $pdo->prepare("UPDATE offers SET status = 'declined' WHERE id = ?")->execute([$offerId]);
                $msg = 'Offer declined.';
            } elseif ($action === 'counter') {
                if ($offer['status'] !== 'pending') {
                    throw new RuntimeException('Only pending offers can be countered.');
                }
                if ($offer['last_offer_by'] === $actorRole) {
                    throw new RuntimeException('Wait for the other party before sending another counter.');
                }
                if ((int) ($offer['counter_count'] ?? 0) >= self::MAX_COUNTERS) {
                    throw new RuntimeException('Maximum of 6 counter-offers reached for this negotiation. Please accept or decline.');
                }

                $book = self::lockBook($pdo, $bookId);
                if ($book === null || $book['status'] !== 'available') {
                    throw new RuntimeException('This book is no longer available for negotiation.');
                }
                if ($book['price'] === null || $book['price_type'] !== 'bargaining') {
                    throw new RuntimeException('Fixed-price books cannot be countered.');
                }

                $counterStr = self::validateAmount($amount);
                $counterVal = (float) $counterStr;
                $asking     = (float) $book['price'];
                $buyerLast  = $offer['buyer_last_offer'] !== null
                    ? (float) $offer['buyer_last_offer']
                    : (float) $offer['amount'];
                $sellerLast = $offer['seller_last_offer'] !== null
                    ? (float) $offer['seller_last_offer']
                    : $asking;

                if ($actorRole === 'seller') {
                    if ($counterVal < $buyerLast || $counterVal > $asking) {
                        throw new RuntimeException(
                            sprintf(
                                'Seller counter must be between Tk %s and Tk %s.',
                                Book::formatPrice($buyerLast) ?? number_format($buyerLast, 2),
                                Book::formatPrice($asking) ?? number_format($asking, 2)
                            )
                        );
                    }

                    $pdo->prepare(
                        'UPDATE offers
                         SET amount = ?, seller_last_offer = ?, last_offer_by = ?, counter_count = counter_count + 1
                         WHERE id = ?'
                    )->execute([$counterStr, $counterStr, 'seller', $offerId]);
                } else {
                    if ($counterVal < $buyerLast || $counterVal > $sellerLast) {
                        throw new RuntimeException(
                            sprintf(
                                'Your counter must be between Tk %s and Tk %s.',
                                Book::formatPrice($buyerLast) ?? number_format($buyerLast, 2),
                                Book::formatPrice($sellerLast) ?? number_format($sellerLast, 2)
                            )
                        );
                    }

                    $pdo->prepare(
                        'UPDATE offers
                         SET amount = ?, buyer_last_offer = ?, last_offer_by = ?, counter_count = counter_count + 1
                         WHERE id = ?'
                    )->execute([$counterStr, $counterStr, 'buyer', $offerId]);
                }

                $otherUserId = $isBuyer ? $sellerId : $buyerId;
                Notification::push(
                    $pdo,
                    $otherUserId,
                    'offer_countered',
                    'New counter-offer of Tk ' . $counterStr . ' on "' . (string) ($book['title'] ?? 'a book') . '".',
                    'offers.php'
                );

                $msg = 'Counter offer sent!';
            } elseif ($action === 'cancel') {
                if ($offer['status'] === 'pending') {
                    if (!$isBuyer) {
                        throw new RuntimeException('Only the buyer can cancel a pending offer.');
                    }
                    $pdo->prepare("UPDATE offers SET status = 'cancelled' WHERE id = ?")->execute([$offerId]);
                    $msg = 'Offer cancelled.';
                } elseif ($offer['status'] === 'accepted') {
                    self::lockBook($pdo, $bookId);
                    $pdo->prepare("UPDATE books SET status = 'available' WHERE id = ?")->execute([$bookId]);
                    $pdo->prepare("UPDATE offers SET status = 'cancelled' WHERE id = ?")->execute([$offerId]);
                    $pdo->prepare(
                        "UPDATE wishlist SET status = 'cancelled'
                         WHERE offer_id = ? AND status = 'pending_purchase'"
                    )->execute([$offerId]);
                    $msg = 'Accepted offer cancelled. The book is available again.';
                } else {
                    throw new RuntimeException('This offer can no longer be cancelled.');
                }
            } elseif ($action === 'confirm') {
                if ($offer['status'] !== 'accepted') {
                    throw new RuntimeException('Only accepted offers can be confirmed.');
                }

                $buyerConfirmed  = (int) $offer['buyer_confirmed'];
                $sellerConfirmed = (int) $offer['seller_confirmed'];

                if ($isBuyer) {
                    if ($buyerConfirmed === 1) {
                        throw new RuntimeException('You have already confirmed this purchase.');
                    }
                    $buyerConfirmed = 1;
                    $pdo->prepare('UPDATE offers SET buyer_confirmed = 1 WHERE id = ?')->execute([$offerId]);
                } else {
                    if ($sellerConfirmed === 1) {
                        throw new RuntimeException('You have already confirmed this sale.');
                    }
                    $sellerConfirmed = 1;
                    $pdo->prepare('UPDATE offers SET seller_confirmed = 1 WHERE id = ?')->execute([$offerId]);
                }

                if ($buyerConfirmed === 1 && $sellerConfirmed === 1) {
                    self::lockBook($pdo, $bookId);
                    $pdo->prepare(
                        "UPDATE books
                         SET status = 'unlisted',
                             owner_id = ?,
                             price = NULL,
                             price_type = 'fixed'
                         WHERE id = ?"
                    )->execute([$buyerId, $bookId]);

                    $pdo->prepare(
                        "UPDATE offers
                         SET status = 'completed', completed_at = NOW()
                         WHERE id = ?"
                    )->execute([$offerId]);

                    $msg = 'Purchase completed! Book ownership has been transferred.';
                } else {
                    $msg = 'Waiting for the other person to confirm.';
                }
            } else {
                throw new RuntimeException('Invalid offer action.');
            }

            return [true, $msg];
        });
    }

    /**
     * List all offers involving a user (with book title, asking price, and names), newest first.
     */
    public static function forUser(int $userId): array
    {
        $pdo = Database::pdo();
        $stmt = $pdo->prepare(
            "SELECT o.*,
                    b.title AS book_title,
                    b.image AS book_image,
                    b.price AS asking_price,
                    b.price_type,
                    buyer.name AS buyer_name,
                    seller.name AS seller_name,
                    CASE WHEN o.status = 'accepted' THEN buyer.email ELSE NULL END AS buyer_email,
                    CASE WHEN o.status = 'accepted' THEN buyer.phone ELSE NULL END AS buyer_phone,
                    CASE WHEN o.status = 'accepted' THEN seller.email ELSE NULL END AS seller_email,
                    CASE WHEN o.status = 'accepted' THEN seller.phone ELSE NULL END AS seller_phone
             FROM offers o
             INNER JOIN books b ON o.book_id = b.id
             INNER JOIN users buyer ON o.buyer_id = buyer.id
             INNER JOIN users seller ON o.seller_id = seller.id
             WHERE o.buyer_id = :u1 OR o.seller_id = :u2
             ORDER BY o.created_at DESC, o.id DESC"
        );
        $stmt->execute([':u1' => $userId, ':u2' => $userId]);

        return $stmt->fetchAll();
    }

    /**
     * Count pending offers where the given user is the seller.
     */
    public static function pendingForSeller(int $userId): int
    {
        $pdo = Database::pdo();
        $stmt = $pdo->prepare(
            "SELECT COUNT(*)
             FROM offers
             WHERE seller_id = ? AND status = 'pending'"
        );
        $stmt->execute([$userId]);

        return (int) $stmt->fetchColumn();
    }

    /**
     * Count pending offers currently waiting on the given user's reply (for navbar badge).
     */
    public static function awaitingMyReply(int $userId): int
    {
        $pdo = Database::pdo();
        $stmt = $pdo->prepare(
            "SELECT COUNT(*)
             FROM offers
             WHERE status = 'pending'
               AND (
                   (seller_id = :u1 AND last_offer_by = 'buyer')
                   OR (buyer_id = :u2 AND last_offer_by = 'seller')
               )"
        );
        $stmt->execute([':u1' => $userId, ':u2' => $userId]);

        return (int) $stmt->fetchColumn();
    }

    /**
     * Return the ID of an open ('pending' or 'accepted') offer by $buyerId on $bookId, or null.
     */
    public static function openOfferIdForBuyer(int $buyerId, int $bookId): ?int
    {
        $pdo = Database::pdo();
        $stmt = $pdo->prepare(
            "SELECT id
             FROM offers
             WHERE buyer_id = ? AND book_id = ? AND status IN ('pending', 'accepted')
             ORDER BY id DESC
             LIMIT 1"
        );
        $stmt->execute([$buyerId, $bookId]);
        $val = $stmt->fetchColumn();

        return $val !== false ? (int) $val : null;
    }

    /**
     * Return true if the book has any 'pending' or 'accepted' offer.
     */
    public static function bookHasOpenOffer(int $bookId): bool
    {
        $pdo = Database::pdo();
        $stmt = $pdo->prepare(
            "SELECT 1
             FROM offers
             WHERE book_id = ? AND status IN ('pending', 'accepted')
             LIMIT 1"
        );
        $stmt->execute([$bookId]);

        return $stmt->fetchColumn() !== false;
    }

    /**
     * Return true if the book is currently part of an 'accepted' offer.
     */
    public static function bookInActiveOffer(int $bookId): bool
    {
        $pdo = Database::pdo();
        $stmt = $pdo->prepare(
            "SELECT 1
             FROM offers
             WHERE book_id = ? AND status = 'accepted'
             LIMIT 1"
        );
        $stmt->execute([$bookId]);

        return $stmt->fetchColumn() !== false;
    }

    /**
     * Lock a single book row FOR UPDATE inside an open transaction.
     */
    private static function lockBook(PDO $pdo, int $bookId): ?array
    {
        $stmt = $pdo->prepare(
            'SELECT id, owner_id, title, status, price, price_type
             FROM books
             WHERE id = ?
             LIMIT 1
             FOR UPDATE'
        );
        $stmt->execute([$bookId]);
        $row = $stmt->fetch();

        return $row !== false ? $row : null;
    }
}
