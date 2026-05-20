<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/includes/bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    gm_json(['ok' => false, 'error' => 'method_not_allowed'], 405);
}

$in = gm_body_json();
$username = isset($in['username']) ? trim((string) $in['username']) : '';
$password = isset($in['password']) ? (string) $in['password'] : '';
$display = isset($in['display_name']) ? trim((string) $in['display_name']) : $username;

if ($username === '' || strlen($username) < 3 || strlen($username) > 32) {
    gm_json(['ok' => false, 'error' => 'invalid_username'], 422);
}
if ($password === '' || strlen($password) < 6) {
    gm_json(['ok' => false, 'error' => 'invalid_password'], 422);
}

if (!preg_match('/^[a-zA-Z0-9_]+$/', $username)) {
    gm_json(['ok' => false, 'error' => 'username_alphanumeric'], 422);
}

$pdo = gm_db();
$stmt = $pdo->prepare('SELECT id FROM users WHERE username = ?');
$stmt->execute([$username]);
if ($stmt->fetch()) {
    gm_json(['ok' => false, 'error' => 'username_taken'], 409);
}

$colors = ['#5865F2', '#57F287', '#FEE75C', '#EB459E', '#ED4245', '#00D4AA', '#9B59B6'];
$hash = $colors[crc32($username) % count($colors)];

$hashPass = password_hash($password, PASSWORD_DEFAULT);
$stmt = $pdo->prepare(
    'INSERT INTO users (username, password_hash, display_name, avatar_color) VALUES (?,?,?,?)'
);
$stmt->execute([$username, $hashPass, $display !== '' ? $display : $username, $hash]);
$uid = (int) $pdo->lastInsertId();

$_SESSION['user_id'] = $uid;
gm_json(['ok' => true, 'user' => ['id' => $uid, 'username' => $username, 'display_name' => $display]]);
