<?php
/**
 * /api/messages.php
 * Handles: list (for a conversation), like/dislike, edit user message
 */

require_once __DIR__ . '/../includes/functions.php';

header('Content-Type: application/json');

$user = require_login_api();
$db = Database::getConnection();

$method = $_SERVER['REQUEST_METHOD'];
$action = $_GET['action'] ?? '';
$raw = file_get_contents('php://input');
$body = json_decode($raw, true) ?: [];

function ownsConversation(PDO $db, int $conversationId, int $userId): bool
{
    $stmt = $db->prepare('SELECT id FROM conversations WHERE id = :id AND user_id = :uid');
    $stmt->execute(['id' => $conversationId, 'uid' => $userId]);
    return (bool) $stmt->fetch();
}

if ($method === 'GET' && $action === 'list') {
    $conversationId = (int) ($_GET['conversation_id'] ?? 0);
    if (!ownsConversation($db, $conversationId, $user['id'])) {
        json_response(['success' => false, 'error' => 'Conversation not found.'], 404);
    }

    $stmt = $db->prepare(
        'SELECT id, role, content, message_type, image_url, file_name, feedback, created_at
         FROM messages WHERE conversation_id = :cid ORDER BY id ASC'
    );
    $stmt->execute(['cid' => $conversationId]);
    json_response(['success' => true, 'messages' => $stmt->fetchAll()]);
}

if ($method === 'POST' && $action === 'feedback') {
    require_csrf_or_fail();
    $messageId = (int) ($body['message_id'] ?? 0);
    $feedback = in_array($body['feedback'] ?? '', ['like', 'dislike', 'none'], true) ? $body['feedback'] : 'none';

    $stmt = $db->prepare(
        'UPDATE messages m
         JOIN conversations c ON c.id = m.conversation_id
         SET m.feedback = :fb
         WHERE m.id = :mid AND c.user_id = :uid'
    );
    $stmt->execute(['fb' => $feedback, 'mid' => $messageId, 'uid' => $user['id']]);

    json_response(['success' => true]);
}

if ($method === 'POST' && $action === 'delete') {
    require_csrf_or_fail();
    $messageId = (int) ($body['message_id'] ?? 0);

    $stmt = $db->prepare(
        'DELETE m FROM messages m
         JOIN conversations c ON c.id = m.conversation_id
         WHERE m.id = :mid AND c.user_id = :uid'
    );
    $stmt->execute(['mid' => $messageId, 'uid' => $user['id']]);

    json_response(['success' => true]);
}

json_response(['success' => false, 'error' => 'Unknown action.'], 400);
