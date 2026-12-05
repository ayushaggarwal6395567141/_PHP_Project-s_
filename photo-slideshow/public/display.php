<?php
require __DIR__ . '/../src/bootstrap.php';
require ROOT . '/src/photos.php';

start_session();
$key = env('DISPLAY_KEY');
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    if (rate_limit('display', 10, 600) && $key !== '' && hash_equals($key, post_str('key'))) {
        session_regenerate_id(true);
        $_SESSION['display'] = true;
    } else {
        flash('Wrong display key.', 'error');
    }
    redirect('display.php');
}

if (empty($_SESSION['display'])) {
    layout_header('Set up this screen'); ?>
    <h1>Set up this screen</h1>
    <form method="post" class="card"><?= csrf_field() ?>
      <label>Display key <input type="password" name="key" required></label>
      <button>Start slideshow</button>
    </form>
    <?php layout_footer();
    exit;
}
?>
<!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Slideshow</title>
  <link rel="stylesheet" href="assets/style.css">
</head>
<body class="screen" data-seconds="<?= slide_seconds() ?>">
  <div id="idle">
    <h1>Share your photos here</h1>
    <p><?= h(env('PUBLIC_URL', 'Ask our staff for the upload link')) ?></p>
  </div>
  <img id="slide" alt="" hidden>
  <p id="caption" hidden></p>
  <script src="assets/display.js"></script>
</body>
</html>
