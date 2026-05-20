<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/includes/bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    gm_json(['ok' => false, 'error' => 'method_not_allowed'], 405);
}

$uid = gm_require_user();
$in = gm_body_json();
$slug = isset($in['slug']) ? trim(strtolower((string) $in['slug'])) : '';
if ($slug === '') {
    gm_json(['ok' => false, 'error' => 'invalid_slug'], 422);
}

$pdo = gm_db();
$stmt = $pdo->prepare('SELECT id FROM servers WHERE slug = ?');
$stmt->execute([$slug]);
$row = $stmt->fetch();
if (!$row) {
    gm_json(['ok' => false, 'error' => 'server_not_found'], 404);
}
$sid = (int) $row['id'];

$stmt = $pdo->prepare('SELECT 1 FROM server_members WHERE server_id = ? AND user_id = ?');
$stmt->execute([$sid, $uid]);
if ($stmt->fetch()) {
    gm_json(['ok' => true, 'server_id' => $sid, 'already_member' => true]);
}

$pdo->prepare('INSERT INTO server_members (server_id, user_id, role) VALUES (?,?,?)')
    ->execute([$sid, $uid, 'member']);

gm_json(['ok' => true, 'server_id' => $sid]);
