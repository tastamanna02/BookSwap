# BookSwap — User Guide

## 1. Getting Started
- Create an account on `signup.php` (choose **Buyer** or **Seller** role, and optionally add your **University**) or log in on `login.php`.
- Optionally add your phone number on `profile.php` (shared only after a swap or offer is accepted).
- Switch between light and dark mode anytime using the theme toggle in the navbar.

## 2. Listing & Managing Books
- Open **+ Add New Book** (`book-form.php`), enter title/author/category/condition, optionally click **Suggest description & category**, set an optional price (`Fixed` or `Bargaining`), and upload **up to 3 cover images** (JPG/PNG/WebP, max 2 MB each).
- Manage your inventory on **More → My Books** (`my-books.php`). Books received from a completed purchase appear as **Unlisted**; click **List this book** to set a price and publish them again.

## 3. Browsing, Searching & Saving Books
- Use keyword search, clickable **category filter pills**, max price, **Swap only**, and **Sort** (`Newest`, `Price: Low to High`, `Price: High to Low`) on `index.php`, or describe what you want in **AI Search** (with clickable example query chips).
- Each book card shows its cover image and the seller's **rating badge** (`★ avg (count)` or `No reviews yet`). Click the **bookmark icon** on any card to save it to **Saved Books** (`saved-books.php`).
- On `book.php`, click thumbnail images to switch views or click the main cover image to open it in a full-size lightbox modal.

## 4. Swapping, Offers, Chat & Wishlist Checkout
- On `book.php`, use **Buy This Book** (instant fixed-price offer or bargaining offer) or **Swap Options** (offer one of your available books).
- Track deals on **Swaps** (`swaps.php`) and **Offers** (`offers.php`), negotiate counters, use **Messages** chat on pending/accepted swaps and offers, meet in a public campus spot, and confirm completion.
- Accepted purchase offers land in **More → Wishlist** (`wishlist.php`) for checkout (`Cash on meetup`, `bKash (manual)`, or `Nagad (manual)` with Transaction ID), and sellers mark orders completed after handover.
- Check the **bell notification dropdown** in the navbar for recent swap, offer, and review updates, and export your history anytime using **Download my history (CSV)**.

## 5. Ratings & Admin Moderation
- Rate peers (1–5 stars + comment) on completed swaps/offers; view ratings on browse cards, `book.php`, and `profile.php`.
- Admins can view analytics charts and moderate books/reviews on **More → Admin** (`admin.php`).
