<?php
// All business rules: codes, points and claims.
declare(strict_types=1);

const CODE_ALPHABET = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';
const CODE_LENGTH = 12;

/** A problem that is safe to show to the user. */
class RuleError extends RuntimeException {}

function normalize_code(string $code): string
{
    return preg_replace('/[^A-Z0-9]/', '', strtoupper($code));
}

/** Keyed hash: a leaked database alone does not reveal or let anyone test codes. */
function hash_code(string $code): string
{
    $secret = env('APP_SECRET');
    if (strlen($secret) < 32) throw new RuntimeException('APP_SECRET must be set to at least 32 characters.');
    return hash_hmac('sha256', normalize_code($code), $secret);
}

function random_string(int $length): string
{
    $out = '';
    for ($i = 0; $i < $length; $i++) $out .= CODE_ALPHABET[random_int(0, strlen(CODE_ALPHABET) - 1)];
    return $out;
}

function transaction(callable $fn): mixed
{
    db()->beginTransaction();
    try {
        $result = $fn();
        db()->commit();
        return $result;
    } catch (Throwable $e) {
        db()->rollBack();
        throw $e;
    }
}

/** @return array{0:int,1:string[]} batch id and the plain codes, which are never stored. */
function create_batch(int $productId, string $label, int $quantity): array
{
    if ($quantity < 1 || $quantity > 5000) throw new RuleError('Quantity must be 1 to 5000.');
    if ($label === '' || mb_strlen($label) > 60) throw new RuleError('Give the batch a label (up to 60 characters).');
    $points = query('SELECT points_per_box FROM products WHERE id = ?', [$productId])->fetchColumn();
    if ($points === false) throw new RuleError('Choose a product.');

    return transaction(function () use ($productId, $label, $quantity, $points) {
        query('INSERT INTO batches (product_id, label, quantity, points_each) VALUES (?, ?, ?, ?)',
            [$productId, $label, $quantity, $points]);
        $batchId = (int) db()->lastInsertId();
        $insert = db()->prepare('INSERT INTO codes (batch_id, code_hash) VALUES (?, ?)');
        $codes = [];
        for ($i = 0; $i < $quantity; $i++) {
            $code = implode('-', str_split(random_string(CODE_LENGTH), 4));
            $insert->execute([$batchId, hash_code($code)]);
            $codes[] = $code;
        }
        return [$batchId, $codes];
    });
}

function add_points(int $customerId, int $delta, string $reason): void
{
    query('UPDATE customers SET points = points + ? WHERE id = ?', [$delta, $customerId]);
    query('INSERT INTO ledger (customer_id, delta, reason) VALUES (?, ?, ?)', [$customerId, $delta, $reason]);
}

/** Returns the points earned, or throws RuleError. Every attempt is logged. */
function redeem_code(int $customerId, string $input, string $ip): int
{
    $code = normalize_code($input);
    $ending = substr($code, -4);
    $log = fn(string $result) => query('INSERT INTO attempts (customer_id, ip, code_ending, result) VALUES (?, ?, ?, ?)',
        [$customerId, $ip, $ending, $result]);

    // Locked per IP, then per customer, so parallel requests cannot slip past the limits.
    return with_lock('redeem-ip:' . $ip, fn() => with_lock('redeem-user:' . $customerId,
        function () use ($customerId, $code, $ip, $log) {
            $recent = "result IN ('invalid','used') AND created_at > NOW() - INTERVAL 15 MINUTE";
            $mine = (int) query("SELECT COUNT(*) FROM attempts WHERE customer_id = ? AND $recent", [$customerId])->fetchColumn();
            $fromIp = (int) query("SELECT COUNT(*) FROM attempts WHERE ip = ? AND $recent", [$ip])->fetchColumn();
            if ($mine >= 5 || $fromIp >= 20) {
                $log('locked');
                throw new RuleError('Too many wrong codes. Please try again in 15 minutes.');
            }

            $today = (int) query('SELECT COUNT(*) FROM codes WHERE redeemed_by = ? AND redeemed_at >= CURDATE()',
                [$customerId])->fetchColumn();
            if ($today >= (int) env('DAILY_CODE_LIMIT', '20')) {
                $log('daily_limit');
                throw new RuleError('You have reached today\'s limit. Contact us if you buy in bulk.');
            }

            $hash = hash_code($code);
            $points = transaction(function () use ($customerId, $hash) {
                // One conditional UPDATE decides the winner: a code can only change from unused once.
                $won = query("UPDATE codes c JOIN batches b ON b.id = c.batch_id
                    SET c.redeemed_by = ?, c.redeemed_at = NOW()
                    WHERE c.code_hash = ? AND c.redeemed_at IS NULL AND c.is_void = 0 AND b.status = 'active'",
                    [$customerId, $hash])->rowCount();
                if ($won !== 1) return null;
                $row = query('SELECT b.points_each, p.name FROM codes c JOIN batches b ON b.id = c.batch_id
                    JOIN products p ON p.id = b.product_id WHERE c.code_hash = ?', [$hash])->fetch();
                add_points($customerId, (int) $row['points_each'], 'Box code: ' . $row['name']);
                return (int) $row['points_each'];
            });

            if ($points === null) {
                $used = query('SELECT 1 FROM codes WHERE code_hash = ? AND redeemed_at IS NOT NULL', [$hash])->fetch();
                $log($used ? 'used' : 'invalid');
                throw new RuleError($used ? 'This code has already been used.' : 'This code is not valid.');
            }
            $log('success');
            return $points;
        }));
}

/** Spends points on a reward and returns the claim code the customer shows to collect it. */
function claim_reward(int $customerId, int $rewardId): string
{
    return transaction(function () use ($customerId, $rewardId) {
        // Row locks, always customer first then reward, stop double spending and overselling.
        $customer = query('SELECT points, status FROM customers WHERE id = ? FOR UPDATE', [$customerId])->fetch();
        $reward = query('SELECT * FROM rewards WHERE id = ? FOR UPDATE', [$rewardId])->fetch();
        if (!$customer || $customer['status'] !== 'active') throw new RuleError('Your account is blocked.');
        if (!$reward || !$reward['active']) throw new RuleError('That reward is not available.');
        if ($reward['stock'] < 1) throw new RuleError('That reward is out of stock.');
        if ($customer['points'] < $reward['points_cost']) throw new RuleError('You do not have enough points.');

        $claimCode = random_string(8);
        query('UPDATE rewards SET stock = stock - 1 WHERE id = ?', [$rewardId]);
        query('INSERT INTO claims (customer_id, reward_id, points_spent, claim_code) VALUES (?, ?, ?, ?)',
            [$customerId, $rewardId, $reward['points_cost'], $claimCode]);
        add_points($customerId, -(int) $reward['points_cost'], 'Claimed: ' . $reward['name']);
        return $claimCode;
    });
}

/** Marks a pending claim fulfilled, or rejects it and refunds points and stock. */
function resolve_claim(int $claimId, bool $fulfil): void
{
    transaction(function () use ($claimId, $fulfil) {
        $claim = query('SELECT * FROM claims WHERE id = ?', [$claimId])->fetch();
        if (!$claim) throw new RuleError('Claim not found.');
        // Same lock order as claim_reward: customer, then reward.
        query('SELECT id FROM customers WHERE id = ? FOR UPDATE', [$claim['customer_id']])->fetch();
        $changed = query("UPDATE claims SET status = ?, resolved_at = NOW() WHERE id = ? AND status = 'pending'",
            [$fulfil ? 'fulfilled' : 'rejected', $claimId])->rowCount();
        if ($changed !== 1) throw new RuleError('This claim was already handled.');
        if (!$fulfil) {
            query('UPDATE rewards SET stock = stock + 1 WHERE id = ?', [$claim['reward_id']]);
            add_points((int) $claim['customer_id'], (int) $claim['points_spent'], "Refund for rejected claim #$claimId");
        }
    });
}

function normalize_phone(string $phone): ?string
{
    $digits = preg_replace('/[\s\-()]/', '', $phone);
    // Indian-style numbers written with +91 or a leading 0 map to the same account.
    $digits = preg_replace('/^(\+91|0)(?=\d{10}$)/', '', $digits);
    return preg_match('/^\d{10}$/', $digits) ? $digits : null;
}

function require_customer(): array
{
    start_session();
    $c = empty($_SESSION['customer_id']) ? false
        : query('SELECT * FROM customers WHERE id = ?', [$_SESSION['customer_id']])->fetch();
    // Checked on every request, so blocking takes effect immediately.
    if (!$c || $c['status'] !== 'active') {
        unset($_SESSION['customer_id']);
        redirect('index.php');
    }
    return $c;
}

function require_admin(): string
{
    start_session();
    if (empty($_SESSION['admin'])) redirect('login.php');
    return $_SESSION['admin'];
}

function audit(string $action): void
{
    query('INSERT INTO audit (admin, action) VALUES (?, ?)', [$_SESSION['admin'] ?? 'system', mb_substr($action, 0, 200)]);
}
