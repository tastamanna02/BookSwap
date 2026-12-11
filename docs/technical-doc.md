# BookSwap — Technical Documentation

## 1. Architecture Overview
- **Backend:** PHP 8 OOP (`declare(strict_types=1)`, no framework), `app/Core/` + `app/Models/` autoloaded via `app/bootstrap.php`, shared layout templates in `includes/header.php` and `includes/footer.php`.
- **Database:** MySQL / MariaDB (`InnoDB`, `utf8mb4_unicode_ci`) via `Database::pdo()` and `Database::transaction()`.
- **Frontend:** Bootstrap 5.3.3, Bootstrap Icons, Chart.js 4.4.7, Google Fonts (`Fraunces` + `Public Sans`), warm light/dark CSS custom properties (`assets/css/style.css`) with skeleton loading cards and folded-corner card styling, plus vanilla ES6 JS (`Fetch API`, `X-CSRF-Token`, `createElement`/`textContent`).

## 2. Database Schema
- See `sql/schema.sql`, `sql/bookswap.dbml`, and `docs/db-diagram.png` (15 tables: `users`, `categories`, `books`, `book_images`, `swap_requests`, `swap_messages`, `offers`, `offer_messages`, `reviews`, `wishlist`, `orders`, `saved_books`, `notifications`, `ai_usage`, `ai_cache`).

## 3. API Endpoints
- `GET /api/books.php` — Public paginated search, category/price/swap-only filtering, `sort` (`newest`, `price_asc`, `price_desc`), and owner rating aggregates (`owner_rating_avg`, `owner_rating_count`).
- `POST /api/book_delete.php` — Owner/admin book deletion (blocked during accepted swap/offer).
- `POST /api/swap.php` — Swap lifecycle (`request`, `accept`, `decline`, `cancel`, `confirm`).
- `GET|POST /api/swap-messages.php` — Per-swap negotiation chat (requester/owner only while `pending` or `accepted`, 20 msgs/10 min).
- `POST /api/offer.php` — Offer lifecycle (`create`, `accept`, `decline`, `counter`, `cancel`, `confirm`; queues accepted purchase offers into `wishlist`).
- `GET|POST /api/offer-messages.php` — Per-offer negotiation chat (participant-only, 20 msgs/10 min).
- `POST /api/order.php` — Wishlist checkout (`cash_on_meetup`, `bkash_manual`, `nagad_manual`) and seller handover completion.
- `GET|POST /api/saved.php` — List saved book IDs or toggle bookmarks in `saved_books`.
- `GET|POST /api/notifications.php` — List latest 10 notifications + unread count, or mark one/all as read.
- `POST /api/review.php` — Post-completion 1–5 star reviews + admin moderation delete.
- `POST /api/ai-listing.php` — AI book description & category suggestion (15/hr/user, global cap).
- `POST /api/ai-search.php` — AI natural-language search (10/hr/IP, 24h `ai_cache`).
- `GET /api/admin-stats.php` — Admin-only Chart.js analytics JSON.
- `GET /export.php` — Authenticated CSV export (UTF-8 BOM + CSV injection protection).
