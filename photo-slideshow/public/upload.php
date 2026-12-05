<?php
require __DIR__ . '/../src/bootstrap.php';
require ROOT . '/src/visitors.php';
require ROOT . '/src/photos.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') redirect('index.php');

function fail(string $message): never
{
    flash($message, 'error');
    redirect('index.php');
}

// When the request exceeds post_max_size PHP empties $_POST, so check this before CSRF.
if (empty($_POST) && (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) {
    fail('That upload was too large. Try fewer or smaller photos.');
}
require_csrf();

if (!rate_limit('upload', (int) env('UPLOADS_PER_10_MIN', '60'), 600)) {
    fail('Too many uploads from this network. Please wait a few minutes.');
}
if (post_str('consent') !== '1') fail('Please tick the consent box so we can show your photos.');

$files = uploaded_list($_FILES['photos'] ?? []);
if (!$files) fail('Choose at least one photo.');
if (count($files) > max_files()) fail('You can upload at most ' . max_files() . ' photos at a time.');

// Validate everything before saving anything: an upload succeeds or fails as a whole.
foreach ($files as $file) {
    $label = '"' . mb_substr($file['name'], 0, 60) . '"';
    if (in_array($file['error'], [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)) fail("$label is too large.");
    if ($file['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp'])) fail("$label did not upload completely.");
    if ($error = validate_image($file['tmp'], $file['size'], $label)) fail($error);
}

// Identify the visitor: remembered device, then return code, otherwise someone new.
$visitor = visitor_from_device();
$newCode = null;
$name = '';
if (!$visitor && post_str('return_code') !== '') {
    if (!rate_limit('code', 10, 600)) fail('Too many code attempts. Please wait a few minutes.');
    $visitor = visitor_by_code(post_str('return_code'));
    if (!$visitor) fail('That return code was not recognised. Check it, or leave it empty.');
}
if (!$visitor) {
    $name = preg_replace('/\s+/u', ' ', post_str('name'));
    if ($name === null || $name === '' || mb_strlen($name) > 60) fail('Enter your name (up to 60 characters).');
}

$saved = [];
try {
    foreach ($files as $file) $saved[] = store_image($file['tmp']);

    if ($visitor) {
        $visitorId = (int) $visitor['id'];
        query('UPDATE visitors SET consent_at = NOW(), consent_version = ? WHERE id = ?', [CONSENT_VERSION, $visitorId]);
    } else {
        $newCode = new_return_code();
        query('INSERT INTO visitors (name, return_code_hash, consent_version, consent_at) VALUES (?, ?, ?, NOW())',
            [$name, hash_return_code($newCode), CONSENT_VERSION]);
        $visitorId = (int) db()->lastInsertId();
    }
    create_batch($visitorId, $saved);
} catch (Throwable $e) {
    foreach ($saved as $f) @unlink(photo_dir() . '/' . $f);
    if ($e instanceof InvalidArgumentException) fail($e->getMessage());
    throw $e;
}

if (!visitor_from_device()) remember_visitor($visitorId, post_str('shared') === '1');
if ($newCode) $_SESSION['new_code'] = $newCode;
flash('Uploaded. Look at the screen: your photos are in the queue.');
redirect('my.php');
