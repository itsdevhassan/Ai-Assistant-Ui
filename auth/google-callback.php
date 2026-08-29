<?php
require_once __DIR__ . '/../includes/auth.php';

$code = $_GET['code'] ?? '';
$state = $_GET['state'] ?? '';
$error = $_GET['error'] ?? '';

if ($error) {
    $_SESSION['flash_error'] = 'Google sign-in was cancelled.';
    redirect('/auth/login.php');
}

if (!$code || !$state) {
    $_SESSION['flash_error'] = 'Invalid Google sign-in request.';
    redirect('/auth/login.php');
}

[$ok, $message] = Auth::handleGoogleCallback($code, $state);

if (!$ok) {
    $_SESSION['flash_error'] = $message;
    redirect('/auth/login.php');
}

redirect('/chat.php');
