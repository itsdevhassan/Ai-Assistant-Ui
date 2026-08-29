<?php
require_once __DIR__ . '/../includes/auth.php';

$user = current_user();
if ($user && (int) $user['is_admin'] === 1) {
    redirect('/admin/index.php');
}

$errorMsg = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['csrf_token'] ?? null)) {
        $errorMsg = 'Invalid request. Please try again.';
    } elseif (!rate_limit_check('admin_login', RATE_LIMIT_LOGIN_PER_MINUTE)) {
        $errorMsg = 'Too many attempts. Please wait a minute and try again.';
    } else {
        $email = strtolower(clean_str($_POST['email'] ?? ''));
        $password = (string) ($_POST['password'] ?? '');

        [$ok, $message] = Auth::login($email, $password);

        if ($ok) {
            $me = current_user();
            if (!$me || (int) $me['is_admin'] !== 1) {
                Auth::logout();
                $errorMsg = 'This account does not have admin access.';
            } else {
                redirect('/admin/index.php');
            }
        } else {
            $errorMsg = $message;
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en" data-theme="dark">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Admin Login - <?= e(APP_NAME) ?></title>
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
<link rel="stylesheet" href="../assets/css/style.css">
</head>
<body class="auth-body">
<div class="auth-wrapper">
    <div class="auth-card">
        <div class="auth-logo"><i class="fa-solid fa-shield-halved"></i> Admin Panel</div>
        <h1 class="auth-title">Administrator Login</h1>

        <?php if ($errorMsg): ?>
            <div class="alert alert-danger"><?= e($errorMsg) ?></div>
        <?php endif; ?>

        <form method="post" novalidate>
            <?= csrf_field() ?>
            <div class="mb-3">
                <label class="form-label">Email address</label>
                <input type="email" name="email" class="form-control" required autocomplete="email">
            </div>
            <div class="mb-3">
                <label class="form-label">Password</label>
                <input type="password" name="password" class="form-control" required autocomplete="current-password">
            </div>
            <button type="submit" class="btn btn-primary w-100">Log in</button>
        </form>
        <p class="auth-footer"><a href="../index.php">Back to site</a></p>
    </div>
</div>
</body>
</html>
