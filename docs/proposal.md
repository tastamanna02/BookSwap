# BookSwap — Project Proposal

**Course / Project:** BookSwap (Student-to-Student Book Exchange & Marketplace)  
**Tech Stack:** PHP 8 (OOP, no framework), MySQL / MariaDB (PDO, InnoDB), Bootstrap 5.3.3, Chart.js, Vanilla ES6 JavaScript (Fetch API), Apache (XAMPP)

---

## 1. What Problem Does the App Solve?

University and college students buy expensive textbooks and novels every semester, use them for a few months, and then leave them sitting unused on shelves. Meanwhile, incoming students struggle to find affordable copies of the exact same books nearby. Existing solutions—such as general classifieds or informal social-media group posts—lack structured book metadata, clear swap vs. buy workflows, safe negotiation tracking, and reliable transaction state management.

**BookSwap** solves this by giving students a dedicated, campus-friendly web platform to list finished books, trade them one-for-one with peers, or sell and buy them at student-friendly prices with clear in-person handover workflows.

---

## 2. Who Are the Target Users?

- **Student Sellers (`role = 'seller'`):** Students who want to list textbooks or novels they no longer need—either for a one-for-one book swap, a fixed price, or a negotiable ("bargaining") price—and manage incoming requests, counter-offers, and handovers.
- **Student Buyers (`role = 'buyer'`):** Students looking to browse, search, bookmark, and purchase affordable textbooks or fiction from peers, negotiate prices via structured offers and chat, and rate sellers after completion.
- **Platform Administrators (`role = 'admin'`):** Staff or student moderators who monitor platform activity via analytics charts and moderate abusive listings or reviews.

---

## 3. What Features Does It Have?

All features listed below are implemented in the codebase (`README.md`, `AI_LOG.md`, `sql/schema.sql`, and root/API endpoints):

- **Catalog Browse, Filtering, Sorting & Pagination (`index.php`, `api/books.php`):**
  - 300ms debounced search by title or author, 8 category filter chips (`Textbook`, `Fiction`, `Non-fiction`, `Science & Tech`, `Literature`, `Self-help`, `Children`, `Other`), condition/price/swap-only filters, sort options (`newest`, `price_asc`, `price_desc`), skeleton loading cards, and 8-per-page pagination.
- **AI-Assisted Search & Listing Helper (`api/ai-search.php`, `api/ai-listing.php`):**
  - Natural-language AI search with clickable example query chips and 24-hour filter caching (`ai_cache`), plus an AI listing helper on `book-form.php` that suggests descriptions and categories, all guarded by a MySQL-backed hourly/daily rate limiter (`ai_usage`).
- **Book Listings & Multi-Image Uploads (`book-form.php`, `my-books.php`, `book.php`):**
  - Full CRUD for listings with condition tags (`new`, `good`, `fair`, `worn`), `fixed` or `bargaining` pricing in Tk, up to 3 validated cover images (`finfo` + `getimagesize()`, max 2 MB each) stored in `uploads/` and `book_images`, and a Bootstrap modal lightbox on `book.php`.
- **Transactional Book-for-Book Swaps & Swap Chat (`swaps.php`, `api/swap.php`, `api/swap-messages.php`):**
  - Grouped swap management (Incoming, Outgoing, Active, History) backed by InnoDB `SELECT ... FOR UPDATE` row locks, automatic declining of competing pending swaps/offers when accepted, dual confirmation before ownership transfer, and 5-second polled swap chat (`swap_messages`).
- **Buy with Offers, Counter-Offers & Negotiation Chat (`offers.php`, `api/offer.php`, `api/offer-messages.php`):**
  - Direct purchase requests for fixed-price books and turn-based bargaining (`buyer_last_offer`, `seller_last_offer`, up to 6 counters), 5-second polled offer chat (`offer_messages`), contact-detail sharing only after acceptance, and dual confirmation.
- **Wishlist Checkout & In-Person/Manual Orders (`wishlist.php`, `api/order.php`):**
  - Accepted purchase offers land in `wishlist` (`pending_purchase`) and proceed to checkout (`orders`) supporting `cash_on_meetup`, `bkash_manual`, and `nagad_manual` (with transaction reference validation), followed by seller handover completion. Online payment gateways remain out of scope.
- **Saved Books & In-App Notifications (`saved-books.php`, `api/saved.php`, `api/notifications.php`):**
  - Heart/bookmark toggle on browse cards and a polled bell-icon notification dropdown in the navbar for swap, offer, and review events.
- **Post-Transaction Ratings & Reviews (`api/review.php`, `book.php`, `profile.php`):**
  - 1–5 star ratings and optional comments (max 300 chars, one review per participant per completed swap/offer), with owner average rating and review count displayed on browse cards, book detail pages, and user profiles.
- **Accounts, Security & CSV Export (`signup.php`, `login.php`, `profile.php`, `export.php`):**
  - Role selection (`buyer` / `seller`) and optional `university` field at signup, `password_hash()` / `password_verify()`, 5-attempt / 15-minute brute-force lockout, per-session CSRF protection on forms and JSON POSTs, `.htaccess` directory protection, and UTF-8 BOM CSV history export with CSV-injection escaping.
- **Admin Dashboard & Analytics (`admin.php`, `api/admin-stats.php`):**
  - Live summary counters, Chart.js visualizations (8-week completed swaps/offers line chart and books-per-category bar chart), and moderation controls for books and reviews.

---

## 4. What Makes This Project Interesting or Useful?

1. **Real Transactional Integrity Without a Framework:** Instead of relying on an ORM, BookSwap implements atomic state machines in pure OOP PHP and PDO using InnoDB `FOR UPDATE` row locks (ordered by ascending book ID to prevent deadlocks), ensuring two users cannot accept competing swaps or offers on the same book simultaneously.
2. **Practical AI Integration With Cost Controls:** The AI search and listing helper solve real student friction—turning messy natural-language queries like *"cheap software engineering textbook under 500 taka"* into structured filters—while protecting API quotas through 24-hour query caching (`ai_cache`) and atomic MySQL rate limiting (`ai_usage`).
3. **End-to-End Student Exchange Lifecycle:** Rather than stopping at a simple CRUD catalog, BookSwap models the entire campus exchange lifecycle: discovery, bookmarking, bargaining or swapping, in-app chat, meetup/manual payment tracking, dual handover confirmation, and mutual trust via post-transaction reviews.
