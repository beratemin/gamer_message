<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/includes/bootstrap.php';

$uid = gm_require_user();
$pdo = gm_db();
$stmt = $pdo->prepare(
    'SELECT id, username, display_name, avatar_color, created_at FROM users WHERE id = ?'
);
$stmt->execute([$uid]);
$user = $stmt->fetch();
if (!$user) {
    gm_json(['ok' => false, 'error' => 'not_found'], 404);
}
$user['id'] = (int) $user['id'];
gm_json(['ok' => true, 'user' => $user]);
