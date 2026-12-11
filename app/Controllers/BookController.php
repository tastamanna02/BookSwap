<?php
/**
 * Book Controller
 *
 * Handles book detail rendering for book.php?id=...
 */

declare(strict_types=1);

class BookController extends Controller
{
    /**
     * Display a single book's details, buy/offer panel, and swap options.
     */
    public function show(): void
    {
        $bookId = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
        if ($bookId === false || $bookId === null || $bookId <= 0) {
            show_404();
        }

        $book = Book::find($bookId);
        if ($book === null) {
            show_404();
        }

        $currentUserId = Auth::id();
        $isOwner = ($currentUserId !== null && (int) $book['owner_id'] === $currentUserId);
        $isAvailable = ($book['status'] === 'available');
        $formattedPrice = Book::formatPrice($book['price'] ?? null);

        $openOfferId = ($currentUserId !== null && !$isOwner && $isAvailable && $formattedPrice !== null)
            ? Offer::openOfferIdForBuyer($currentUserId, $bookId)
            : null;

        $myAvailableBooks = ($currentUserId !== null && !$isOwner && $isAvailable)
            ? Book::byOwner($currentUserId, true)
            : [];

        $listedDate = date('M j, Y', strtotime((string) $book['created_at']));
        $ownerRating = Review::summaryForUser((int) $book['owner_id']);

        $galleryImages = [];
        if (!empty($book['image'])) {
            $galleryImages[] = (string) $book['image'];
        }
        foreach (Book::imagesForBook($bookId) as $extraImg) {
            if ($extraImg !== '' && !in_array($extraImg, $galleryImages, true)) {
                $galleryImages[] = $extraImg;
            }
        }

        $this->view('book-show', [
            'book'             => $book,
            'currentUserId'    => $currentUserId,
            'isOwner'          => $isOwner,
            'isAvailable'      => $isAvailable,
            'formattedPrice'   => $formattedPrice,
            'openOfferId'      => $openOfferId,
            'myAvailableBooks' => $myAvailableBooks,
            'listedDate'       => $listedDate,
            'ownerRating'      => $ownerRating,
            'galleryImages'    => $galleryImages,
            'title'            => $book['title'],
            'pageScripts'      => ['assets/js/book.js', 'assets/js/buy.js'],
        ]);
    }
}
