<?php
// Photos live outside the web root; this is the only way to read one.
require __DIR__ . '/../src/bootstrap.php';
require ROOT . '/src/visitors.php';
require ROOT . '/src/photos.php';

$photo = query('SELECT * FROM photos WHERE id = ?', [(int) ($_GET['id'] ?? 0)])->fetch();
$visitor = current_visitor();

$allowed = $photo && (
    !empty($_SESSION['admin'])
    || ($visitor && (int) $visitor['id'] === (int) $photo['visitor_id'])
    || (!empty($_SESSION['display']) && $photo['status'] === 'visible')
);
$path = $allowed ? photo_dir() . '/' . $photo['filename'] : '';

if (!$allowed || !is_file($path)) {
    http_response_code(404);
    exit('Not found');
}
session_write_close();
header('Content-Type: image/jpeg');
header('Content-Length: ' . filesize($path));
header('Cache-Control: private, no-store');
readfile($path);
