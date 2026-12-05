<?php
require __DIR__ . '/../../src/bootstrap.php';
require ROOT . '/src/rewards.php';

require_admin();
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $id = (int) post_str('claim_id');
    $fulfil = post_str('action') === 'fulfil';
    try {
        resolve_claim($id, $fulfil);
        audit(($fulfil ? 'Fulfilled' : 'Rejected') . " claim #$id");
        flash($fulfil ? 'Claim marked as fulfilled.' : 'Claim rejected and points refunded.');
    } catch (RuleError $e) {
        flash($e->getMessage(), 'error');
    }
    redirect('claims.php');
}
$claims = query("SELECT c.*, r.name AS reward, u.name AS customer, u.phone FROM claims c
    JOIN rewards r ON r.id = c.reward_id JOIN customers u ON u.id = c.customer_id
    ORDER BY c.status = 'pending' DESC, c.id DESC LIMIT 200")->fetchAll();

layout_header('Claims', '../'); ?>
<h1>Claims</h1>
<p>Check the customer's claim code before handing over a reward.</p>
<div class="scroll"><table>
  <tr><th>Claim code</th><th>Customer</th><th>Reward</th><th>Points</th><th>Status</th><th></th></tr>
  <?php foreach ($claims as $c): ?>
    <tr><td class="code"><?= h($c['claim_code']) ?></td><td><?= h($c['customer']) ?><br><small><?= h($c['phone']) ?></small></td>
      <td><?= h($c['reward']) ?></td><td><?= (int) $c['points_spent'] ?></td><td><?= h($c['status']) ?></td><td>
      <?php if ($c['status'] === 'pending'): ?>
        <form method="post"><?= csrf_field() ?><input type="hidden" name="claim_id" value="<?= (int) $c['id'] ?>">
          <button class="small" name="action" value="fulfil">Fulfil</button>
          <button class="small danger" name="action" value="reject">Reject</button></form>
      <?php endif; ?></td></tr>
  <?php endforeach; ?>
  <?php if (!$claims): ?><tr><td colspan="6">No claims yet.</td></tr><?php endif; ?>
</table></div>
<?php layout_footer();
