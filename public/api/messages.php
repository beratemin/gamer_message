<?php
require_once __DIR__ . '/../../includes/bootstrap.php';

header('Content-Type: application/json');

if (empty($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode([
        'ok' => false,
        'error' => 'auth_required'
    ]);
    exit;
}

$uid = (int) $_SESSION['user_id'];

if ($_SERVER['REQUEST_METHOD'] === 'GET') {
    $channelId = (int)($_GET['channel_id'] ?? 0);
    $after = (int)($_GET['after_id'] ?? 0);

    if ($channelId <= 0) {
        http_response_code(400);
        echo json_encode([
            'ok' => false,
            'error' => 'invalid_channel'
        ]);
        exit;
    }

    gm_assert_channel_member($pdo, $uid, $channelId);

    if ($after > 0) {
        $stmt = $pdo->prepare("
            SELECT 
                m.id,
                m.body,
                m.created_at,
                m.edited_at,
                u.id AS user_id,
                u.username,
                u.display_name,
                u.avatar_color
            FROM messages m
            INNER JOIN users u ON u.id = m.user_id
            WHERE m.channel_id = ?
              AND m.id > ?
              AND m.deleted_at IS NULL
            ORDER BY m.id ASC
            LIMIT 200
        ");

        $stmt->execute([$channelId, $after]);
    } else {
        $stmt = $pdo->prepare("
            SELECT 
                m.id,
                m.body,
                m.created_at,
                m.edited_at,
                u.id AS user_id,
                u.username,
                u.display_name,
                u.avatar_color
            FROM messages m
            INNER JOIN users u ON u.id = m.user_id
            WHERE m.channel_id = ?
              AND m.deleted_at IS NULL
            ORDER BY m.id DESC
            LIMIT 100
        ");

        $stmt->execute([$channelId]);
    }

    $rows = $stmt->fetchAll();

    if ($after <= 0) {
        $rows = array_reverse($rows);
    }

    echo json_encode([
        'ok' => true,
        'messages' => $rows
    ]);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $input = json_decode(file_get_contents('php://input'), true);

    $channelId = (int)($input['channel_id'] ?? 0);
    $body = trim($input['body'] ?? '');

    if ($channelId <= 0 || $body === '') {
        http_response_code(400);
        echo json_encode([
            'ok' => false,
            'error' => 'invalid_input'
        ]);
        exit;
    }

    gm_assert_channel_member($pdo, $uid, $channelId);

    $stmt = $pdo->prepare("
        INSERT INTO messages (channel_id, user_id, body)
        VALUES (?, ?, ?)
    ");

    $stmt->execute([$channelId, $uid, $body]);

    $messageId = (int)$pdo->lastInsertId();

    $stmt = $pdo->prepare("
        SELECT 
            m.id,
            m.body,
            m.created_at,
            m.edited_at,
            u.id AS user_id,
            u.username,
            u.display_name,
            u.avatar_color
        FROM messages m
        INNER JOIN users u ON u.id = m.user_id
        WHERE m.id = ?
          AND m.deleted_at IS NULL
        LIMIT 1
    ");

    $stmt->execute([$messageId]);
    $message = $stmt->fetch();

    echo json_encode([
        'ok' => true,
        'message' => $message
    ]);
    exit;
}

http_response_code(405);
echo json_encode([
    'ok' => false,
    'error' => 'method_not_allowed'
]);