<?php
/**
 * /api/chat.php
 * Core AI chat endpoint. Streams the AI response via Server-Sent Events.
 *
 * Actions:
 *   POST ?action=send        -> send a new user message, stream back AI reply
 *   POST ?action=regenerate  -> regenerate the last AI reply in a conversation
 */

require_once __DIR__ . '/../includes/functions.php';
require_once __DIR__ . '/../includes/ai.php';

$user = require_login_api();
$db = Database::getConnection();

$action = $_GET['action'] ?? 'send';

// Rate limit BEFORE we open a streaming response
require_rate_limit('chat', RATE_LIMIT_CHAT_PER_MINUTE, (int) $user['id']);

// CSRF check (token passed as query param or header since EventSource-style
// fetch POST is used from the frontend, not a native EventSource GET)
require_csrf_or_fail();

function fetchConversationMessages(PDO $db, int $conversationId): array
{
    $stmt = $db->prepare(
        'SELECT id, role, content, message_type, image_url, created_at
         FROM messages WHERE conversation_id = :cid ORDER BY id ASC'
    );
    $stmt->execute(['cid' => $conversationId]);
    return $stmt->fetchAll();
}

function startStreamHeaders(): void
{
    header('Content-Type: text/event-stream');
    header('Cache-Control: no-cache');
    header('X-Accel-Buffering: no'); // disable nginx buffering if present
    header('Connection: keep-alive');
    while (ob_get_level() > 0) {
        ob_end_flush();
    }
    ob_implicit_flush(true);
    set_time_limit(120);
    ignore_user_abort(false);
}

// -----------------------------------------------------------------
// SEND
// -----------------------------------------------------------------
if ($action === 'send') {
    $raw = file_get_contents('php://input');
    $body = json_decode($raw, true) ?: [];

    $conversationId = (int) ($body['conversation_id'] ?? 0);
    $content = clean_str($body['content'] ?? '');
    $imageUrl = clean_str($body['image_url'] ?? '') ?: null;
    $fileName = clean_str($body['file_name'] ?? '') ?: null;
    $messageType = $imageUrl ? 'image' : 'text';

    if ($content === '' && !$imageUrl) {
        json_response(['success' => false, 'error' => 'Message cannot be empty.'], 422);
    }
    if (mb_strlen($content) > 8000) {
        json_response(['success' => false, 'error' => 'Message is too long (max 8000 characters).'], 422);
    }

    // Create conversation if needed
    if ($conversationId <= 0) {
        $stmt = $db->prepare('INSERT INTO conversations (user_id, title, created_at, updated_at) VALUES (:uid, :title, NOW(), NOW())');
        $stmt->execute(['uid' => $user['id'], 'title' => generate_conversation_title($content ?: 'Image message')]);
        $conversationId = (int) $db->lastInsertId();
    } else {
        $stmt = $db->prepare('SELECT id, title FROM conversations WHERE id = :id AND user_id = :uid');
        $stmt->execute(['id' => $conversationId, 'uid' => $user['id']]);
        $conv = $stmt->fetch();
        if (!$conv) {
            json_response(['success' => false, 'error' => 'Conversation not found.'], 404);
        }
    }

    // Save the user message (what the user actually typed/sees)
    $insert = $db->prepare(
        'INSERT INTO messages (conversation_id, role, content, message_type, image_url, file_name, created_at)
         VALUES (:cid, "user", :content, :mtype, :image_url, :file_name, NOW())'
    );
    $insert->execute([
        'cid' => $conversationId,
        'content' => $content,
        'mtype' => $messageType,
        'image_url' => $imageUrl,
        'file_name' => $fileName,
    ]);
    $userMessageId = (int) $db->lastInsertId();

    // If a non-image document was attached, try to extract its text so the
    // AI can actually analyze it (supported for .txt/.csv; see ai.php for
    // the documented PDF/DOCX limitation). This extra context is sent to
    // the AI only — it does not change what's stored/displayed for the user.
    $fileContextNote = null;
    if ($fileName && !$imageUrl) {
        $ext = strtolower(pathinfo($fileName, PATHINFO_EXTENSION));
        $storedPathGuess = APP_ROOT . '/uploads/files/';
        // The actual stored (randomized) filename isn't tracked on the message
        // row, so we look it up from the most recent upload by this user.
        $uploadStmt = $db->prepare('SELECT stored_name FROM uploads WHERE user_id = :uid AND original_name = :name ORDER BY id DESC LIMIT 1');
        $uploadStmt->execute(['uid' => $user['id'], 'name' => $fileName]);
        $uploadRow = $uploadStmt->fetch();
        if ($uploadRow) {
            $extracted = AIService::extractTextFromFile($storedPathGuess . $uploadRow['stored_name'], $ext);
            if ($extracted !== '') {
                $fileContextNote = "The user attached a file named \"$fileName\". Its content:\n\n$extracted";
            } elseif (in_array($ext, ['pdf', 'docx'], true)) {
                $fileContextNote = "The user attached a file named \"$fileName\" ($ext). This server build cannot extract text from $ext files yet — ask the user to paste the relevant text if you need its contents.";
            }
        }
    }

    // Build AI context (with summarization for long conversations)
    $history = fetchConversationMessages($db, $conversationId);

    $summary = null;
    if (count($history) > AIService::SUMMARIZE_AFTER) {
        $older = array_slice($history, 0, count($history) - AIService::MAX_CONTEXT_MESSAGES);
        $summary = AIService::summarizeMessages($older);
    }

    $contextMessages = AIService::buildContext($history, $summary);
    if ($fileContextNote) {
        $contextMessages[] = ['role' => 'system', 'content' => $fileContextNote];
    }

    startStreamHeaders();
    echo "data: " . json_encode(['conversation_id' => $conversationId, 'user_message_id' => $userMessageId]) . "\n\n";
    @flush();

    if (!AIService::isConfigured()) {
        $fallback = "AI API is not configured yet. Please set AI_API_URL and AI_API_KEY in your .env file to enable real responses.";
        echo "data: " . json_encode(['delta' => $fallback]) . "\n\n";
        @flush();
        $fullText = $fallback;
    } else {
        try {
            $fullText = AIService::chatStream($contextMessages);
        } catch (Throwable $e) {
            error_log('Chat stream error: ' . $e->getMessage());
            $fullText = 'AI service is temporarily unavailable. Please try again in a moment.';
            echo "data: " . json_encode(['error' => $fullText]) . "\n\n";
            @flush();
        }
    }

    // Save assistant reply
    $insertReply = $db->prepare(
        'INSERT INTO messages (conversation_id, role, content, message_type, created_at) VALUES (:cid, "assistant", :content, "text", NOW())'
    );
    $insertReply->execute(['cid' => $conversationId, 'content' => $fullText]);
    $assistantMessageId = (int) $db->lastInsertId();

    // Touch conversation updated_at, and set title from first message if still default
    $db->prepare('UPDATE conversations SET updated_at = NOW() WHERE id = :id')->execute(['id' => $conversationId]);

    echo "data: " . json_encode(['done' => true, 'assistant_message_id' => $assistantMessageId]) . "\n\n";
    @flush();
    exit;
}

// -----------------------------------------------------------------
// REGENERATE
// -----------------------------------------------------------------
if ($action === 'regenerate') {
    $raw = file_get_contents('php://input');
    $body = json_decode($raw, true) ?: [];
    $conversationId = (int) ($body['conversation_id'] ?? 0);

    $stmt = $db->prepare('SELECT id FROM conversations WHERE id = :id AND user_id = :uid');
    $stmt->execute(['id' => $conversationId, 'uid' => $user['id']]);
    if (!$stmt->fetch()) {
        json_response(['success' => false, 'error' => 'Conversation not found.'], 404);
    }

    // Remove the most recent assistant message (if any) so we don't duplicate history
    $last = $db->prepare(
        'SELECT id FROM messages WHERE conversation_id = :cid AND role = "assistant" ORDER BY id DESC LIMIT 1'
    );
    $last->execute(['cid' => $conversationId]);
    $lastAssistant = $last->fetch();
    if ($lastAssistant) {
        $db->prepare('DELETE FROM messages WHERE id = :id')->execute(['id' => $lastAssistant['id']]);
    }

    $history = fetchConversationMessages($db, $conversationId);
    $summary = null;
    if (count($history) > AIService::SUMMARIZE_AFTER) {
        $older = array_slice($history, 0, count($history) - AIService::MAX_CONTEXT_MESSAGES);
        $summary = AIService::summarizeMessages($older);
    }
    $contextMessages = AIService::buildContext($history, $summary);

    startStreamHeaders();

    if (!AIService::isConfigured()) {
        $fallback = "AI API is not configured yet. Please set AI_API_URL and AI_API_KEY in your .env file.";
        echo "data: " . json_encode(['delta' => $fallback]) . "\n\n";
        @flush();
        $fullText = $fallback;
    } else {
        try {
            $fullText = AIService::chatStream($contextMessages);
        } catch (Throwable $e) {
            error_log('Regenerate stream error: ' . $e->getMessage());
            $fullText = 'AI service is temporarily unavailable. Please try again in a moment.';
            echo "data: " . json_encode(['error' => $fullText]) . "\n\n";
            @flush();
        }
    }

    $insertReply = $db->prepare(
        'INSERT INTO messages (conversation_id, role, content, message_type, created_at) VALUES (:cid, "assistant", :content, "text", NOW())'
    );
    $insertReply->execute(['cid' => $conversationId, 'content' => $fullText]);
    $assistantMessageId = (int) $db->lastInsertId();

    $db->prepare('UPDATE conversations SET updated_at = NOW() WHERE id = :id')->execute(['id' => $conversationId]);

    echo "data: " . json_encode(['done' => true, 'assistant_message_id' => $assistantMessageId]) . "\n\n";
    @flush();
    exit;
}

json_response(['success' => false, 'error' => 'Unknown action.'], 400);
