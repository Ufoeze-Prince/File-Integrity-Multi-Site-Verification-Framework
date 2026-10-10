<?php
/**
 * Creates a dashboard admin, or resets the password of an existing one.
 *
 *     php bin/create_admin.php admin@example.com
 *
 * The password is asked for on the terminal and stored as a hash.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('This script runs from the command line only.');
}

require __DIR__ . '/../includes/db.php'; // $pdo

$email = trim($argv[1] ?? '');

if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
    fwrite(STDERR, "Usage: php bin/create_admin.php admin@example.com\n");
    exit(1);
}

echo 'Password (min 10 characters): ';
$password = rtrim((string) fgets(STDIN), "\r\n");

if (strlen($password) < 10) {
    fwrite(STDERR, "Password is too short.\n");
    exit(1);
}

$stmt = $pdo->prepare(
    'INSERT INTO admin (email, password) VALUES (:email, :hash)
     ON DUPLICATE KEY UPDATE password = VALUES(password)'
);
$stmt->execute([
    ':email' => $email,
    ':hash'  => password_hash($password, PASSWORD_DEFAULT),
]);

echo "Admin saved: $email\n";
