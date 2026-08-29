<?php
/**
 * /api/conversations.php
 * Handles: list, create, rename, delete, search
 */

require_once __DIR__ . '/../includes/functions.php';

header('Content-Type: application/json');

$user = require_login_api();
$db = Database::getConnection();

$method = $_SERVER['REQUEST_METHOD'];
$action = $_GET['action'] ?? '';
$raw = file_get_contents('php://input');
$body = json_decode($raw, true) ?: [];

if ($method === 'GET' && $action === 'list') {
    $stmt = $db->prepare(
        'SELECT id, title, created_at, updated_at FROM conversations
         WHERE user_id = :uid ORDER BY updated_at DESC LIMIT 200'
    );
    $stmt->execute(['uid' => $user['id']]);
    $conversations = $stmt->fetchAll();
    json_response(['success' => true, 'conversations' => $conversations]);
}

if ($method === 'GET' && $action === 'search') {
    $q = clean_str($_GET['q'] ?? '');
    if ($q === '') {
        json_response(['success' => true, 'conversations' => []]);
    }
    // Search conversation titles AND message content
    $stmt = $db->prepare(
        "SELECT DISTINCT c.id, c.title, c.created_at, c.updated_at
         FROM conversations c
         LEFT JOIN messages m ON m.conversation_id = c.id
         WHERE c.user_id = :uid AND (c.title LIKE :q OR m.content LIKE :q)
         ORDER BY c.updated_at DESC LIMIT 50"
    );
    $stmt->execute(['uid' => $user['id'], 'q' => '%' . $q . '%']);
    json_response(['success' => true, 'conversations' => $stmt->fetchAll()]);
}

if ($method === 'POST' && $action === 'create') {
    require_csrf_or_fail();
    $title = clean_str($body['title'] ?? 'New conversation') ?: 'New conversation';

    $stmt = $db->prepare('INSERT INTO conversations (user_id, title, created_at, updated_at) VALUES (:uid, :title, NOW(), NOW())');
    $stmt->execute(['uid' => $user['id'], 'title' => $title]);

    json_response(['success' => true, 'conversation_id' => (int) $db->lastInsertId()]);
}

if ($method === 'POST' && $action === 'rename') {
    require_csrf_or_fail();
    $id = (int) ($body['id'] ?? 0);
    $title = clean_str($body['title'] ?? '');

    if ($id <= 0 || $title === '') {
        json_response(['success' => false, 'error' => 'Invalid request.'], 422);
    }

    $stmt = $db->prepare('UPDATE conversations SET title = :title, updated_at = updated_at WHERE id = :id AND user_id = :uid');
    $stmt->execute(['title' => mb_substr($title, 0, 100), 'id' => $id, 'uid' => $user['id']]);

    json_response(['success' => true]);
}

if ($method === 'POST' && $action === 'delete') {
    require_csrf_or_fail();
    $id = (int) ($body['id'] ?? 0);

    $stmt = $db->prepare('DELETE FROM conversations WHERE id = :id AND user_id = :uid');
    $stmt->execute(['id' => $id, 'uid' => $user['id']]);

    json_response(['success' => true]);
}

if ($method === 'POST' && $action === 'clear_all') {
    require_csrf_or_fail();
    $stmt = $db->prepare('DELETE FROM conversations WHERE user_id = :uid');
    $stmt->execute(['uid' => $user['id']]);
    json_response(['success' => true]);
}

json_response(['success' => false, 'error' => 'Unknown action.'], 400);
