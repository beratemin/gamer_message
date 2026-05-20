<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/includes/bootstrap.php';

$uid = gm_require_user();
$pdo = gm_db();

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $channelId = isset($_GET['channel_id']) ? (int) $_GET['channel_id'] : 0;
    $after = isset($_GET['after_id']) ? (int) $_GET['after_id'] : 0;
    if ($channelId <= 0) {
        gm_json(['ok' => false, 'error' => 'invalid_channel'], 422);
    }
    $stmt = $pdo->prepare(
        'SELECT c.id, c.channel_type FROM channels c
         INNER JOIN server_members sm ON sm.server_id = c.server_id AND sm.user_id = ?
         WHERE c.id = ?'
    );
    $stmt->execute([$uid, $channelId]);
    $ch = $stmt->fetch();
    if (!$ch || $ch['channel_type'] !== 'voice') {
        gm_json(['ok' => false, 'error' => 'voice_channel_required'], 403);
    }

    $stmt = $pdo->prepare(
        'SELECT id, from_user_id, to_user_id, signal_type, payload, created_at
         FROM voice_signals
         WHERE channel_id = ? AND id > ? AND (to_user_id IS NULL OR to_user_id = ? OR from_user_id = ?)
         ORDER BY id ASC
         LIMIT 100'
    );
    $stmt->execute([$channelId, $after, $uid, $uid]);
    $rows = $stmt->fetchAll();
    foreach ($rows as &$row) {
        if (isset($row['payload']) && is_string($row['payload'])) {
            $decoded = json_decode($row['payload'], true);
            $row['payload'] = $decoded !== null ? $decoded : $row['payload'];
        }
    }
    unset($row);
    gm_json(['ok' => true, 'signals' => $rows]);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $in = gm_body_json();
    $channelId = isset($in['channel_id']) ? (int) $in['channel_id'] : 0;
    $type = isset($in['signal_type']) ? (string) $in['signal_type'] : '';
    $payload = $in['payload'] ?? null;
    $toUser = isset($in['to_user_id']) ? (int) $in['to_user_id'] : null;

    if ($channelId <= 0 || !in_array($type, ['offer', 'answer', 'ice', 'leave'], true)) {
        gm_json(['ok' => false, 'error' => 'invalid_signal'], 422);
    }
    if (!is_array($payload) && !is_object($payload)) {
        gm_json(['ok' => false, 'error' => 'invalid_payload'], 422);
    }

    $stmt = $pdo->prepare(
        'SELECT c.id FROM channels c
         INNER JOIN server_members sm ON sm.server_id = c.server_id AND sm.user_id = ?
         WHERE c.id = ? AND c.channel_type = "voice"'
    );
    $stmt->execute([$uid, $channelId]);
    if (!$stmt->fetch()) {
        gm_json(['ok' => false, 'error' => 'forbidden'], 403);
    }

    $payloadJson = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    $stmt = $pdo->prepare(
        'INSERT INTO voice_signals (channel_id, from_user_id, to_user_id, signal_type, payload)
         VALUES (?,?,?,?,?)'
    );
    $stmt->execute([
        $channelId,
        $uid,
        $toUser ?: null,
        $type,
        $payloadJson,
    ]);
    gm_json(['ok' => true, 'id' => (int) $pdo->lastInsertId()]);
}

gm_json(['ok' => false, 'error' => 'method_not_allowed'], 405);
