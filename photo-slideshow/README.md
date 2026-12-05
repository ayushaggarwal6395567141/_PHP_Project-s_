# Visitor Photo Slideshow

Visitors enter their name and upload photos from a phone or computer. The photos play on a
smart TV or monitor as soon as the upload finishes. Returning visitors' earlier photos play too.

**Stack:** HTML, CSS, JavaScript, PHP 8.1+, MySQL 8 or MariaDB. No frameworks or Composer packages.
**Deployed link:** not deployed.

## Run with XAMPP (Windows / macOS)

1. Copy this folder to `htdocs/photo-slideshow`.
2. In `php.ini`, make sure `extension=gd`, `extension=exif`, `extension=fileinfo`, `extension=mbstring`,
   `extension=pdo_mysql` and `extension=curl` are enabled (no leading `;`).
   Set `upload_max_filesize=6M` and `post_max_size=32M`.
3. Start Apache and MySQL.
4. Copy `.env.example` to `.env`. For default XAMPP use `DB_USER=root` and an empty `DB_PASS`.
   Set your own `ADMIN_PASSWORD` and `DISPLAY_KEY`.
5. In a terminal in the project folder: `php bin/setup.php` (XAMPP on Windows: `C:\xampp\php\php.exe bin\setup.php`).
6. Open `http://localhost/photo-slideshow/`.

## Run with PHP's built-in server

```
cp .env.example .env      # then edit it
php bin/setup.php
php -d upload_max_filesize=6M -d post_max_size=32M -S 0.0.0.0:8000 -t public
```

## Pages

| Page | Who | Purpose |
|---|---|---|
| `index.php` | Visitor | Name, photos, consent |
| `my.php` | Visitor | Return code, view and delete own photos |
| `display.php` | TV | Enter `DISPLAY_KEY` once, then leave it full screen (F11) |
| `admin.php` | Staff | Hide, show or delete photos |

To use it from phones, open `http://<computer's LAN IP>/...` on the same Wi-Fi and put that address
in `PUBLIC_URL` so the idle screen shows it.

## Settings (`.env`)

`SLIDE_SECONDS` (6), `MAX_FILE_MB` (5), `MAX_FILES` (5), `MAX_PREVIOUS` (20), `RETENTION_DAYS` (30),
`UPLOADS_PER_10_MIN` (60). If you raise the file limits, raise PHP's upload limits too.

## Maintenance and tests

- Run `php bin/purge.php` once a day to apply the retention period.
- `php tests/run.php` runs the automated tests (uses a database named `photo_slideshow_test`,
  which it **drops and recreates**). The DB user needs permission to create it.
- Use HTTPS for any deployment beyond a trusted local network.
