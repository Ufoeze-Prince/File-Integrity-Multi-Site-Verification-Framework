<?php
require __DIR__ . '/../../includes/db.php';
require __DIR__ . '/../includes/auth.php';

start_admin_session();

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !isset($_POST['user'], $_POST['password'])) {
    http_response_code(400);
    exit('Bad request');
}

$stmt = $pdo->prepare('SELECT id, email, password FROM admin WHERE email = ? LIMIT 1');
$stmt->execute([trim($_POST['user'])]);
$admin = $stmt->fetch();

// Same message for an unknown email and a wrong password, so the form
// does not reveal which admin accounts exist.
if (!$admin || !password_verify($_POST['password'], $admin['password'])) {
    exit('Invalid email or password');
}

session_regenerate_id(true);
$_SESSION['id']    = $admin['id'];
$_SESSION['email'] = $admin['email'];

echo 'ok';
