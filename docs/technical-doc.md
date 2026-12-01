# BookSwap — Technical Documentation

## 1. Architecture Overview
- **Backend:** PHP 8 OOP (`declare(strict_types=1)`, no framework), `app/Core/` + `app/Models/` autoloaded via `app/bootstrap.php`.
- **Database:** MySQL / MariaDB (`InnoDB`, `utf8mb4_unicode_ci`) via `Database::pdo()` and `Database::transaction()`.
- **Frontend:** Bootstrap 5.3.3, Chart.js 4.4.7, vanilla ES6 JS (`Fetch API`, `X-CSRF-Token`, `createElement`/`textContent`).

## 2. Database Schema
- See `sql/schema.sql` and `sql/bookswap.dbml` (9 tables: `users`, `categories`, `books`, `swap_requests`, `ai_usage`, `ai_cache`, `offers`, `offer_messages`, `reviews`).

## 3. API Endpoints
- `GET /api/books.php` — Public paginated search & price/swap-only filtering.
- `POST /api/book_delete.php` — Owner/admin book deletion (blocked during accepted swap/offer).
- `POST /api/swap.php` — Swap lifecycle (`request`, `accept`, `decline`, `cancel`, `confirm`).
- `POST /api/offer.php` — Offer lifecycle (`create`, `accept`, `decline`, `counter`, `cancel`, `confirm`).
- `GET|POST /api/offer-messages.php` — Per-offer negotiation chat (participant-only, 20 msgs/10 min).
- `POST /api/review.php` — Post-completion 1–5 star reviews + admin moderation delete.
- `POST /api/ai-listing.php` — AI book description & category suggestion (15/hr/user, global cap).
- `POST /api/ai-search.php` — AI natural-language search (10/hr/IP, 24h `ai_cache`).
- `GET /api/admin-stats.php` — Admin-only Chart.js analytics JSON.
- `GET /export.php` — Authenticated CSV export (UTF-8 BOM + CSV injection protection).
