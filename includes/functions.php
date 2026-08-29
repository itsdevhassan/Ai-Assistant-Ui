<?php
/**
 * General-purpose helper functions shared across the app.
 */

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/security.php';

function current_user(): ?array
{
    if (empty($_SESSION['user_id'])) {
        return null;
    }
    static $cached = null;
    if ($cached !== null) {
        return $cached;
    }
    $db = Database::getConnection();
    $stmt = $db->prepare('SELECT id, name, email, avatar, is_admin, is_active, theme_preference, created_at FROM users WHERE id = :id');
    $stmt->execute(['id' => $_SESSION['user_id']]);
    $user = $stmt->fetch();
    if (!$user || (int) $user['is_active'] === 0) {
        // Account disabled or missing: force logout
        session_destroy();
        return null;
    }
    $cached = $user;
    return $user;
}

function require_login(): array
{
    $user = current_user();
    if (!$user) {
        if (str_contains($_SERVER['REQUEST_URI'] ?? '', '/api/')) {
            json_response(['success' => false, 'error' => 'You must be logged in.'], 401);
        }
        header('Location: ' . APP_URL . '/auth/login.php');
        exit;
    }
    return $user;
}

function require_admin(): array
{
    $user = current_user();
    if (!$user || (int) $user['is_admin'] !== 1) {
        header('Location: ' . APP_URL . '/admin/login.php');
        exit;
    }
    return $user;
}

function require_login_api(): array
{
    $user = current_user();
    if (!$user) {
        json_response(['success' => false, 'error' => 'You must be logged in.'], 401);
    }
    return $user;
}

function generate_conversation_title(string $firstMessage): string
{
    $title = trim(preg_replace('/\s+/', ' ', $firstMessage));
    if (mb_strlen($title) > 60) {
        $title = mb_substr($title, 0, 57) . '...';
    }
    return $title !== '' ? $title : 'New conversation';
}

function time_ago(string $datetime): string
{
    $diff = time() - strtotime($datetime);
    if ($diff < 60) return 'just now';
    if ($diff < 3600) return floor($diff / 60) . 'm ago';
    if ($diff < 86400) return floor($diff / 3600) . 'h ago';
    if ($diff < 604800) return floor($diff / 86400) . 'd ago';
    return date('M j, Y', strtotime($datetime));
}

/**
 * Group conversations into buckets: Today / Yesterday / Previous 7 Days / Older
 */
function group_conversations_by_date(array $conversations): array
{
    $groups = ['Today' => [], 'Yesterday' => [], 'Previous 7 Days' => [], 'Older' => []];
    $today = date('Y-m-d');
    $yesterday = date('Y-m-d', strtotime('-1 day'));
    $weekAgo = strtotime('-7 days');

    foreach ($conversations as $conv) {
        $convDate = date('Y-m-d', strtotime($conv['updated_at']));
        if ($convDate === $today) {
            $groups['Today'][] = $conv;
        } elseif ($convDate === $yesterday) {
            $groups['Yesterday'][] = $conv;
        } elseif (strtotime($conv['updated_at']) >= $weekAgo) {
            $groups['Previous 7 Days'][] = $conv;
        } else {
            $groups['Older'][] = $conv;
        }
    }
    return array_filter($groups, fn($g) => count($g) > 0);
}

function redirect(string $path): void
{
    header('Location: ' . APP_URL . $path);
    exit;
}
