<?php
declare(strict_types=1);
// Usage: php bin/create_admin.php "Name" admin@example.com 'Password123'
require __DIR__ . '/../src/autoload.php';
App\Env::load(__DIR__ . '/../.env');

if ($argc !== 4) { fwrite(STDERR, "Usage: php bin/create_admin.php NAME EMAIL PASSWORD\n"); exit(1); }
[, $name, $email, $password] = $argv;
if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($password) < 8) { fwrite(STDERR, "Invalid email or password (min 8 chars)\n"); exit(1); }

$st = App\Db::pdo()->prepare("INSERT INTO users (name, email, password_hash, role_id)
                              VALUES (?, ?, ?, (SELECT id FROM roles WHERE name = 'admin'))");
$st->execute([$name, strtolower($email), password_hash($password, PASSWORD_DEFAULT)]);
echo "Admin created: $email\n";
