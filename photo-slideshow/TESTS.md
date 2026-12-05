# Tests

## Automated: `php tests/run.php`

Result on PHP 8.3.6, MariaDB 10.11, Linux: **31 passed, 0 failed**.

Covers consent, fake and oversized files, file count, `post_max_size` overflow, CSRF, metadata removal,
resizing, returning visitors (device and code), shared devices, photo access control, display access,
moderation, 8 simultaneous uploads, deletion and retention.

On Windows the built-in server handles one request at a time, so the simultaneous-upload test still
runs but does not exercise true parallelism there.

## Checked by the AI in the build session

| Check | Result |
|---|---|
| Headless Chromium: upload on a phone-size page, TV page shows it with the name | Pass |
| Second upload plays the new photo, then "from an earlier visit" | Pass |
| No JavaScript errors during that run | Pass |
| Apache: folder URL redirects to `public/`; `.env`, `.git`, `src/` return 403 | Pass after fix |

## Manual checks still to do (not run)

| Step | Expected | Result |
|---|---|---|
| Upload from a real phone over Wi-Fi, including a portrait photo | Correct orientation on screen | |
| Open the display on the actual smart TV browser | Slides advance | |
| Run under XAMPP on your computer | Setup and upload work | |
