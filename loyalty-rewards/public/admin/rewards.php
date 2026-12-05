<?php
require __DIR__ . '/../../src/bootstrap.php';
require ROOT . '/src/rewards.php';

require_admin();
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $action = post_str('action');
    $id = (int) post_str('reward_id');
    if ($action === 'add') {
        $name = post_str('name');
        $cost = (int) post_str('cost');
        $stock = (int) post_str('stock');
        if ($name === '' || mb_strlen($name) > 100 || $cost < 1 || $cost > 1000000 || $stock < 0 || $stock > 1000000) {
            flash('Check the name, points cost and stock.', 'error');
        } else {
            query('INSERT INTO rewards (name, points_cost, stock) VALUES (?, ?, ?)', [$name, $cost, $stock]);
            audit("Added reward '$name'");
        }
    } elseif ($action === 'restock') {
        // Adds to current stock so a claim made meanwhile is not overwritten.
        $more = max(0, min(100000, (int) post_str('more')));
        query('UPDATE rewards SET stock = stock + ? WHERE id = ?', [$more, $id]);
        audit("Added $more stock to reward #$id");
    } elseif ($action === 'toggle') {
        query('UPDATE rewards SET active = 1 - active WHERE id = ?', [$id]);
        audit("Toggled reward #$id");
    }
    redirect('rewards.php');
}
$rewards = query('SELECT * FROM rewards ORDER BY id')->fetchAll();

layout_header('Rewards', '../'); ?>
<h1>Rewards</h1>
<form method="post" class="card"><?= csrf_field() ?><input type="hidden" name="action" value="add">
  <label>Reward name <input name="name" maxlength="100" required></label>
  <label>Points cost <input type="number" name="cost" min="1" required></label>
  <label>Stock <input type="number" name="stock" min="0" required></label>
  <button>Add reward</button>
</form>
<div class="scroll"><table>
  <tr><th>Reward</th><th>Points</th><th>Stock</th><th>Add stock</th><th>Visible</th></tr>
  <?php foreach ($rewards as $r): ?>
    <tr><td><?= h($r['name']) ?></td><td><?= (int) $r['points_cost'] ?></td><td><?= (int) $r['stock'] ?></td>
      <td><form method="post" class="row"><?= csrf_field() ?><input type="hidden" name="reward_id" value="<?= (int) $r['id'] ?>">
        <input type="number" name="more" min="1" value="10" aria-label="Units to add">
        <button class="small" name="action" value="restock">Add</button></form></td>
      <td><form method="post"><?= csrf_field() ?><input type="hidden" name="reward_id" value="<?= (int) $r['id'] ?>">
        <button class="small secondary" name="action" value="toggle"><?= $r['active'] ? 'Yes (hide)' : 'No (show)' ?></button></form></td></tr>
  <?php endforeach; ?>
</table></div>
<?php layout_footer();
