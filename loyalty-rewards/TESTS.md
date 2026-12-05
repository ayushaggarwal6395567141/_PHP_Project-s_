# Tests

## Automated: `php tests/run.php`

Result on PHP 8.3.6, MariaDB 10.11, Linux: **36 passed, 0 failed**.

Covers code generation and hashing, reuse, void and inactive codes, guessing and daily limits, claims,
stock, refunds, ledger consistency, registration, escaping, CSRF, owner access control, CSV download,
blocking, login limits, 8 simultaneous redemptions of one code and 6 simultaneous claims.

On Windows the built-in server handles one request at a time, so the two concurrency tests do not
exercise true parallelism there.

## Checked by the AI in the build session

| Check | Result |
|---|---|
| Headless Chromium, phone size: add product and reward, generate, download, activate | Pass |
| Redeem link, register, redeem, claim, owner fulfils, customer sees "fulfilled" | Pass |
| Apache: folder URL redirects to `public/`; `.env`, `src/`, `sql/` return 403 | Pass |

## Manual checks still to do (not run)

| Step | Expected | Result |
|---|---|---|
| Run under XAMPP on your computer | Setup, login and redeem work | |
| Open a redeem link from a real phone | Code is prefilled after login | |
