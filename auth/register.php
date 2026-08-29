<?php
require_once __DIR__ . '/../includes/auth.php';

if (current_user()) {
    redirect('/chat.php');
}

$googleConfigured = GOOGLE_CLIENT_ID !== '' && GOOGLE_CLIENT_SECRET !== '';
?>
<!DOCTYPE html>
<html lang="en" data-theme="dark">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Sign up - <?= e(APP_NAME) ?></title>
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
<link rel="stylesheet" href="../assets/css/style.css">
</head>
<body class="auth-body">
<div class="auth-wrapper">
    <div class="auth-card">
        <a href="../index.php" class="auth-logo"><i class="fa-solid fa-brain"></i> <?= e(APP_NAME) ?></a>
        <h1 class="auth-title">Create your account</h1>
        <p class="auth-subtitle">Start chatting with your AI assistant in seconds.</p>

        <div id="authAlert" class="alert d-none" role="alert"></div>

        <?php if ($googleConfigured): ?>
        <a href="google-login.php" class="btn btn-google w-100 mb-3">
            <i class="fa-brands fa-google"></i> Continue with Google
        </a>
        <div class="auth-divider"><span>or</span></div>
        <?php endif; ?>

        <form id="registerForm" novalidate>
            <?= csrf_field() ?>
            <div class="mb-3">
                <label class="form-label">Full name</label>
                <input type="text" name="name" class="form-control" required minlength="2" maxlength="100" autocomplete="name">
            </div>
            <div class="mb-3">
                <label class="form-label">Email address</label>
                <input type="email" name="email" class="form-control" required autocomplete="email">
            </div>
            <div class="mb-3">
                <label class="form-label">Password</label>
                <input type="password" name="password" class="form-control" required minlength="8" autocomplete="new-password">
                <div class="form-text">At least 8 characters.</div>
            </div>
            <button type="submit" class="btn btn-primary w-100" id="registerBtn">
                <span class="btn-text">Create account</span>
                <span class="spinner-border spinner-border-sm d-none" role="status"></span>
            </button>
        </form>

        <p class="auth-footer">Already have an account? <a href="login.php">Log in</a></p>
    </div>
</div>
<script src="../assets/js/auth.js"></script>
</body>
</html>
