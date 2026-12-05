# Architecture

## Stack and reasons

| Choice | Reason |
|---|---|
| Plain PHP, server-rendered HTML | Runs on XAMPP or low-cost hosting; easy to explain line by line. |
| MySQL (InnoDB) | Transactions and row locks protect points, codes and stock. |
| No JavaScript | Forms work on any phone browser. |

`public/` holds the pages, `src/rewards.php` holds every business rule, `src/bootstrap.php` holds
configuration, sessions, CSRF and rate limiting.

## Flow

```mermaid
flowchart LR
  O[Owner] -->|generate, activate| DB[(MySQL)]
  O -->|CSV| P[Print codes into boxes]
  P --> C[Customer buys box]
  C -->|enter code| R{unused, not void,<br>batch active?}
  R -->|yes| PT[Add points + ledger]
  R -->|no| AT[Log failed attempt]
  PT --> CL[Claim reward]
  CL --> O2[Owner fulfils or rejects]
```

## Redeeming safely

```mermaid
sequenceDiagram
  participant C as Customer
  participant S as PHP
  participant DB as MySQL
  C->>S: code
  S->>DB: lock IP and customer, check limits
  S->>DB: BEGIN
  S->>DB: UPDATE code SET redeemed_by WHERE hash=? AND redeemed_at IS NULL
  alt 1 row changed
    S->>DB: add points, write ledger, COMMIT
  else 0 rows
    S->>DB: COMMIT (nothing changed)
  end
  S->>DB: log attempt, release locks
```

Claims lock the customer row and then the reward row (`SELECT ... FOR UPDATE`), which prevents double
spending and overselling.

## Data model

```mermaid
erDiagram
  products ||--o{ batches : has
  batches ||--o{ codes : contains
  customers ||--o{ codes : redeems
  customers ||--o{ ledger : has
  customers ||--o{ claims : makes
  rewards ||--o{ claims : "claimed as"
  customers ||--o{ attempts : logs
  products { int id  string name  int points_per_box }
  batches { int id  int product_id  int quantity  int points_each  enum status }
  codes { int id  int batch_id  string code_hash  bool is_void  int redeemed_by }
  customers { int id  string phone  string password_hash  int points  enum status }
  ledger { int id  int customer_id  int delta  string reason }
  rewards { int id  string name  int points_cost  int stock  bool active }
  claims { int id  int customer_id  int reward_id  string claim_code  enum status }
  attempts { int id  int customer_id  string ip  string result }
```

Also: `admins`, `audit` (owner actions) and `rate_hits`.

## Security

Bcrypt passwords, prepared statements, output escaping, CSRF tokens, HttpOnly cookies, session ID
regeneration, Content-Security-Policy, secrets only in `.env`.

## Known limits

- No phone verification, so multiple accounts are possible.
- A code seen by someone else before the buyer uses it can be taken; sealing or scratch labels reduce this.
- IP limits can be bypassed with many addresses; code length is the main defence against guessing.
