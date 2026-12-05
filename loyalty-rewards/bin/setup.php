<?php
// Creates the database, tables and owner account from .env. Usage: php bin/setup.php
require __DIR__ . '/../src/bootstrap.php';

$name = env('DB_NAME', 'loyalty_rewards');
if (!preg_match('/^\w+$/', $name)) exit("DB_NAME may only contain letters, numbers and _\n");
$user = env('ADMIN_USERNAME', 'owner');
$password = env('ADMIN_PASSWORD');
if (strlen($password) < 8 || $password === 'change-me-please') exit("Set your own ADMIN_PASSWORD (8+ characters) in .env first.\n");
if (strlen(env('APP_SECRET')) < 32 || str_starts_with(env('APP_SECRET'), 'replace-')) {
    exit("Set APP_SECRET in .env to a random value of 32+ characters. Example:\n  " . bin2hex(random_bytes(32)) . "\n");
}

$server = new PDO(sprintf('mysql:host=%s;port=%s', env('DB_HOST', '127.0.0.1'), env('DB_PORT', '3306')),
    env('DB_USER', 'root'), env('DB_PASS'), [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
$server->exec("CREATE DATABASE IF NOT EXISTS `$name` CHARACTER SET utf8mb4");
db()->exec(file_get_contents(ROOT . '/sql/schema.sql'));
query('INSERT INTO admins (username, password_hash) VALUES (?, ?)
    ON DUPLICATE KEY UPDATE password_hash = VALUES(password_hash)', [$user, password_hash($password, PASSWORD_DEFAULT)]);
echo "Database '$name' is ready. Owner login: $user\n";
