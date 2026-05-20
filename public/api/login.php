<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/includes/bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    gm_json(['ok' => false, 'error' => 'method_not_allowed'], 405);
}

$in = gm_body_json();
$username = isset($in['username']) ? trim((string) $in['username']) : '';
$password = isset($in['password']) ? (string) $in['password'] : '';

if ($username === '' || $password === '') {
    gm_json(['ok' => false, 'error' => 'invalid_credentials'], 422);
}

$pdo = gm_db();
$stmt = $pdo->prepare(
    'SELECT id, username, display_name, avatar_color, password_hash FROM users WHERE username = ?'
);
$stmt->execute([$username]);
$row = $stmt->fetch();
if (!$row || !password_verify($password, $row['password_hash'])) {
    gm_json(['ok' => false, 'error' => 'invalid_credentials'], 401);
}

$_SESSION['user_id'] = (int) $row['id'];
unset($row['password_hash']);
$row['id'] = (int) $row['id'];
gm_json(['ok' => true, 'user' => $row]);
