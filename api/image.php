<?php
/**
 * /api/image.php
 * Generates an image from a text prompt and saves it into the conversation.
 */

require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/ai.php';

header('Content-Type: application/json');

$user = require_login_api();
require_rate_limit('image', RATE_LIMIT_IMAGE_PER_MINUTE, (int) $user['id']);
require_csrf_or_fail();

$db = Database::getConnection();

$raw = file_get_contents('php://input');
$body = json_decode($raw, true) ?: [];

$conversationId = (int) ($body['conversation_id'] ?? 0);
$prompt = clean_str($body['prompt'] ?? '');

if ($prompt === '') {
    json_response(['success' => false, 'error' => 'Please describe the image you want to generate.'], 422);
}
if (mb_strlen($prompt) > 1000) {
    json_response(['success' => false, 'error' => 'Prompt is too long (max 1000 characters).'], 422);
}

if ($conversationId <= 0) {
    $stmt = $db->prepare('INSERT INTO conversations (user_id, title, created_at, updated_at) VALUES (:uid, :title, NOW(), NOW())');
    $stmt->execute(['uid' => $user['id'], 'title' => generate_conversation_title('Image: ' . $prompt)]);
    $conversationId = (int) $db->lastInsertId();
} else {
    $stmt = $db->prepare('SELECT id FROM conversations WHERE id = :id AND user_id = :uid');
    $stmt->execute(['id' => $conversationId, 'uid' => $user['id']]);
    if (!$stmt->fetch()) {
        json_response(['success' => false, 'error' => 'Conversation not found.'], 404);
    }
}

// Save the user's image request as a message
$insertUser = $db->prepare(
    'INSERT INTO messages (conversation_id, role, content, message_type, created_at)
     VALUES (:cid, "user", :content, "image_request", NOW())'
);
$insertUser->execute(['cid' => $conversationId, 'content' => $prompt]);

try {
    $imageUrl = AIService::generateImage($prompt);
} catch (Throwable $e) {
    error_log('Image generation error: ' . $e->getMessage());
    json_response(['success' => false, 'error' => $e->getMessage() ?: 'Image generation failed.'], 502);
}

$insertReply = $db->prepare(
    'INSERT INTO messages (conversation_id, role, content, message_type, image_url, created_at)
     VALUES (:cid, "assistant", :content, "image_result", :image_url, NOW())'
);
$insertReply->execute([
    'cid' => $conversationId,
    'content' => 'Generated image for: ' . $prompt,
    'image_url' => $imageUrl,
]);

$db->prepare('UPDATE conversations SET updated_at = NOW() WHERE id = :id')->execute(['id' => $conversationId]);

json_response([
    'success' => true,
    'conversation_id' => $conversationId,
    'image_url' => $imageUrl,
    'message_id' => (int) $db->lastInsertId(),
]);
