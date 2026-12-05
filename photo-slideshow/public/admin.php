<?php
require __DIR__ . '/../src/bootstrap.php';
require ROOT . '/src/photos.php';

start_session();
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $action = post_str('action');
    if ($action === 'login') {
        $password = env('ADMIN_PASSWORD');
        if (rate_limit('admin', 5, 600) && $password !== '' && hash_equals($password, post_str('password'))) {
            session_regenerate_id(true);
            $_SESSION['admin'] = true;
        } else {
            flash('Login failed. After 5 tries, wait 10 minutes.', 'error');
        }
    } elseif (!empty($_SESSION['admin'])) {
        $id = (int) post_str('photo_id');
        if ($action === 'hide') query("UPDATE photos SET status = 'hidden' WHERE id = ?", [$id]);
        if ($action === 'show') query("UPDATE photos SET status = 'visible' WHERE id = ?", [$id]);
        if ($action === 'delete') delete_photo($id);
        if ($action === 'logout') unset($_SESSION['admin']);
    }
    redirect('admin.php');
}

layout_header('Staff');
if (empty($_SESSION['admin'])): ?>
  <h1>Staff login</h1>
  <form method="post" class="card"><?= csrf_field() ?><input type="hidden" name="action" value="login">
    <label>Password <input type="password" name="password" required></label>
    <button>Log in</button>
  </form>
<?php else:
    $photos = query('SELECT p.id, p.status, p.created_at, v.name FROM photos p JOIN visitors v ON v.id = p.visitor_id
        ORDER BY p.id DESC LIMIT 100')->fetchAll(); ?>
  <h1>Moderate photos</h1>
  <p><a href="display.php">Open the display screen</a></p>
  <form method="post"><?= csrf_field() ?><button name="action" value="logout" class="secondary">Log out</button></form>
  <div class="grid">
    <?php foreach ($photos as $p): ?>
      <figure>
        <img src="photo.php?id=<?= (int) $p['id'] ?>" alt="Upload by <?= h($p['name']) ?>" loading="lazy">
        <figcaption><span><?= h($p['name']) ?><br><small><?= h($p['created_at']) ?></small></span>
          <form method="post"><?= csrf_field() ?><input type="hidden" name="photo_id" value="<?= (int) $p['id'] ?>">
            <button name="action" value="<?= $p['status'] === 'visible' ? 'hide' : 'show' ?>" class="secondary">
              <?= $p['status'] === 'visible' ? 'Hide' : 'Show' ?></button>
            <button name="action" value="delete" class="danger">Delete</button>
          </form>
        </figcaption>
      </figure>
    <?php endforeach; ?>
  </div>
<?php endif;
layout_footer();
