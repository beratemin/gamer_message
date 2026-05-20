<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/includes/bootstrap.php';

$uid = gm_require_user();
$pdo = gm_db();

function gm_slugify(string $name): string
{
    $s = strtolower(trim($name));
    $s = preg_replace('/[^a-z0-9]+/', '-', $s) ?: 'server';
    $s = trim($s, '-') ?: 'server';
    if (strlen($s) > 72) {
        $s = substr($s, 0, 72);
    }
    return $s;
}

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $stmt = $pdo->prepare(
        'SELECT s.id, s.name, s.slug, s.icon_emoji, sm.role
         FROM servers s
         INNER JOIN server_members sm ON sm.server_id = s.id AND sm.user_id = ?
         ORDER BY s.name'
    );
    $stmt->execute([$uid]);
    gm_json(['ok' => true, 'servers' => $stmt->fetchAll()]);
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $in = gm_body_json();
    $name = isset($in['name']) ? trim((string) $in['name']) : '';
    $icon = isset($in['icon_emoji']) ? trim((string) $in['icon_emoji']) : '🎮';
    if ($name === '' || strlen($name) > 64) {
        gm_json(['ok' => false, 'error' => 'invalid_name'], 422);
    }
    if (mb_strlen($icon) > 8) {
        $icon = '🎮';
    }

    $base = gm_slugify($name);
    $slug = $base;
    $n = 0;
    while (true) {
        $chk = $pdo->prepare('SELECT id FROM servers WHERE slug = ?');
        $chk->execute([$slug]);
        if (!$chk->fetch()) {
            break;
        }
        $n++;
        $slug = $base . '-' . $n;
    }

    $pdo->beginTransaction();
    try {
        $stmt = $pdo->prepare(
            'INSERT INTO servers (owner_id, name, slug, icon_emoji) VALUES (?,?,?,?)'
        );
        $stmt->execute([$uid, $name, $slug, $icon]);
        $sid = (int) $pdo->lastInsertId();

        $pdo->prepare(
            'INSERT INTO server_members (server_id, user_id, role) VALUES (?,?,?)'
        )->execute([$sid, $uid, 'owner']);

        $pdo->prepare(
            "INSERT INTO channels (server_id, name, channel_type, sort_order) VALUES
            (?, ?, 'text', 1), (?, ?, 'text', 2), (?, 'Voice Lounge', 'voice', 3)"
        )->execute([$sid, 'general', $sid, 'clips-and-highlights', $sid]);

        $pdo->commit();
    } catch (Throwable $e) {
        $pdo->rollBack();
        gm_json(['ok' => false, 'error' => 'server_create_failed'], 500);
    }

    gm_json(['ok' => true, 'server' => ['id' => $sid, 'name' => $name, 'slug' => $slug]]);
}

gm_json(['ok' => false, 'error' => 'method_not_allowed'], 405);
