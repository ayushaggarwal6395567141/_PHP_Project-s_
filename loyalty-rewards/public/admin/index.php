<?php
require __DIR__ . '/../../src/bootstrap.php';
require ROOT . '/src/rewards.php';

require_admin();
$one = fn(string $sql) => (int) query($sql)->fetchColumn();
$stats = [
    'Customers' => $one('SELECT COUNT(*) FROM customers'),
    'Codes issued' => $one('SELECT COUNT(*) FROM codes'),
    'Codes redeemed' => $one('SELECT COUNT(*) FROM codes WHERE redeemed_at IS NOT NULL'),
    'Unspent points' => $one('SELECT COALESCE(SUM(points), 0) FROM customers'),
    'Pending claims' => $one("SELECT COUNT(*) FROM claims WHERE status = 'pending'"),
    'Failed codes (24 h)' => $one("SELECT COUNT(*) FROM attempts WHERE result <> 'success' AND created_at > NOW() - INTERVAL 1 DAY"),
];
$products = query('SELECT p.name, COUNT(c.id) AS issued, COUNT(c.redeemed_at) AS redeemed FROM products p
    LEFT JOIN batches b ON b.product_id = p.id LEFT JOIN codes c ON c.batch_id = b.id GROUP BY p.id, p.name')->fetchAll();

layout_header('Overview', '../'); ?>
<h1>Overview</h1>
<div class="stats">
  <?php foreach ($stats as $label => $value): ?><div class="stat"><?= h($label) ?><b><?= $value ?></b></div><?php endforeach; ?>
</div>
<h2>By product</h2>
<div class="scroll"><table>
  <tr><th>Product</th><th>Codes issued</th><th>Redeemed</th></tr>
  <?php foreach ($products as $p): ?>
    <tr><td><?= h($p['name']) ?></td><td><?= (int) $p['issued'] ?></td><td><?= (int) $p['redeemed'] ?></td></tr>
  <?php endforeach; ?>
  <?php if (!$products): ?><tr><td colspan="3">Start by adding a product on the Codes page.</td></tr><?php endif; ?>
</table></div>
<?php layout_footer();
