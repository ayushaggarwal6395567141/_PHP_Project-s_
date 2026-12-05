# Assumptions

| Gap in the brief | Decision | Why |
|---|---|---|
| Proof of purchase | A unique code inside each sealed box (typed, or opened from a QR link). | Works through any shop, with no receipt checking or retailer integration. |
| What the code proves | That the customer had access to the inside of a box, not that they paid. | A stated limit of this method. |
| Code format | 12 random characters from 31 unambiguous ones (about 59 bits). | Practical to type, impractical to guess. |
| Code storage | HMAC-SHA256 with a server secret; plain codes appear only in the one-time CSV. | A leaked database does not leak usable codes. |
| Stolen labels or boxes before sale | Batches start inactive; owner activates on dispatch, can void a batch or one code. | Limits damage from theft in the factory. |
| Reuse | A code can be redeemed once, enforced by one conditional database update. | Safe even with simultaneous requests. |
| Guessing | 5 wrong or used codes per account, or 20 per IP, in 15 minutes locks redemption. | Slows automated attempts. |
| Bulk misuse | 20 codes per customer per day (configurable). | Ordinary buyers stay well below it; wholesalers can contact the owner. |
| Customer identity | 10-digit mobile number and password. +91 and leading 0 are normalised. | Familiar to customers; assumes an Indian market. |
| Phone verification | **Not done** (no SMS provider). | One person could register several numbers. Add OTP before launch. |
| Forgotten password | No self-service reset. | Needs OTP; not built. |
| Points | Whole numbers set per product; a batch keeps the value it was created with. | Changing a product does not change boxes already printed. |
| Expiry | Points and codes do not expire. | Expiry needs a policy from the owner. |
| Collecting rewards | The customer gets a claim code; the owner hands over the reward and marks it fulfilled. | No delivery or payment integration. |
| Rejected claim | Points and stock are returned. | The customer must not lose points. |
| History | Every point change is in an append-only ledger. | The owner can explain any balance. |
| Fraud response | Owner can block a customer; effect is immediate. Past points are kept. | Allows a block to be reversed. |
| Owner accounts | One owner account created at setup. | Single client. |
| Privacy | Only name, phone and reward history; consent at registration. No self-service deletion. | Data minimisation. Deletion requests go to the owner and need a database change today. |
| Login limits | 10 failed customer logins per IP in 10 minutes; 5 registrations per hour per IP. | Mobile networks share IPs, so successful logins do not count. |
