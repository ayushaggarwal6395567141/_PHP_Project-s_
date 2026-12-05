# AI log

Built with Claude (an AI model). I gave the assignment brief and chose HTML, CSS, JavaScript, PHP and SQL.
The entries below are the main interactions and decisions from that session. Entries 2 onwards are steps
the AI took on its own while working, not separate prompts typed by me.

> **To do before submitting:** add your own follow-up prompts, what you checked yourself and anything you changed.

1. **My prompt:** "Make project as per requirements in html css is photo and sql. And give me 2 different
   downloadable zip files" (with both assignment PDFs attached; "is photo" was read as "JS, PHP").
2. **Proof of purchase.** Chose a unique single-use code per box, stored as a keyed hash, with batches
   that stay inactive until dispatch.
3. **Race safety.** A single conditional `UPDATE` decides who gets a code; claims use row locks. Tests send
   8 simultaneous redemptions and 6 simultaneous claims.
4. **AI was wrong (lost data).**
   - *What:* generating a second batch replaced the first batch's codes in the session. If not yet
     downloaded, they could never be printed. The first test run passed because it generated only once.
   - *How noticed:* reviewing the code-generation page after the tests passed.
   - *Fix:* added a failing test, then kept codes per batch with one download link each. The older test
     then failed because it asked for the wrong batch id, and was corrected.
5. **Browser walkthrough** (Playwright). The first scripts failed: one navigated away before the form was
   submitted, and `text=Activate` matched a message instead of the button. These were test-script
   mistakes; the database showed the app had behaved correctly.
6. **AI was wrong (honest users locked out).**
   - *What:* the login limit counted successful logins, so the 11th customer on one shared network within
     10 minutes would be refused with the right password.
   - *How noticed:* reviewing rate limits with shared mobile-network IPs in mind.
   - *Fix:* added a test (12 correct logins), saw it fail, then removed the hit after a successful login.
     A second test confirms 10 wrong passwords still lock it.
