<?php
require __DIR__ . '/../src/bootstrap.php';
require ROOT . '/src/rewards.php';

$customer = require_customer();
$id = (int) $customer['id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    try {
        if (post_str('action') === 'redeem') {
            $points = redeem_code($id, post_str('code'), $_SERVER['REMOTE_ADDR'] ?? '');
            unset($_SESSION['scanned']);
            flash("Code accepted. You earned $points points.");
        } elseif (post_str('action') === 'claim') {
            $claim = claim_reward($id, (int) post_str('reward_id'));
            flash("Reward claimed. Show claim code $claim to collect it.");
        }
    } catch (RuleError $e) {
        flash($e->getMessage(), 'error');
    }
    redirect('dashboard.php');
}

$rewards = query('SELECT * FROM rewards WHERE active = 1 ORDER BY points_cost')->fetchAll();
$claims = query('SELECT c.*, r.name FROM claims c JOIN rewards r ON r.id = c.reward_id
    WHERE c.customer_id = ? ORDER BY c.id DESC LIMIT 20', [$id])->fetchAll();
$history = query('SELECT * FROM ledger WHERE customer_id = ? ORDER BY id DESC LIMIT 20', [$id])->fetchAll();
$scanned = $_SESSION['scanned'] ?? '';

layout_header('My rewards'); ?>
<h1>Hello, <?= h($customer['name']) ?></h1>
<div class="stats"><div class="stat">Your points<b id="balance"><?= (int) $customer['points'] ?></b></div></div>

<form method="post" class="card"><?= csrf_field() ?><input type="hidden" name="action" value="redeem">
  <label>Code from inside the box
    <input name="code" class="code" maxlength="20" placeholder="XXXX-XXXX-XXXX" value="<?= h($scanned) ?>"
           autocomplete="off" autocapitalize="characters" required></label>
  <button>Add points</button>
</form>

<h2>Rewards</h2>
<div class="scroll"><table>
  <tr><th>Reward</th><th>Points</th><th></th></tr>
  <?php foreach ($rewards as $r): $can = $r['stock'] > 0 && $customer['points'] >= $r['points_cost']; ?>
    <tr><td><?= h($r['name']) ?></td><td><?= (int) $r['points_cost'] ?></td><td>
      <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="claim">
        <input type="hidden" name="reward_id" value="<?= (int) $r['id'] ?>">
        <button class="small" <?= $can ? '' : 'disabled' ?>><?= $r['stock'] > 0 ? 'Claim' : 'Out of stock' ?></button>
      </form></td></tr>
  <?php endforeach; ?>
  <?php if (!$rewards): ?><tr><td colspan="3">No rewards yet.</td></tr><?php endif; ?>
</table></div>

<h2>My claims</h2>
<div class="scroll"><table>
  <tr><th>Reward</th><th>Claim code</th><th>Status</th></tr>
  <?php foreach ($claims as $c): ?>
    <tr><td><?= h($c['name']) ?></td><td class="code"><?= h($c['claim_code']) ?></td><td><?= h($c['status']) ?></td></tr>
  <?php endforeach; ?>
  <?php if (!$claims): ?><tr><td colspan="3">Nothing claimed yet.</td></tr><?php endif; ?>
</table></div>

<h2>Points history</h2>
<div class="scroll"><table>
  <tr><th>When</th><th>What</th><th>Points</th></tr>
  <?php foreach ($history as $l): ?>
    <tr><td><?= h($l['created_at']) ?></td><td><?= h($l['reason']) ?></td><td><?= sprintf('%+d', $l['delta']) ?></td></tr>
  <?php endforeach; ?>
  <?php if (!$history): ?><tr><td colspan="3">No activity yet.</td></tr><?php endif; ?>
</table></div>
<?php layout_footer();
