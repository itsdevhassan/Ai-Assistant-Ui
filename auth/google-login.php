<?php
require_once __DIR__ . '/../includes/auth.php';

if (GOOGLE_CLIENT_ID === '' || GOOGLE_CLIENT_SECRET === '') {
    http_response_code(500);
    die('Google OAuth is not configured. Set GOOGLE_CLIENT_ID and GOOGLE_CLIENT_SECRET in your .env file. See README.md for setup steps.');
}

header('Location: ' . Auth::googleAuthUrl());
exit;
