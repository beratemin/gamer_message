<?php

declare(strict_types=1);

/**
 * Long-ish poll: blocks up to ~25s until new messages or timeout.
 */
require_once dirname(__DIR__, 2) . '/includes/bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    gm_json(['ok' => false, 'error' => 'method_not_allowed'], 405);
}

$uid = gm_require_user();
$channelId = isset($_GET['channel_id']) ? (int) $_GET['channel_id'] : 0;
$after = isset($_GET['after_id']) ? (int) $_GET['after_id'] : 0;
if ($channelId <= 0) {
    gm_json(['ok' => false, 'error' => 'invalid_channel'], 422);
}

$pdo = gm_db();
$stmt = $pdo->prepare(
    'SELECT c.id FROM channels c
     INNER JOIN server_members sm ON sm.server_id = c.server_id AND sm.user_id = ?
     WHERE c.id = ?'
);
$stmt->execute([$uid, $channelId]);
if (!$stmt->fetch()) {
    gm_json(['ok' => false, 'error' => 'forbidden'], 403);
}

set_time_limit(35);
$deadline = microtime(true) + 25.0;
$last = $after;

while (microtime(true) < $deadline) {
    $stmt = $pdo->prepare(
        'SELECT m.id, m.body, m.created_at, u.id AS user_id, u.username, u.display_name, u.avatar_color
         FROM messages m
         INNER JOIN users u ON u.id = m.user_id
         WHERE m.channel_id = ? AND m.id > ?
         ORDER BY m.id ASC
         LIMIT 200'
    );
    $stmt->execute([$channelId, $last]);
    $rows = $stmt->fetchAll();
    if ($rows) {
        gm_json(['ok' => true, 'messages' => $rows]);
    }
    usleep(400000);
}

gm_json(['ok' => true, 'messages' => []]);
