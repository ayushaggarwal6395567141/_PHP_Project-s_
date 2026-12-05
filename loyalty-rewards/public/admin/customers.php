<?php
require __DIR__ . '/../../src/bootstrap.php';
require ROOT . '/src/rewards.php';

require_admin();
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $id = (int) post_str('customer_id');
    $status = post_str('action') === 'block' ? 'blocked' : 'active';
    if (query('UPDATE customers SET status = ? WHERE id = ?', [$status, $id])->rowCount()) {
        audit("Set customer #$id to $status");
    }
    redirect('customers.php');
}
$customers = query('SELECT u.*, (SELECT COUNT(*) FROM codes c WHERE c.redeemed_by = u.id) AS boxes,
    (SELECT COUNT(*) FROM attempts a WHERE a.customer_id = u.id AND a.result <> \'success\') AS failed
    FROM customers u ORDER BY u.id DESC LIMIT 200')->fetchAll();

layout_header('Customers', '../'); ?>
<h1>Customers</h1>
<div class="scroll"><table>
  <tr><th>Name</th><th>Phone</th><th>Points</th><th>Boxes</th><th>Failed tries</th><th>Status</th><th></th></tr>
  <?php foreach ($customers as $c): ?>
    <tr><td><?= h($c['name']) ?></td><td><?= h($c['phone']) ?></td><td><?= (int) $c['points'] ?></td>
      <td><?= (int) $c['boxes'] ?></td><td><?= (int) $c['failed'] ?></td><td><?= h($c['status']) ?></td><td>
      <form method="post"><?= csrf_field() ?><input type="hidden" name="customer_id" value="<?= (int) $c['id'] ?>">
        <?php if ($c['status'] === 'active'): ?><button class="small danger" name="action" value="block">Block</button>
        <?php else: ?><button class="small" name="action" value="unblock">Unblock</button><?php endif; ?></form></td></tr>
  <?php endforeach; ?>
</table></div>
<?php layout_footer();
