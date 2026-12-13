<?php
// Usage: php scripts/create_user.php <username> <password> "<Full Name>" <admin|staff|manager>
declare(strict_types=1);
require dirname(__DIR__) . '/src/bootstrap.php';
if ($argc !== 5 || !in_array($argv[4], ['admin', 'staff', 'manager'], true) || strlen($argv[2]) < 8) {
    fwrite(STDERR, "Usage: php scripts/create_user.php <username> <password(min 8)> \"<Full Name>\" <admin|staff|manager>\n");
    exit(1);
}
Database::pdo()->prepare('INSERT INTO users (username, password_hash, full_name, role) VALUES (:u, :h, :n, :r)
                          ON CONFLICT (username) DO UPDATE SET password_hash = EXCLUDED.password_hash, role = EXCLUDED.role')
    ->execute([':u' => $argv[1], ':h' => password_hash($argv[2], PASSWORD_BCRYPT), ':n' => $argv[3], ':r' => $argv[4]]);
echo "User {$argv[1]} ({$argv[4]}) saved.\n";
