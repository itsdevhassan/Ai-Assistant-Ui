<?php
/**
 * /api/auth.php
 * Handles: register, login, logout, update_profile, change_password, delete_account
 */

require_once __DIR__ . '/../includes/auth.php';

header('Content-Type: application/json');

$action = $_GET['action'] ?? $_POST['action'] ?? '';
$raw = file_get_contents('php://input');
$body = json_decode($raw, true) ?: [];
$input = array_merge($_POST, is_array($body) ? $body : []);

switch ($action) {

    case 'register':
        require_rate_limit('register', RATE_LIMIT_LOGIN_PER_MINUTE);
        require_csrf_or_fail();

        $name = clean_str($input['name'] ?? '');
        $email = strtolower(clean_str($input['email'] ?? ''));
        $password = (string) ($input['password'] ?? '');

        [$ok, $message] = Auth::register($name, $email, $password);
        json_response(['success' => $ok, 'message' => $message]);
        break;

    case 'login':
        require_rate_limit('login', RATE_LIMIT_LOGIN_PER_MINUTE);
        require_csrf_or_fail();

        $email = strtolower(clean_str($input['email'] ?? ''));
        $password = (string) ($input['password'] ?? '');

        [$ok, $message] = Auth::login($email, $password);
        json_response(['success' => $ok, 'message' => $message]);
        break;

    case 'logout':
        require_csrf_or_fail();
        Auth::logout();
        json_response(['success' => true, 'message' => 'Logged out.']);
        break;

    case 'update_profile':
        $user = require_login_api();
        require_csrf_or_fail();

        $name = clean_str($input['name'] ?? '');
        if (mb_strlen($name) < 2) {
            json_response(['success' => false, 'error' => 'Please enter a valid name.'], 422);
        }

        $db = Database::getConnection();
        $stmt = $db->prepare('UPDATE users SET name = :name, updated_at = NOW() WHERE id = :id');
        $stmt->execute(['name' => $name, 'id' => $user['id']]);

        json_response(['success' => true, 'message' => 'Profile updated.']);
        break;

    case 'change_password':
        $user = require_login_api();
        require_csrf_or_fail();

        $current = (string) ($input['current_password'] ?? '');
        $new = (string) ($input['new_password'] ?? '');

        $db = Database::getConnection();
        $stmt = $db->prepare('SELECT password FROM users WHERE id = :id');
        $stmt->execute(['id' => $user['id']]);
        $row = $stmt->fetch();

        if (empty($row['password'])) {
            json_response(['success' => false, 'error' => 'This account uses Google sign-in and has no password set.'], 422);
        }
        if (!password_verify($current, $row['password'])) {
            json_response(['success' => false, 'error' => 'Current password is incorrect.'], 422);
        }
        if (mb_strlen($new) < 8) {
            json_response(['success' => false, 'error' => 'New password must be at least 8 characters.'], 422);
        }

        $update = $db->prepare('UPDATE users SET password = :password, updated_at = NOW() WHERE id = :id');
        $update->execute(['password' => password_hash($new, PASSWORD_DEFAULT), 'id' => $user['id']]);

        json_response(['success' => true, 'message' => 'Password changed successfully.']);
        break;

    case 'update_theme':
        $user = require_login_api();
        require_csrf_or_fail();
        $theme = in_array($input['theme'] ?? '', ['light', 'dark', 'system'], true) ? $input['theme'] : 'system';

        $db = Database::getConnection();
        $stmt = $db->prepare('UPDATE users SET theme_preference = :t WHERE id = :id');
        $stmt->execute(['t' => $theme, 'id' => $user['id']]);
        json_response(['success' => true]);
        break;

    case 'delete_account':
        $user = require_login_api();
        require_csrf_or_fail();

        $db = Database::getConnection();
        $stmt = $db->prepare('DELETE FROM users WHERE id = :id');
        $stmt->execute(['id' => $user['id']]);
        Auth::logout();

        json_response(['success' => true, 'message' => 'Account deleted.']);
        break;

    case 'me':
        $user = current_user();
        json_response(['success' => true, 'user' => $user]);
        break;

    default:
        json_response(['success' => false, 'error' => 'Unknown action.'], 400);
}
