<?php
// Deletes photos older than RETENTION_DAYS. Run daily (cron or Task Scheduler).
require __DIR__ . '/../src/bootstrap.php';
require ROOT . '/src/photos.php';

echo purge_old(max(1, (int) env('RETENTION_DAYS', '30'))) . " old photo(s) deleted.\n";
