<?php
declare(strict_types=1);

define('ROOT', dirname(__DIR__));

/** Real environment variables win over .env, so tests and hosts can override. */
function env(string $key, string $default = ''): string
{
    static $file = null;
    if ($file === null) {
        $file = [];
        $path = ROOT . '/.env';
        if (is_file($path)) {
            foreach (file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) as $line) {
                if ($line[0] === '#' || !str_contains($line, '=')) continue;
                [$k, $v] = explode('=', $line, 2);
                $file[trim($k)] = trim(trim($v), "\"'");
            }
        }
    }
    $real = getenv($key);
    return $real !== false ? $real : ($file[$key] ?? $default);
}

function db(): PDO
{
    static $pdo = null;
    if ($pdo === null) {
        $dsn = sprintf('mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4',
            env('DB_HOST', '127.0.0.1'), env('DB_PORT', '3306'), env('DB_NAME', 'loyalty_rewards'));
        $pdo = new PDO($dsn, env('DB_USER', 'root'), env('DB_PASS'), [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
    }
    return $pdo;
}

function query(string $sql, array $params = []): PDOStatement
{
    $st = db()->prepare($sql);
    $st->execute($params);
    return $st;
}

function h(?string $s): string
{
    return htmlspecialchars((string) $s, ENT_QUOTES, 'UTF-8');
}

function start_session(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) return;
    session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax', 'secure' => is_https(), 'path' => '/']);
    session_name('loyalty_sid');
    session_start();
}

function is_https(): bool
{
    return !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
}

function csrf_token(): string
{
    start_session();
    return $_SESSION['csrf'] ??= bin2hex(random_bytes(32));
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf" value="' . h(csrf_token()) . '">';
}

function require_csrf(): void
{
    $sent = $_POST['csrf'] ?? '';
    if (!is_string($sent) || !hash_equals(csrf_token(), $sent)) {
        http_response_code(403);
        exit('Your form expired. Go back, reload the page and try again.');
    }
}

function post_str(string $key): string
{
    $v = $_POST[$key] ?? '';
    return is_string($v) ? trim($v) : '';
}

function redirect(string $to): never
{
    header('Location: ' . $to, true, 303);
    exit;
}

function flash(?string $message = null, string $type = 'ok'): ?array
{
    start_session();
    if ($message !== null) {
        $_SESSION['flash'] = ['message' => $message, 'type' => $type];
        return null;
    }
    $f = $_SESSION['flash'] ?? null;
    unset($_SESSION['flash']);
    return $f;
}

/** Run $fn while holding a MySQL named lock (works across PHP processes). */
function with_lock(string $name, callable $fn): mixed
{
    $name = substr(env('DB_NAME', 'loyalty_rewards') . ':' . $name, 0, 64);
    if ((int) query('SELECT GET_LOCK(?, 10)', [$name])->fetchColumn() !== 1) {
        throw new RuntimeException('The server is busy. Please try again.');
    }
    try {
        return $fn();
    } finally {
        query('SELECT RELEASE_LOCK(?)', [$name]);
    }
}

/** Records a hit and returns false once $max hits exist inside the window. */
function rate_limit(string $action, int $max, int $seconds): bool
{
    $bucket = $action . ':' . ($_SERVER['REMOTE_ADDR'] ?? 'cli');
    return with_lock($bucket, function () use ($bucket, $max, $seconds) {
        $n = (int) query(
            'SELECT COUNT(*) FROM rate_hits WHERE bucket = ? AND created_at > NOW() - INTERVAL ' . $seconds . ' SECOND',
            [$bucket]
        )->fetchColumn();
        if ($n >= $max) return false;
        query('INSERT INTO rate_hits (bucket) VALUES (?)', [$bucket]);
        return true;
    });
}

/** Removes the hit just recorded, so successful logins do not count against a shared IP. */
function rate_forget(string $action): void
{
    query('DELETE FROM rate_hits WHERE bucket = ? ORDER BY id DESC LIMIT 1',
        [$action . ':' . ($_SERVER['REMOTE_ADDR'] ?? 'cli')]);
}

/** $base is '' for customer pages and '../' for owner pages. */
function layout_header(string $title, string $base = ''): void
{
    start_session();
    $f = flash();
    if ($base === '') {
        $links = empty($_SESSION['customer_id'])
            ? ['index.php' => 'Log in', 'register.php' => 'Register', 'admin/index.php' => 'Owner']
            : ['dashboard.php' => 'My rewards', 'logout.php' => 'Log out'];
    } else {
        $links = empty($_SESSION['admin']) ? [] : ['index.php' => 'Overview', 'batches.php' => 'Codes',
            'rewards.php' => 'Rewards', 'claims.php' => 'Claims', 'customers.php' => 'Customers',
            'activity.php' => 'Activity', '../logout.php' => 'Log out'];
    }
    echo '<!doctype html><html lang="en"><head><meta charset="utf-8">'
        . '<meta name="viewport" content="width=device-width, initial-scale=1">'
        . '<title>' . h($title) . '</title><link rel="stylesheet" href="' . $base . 'assets/style.css"></head><body>'
        . '<header><span class="brand">BoxRewards' . ($base ? ' · Owner' : '') . '</span><nav>';
    foreach ($links as $url => $label) echo '<a href="' . $url . '">' . $label . '</a>';
    echo '</nav></header><main>';
    if ($f) echo '<p class="flash ' . h($f['type']) . '" role="status">' . h($f['message']) . '</p>';
}

function layout_footer(): void
{
    echo '</main></body></html>';
}

if (PHP_SAPI !== 'cli') {
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: DENY');
    header('Referrer-Policy: no-referrer');
    header("Content-Security-Policy: default-src 'self'");
    set_exception_handler(function (Throwable $e) {
        error_log((string) $e);
        http_response_code(500);
        echo 'Something went wrong. Please try again.';
    });
}
