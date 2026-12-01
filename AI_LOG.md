# BookSwap — AI Usage & Engineering Log

Document how AI was used (and where code was written manually without AI) across each major feature.

---

## Feature Checklist

- [x] 1. Login & Lockout *(Sample filled)*
- [x] 2. Profile *(Sample filled — Built WITHOUT AI)*
- [ ] 3. Books CRUD & Cover Uploads
- [ ] 4. Browse, Search, Price Filter & Pagination
- [ ] 5. Book-for-Book Swaps
- [x] 6. Buy with Offers & Counter-Offers *(Sample filled)*
- [ ] 7. Offer Negotiation Chat
- [ ] 8. AI Listing Helper
- [ ] 9. AI Natural-Language Search
- [ ] 10. Rate Limiting & Security Hardening
- [ ] 11. UI Redesign (Bootstrap 5 + Responsive)

---

## 1. Login & Lockout *(Sample Entry)*
- **Prompt used:** *"Fix a timezone mismatch in my PHP/MySQL app: User::recordFailure uses MySQL NOW()/DATE_ADD but User::isLocked uses PHP strtotime()/time()."*
- **What AI gave:** Suggested `date_default_timezone_set('Asia/Dhaka')` in `app/bootstrap.php`, `SET time_zone = '+06:00'` in `Database::pdo()`, and moving the lockout comparison into SQL (`locked_until > NOW()`).
- **What I changed and why:** Kept the SQL-only `is_locked` column precomputed in `User::findByEmail()` so `User::isLocked()` never compares MySQL timestamps against PHP `time()`.
- **Bug I hit & fixed:** A 6-hour offset between XAMPP MySQL (`SYSTEM` timezone) and PHP caused lockouts to expire immediately or last 6 hours too long until both were aligned to `+06:00`.

---

## 2. Profile *(Sample Entry — Built WITHOUT AI)*
- **Built WITHOUT AI:** Implemented manually in `profile.php` and `app/Models/User.php`.
- **What I wrote and why:** Added optional `phone` (`VARCHAR(20) NULL`) with `User::validatePhone()`, display-name editing, and password change using `password_verify()` + `Csrf::check()`.
- **Bug I hit & fixed:** The POST handler initially checked `$_POST['update_name']` while the updated button used `name="update_profile"`, so profile updates silently fell through until both were supported.

---

## 3. Books CRUD & Cover Uploads
- **Prompt used:** *(fill in)*
- **What AI gave:** *(fill in)*
- **What I changed and why:** *(fill in)*
- **Bug I hit & fixed:** *(fill in)*

---

## 4. Browse, Search, Price Filter & Pagination
- **Prompt used:** *(fill in)*
- **What AI gave:** *(fill in)*
- **What I changed and why:** *(fill in)*
- **Bug I hit & fixed:** *(fill in)*

---

## 5. Book-for-Book Swaps
- **Prompt used:** *(fill in)*
- **What AI gave:** *(fill in)*
- **What I changed and why:** *(fill in)*
- **Bug I hit & fixed:** *(fill in)*

---

## 6. Buy with Offers & Counter-Offers *(Sample Entry)*
- **Prompt used:** *"Add a buy-with-offers workflow with fixed/bargaining prices, counter-offers, dual confirmation, and FOR UPDATE locks."*
- **What AI gave:** Created `offers` table, `Offer::create()`, `Offer::respond()`, `api/offer.php`, `offers.php`, and `assets/js/offers.js`.
- **What I changed and why:**
  1. Added `buyer_last_offer`, `seller_last_offer`, and `counter_count` (max 6 counters) so buyers cannot drop below their own earlier offer.
  2. Changed completed offer book status from `'sold'` to `'unlisted'` (clearing `price = NULL`) so the new owner can edit and re-list the book later.
- **Bug I hit & fixed:** Initially `api/book_delete.php` only checked `Swap::bookInActiveSwap()`, allowing deletion of books with an accepted offer; added `Offer::bookInActiveOffer()` to block it.

---

## 7. Offer Negotiation Chat
- **Prompt used:** *(fill in)*
- **What AI gave:** *(fill in)*
- **What I changed and why:** *(fill in)*
- **Bug I hit & fixed:** *(fill in)*

---

## 8. AI Listing Helper
- **Prompt used:** *(fill in)*
- **What AI gave:** *(fill in)*
- **What I changed and why:** *(fill in)*
- **Bug I hit & fixed:** *(fill in)*

---

## 9. AI Natural-Language Search
- **Prompt used:** *(fill in)*
- **What AI gave:** *(fill in)*
- **What I changed and why:** *(fill in)*
- **Bug I hit & fixed:** *(fill in)*

---

## 10. Rate Limiting & Security Hardening
- **Prompt used:** *(fill in)*
- **What AI gave:** *(fill in)*
- **What I changed and why:** *(fill in)*
- **Bug I hit & fixed:** *(fill in)*

---

## 11. UI Redesign (Bootstrap 5 + Responsive)
- **Prompt used:** *(fill in)*
- **What AI gave:** *(fill in)*
- **What I changed and why:** *(fill in)*
- **Bug I hit & fixed:** *(fill in)*
