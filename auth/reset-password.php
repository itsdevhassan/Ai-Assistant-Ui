<?php
require_once __DIR__ . '/../includes/auth.php';

$sent = false;
$devLink = null;
$errorMsg = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['csrf_token'] ?? null)) {
        $errorMsg = 'Invalid request. Please try again.';
    } elseif (!rate_limit_check('password_reset_request', 5)) {
        $errorMsg = 'Too many requests. Please try again in a minute.';
    } else {
        $email = strtolower(clean_str($_POST['email'] ?? ''));
        $db = Database::getConnection();
        $stmt = $db->prepare('SELECT id FROM users WHERE email = :email AND password IS NOT NULL');
        $stmt->execute(['email' => $email]);
        $user = $stmt->fetch();

        // Always show success (don't leak which emails are registered)
        $sent = true;

        if ($user) {
            $token = bin2hex(random_bytes(32));
            $insert = $db->prepare(
                'INSERT INTO password_resets (user_id, token, expires_at, created_at) VALUES (:uid, :token, NOW() + INTERVAL 1 HOUR, NOW())'
            );
            $insert->execute(['uid' => $user['id'], 'token' => hash('sha256', $token)]);

            $resetUrl = APP_URL . '/auth/reset-password-confirm.php?token=' . $token;
            $subject = 'Reset your ' . APP_NAME . ' password';
            $message = "Click the link below to reset your password (valid for 1 hour):\n\n$resetUrl\n\nIf you didn't request this, you can ignore this email.";
            $headers = 'From: no-reply@' . parse_url(APP_URL, PHP_URL_HOST);

            // Attempt to send via PHP mail(); requires SMTP configured on the server.
            @mail($email, $subject, $message, $headers);

            if (APP_DEBUG) {
                $devLink = $resetUrl; // shown only when APP_DEBUG=true, for local testing without SMTP
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en" data-theme="dark">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Reset password - <?= e(APP_NAME) ?></title>
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
<link rel="stylesheet" href="../assets/css/style.css">
</head>
<body class="auth-body">
<div class="auth-wrapper">
    <div class="auth-card">
        <a href="../index.php" class="auth-logo"><i class="fa-solid fa-brain"></i> <?= e(APP_NAME) ?></a>
        <h1 class="auth-title">Reset your password</h1>
        <p class="auth-subtitle">Enter your email and we'll send you a reset link.</p>

        <?php if ($errorMsg): ?>
            <div class="alert alert-danger"><?= e($errorMsg) ?></div>
        <?php endif; ?>

        <?php if ($sent): ?>
            <div class="alert alert-success">If an account exists for that email, a reset link has been sent.</div>
            <?php if ($devLink): ?>
                <div class="alert alert-warning small">
                    <strong>Dev mode (APP_DEBUG=true):</strong> SMTP may not be configured on this machine, so here's your reset link directly:<br>
                    <a href="<?= e($devLink) ?>"><?= e($devLink) ?></a>
                </div>
            <?php endif; ?>
        <?php else: ?>
        <form method="post" novalidate>
            <?= csrf_field() ?>
            <div class="mb-3">
                <label class="form-label">Email address</label>
                <input type="email" name="email" class="form-control" required autocomplete="email">
            </div>
            <button type="submit" class="btn btn-primary w-100">Send reset link</button>
        </form>
        <?php endif; ?>

        <p class="auth-footer"><a href="login.php">Back to login</a></p>
    </div>
</div>
</body>
</html>
