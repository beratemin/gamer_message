<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/includes/bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    gm_json(['ok' => false, 'error' => 'method_not_allowed'], 405);
}

$uid = gm_require_user();
$serverId = isset($_GET['server_id']) ? (int) $_GET['server_id'] : 0;
if ($serverId <= 0) {
    gm_json(['ok' => false, 'error' => 'invalid_server'], 422);
}

$pdo = gm_db();
$stmt = $pdo->prepare(
    'SELECT 1 FROM server_members WHERE server_id = ? AND user_id = ?'
);
$stmt->execute([$serverId, $uid]);
if (!$stmt->fetch()) {
    gm_json(['ok' => false, 'error' => 'forbidden'], 403);
}

$stmt = $pdo->prepare(
    'SELECT u.id, u.username, u.display_name, u.avatar_color, sm.role
     FROM server_members sm
     INNER JOIN users u ON u.id = sm.user_id
     WHERE sm.server_id = ?
     ORDER BY u.display_name'
);
$stmt->execute([$serverId]);
gm_json(['ok' => true, 'members' => $stmt->fetchAll()]);
