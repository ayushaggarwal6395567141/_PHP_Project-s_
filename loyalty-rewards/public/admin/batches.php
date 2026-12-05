<?php
require __DIR__ . '/../../src/bootstrap.php';
require ROOT . '/src/rewards.php';

require_admin();

// CSV of codes generated in this login session; plain codes are never written to the database.
if (isset($_GET['download'])) {
    $batch = (int) $_GET['download'];
    $codes = $_SESSION['new_codes'][$batch] ?? null;
    if (!$codes) {
        flash('Those codes are no longer available. Void that batch and generate a new one.', 'error');
        redirect('batches.php');
    }
    header('Content-Type: text/csv; charset=utf-8');
    header("Content-Disposition: attachment; filename=\"batch-$batch-codes.csv\"");
    header('Cache-Control: no-store');
    $url = rtrim(env('PUBLIC_URL', 'http://localhost:8000'), '/');
    echo "code,redeem_link\n";
    foreach ($codes as $code) echo "$code,$url/index.php?code=$code\n";
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $action = post_str('action');
    try {
        if ($action === 'product') {
            $name = post_str('name');
            $points = (int) post_str('points');
            if ($name === '' || mb_strlen($name) > 100 || $points < 1 || $points > 10000) {
                throw new RuleError('Enter a product name and 1 to 10000 points.');
            }
            query('INSERT INTO products (name, points_per_box) VALUES (?, ?)
                ON DUPLICATE KEY UPDATE points_per_box = VALUES(points_per_box)', [$name, $points]);
            audit("Saved product '$name' at $points points");
            flash('Product saved. New batches use this points value.');
        } elseif ($action === 'generate') {
            set_time_limit(120);
            [$batchId, $codes] = create_batch((int) post_str('product_id'), post_str('label'), (int) post_str('quantity'));
            $_SESSION['new_codes'][$batchId] = $codes; // keeps earlier, not yet downloaded batches
            audit("Generated batch #$batchId with " . count($codes) . ' codes');
            flash('Codes generated. Download them now, then activate the batch when the boxes ship.');
        } elseif ($action === 'activate' || $action === 'void') {
            $batchId = (int) post_str('batch_id');
            // A voided batch can never be re-activated.
            $changed = $action === 'activate'
                ? query("UPDATE batches SET status = 'active' WHERE id = ? AND status = 'inactive'", [$batchId])->rowCount()
                : query("UPDATE batches SET status = 'void' WHERE id = ? AND status <> 'void'", [$batchId])->rowCount();
            if ($changed) audit(ucfirst($action) . " batch #$batchId");
        } elseif ($action === 'check' || $action === 'void_code') {
            $hash = hash_code(post_str('code'));
            $row = query('SELECT c.*, b.id AS batch, b.status, p.name AS product, u.name AS customer, u.phone
                FROM codes c JOIN batches b ON b.id = c.batch_id JOIN products p ON p.id = b.product_id
                LEFT JOIN customers u ON u.id = c.redeemed_by WHERE c.code_hash = ?', [$hash])->fetch();
            if (!$row) throw new RuleError('No such code. It was not issued by this system.');
            $info = "{$row['product']}, batch #{$row['batch']} ({$row['status']})";
            if ($action === 'void_code') {
                query('UPDATE codes SET is_void = 1 WHERE id = ? AND redeemed_at IS NULL', [$row['id']]);
                if ($row['redeemed_at']) throw new RuleError('Already redeemed, so it cannot be voided.');
                audit("Voided code #{$row['id']}");
                flash("Code voided: $info.");
            } elseif ($row['redeemed_at']) {
                flash("$info: used by {$row['customer']} ({$row['phone']}) on {$row['redeemed_at']}.");
            } else {
                flash("$info: " . ($row['is_void'] ? 'voided.' : 'not used yet.'));
            }
        }
    } catch (RuleError $e) {
        flash($e->getMessage(), 'error');
    }
    redirect('batches.php');
}

$products = query('SELECT * FROM products ORDER BY name')->fetchAll();
$batches = query('SELECT b.*, p.name AS product, COUNT(c.redeemed_at) AS used FROM batches b
    JOIN products p ON p.id = b.product_id LEFT JOIN codes c ON c.batch_id = b.id
    GROUP BY b.id, p.name ORDER BY b.id DESC')->fetchAll();

layout_header('Codes', '../'); ?>
<h1>Box codes</h1>
<?php if (!empty($_SESSION['new_codes'])): ?>
  <p class="flash error">Download before logging out: these codes cannot be shown again.</p>
  <p class="row"><?php foreach (array_keys($_SESSION['new_codes']) as $batchId): ?>
    <a class="button" href="batches.php?download=<?= (int) $batchId ?>">Download CSV for batch #<?= (int) $batchId ?></a>
  <?php endforeach; ?></p>
<?php endif; ?>

<form method="post" class="card"><?= csrf_field() ?><input type="hidden" name="action" value="product">
  <h2>Add or update a product</h2>
  <label>Product name <input name="name" maxlength="100" required></label>
  <label>Points per box <input type="number" name="points" min="1" max="10000" required></label>
  <button>Save product</button>
</form>

<form method="post" class="card"><?= csrf_field() ?><input type="hidden" name="action" value="generate">
  <h2>Generate a batch</h2>
  <label>Product <select name="product_id" required>
    <?php foreach ($products as $p): ?>
      <option value="<?= (int) $p['id'] ?>"><?= h($p['name']) ?> (<?= (int) $p['points_per_box'] ?> pts)</option>
    <?php endforeach; ?>
  </select></label>
  <label>Batch label <input name="label" maxlength="60" placeholder="Week 49, line A" required></label>
  <label>Number of codes <input type="number" name="quantity" min="1" max="5000" value="100" required></label>
  <button>Generate</button>
</form>

<form method="post" class="card"><?= csrf_field() ?>
  <h2>Check or void one code</h2>
  <label>Code <input name="code" class="code" maxlength="20" required autocomplete="off"></label>
  <div class="row"><button name="action" value="check">Check</button>
    <button name="action" value="void_code" class="danger">Void this code</button></div>
</form>

<div class="scroll"><table>
  <tr><th>#</th><th>Product</th><th>Label</th><th>Used</th><th>Status</th><th></th></tr>
  <?php foreach ($batches as $b): ?>
    <tr><td><?= (int) $b['id'] ?></td><td><?= h($b['product']) ?></td><td><?= h($b['label']) ?></td>
      <td><?= (int) $b['used'] ?> / <?= (int) $b['quantity'] ?></td><td><?= h($b['status']) ?></td><td>
      <form method="post"><?= csrf_field() ?><input type="hidden" name="batch_id" value="<?= (int) $b['id'] ?>">
        <?php if ($b['status'] === 'inactive'): ?><button class="small" name="action" value="activate">Activate</button><?php endif; ?>
        <?php if ($b['status'] !== 'void'): ?><button class="small danger" name="action" value="void">Void</button><?php endif; ?>
      </form></td></tr>
  <?php endforeach; ?>
</table></div>
<?php layout_footer();
