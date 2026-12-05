# Assumptions

| Gap in the brief | Decision | Why |
|---|---|---|
| How is a returning visitor identified? | A random token in a device cookie (180 days). On a new device, an 8-character return code shown once. | Names are not unique and anyone could type one. No phone, email or face data has to be collected. |
| Shared or kiosk devices | "Don't remember me" option; that temporary identity ends when the upload page is opened again or after 5 idle minutes. | The next person must not see the previous person's photos. |
| Lost return code | Cannot be recovered; the visitor starts a new profile. | Only a hash is stored, and there is no verified contact to send it to. |
| Name on a later visit | The first name is kept. | A return code or device identifies the profile, not the typed name. |
| Consent | Required checkbox on every upload; time and wording version stored. | Photos are shown publicly. |
| Children and other people in photos | The uploader confirms they have permission. | The system cannot verify this, so staff can remove photos. |
| Moderation | Photos play immediately; staff can hide or delete afterwards. | The brief says "as soon as an upload completes". A venue with higher risk should add approval before display. |
| Right to remove | Visitors delete single photos or everything. A photo already on screen finishes its current slide. | Withdrawing consent should be easy. |
| Retention | 30 days, applied by `bin/purge.php`. | Do not keep personal photos forever. |
| "Specific duration" | 6 seconds per photo, configurable. | Long enough to look, short enough to keep the queue moving. |
| "Previous photos" | Up to 20 most recent earlier visible photos, after the new ones. | One frequent visitor must not block the screen. |
| Several uploads at once | First completed, first shown. Each upload plays as one group. | Fair and predictable. |
| Screen idle | Shows an invitation message; does not replay old photos. | Visitors consented to be shown for their upload. |
| Screen just started | Plays uploads from the last 10 minutes, not the whole history. | Same reason. |
| Several screens | Each registered screen plays the whole queue independently. | Simple, and no screen can steal another's items. |
| Who can be a screen? | Only someone with `DISPLAY_KEY`. | Otherwise anyone could browse visitor photos. |
| File types and size | JPG, PNG, WEBP; 5 MB each; 5 per upload; 25 megapixels. No HEIC, GIF or video. | Types the server can safely re-encode. |
| One invalid file | The whole upload is rejected. | No confusing partial success. |
| Stored copy | Re-encoded JPEG, longest side 1920 px, metadata removed. | Removes GPS location and hidden content. Originals are not kept. |
| Abuse | Upload, return-code and password attempts are rate limited per IP. | A venue's visitors may share one IP, so the upload limit is generous. |
| Staff accounts | A single shared password from `.env`. | One small venue. No audit trail per staff member. |
