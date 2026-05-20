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
    'SELECT id, name, channel_type, sort_order FROM channels WHERE server_id = ? ORDER BY sort_order, id'
);
$stmt->execute([$serverId]);
gm_json(['ok' => true, 'channels' => $stmt->fetchAll()]);
