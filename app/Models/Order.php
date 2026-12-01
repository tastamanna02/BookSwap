<?php
/**
 * Order & Wishlist Model
 *
 * Manages buyer wishlist items created from accepted offers, order placement
 * (Cash on meetup / manual bKash / manual Nagad), and seller order completion.
 */

declare(strict_types=1);

class Order
{
    public const PAYMENT_METHODS = ['cash_on_meetup', 'bkash_manual', 'nagad_manual'];

    /**
     * Human-readable labels for payment methods.
     */
    public static function paymentMethodLabel(string $method): string
    {
        return match ($method) {
            'cash_on_meetup' => 'Cash on meetup',
            'bkash_manual'   => 'bKash (manual)',
            'nagad_manual'   => 'Nagad (manual)',
            default          => ucfirst(str_replace('_', ' ', $method)),
        };
    }

    /**
     * Fetch all wishlist items for a user with book, seller, offer, and order details.
     */
    public static function wishlistForUser(int $userId): array
    {
        $stmt = Database::pdo()->prepare(
            "SELECT w.*,
                    b.title AS book_title,
                    b.author AS book_author,
                    b.image AS cover_image,
                    b.price AS book_price,
                    b.status AS book_status,
                    u.name AS seller_name,
                    o.amount AS offer_amount,
                    o.status AS offer_status,
                    ord.id AS order_id,
                    ord.payment_method,
                    ord.payment_reference,
                    ord.status AS order_status
             FROM wishlist w
             JOIN books b ON b.id = w.book_id
             JOIN users u ON u.id = b.owner_id
             LEFT JOIN offers o ON o.id = w.offer_id
             LEFT JOIN orders ord ON ord.wishlist_id = w.id
             WHERE w.user_id = ?
             ORDER BY
                 CASE w.status
                     WHEN 'pending_purchase' THEN 0
                     WHEN 'purchased' THEN 1
                     ELSE 2
                 END,
                 w.id DESC"
        );
        $stmt->execute([$userId]);
        return $stmt->fetchAll();
    }

    /**
     * Count pending_purchase wishlist items for a user.
     */
    public static function pendingWishlistCount(int $userId): int
    {
        $stmt = Database::pdo()->prepare(
            "SELECT COUNT(*) FROM wishlist WHERE user_id = ? AND status = 'pending_purchase'"
        );
        $stmt->execute([$userId]);
        return (int) $stmt->fetchColumn();
    }

    /**
     * Fetch active orders for a seller's books awaiting handover or completion.
     */
    public static function pendingForSeller(int $sellerId): array
    {
        $stmt = Database::pdo()->prepare(
            "SELECT o.*,
                    b.title AS book_title,
                    b.author AS book_author,
                    u.name AS buyer_name,
                    u.phone AS buyer_phone
             FROM orders o
             JOIN books b ON b.id = o.book_id
             JOIN users u ON u.id = o.buyer_id
             WHERE o.seller_id = ?
               AND o.status IN ('awaiting_payment', 'paid')
             ORDER BY o.id DESC"
        );
        $stmt->execute([$sellerId]);
        return $stmt->fetchAll();
    }

    /**
     * Place an order from a pending_purchase wishlist item.
     *
     * @return array{0: bool, 1: string, 2: ?array}
     */
    public static function createFromWishlist(
        int $buyerId,
        int $wishlistId,
        string $paymentMethod,
        ?string $paymentReference = null
    ): array {
        if ($wishlistId <= 0) {
            return [false, 'Invalid wishlist item.', null];
        }

        if (!in_array($paymentMethod, self::PAYMENT_METHODS, true)) {
            return [false, 'Please select a valid payment method.', null];
        }

        $cleanRef = $paymentReference !== null ? trim($paymentReference) : '';
        if ($paymentMethod === 'cash_on_meetup') {
            $cleanRef = null;
        } else {
            if ($cleanRef === '') {
                return [false, 'Please enter your Transaction ID for ' . self::paymentMethodLabel($paymentMethod) . '.', null];
            }
            $refLen = function_exists('mb_strlen') ? mb_strlen($cleanRef) : strlen($cleanRef);
            if ($refLen < 3 || $refLen > 100) {
                return [false, 'Transaction ID must be between 3 and 100 characters.', null];
            }
        }

        $payload = null;
        [$ok, $msg] = Database::transaction(static function (PDO $pdo) use (
            $buyerId,
            $wishlistId,
            $paymentMethod,
            $cleanRef,
            &$payload
        ): array {
            $wStmt = $pdo->prepare(
                "SELECT w.*,
                        o.buyer_id AS offer_buyer_id,
                        o.seller_id AS offer_seller_id,
                        o.amount AS offer_amount,
                        o.status AS offer_status
                 FROM wishlist w
                 LEFT JOIN offers o ON o.id = w.offer_id
                 WHERE w.id = ?
                 FOR UPDATE"
            );
            $wStmt->execute([$wishlistId]);
            $wish = $wStmt->fetch();

            if (!$wish || (int) $wish['user_id'] !== $buyerId) {
                throw new RuntimeException('Wishlist item not found.');
            }
            if ($wish['status'] !== 'pending_purchase') {
                throw new RuntimeException('This wishlist item is no longer pending purchase.');
            }

            $bookId = (int) $wish['book_id'];
            $bStmt = $pdo->prepare('SELECT id, owner_id, status, price FROM books WHERE id = ? FOR UPDATE');
            $bStmt->execute([$bookId]);
            $book = $bStmt->fetch();

            if (!$book) {
                throw new RuntimeException('This book no longer exists.');
            }

            $sellerId = (int) $book['owner_id'];
            if ($sellerId === $buyerId) {
                throw new RuntimeException('You cannot buy your own book.');
            }

            if (in_array($book['status'], ['sold', 'unlisted'], true)) {
                throw new RuntimeException('This book is no longer available for purchase.');
            }

            if ($book['status'] === 'reserved') {
                $isReservedForBuyer = (int) ($wish['offer_id'] ?? 0) > 0
                    && ($wish['offer_status'] ?? '') === 'accepted'
                    && (int) ($wish['offer_buyer_id'] ?? 0) === $buyerId;
                if (!$isReservedForBuyer) {
                    throw new RuntimeException('This book is already reserved for another buyer.');
                }
            }

            // Prevent duplicate orders on the same wishlist item or active orders on the book
            $dupWish = $pdo->prepare('SELECT id FROM orders WHERE wishlist_id = ? FOR UPDATE');
            $dupWish->execute([$wishlistId]);
            if ($dupWish->fetch()) {
                throw new RuntimeException('An order has already been placed for this item.');
            }

            $dupBook = $pdo->prepare(
                "SELECT id FROM orders
                 WHERE book_id = ? AND status IN ('awaiting_payment', 'paid', 'completed')
                 FOR UPDATE"
            );
            $dupBook->execute([$bookId]);
            if ($dupBook->fetch()) {
                throw new RuntimeException('This book already has an active or completed order.');
            }

            $amount = $wish['offer_amount'] !== null
                ? (float) $wish['offer_amount']
                : (float) ($book['price'] ?? 0);
            if ($amount <= 0) {
                throw new RuntimeException('Unable to determine a valid order amount.');
            }

            $orderStatus = ($paymentMethod === 'cash_on_meetup') ? 'awaiting_payment' : 'paid';

            $ins = $pdo->prepare(
                'INSERT INTO orders
                 (wishlist_id, buyer_id, seller_id, book_id, amount, payment_method, payment_reference, status)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
            );
            $ins->execute([
                $wishlistId,
                $buyerId,
                $sellerId,
                $bookId,
                number_format($amount, 2, '.', ''),
                $paymentMethod,
                $cleanRef,
                $orderStatus,
            ]);
            $orderId = (int) $pdo->lastInsertId();

            $pdo->prepare("UPDATE wishlist SET status = 'purchased' WHERE id = ?")
                ->execute([$wishlistId]);

            $pdo->prepare("UPDATE books SET status = 'reserved' WHERE id = ?")
                ->execute([$bookId]);

            // Ensure any other pending offers/swaps on this book are closed
            $offerId = (int) ($wish['offer_id'] ?? 0);
            $pdo->prepare(
                "UPDATE offers SET status = 'declined'
                 WHERE book_id = ? AND id <> ? AND status = 'pending'"
            )->execute([$bookId, $offerId]);

            $pdo->prepare(
                "UPDATE swap_requests SET status = 'declined'
                 WHERE status = 'pending' AND (requested_book_id = :b1 OR offered_book_id = :b2)"
            )->execute([':b1' => $bookId, ':b2' => $bookId]);

            $payload = [
                'order_id' => $orderId,
                'status'   => $orderStatus,
            ];

            return [true, 'Order placed — coordinate the handover with the seller.'];
        });

        return [$ok, $msg, $payload];
    }

    /**
     * Mark an active order as completed by the seller and transfer book ownership.
     *
     * @return array{0: bool, 1: string}
     */
    public static function complete(int $sellerId, int $orderId): array
    {
        if ($orderId <= 0) {
            return [false, 'Invalid order ID.'];
        }

        return Database::transaction(static function (PDO $pdo) use ($sellerId, $orderId): array {
            $stmt = $pdo->prepare('SELECT * FROM orders WHERE id = ? FOR UPDATE');
            $stmt->execute([$orderId]);
            $order = $stmt->fetch();

            if (!$order || (int) $order['seller_id'] !== $sellerId) {
                throw new RuntimeException('Order not found.');
            }

            if (!in_array($order['status'], ['awaiting_payment', 'paid'], true)) {
                throw new RuntimeException('Only active orders can be marked as completed.');
            }

            $bookId = (int) $order['book_id'];
            $buyerId = (int) $order['buyer_id'];

            $bStmt = $pdo->prepare('SELECT id, owner_id, status FROM books WHERE id = ? FOR UPDATE');
            $bStmt->execute([$bookId]);
            if (!$bStmt->fetch()) {
                throw new RuntimeException('The book for this order no longer exists.');
            }

            $pdo->prepare("UPDATE orders SET status = 'completed' WHERE id = ?")
                ->execute([$orderId]);

            $pdo->prepare(
                "UPDATE books
                 SET status = 'unlisted',
                     owner_id = ?,
                     price = NULL,
                     price_type = 'fixed'
                 WHERE id = ?"
            )->execute([$buyerId, $bookId]);

            // Sync linked offer if present so post-completion reviews remain consistent
            if (!empty($order['wishlist_id'])) {
                $wStmt = $pdo->prepare('SELECT offer_id FROM wishlist WHERE id = ?');
                $wStmt->execute([(int) $order['wishlist_id']]);
                $offerId = (int) $wStmt->fetchColumn();
                if ($offerId > 0) {
                    $pdo->prepare(
                        "UPDATE offers
                         SET status = 'completed',
                             buyer_confirmed = 1,
                             seller_confirmed = 1,
                             completed_at = COALESCE(completed_at, NOW())
                         WHERE id = ? AND status = 'accepted'"
                    )->execute([$offerId]);
                }
            }

            return [true, 'Order marked as completed! Book ownership has been transferred.'];
        });
    }
}
