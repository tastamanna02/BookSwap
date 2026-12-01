# BookSwap — Code Walkthrough Notes

## Key Design Decisions

1. **Centralized Transaction Wrapper (`app/Core/Database.php`):**
   - `Database::transaction(callable $fn)` handles `beginTransaction()`, `commit()`, `PDOException` rethrow, and `RuntimeException` rollback -> `[false, $message]`.
2. **Race-Safe Concurrency (`app/Models/Swap.php`, `app/Models/Offer.php`):**
   - `SELECT ... FOR UPDATE` locks `books`, `swap_requests`, and `offers` rows in deterministic order so two buyers or swappers cannot claim the same book.
3. **AI Safety & Offline Fallback (`app/Core/AiClient.php`, `app/Core/AiRateLimit.php`):**
   - Server-only `config/ai.php` (git-ignored), `session_write_close()` before outbound cURL, `cleanForAi()` + JSON-wrapped untrusted data, `extractJson()` balanced-brace parser, atomic MySQL `ai_usage` rate limits, and 24-hour `ai_cache`.
4. **Security Controls:**
   - Prepared PDO statements (`ATTR_EMULATE_PREPARES => false`), `e()` output escaping, `textContent`-only DOM rendering, `api_guard()` + `X-CSRF-Token`, `finfo` + `getimagesize()` upload checks, and CSV formula-prefix escaping in `export.php`.
5. **Automated Test Runner (`tests/run_tests.php`):**
   - Dependency-free PHP test suite (`php tests/run_tests.php`) verifying swap/offer state machines, counter bounds, double-accept race simulation, and amount validation.
