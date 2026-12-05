# AI log

Built with Claude (an AI model). I gave the assignment brief and chose HTML, CSS, JavaScript, PHP and SQL.
The entries below are the main interactions and decisions from that session. Entries 2 onwards are steps
the AI took on its own while working, not separate prompts typed by me.

> **To do before submitting:** add your own follow-up prompts, what you checked yourself and anything you changed.

1. **My prompt:** "Make project as per requirements in html css is photo and sql. And give me 2 different
   downloadable zip files" (with both assignment PDFs attached; "is photo" was read as "JS, PHP").
2. **Identity design.** Name-only recognition was rejected because anyone could type another person's name.
   Chosen: device cookie plus one-time return code. A test checks that the same name does not give access.
3. **Queue design.** One batch per upload with a display-side cursor. A named lock was added so batch ids
   commit in order and none is skipped.
4. **End-to-end tests** written against a real server and MariaDB, including 8 simultaneous uploads.
   First run: 30 passed.
5. **AI was wrong (privacy bug).**
   - *What:* with "shared device" ticked, the visitor's identity stayed in the PHP session. The next person
     at the kiosk could open "My photos" and see them. All 30 tests passed anyway.
   - *How noticed:* re-reading the shared-device flow after the first test run.
   - *Fix:* added a test, saw it fail, then cleared the temporary identity when the upload page is opened
     and added a 5-minute idle expiry. See commit "Fix: previous visitor's photos stayed visible...".
6. **Browser check** with Playwright: phone upload, then the TV page showing it. The first script failed
   because the AI used a string-evaluating wait that the app's Content-Security-Policy blocks. The test
   script was changed to bypass CSP on the test browser; the app's policy stayed strict.
7. **AI was wrong (deployment bug).**
   - *What:* the root `.htaccess` redirect sent the browser to `/var/www/html/.../public/`, a server file
     path, so opening the project folder under Apache (as with XAMPP) was broken.
   - *How noticed:* installing Apache and checking responses with `curl`; the built-in PHP server never
     reads `.htaccess`, so earlier tests could not catch it.
   - *Fix:* replaced the rewrite redirect with a small root `index.php` using a relative redirect.
