<?php
require __DIR__ . '/../../src/bootstrap.php';
require ROOT . '/src/rewards.php';

require_admin();
$attempts = query('SELECT a.*, u.name, u.phone FROM attempts a JOIN customers u ON u.id = a.customer_id
    ORDER BY a.id DESC LIMIT 100')->fetchAll();
$audit = query('SELECT * FROM audit ORDER BY id DESC LIMIT 100')->fetchAll();

layout_header('Activity', '../'); ?>
<h1>Code attempts</h1>
<p>Many "invalid", "used" or "locked" rows from one person or address suggest guessing or code sharing.</p>
<div class="scroll"><table>
  <tr><th>When</th><th>Customer</th><th>IP</th><th>Code ends</th><th>Result</th></tr>
  <?php foreach ($attempts as $a): ?>
    <tr><td><?= h($a['created_at']) ?></td><td><?= h($a['name']) ?> (<?= h($a['phone']) ?>)</td><td><?= h($a['ip']) ?></td>
      <td><?= h($a['code_ending']) ?></td><td><?= h($a['result']) ?></td></tr>
  <?php endforeach; ?>
</table></div>
<h2>Owner actions</h2>
<div class="scroll"><table>
  <tr><th>When</th><th>Who</th><th>Action</th></tr>
  <?php foreach ($audit as $a): ?>
    <tr><td><?= h($a['created_at']) ?></td><td><?= h($a['admin']) ?></td><td><?= h($a['action']) ?></td></tr>
  <?php endforeach; ?>
</table></div>
<?php layout_footer();
