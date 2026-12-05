# BoxRewards: Customer Loyalty Rewards System

Each product box carries a unique single-use code. Customers register, enter the code to earn points and
claim rewards. The factory owner issues codes, manages rewards, handles claims and watches for abuse.

**Stack:** HTML, CSS, PHP 8.1+, MySQL 8 or MariaDB. No frameworks or Composer packages, and no JavaScript needed.
**Deployed link:** not deployed.

## Setup

1. Copy `.env.example` to `.env`. Set the database details, your own `ADMIN_PASSWORD`, and a random
   `APP_SECRET` (`php -r "echo bin2hex(random_bytes(32));"`).
2. Enable PHP extensions `pdo_mysql` and `mbstring` (plus `curl` for tests).
3. Run `php bin/setup.php`.
4. Start the app, either way:
   - **Built-in server:** `php -S localhost:8000 -t public`, then open `http://localhost:8000`.
   - **XAMPP:** copy the folder to `htdocs/loyalty-rewards`, start Apache and MySQL, open
     `http://localhost/loyalty-rewards/`, and set `PUBLIC_URL=http://localhost/loyalty-rewards/public` in `.env`.

Owner area: `/admin/login.php` (under `public/`).

## Try it

1. As owner, on **Codes**: add a product, generate a batch, download the CSV, press **Activate**.
2. On **Rewards**: add a reward.
3. As customer: register, enter a code from the CSV, claim the reward.
4. As owner, on **Claims**: match the claim code and press **Fulfil**.

## Printing codes

The CSV has each code and a redeem link. A label printer can turn the link into a QR code. The code should
be hidden inside the sealed box or under a scratch layer. Plain codes are not stored in the database, so
**download the CSV before logging out**. If lost, void the batch and generate another.

## Tests

`php tests/run.php` uses a database named `loyalty_rewards_test`, which it **drops and recreates**.

## Before going live

Use HTTPS, back up the database and `APP_SECRET` (changing it invalidates every printed code), and add
phone verification (see `ASSUMPTIONS.md`).
