<?php
/**
 * Authentication logic: register, login, logout, Google OAuth.
 */

require_once __DIR__ . '/functions.php';

class Auth
{
    public static function register(string $name, string $email, string $password): array
    {
        $db = Database::getConnection();

        if (mb_strlen($name) < 2 || mb_strlen($name) > 100) {
            return [false, 'Please enter a valid name.'];
        }
        if (!valid_email($email)) {
            return [false, 'Please enter a valid email address.'];
        }
        if (mb_strlen($password) < 8) {
            return [false, 'Password must be at least 8 characters long.'];
        }

        $stmt = $db->prepare('SELECT id FROM users WHERE email = :email');
        $stmt->execute(['email' => $email]);
        if ($stmt->fetch()) {
            return [false, 'An account with this email already exists.'];
        }

        $hash = password_hash($password, PASSWORD_DEFAULT);

        $insert = $db->prepare(
            'INSERT INTO users (name, email, password, created_at, updated_at)
             VALUES (:name, :email, :password, NOW(), NOW())'
        );
        $insert->execute(['name' => $name, 'email' => $email, 'password' => $hash]);

        $userId = (int) $db->lastInsertId();
        self::startSession($userId);

        return [true, 'Account created successfully.'];
    }

    public static function login(string $email, string $password): array
    {
        $db = Database::getConnection();
        $stmt = $db->prepare('SELECT * FROM users WHERE email = :email');
        $stmt->execute(['email' => $email]);
        $user = $stmt->fetch();

        if (!$user || empty($user['password']) || !password_verify($password, $user['password'])) {
            return [false, 'Incorrect email or password.'];
        }

        if ((int) $user['is_active'] === 0) {
            return [false, 'This account has been disabled. Contact support.'];
        }

        $update = $db->prepare('UPDATE users SET last_login = NOW() WHERE id = :id');
        $update->execute(['id' => $user['id']]);

        self::startSession((int) $user['id']);
        return [true, 'Logged in successfully.'];
    }

    public static function startSession(int $userId): void
    {
        session_regenerate_id(true);
        $_SESSION['user_id'] = $userId;
        $_SESSION['logged_in_at'] = time();
    }

    public static function logout(): void
    {
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $params = session_get_cookie_params();
            setcookie(session_name(), '', time() - 42000, $params['path'], $params['domain'], $params['secure'], $params['httponly']);
        }
        session_destroy();
    }

    /**
     * Build the Google OAuth 2.0 authorization URL.
     */
    public static function googleAuthUrl(): string
    {
        $state = bin2hex(random_bytes(16));
        $_SESSION['oauth_state'] = $state;

        $params = [
            'client_id' => GOOGLE_CLIENT_ID,
            'redirect_uri' => GOOGLE_REDIRECT_URI,
            'response_type' => 'code',
            'scope' => 'openid email profile',
            'state' => $state,
            'access_type' => 'online',
            'prompt' => 'select_account',
        ];
        return 'https://accounts.google.com/o/oauth2/v2/auth?' . http_build_query($params);
    }

    /**
     * Exchange an authorization code for tokens, then fetch the user's profile,
     * and create/login the local user account.
     */
    public static function handleGoogleCallback(string $code, string $state): array
    {
        if (empty($_SESSION['oauth_state']) || !hash_equals($_SESSION['oauth_state'], $state)) {
            return [false, 'Invalid OAuth state. Please try logging in again.'];
        }
        unset($_SESSION['oauth_state']);

        // Exchange code for access token
        $tokenResponse = self::httpPost('https://oauth2.googleapis.com/token', [
            'code' => $code,
            'client_id' => GOOGLE_CLIENT_ID,
            'client_secret' => GOOGLE_CLIENT_SECRET,
            'redirect_uri' => GOOGLE_REDIRECT_URI,
            'grant_type' => 'authorization_code',
        ]);

        $tokenData = json_decode($tokenResponse, true);
        if (empty($tokenData['access_token'])) {
            error_log('Google token exchange failed: ' . $tokenResponse);
            return [false, 'Google authentication failed. Please try again.'];
        }

        // Fetch user profile
        $ch = curl_init('https://www.googleapis.com/oauth2/v3/userinfo');
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_HTTPHEADER, ['Authorization: Bearer ' . $tokenData['access_token']]);
        $profileResponse = curl_exec($ch);
        curl_close($ch);

        $profile = json_decode($profileResponse, true);
        if (empty($profile['sub']) || empty($profile['email'])) {
            error_log('Google profile fetch failed: ' . $profileResponse);
            return [false, 'Could not retrieve your Google profile.'];
        }

        $db = Database::getConnection();

        // Match by google_id first, then by email (to link existing accounts)
        $stmt = $db->prepare('SELECT * FROM users WHERE google_id = :gid OR email = :email LIMIT 1');
        $stmt->execute(['gid' => $profile['sub'], 'email' => $profile['email']]);
        $user = $stmt->fetch();

        if ($user) {
            $update = $db->prepare(
                'UPDATE users SET google_id = :gid, avatar = COALESCE(:avatar, avatar), last_login = NOW(), updated_at = NOW() WHERE id = :id'
            );
            $update->execute([
                'gid' => $profile['sub'],
                'avatar' => $profile['picture'] ?? null,
                'id' => $user['id'],
            ]);
            $userId = (int) $user['id'];
        } else {
            $insert = $db->prepare(
                'INSERT INTO users (name, email, google_id, avatar, created_at, updated_at, last_login)
                 VALUES (:name, :email, :gid, :avatar, NOW(), NOW(), NOW())'
            );
            $insert->execute([
                'name' => $profile['name'] ?? 'Google User',
                'email' => $profile['email'],
                'gid' => $profile['sub'],
                'avatar' => $profile['picture'] ?? null,
            ]);
            $userId = (int) $db->lastInsertId();
        }

        self::startSession($userId);
        return [true, 'Logged in with Google successfully.'];
    }

    private static function httpPost(string $url, array $fields): string
    {
        $ch = curl_init($url);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_POST, true);
        curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($fields));
        curl_setopt($ch, CURLOPT_TIMEOUT, 15);
        $response = curl_exec($ch);
        curl_close($ch);
        return $response !== false ? $response : '{}';
    }
}
