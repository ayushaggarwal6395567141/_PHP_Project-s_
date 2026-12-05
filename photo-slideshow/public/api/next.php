<?php
require __DIR__ . '/../../src/bootstrap.php';
require ROOT . '/src/photos.php';

start_session();
header('Content-Type: application/json');
header('Cache-Control: no-store');
if (empty($_SESSION['display'])) {
    http_response_code(403);
    exit(json_encode(['error' => 'Not a registered display']));
}
session_write_close(); // do not block other requests from this screen
echo json_encode(next_batch((int) ($_GET['after'] ?? -1)));
