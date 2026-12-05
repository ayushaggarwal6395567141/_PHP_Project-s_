<?php
require __DIR__ . '/../src/bootstrap.php';
require ROOT . '/src/visitors.php';
require ROOT . '/src/photos.php';

start_session();
$visitor = current_visitor();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $action = post_str('action');
    if ($action === 'login') {
        if (!rate_limit('code', 10, 600)) {
            flash('Too many code attempts. Please wait a few minutes.', 'error');
        } elseif ($found = visitor_by_code(post_str('return_code'))) {
            remember_visitor((int) $found['id'], post_str('shared') === '1');
        } else {
            flash('That return code was not recognised.', 'error');
        }
    } elseif ($action === 'forget') {
        forget_device();
        session_regenerate_id(true);
        flash('This device no longer remembers you.');
        redirect('index.php');
    } elseif ($visitor && $action === 'delete') {
        $id = (int) post_str('photo_id');
        // Ownership check: only delete a photo that belongs to this visitor.
        if (query('SELECT 1 FROM photos WHERE id = ? AND visitor_id = ?', [$id, $visitor['id']])->fetch()) {
            delete_photo($id);
            flash('Photo deleted.');
        }
    } elseif ($visitor && $action === 'delete_all') {
        delete_visitor((int) $visitor['id']);
        forget_device();
        flash('Your name and all your photos have been deleted.');
        redirect('index.php');
    }
    redirect('my.php');
}

$newCode = $_SESSION['new_code'] ?? null;
unset($_SESSION['new_code']);
layout_header('My photos');

if ($newCode): ?>
  <div class="card highlight">
    <p>Your return code. Save it or take a picture of it: it is shown only once.</p>
    <p class="code"><?= h($newCode) ?></p>
  </div>
<?php endif;

if (!$visitor): ?>
  <h1>Find my photos</h1>
  <form method="post" class="card">
    <?= csrf_field() ?><input type="hidden" name="action" value="login">
    <label>Return code <input name="return_code" maxlength="12" required autocomplete="off"></label>
    <label class="check"><input type="checkbox" name="shared" value="1"> This is a shared device</label>
    <button>Show my photos</button>
  </form>
<?php else:
    $photos = query('SELECT id, status FROM photos WHERE visitor_id = ? ORDER BY id DESC', [$visitor['id']])->fetchAll(); ?>
  <h1><?= h($visitor['name']) ?>'s photos</h1>
  <div class="grid">
    <?php foreach ($photos as $p): ?>
      <figure>
        <img src="photo.php?id=<?= (int) $p['id'] ?>" alt="Your photo" loading="lazy">
        <figcaption>
          <?= $p['status'] === 'hidden' ? '<span class="tag">Hidden by staff</span>' : '' ?>
          <form method="post">
            <?= csrf_field() ?><input type="hidden" name="action" value="delete">
            <input type="hidden" name="photo_id" value="<?= (int) $p['id'] ?>">
            <button class="danger">Delete</button>
          </form>
        </figcaption>
      </figure>
    <?php endforeach; ?>
  </div>
  <p><a class="button" href="index.php">Upload more</a></p>
  <div class="row">
    <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="delete_all">
      <button class="danger">Delete everything about me</button></form>
    <form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="forget">
      <button class="secondary">Done (forget this device)</button></form>
  </div>
<?php endif;
layout_footer();
