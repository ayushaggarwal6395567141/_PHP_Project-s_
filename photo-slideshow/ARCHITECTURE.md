# Architecture

## Stack and reasons

| Choice | Reason |
|---|---|
| Plain PHP + MySQL | Runs on XAMPP or cheap shared hosting; every line can be explained without framework knowledge. |
| Server-rendered HTML, small vanilla JS | Phones need no build step or large download. |
| Polling every 2 s instead of WebSockets | Works on ordinary PHP hosting and smart TV browsers; a 2 s delay is acceptable. |
| Photos on disk, outside `public/` | Access is checked by `photo.php`; uploaded bytes are never executed or directly linked. |
| GD re-encoding | Validates the content and strips metadata in one step. |

## Components

```mermaid
flowchart LR
  P[Visitor phone] -->|upload.php| S[PHP server]
  S -->|re-encoded JPEG| D[(storage/photos)]
  S --> DB[(MySQL)]
  TV[TV browser<br>display.js] -->|poll api/next.php| S
  TV -->|photo.php| S
  A[Staff<br>admin.php] --> S
```

## Upload to screen

```mermaid
sequenceDiagram
  participant V as Visitor
  participant S as Server
  participant DB as MySQL
  participant TV as Display
  V->>S: name or code, consent, photos
  S->>S: validate all, re-encode
  S->>DB: lock "queue", insert batch + photos, commit, unlock
  TV->>S: next.php?after=cursor
  S->>DB: oldest batch with id > cursor
  S-->>TV: name, photo ids (new first, then previous)
  TV->>S: photo.php?id=... (one per slide)
  TV->>TV: show each for SLIDE_SECONDS, then save cursor
```

## Data model

```mermaid
erDiagram
  visitors ||--o{ devices : "remembered on"
  visitors ||--o{ photos : owns
  visitors ||--o{ batches : uploads
  batches ||--o{ batch_photos : contains
  photos ||--o{ batch_photos : "appears in"
  visitors { int id  string name  string return_code_hash  datetime consent_at }
  devices { string token_hash  int visitor_id }
  photos { int id  int visitor_id  string filename  enum status }
  batches { int id  int visitor_id  datetime created_at }
  batch_photos { int batch_id  int photo_id  int position  bool is_new }
```

`rate_hits` stores recent attempts for rate limiting.

## Concurrency

- Image processing happens in parallel.
- Only the short database insert is serialised with a MySQL named lock. Without it, batch 8 could
  commit before batch 7; the display would move its cursor to 8 and never show 7.
- Files saved by a failed upload are deleted, and the database work is in one transaction.

## Security

Prepared statements, output escaping, CSRF tokens, Content-Security-Policy, hashed device tokens and
return codes, HttpOnly cookies, session ID regeneration at login.

## Known limits

- No automated check for inappropriate content.
- The built-in PHP server is for development only.
- A display keeps its position per browser tab; a closed tab restarts from uploads of the last 10 minutes.
