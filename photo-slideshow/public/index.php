<?php
require __DIR__ . '/../src/bootstrap.php';
require ROOT . '/src/visitors.php';
require ROOT . '/src/photos.php';

start_session();
$visitor = visitor_from_device();
// Opening the upload page ends any temporary (shared device) identity, so the
// next person at a kiosk cannot browse the previous visitor's photos.
if (!$visitor) unset($_SESSION['visitor_id']);
layout_header('Upload your photos');
?>
<h1><?= $visitor ? 'Welcome back, ' . h($visitor['name']) : 'Put your photos on the big screen' ?></h1>

<?php if ($visitor): ?>
  <p>Your new photos will play first, followed by your earlier ones.</p>
  <form method="post" action="my.php" class="inline">
    <?= csrf_field() ?><input type="hidden" name="action" value="forget">
    <button class="link">Not <?= h($visitor['name']) ?>? Forget me on this device</button>
  </form>
<?php endif; ?>

<form method="post" action="upload.php" enctype="multipart/form-data" class="card" id="upload-form"
      data-max-files="<?= max_files() ?>" data-max-bytes="<?= max_file_bytes() ?>">
  <?= csrf_field() ?>
  <?php if (!$visitor): ?>
    <label>Your name <input name="name" maxlength="60" autocomplete="off"></label>
    <label>Been here before? Return code <small>(optional)</small>
      <input name="return_code" maxlength="12" placeholder="XXXX-XXXX" autocomplete="off"></label>
  <?php endif; ?>

  <label>Photos
    <input type="file" name="photos[]" accept="image/jpeg,image/png,image/webp" multiple required></label>
  <small>Up to <?= max_files() ?> photos, <?= h(env('MAX_FILE_MB', '5')) ?> MB each. JPG, PNG or WEBP.</small>
  <p class="error" id="file-error" role="alert" hidden></p>

  <?php if (!$visitor): ?>
    <label class="check"><input type="checkbox" name="shared" value="1"> This is a shared device, don't remember me</label>
  <?php endif; ?>
  <label class="check"><input type="checkbox" name="consent" value="1" required>
    I agree that my name and these photos will be shown on a public screen here. I took them or have permission
    from everyone in them (and from a parent or guardian for any child).
    They are deleted after <?= h(env('RETENTION_DAYS', '30')) ?> days, or sooner if I delete them.</label>
  <button>Upload and show</button>
</form>
<script src="assets/upload.js"></script>
<?php layout_footer();
