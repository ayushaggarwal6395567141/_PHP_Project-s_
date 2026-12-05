<?php
// Creates the database (if allowed) and tables. Usage: php bin/setup.php
require __DIR__ . '/../src/bootstrap.php';

$name = env('DB_NAME', 'photo_slideshow');
if (!preg_match('/^\w+$/', $name)) exit("DB_NAME may only contain letters, numbers and _\n");
$server = new PDO(sprintf('mysql:host=%s;port=%s', env('DB_HOST', '127.0.0.1'), env('DB_PORT', '3306')),
    env('DB_USER', 'root'), env('DB_PASS'), [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$server->exec("CREATE DATABASE IF NOT EXISTS `$name` CHARACTER SET utf8mb4");
db()->exec(file_get_contents(ROOT . '/sql/schema.sql'));
echo "Database '$name' is ready.\n";
