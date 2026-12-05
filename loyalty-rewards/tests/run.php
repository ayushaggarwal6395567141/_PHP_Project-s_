<?php
// Rule, concurrency and HTTP tests. Usage: php tests/run.php
declare(strict_types=1);

$root = dirname(__DIR__);
foreach ([
    'DB_NAME' => 'loyalty_rewards_test', 'APP_SECRET' => str_repeat('t', 40), 'DAILY_CODE_LIMIT' => '20',
    'REGISTRATIONS_PER_HOUR' => '100', 'PHP_CLI_SERVER_WORKERS' => '8',
] as $k => $v) putenv("$k=$v");
require $root . '/src/bootstrap.php';
require $root . '/src/rewards.php';

$server = new PDO(sprintf('mysql:host=%s;port=%s', env('DB_HOST', '127.0.0.1'), env('DB_PORT', '3306')),
    env('DB_USER', 'root'), env('DB_PASS'), [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$server->exec('DROP DATABASE IF EXISTS loyalty_rewards_test');
$server->exec('CREATE DATABASE loyalty_rewards_test CHARACTER SET utf8mb4');
db()->exec(file_get_contents($root . '/sql/schema.sql'));

$passed = $failed = 0;
function check(bool $ok, string $name): void
{
    global $passed, $failed;
    $ok ? $passed++ : $failed++;
    echo ($ok ? '  PASS ' : '  FAIL ') . $name . "\n";
}
function refused(callable $fn, string $needle): bool
{
    try { $fn(); } catch (RuleError $e) { return str_contains($e->getMessage(), $needle); }
    return false;
}
function value(string $sql): int { return (int) query($sql)->fetchColumn(); }
function customer(string $phone): int
{
    query('INSERT INTO customers (name, phone, password_hash) VALUES (?, ?, ?)',
        ['C' . $phone, $phone, password_hash('password123', PASSWORD_DEFAULT)]);
    return (int) db()->lastInsertId();
}

query("INSERT INTO products (name, points_per_box) VALUES ('Soap', 10)");
[$batch, $codes] = create_batch(1, 'test', 60);
$a = customer('9000000001');
$b = customer('9000000002');

echo "Codes\n";
check(count(array_unique($codes)) === 60, 'generated codes are unique');
check(!query('SELECT 1 FROM codes WHERE code_hash = ?', [$codes[0]])->fetch(), 'plain codes are not stored');
check(refused(fn() => redeem_code($a, $codes[0], '1.1.1.1'), 'not valid'), 'inactive batch cannot be redeemed');
query("UPDATE batches SET status = 'active'");
check(redeem_code($a, strtolower(str_replace('-', ' ', $codes[0])), '1.1.1.2') === 10, 'code works regardless of case and spacing');
check(refused(fn() => redeem_code($a, $codes[0], '1.1.1.2'), 'already been used'), 'same customer cannot reuse a code');
check(refused(fn() => redeem_code($b, $codes[0], '1.1.1.3'), 'already been used'), 'another customer cannot reuse a code');
query('UPDATE codes SET is_void = 1 WHERE code_hash = ?', [hash_code($codes[1])]);
check(refused(fn() => redeem_code($b, $codes[1], '1.1.1.3'), 'not valid'), 'voided code is refused');

echo "Abuse limits\n";
$g = customer('9000000003');
for ($i = 0; $i < 5; $i++) refused(fn() => redeem_code($g, "AAAA-AAAA-AAA$i", '2.2.2.2'), 'x');
check(refused(fn() => redeem_code($g, $codes[2], '2.2.2.2'), 'Too many'), 'locked after 5 wrong codes, even with a good one');
for ($n = 0; $n < 4; $n++) {
    $x = customer("911111111$n");
    for ($i = 0; $i < 5; $i++) refused(fn() => redeem_code($x, 'BBBB-BBBB-BBBB', '3.3.3.3'), 'x');
}
check(refused(fn() => redeem_code(customer('9111111119'), $codes[2], '3.3.3.3'), 'Too many'), 'one IP using many accounts is locked');
$d = customer('9000000004');
for ($i = 10; $i < 30; $i++) redeem_code($d, $codes[$i], '4.4.4.4');
check(refused(fn() => redeem_code($d, $codes[30], '4.4.4.4'), 'limit'), 'daily limit of 20 applies');
query("UPDATE batches SET status = 'void'");
check(refused(fn() => redeem_code($b, $codes[40], '1.1.1.3'), 'not valid'), 'voided batch is refused');
query("UPDATE batches SET status = 'active'");

echo "Rewards and claims\n";
query("INSERT INTO rewards (name, points_cost, stock) VALUES ('Mug', 100, 1)");
check(refused(fn() => claim_reward($a, 1), 'enough points'), 'cannot claim without enough points');
claim_reward($d, 1);
check(value("SELECT points FROM customers WHERE id = $d") === 100, 'points are deducted');
check(refused(fn() => claim_reward($d, 1), 'out of stock'), 'cannot claim beyond stock');
resolve_claim(1, false);
check(value("SELECT points FROM customers WHERE id = $d") === 200 && value('SELECT stock FROM rewards') === 1,
    'rejection refunds points and stock');
check(refused(fn() => resolve_claim(1, false), 'already handled'), 'a claim cannot be refunded twice');
check(value('SELECT COUNT(*) FROM customers c WHERE points <> (SELECT COALESCE(SUM(delta),0) FROM ledger WHERE customer_id = c.id)') === 0,
    'every balance equals its ledger');

check(normalize_phone('+91 98765-43210') === '9876543210' && normalize_phone('09876543210') === '9876543210'
    && normalize_phone('123') === null, 'phone formats map to one account');

// ---- HTTP ----
$base = 'http://127.0.0.1:8766/';
$log = sys_get_temp_dir() . '/loyalty_test_server.log';
$proc = proc_open([PHP_BINARY, '-S', '127.0.0.1:8766', '-t', "$root/public"],
    [1 => ['file', $log, 'a'], 2 => ['file', $log, 'a']], $pipes);
usleep(800_000);

function client(): CurlHandle
{
    $ch = curl_init();
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_FOLLOWLOCATION => true, CURLOPT_COOKIEFILE => '']);
    return $ch;
}
function get(CurlHandle $ch, string $path): string
{
    global $base;
    curl_setopt_array($ch, [CURLOPT_URL => $base . $path, CURLOPT_HTTPGET => true]);
    return (string) curl_exec($ch);
}
function prepare(CurlHandle $ch, string $path, array $fields, string $formPage): void
{
    global $base;
    preg_match('/name="csrf" value="([0-9a-f]+)"/', get($ch, $formPage), $m);
    curl_setopt_array($ch, [CURLOPT_URL => $base . $path, CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => http_build_query($fields + ['csrf' => $m[1] ?? ''])]);
}
function post(CurlHandle $ch, string $path, array $fields, ?string $formPage = null): string
{
    prepare($ch, $path, $fields, $formPage ?? $path);
    return (string) curl_exec($ch);
}
function parallel(array $handles): void
{
    $multi = curl_multi_init();
    foreach ($handles as $h) curl_multi_add_handle($multi, $h);
    do { curl_multi_exec($multi, $running); curl_multi_select($multi); } while ($running);
    foreach ($handles as $h) curl_multi_remove_handle($multi, $h);
}

try {
    echo "Web pages\n";
    $web = client();
    $body = post($web, 'register.php', ['name' => '<script>x</script>', 'phone' => '9222222222', 'password' => 'password123', 'consent' => '1']);
    check(str_contains($body, 'Your points'), 'customer can register');
    check(str_contains($body, '&lt;script&gt;') && !str_contains($body, '<script>x'), 'names are escaped');
    $body = post($web, 'dashboard.php', ['action' => 'redeem', 'code' => $codes[41]]);
    check(str_contains($body, 'earned 10 points'), 'customer can redeem through the page');
    curl_setopt_array($web, [CURLOPT_URL => $base . 'dashboard.php', CURLOPT_POST => true, CURLOPT_POSTFIELDS => 'action=redeem']);
    curl_exec($web);
    check(curl_getinfo($web, CURLINFO_RESPONSE_CODE) === 403, 'missing CSRF token is refused');
    foreach (['index.php', 'batches.php', 'rewards.php', 'claims.php', 'customers.php', 'activity.php'] as $page) {
        $html = get($web, "admin/$page");
        if (!str_contains($html, 'Owner login')) { check(false, "customer is kept out of admin/$page"); }
    }
    check(str_contains(get($web, 'admin/batches.php'), 'Owner login'), 'customer cannot open owner pages');

    query('INSERT INTO admins (username, password_hash) VALUES (?, ?)', ['owner', password_hash('test-owner-pw', PASSWORD_DEFAULT)]);
    $owner = client();
    post($owner, 'admin/login.php', ['username' => 'owner', 'password' => 'test-owner-pw']);
    $body = post($owner, 'admin/batches.php', ['action' => 'generate', 'product_id' => 1, 'label' => 'web', 'quantity' => 3]);
    check(str_contains($body, 'Download CSV'), 'owner can generate a batch');
    $csv = get($owner, 'admin/batches.php?download=' . value('SELECT MAX(id) FROM batches'));
    check(substr_count($csv, 'index.php?code=') === 3, 'CSV has the codes and redeem links');
    preg_match('/batches\.php\?download=(\d+)/', $body, $first);
    post($owner, 'admin/batches.php', ['action' => 'generate', 'product_id' => 1, 'label' => 'web 2', 'quantity' => 2]);
    check(substr_count(get($owner, 'admin/batches.php?download=' . ($first[1] ?? 0)), 'index.php?code=') === 3,
        'generating another batch keeps the earlier download');
    foreach (['index.php', 'rewards.php', 'claims.php', 'customers.php', 'activity.php'] as $page) {
        $html = get($owner, "admin/$page");
        check(curl_getinfo($owner, CURLINFO_RESPONSE_CODE) === 200 && str_ends_with(trim($html), '</html>'), "owner page $page renders");
    }
    $id = value("SELECT id FROM customers WHERE phone = '9222222222'");
    post($owner, 'admin/customers.php', ['action' => 'block', 'customer_id' => $id]);
    check(str_contains(get($web, 'dashboard.php'), 'Log in'), 'blocked customer is logged out at once');

    query('DELETE FROM rate_hits');
    $ok = 0;
    for ($i = 0; $i < 12; $i++) $ok += (int) str_contains(post(client(), 'index.php', ['phone' => '9000000001', 'password' => 'password123']), 'Your points');
    check($ok === 12, 'correct logins from a shared network are not rate limited');
    for ($i = 0; $i < 10; $i++) post(client(), 'index.php', ['phone' => '9000000001', 'password' => 'wrong-password']);
    check(!str_contains(post(client(), 'index.php', ['phone' => '9000000001', 'password' => 'password123']), 'Your points'),
        'login is locked after 10 wrong passwords');
    query('DELETE FROM rate_hits');

    echo "Concurrency\n";
    $racers = [];
    for ($i = 0; $i < 8; $i++) {
        query('DELETE FROM rate_hits');
        $ch = client();
        post($ch, 'register.php', ['name' => "R$i", 'phone' => "933333333$i", 'password' => 'password123', 'consent' => '1']);
        prepare($ch, 'dashboard.php', ['action' => 'redeem', 'code' => $codes[50]], 'dashboard.php');
        $racers[] = $ch;
    }
    parallel($racers);
    check(value("SELECT COALESCE(SUM(points),0) FROM customers WHERE phone LIKE '933333333%'") === 10,
        '8 people sending one code at once: only one gets points');

    $spender = value("SELECT id FROM customers WHERE phone = '9333333330'");
    add_points($spender, 100 - value("SELECT points FROM customers WHERE id = $spender"), 'test setup');
    query('UPDATE rewards SET stock = 10');
    $before = value('SELECT COUNT(*) FROM claims');
    $sessions = [];
    for ($i = 0; $i < 6; $i++) {
        $ch = client();
        post($ch, 'index.php', ['phone' => '9333333330', 'password' => 'password123']);
        prepare($ch, 'dashboard.php', ['action' => 'claim', 'reward_id' => 1], 'dashboard.php');
        $sessions[] = $ch;
    }
    parallel($sessions);
    check(value('SELECT COUNT(*) FROM claims') === $before + 1 && value("SELECT points FROM customers WHERE id = $spender") === 0,
        '6 parallel claims with points for one: only one succeeds');
} finally {
    proc_terminate($proc);
}

echo "\n$passed passed, $failed failed\n";
if ($failed) echo "Server log: $log\n";
exit($failed ? 1 : 0);
