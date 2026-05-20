<?php
require_once __DIR__ . '/../../includes/bootstrap.php';

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['ok' => false, 'error' => 'method_not_allowed']);
    exit;
}

if (empty($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(['ok' => false, 'error' => 'auth_required']);
    exit;
}

$input = json_decode(file_get_contents('php://input'), true);

$messageId = (int)($input['message_id'] ?? 0);
$body = trim($input['body'] ?? '');

if ($messageId <= 0 || $body === '') {
    http_response_code(400);
    echo json_encode(['ok' => false, 'error' => 'invalid_input']);
    exit;
}

$stmt = $pdo->prepare("
    UPDATE messages
    SET body = ?, edited_at = NOW()
    WHERE id = ? AND user_id = ? AND deleted_at IS NULL
");

$stmt->execute([$body, $messageId, $_SESSION['user_id']]);

if ($stmt->rowCount() === 0) {
    http_response_code(403);
    echo json_encode(['ok' => false, 'error' => 'not_allowed']);
    exit;
}

echo json_encode([
    'ok' => true,
    'message_id' => $messageId,
    'body' => $body
]);