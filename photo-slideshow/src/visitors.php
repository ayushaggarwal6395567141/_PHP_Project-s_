<?php
declare(strict_types=1);

const CONSENT_VERSION = 'v1';
const DEVICE_COOKIE = 'slideshow_device';

/** No 0/O/1/I/L, so the code can be copied from a screen without mistakes. */
function new_return_code(): string
{
    $alphabet = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';
    $code = '';
    for ($i = 0; $i < 8; $i++) $code .= $alphabet[random_int(0, strlen($alphabet) - 1)];
    return substr($code, 0, 4) . '-' . substr($code, 4);
}

function hash_return_code(string $code): string
{
    return hash('sha256', preg_replace('/[^A-Z0-9]/', '', strtoupper($code)));
}

function visitor_from_device(): ?array
{
    $token = $_COOKIE[DEVICE_COOKIE] ?? '';
    if (!is_string($token) || $token === '') return null;
    $row = query('SELECT v.* FROM visitors v JOIN devices d ON d.visitor_id = v.id WHERE d.token_hash = ?',
        [hash('sha256', $token)])->fetch();
    return $row ?: null;
}

/** The visitor for this request: remembered device first, then this browser session. */
function current_visitor(): ?array
{
    start_session();
    if ($v = visitor_from_device()) return $v;
    if (empty($_SESSION['visitor_id'])) return null;
    // A temporary identity also expires after 5 idle minutes.
    if (time() - ($_SESSION['visitor_seen'] ?? 0) > 300) {
        unset($_SESSION['visitor_id']);
        return null;
    }
    $_SESSION['visitor_seen'] = time();
    return query('SELECT * FROM visitors WHERE id = ?', [$_SESSION['visitor_id']])->fetch() ?: null;
}

function visitor_by_code(string $code): ?array
{
    return query('SELECT * FROM visitors WHERE return_code_hash = ?', [hash_return_code($code)])->fetch() ?: null;
}

function set_device_cookie(string $value, int $expires): void
{
    setcookie(DEVICE_COOKIE, $value,
        ['expires' => $expires, 'path' => '/', 'httponly' => true, 'samesite' => 'Lax', 'secure' => is_https()]);
}

/** On shared devices nothing is remembered beyond this one page view of "My photos". */
function remember_visitor(int $visitorId, bool $sharedDevice): void
{
    start_session();
    session_regenerate_id(true);
    forget_device();
    $_SESSION['visitor_id'] = $visitorId;
    $_SESSION['visitor_seen'] = time();
    if ($sharedDevice) return;
    $token = bin2hex(random_bytes(32));
    query('INSERT INTO devices (token_hash, visitor_id) VALUES (?, ?)', [hash('sha256', $token), $visitorId]);
    set_device_cookie($token, time() + 86400 * 180);
    $_COOKIE[DEVICE_COOKIE] = $token;
}

function forget_device(): void
{
    $token = $_COOKIE[DEVICE_COOKIE] ?? '';
    if (is_string($token) && $token !== '') {
        query('DELETE FROM devices WHERE token_hash = ?', [hash('sha256', $token)]);
        set_device_cookie('', 1);
        unset($_COOKIE[DEVICE_COOKIE]);
    }
    unset($_SESSION['visitor_id']);
}
