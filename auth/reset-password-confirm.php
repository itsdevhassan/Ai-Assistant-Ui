<?php
require_once __DIR__ . '/../includes/auth.php';

$token = $_GET['token'] ?? $_POST['token'] ?? '';
$tokenHash = hash('sha256', $token);
$db = Database::getConnection();
$errorMsg = null;
$success = false;

$stmt = $db->prepare(
    'SELECT pr.id, pr.user_id FROM password_resets pr
     WHERE pr.token = :token AND pr.expires_at > NOW() AND pr.used_at IS NULL LIMIT 1'
);
$stmt->execute(['token' => $tokenHash]);
$reset = $stmt->fetch();

if (!$reset) {
    $errorMsg = 'This reset link is invalid or has expired. Please request a new one.';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $reset) {
    if (!verify_csrf($_POST['csrf_token'] ?? null)) {
        $errorMsg = 'Invalid request. Please try again.';
    } else {
        $password = (string) ($_POST['password'] ?? '');
        if (mb_strlen($password) < 8) {
            $errorMsg = 'Password must be at least 8 characters.';
        } else {
            $update = $db->prepare('UPDATE users SET password = :password, updated_at = NOW() WHERE id = :id');
            $update->execute(['password' => password_hash($password, PASSWORD_DEFAULT), 'id' => $reset['user_id']]);

            $db->prepare('UPDATE password_resets SET used_at = NOW() WHERE id = :id')->execute(['id' => $reset['id']]);
            $success = true;
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en" data-theme="dark">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Set new password - <?= e(APP_NAME) ?></title>
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
<link rel="stylesheet" href="../assets/css/style.css">
</head>
<body class="auth-body">
<div class="auth-wrapper">
    <div class="auth-card">
        <a href="../index.php" class="auth-logo"><i class="fa-solid fa-brain"></i> <?= e(APP_NAME) ?></a>
        <h1 class="auth-title">Set a new password</h1>

        <?php if ($errorMsg): ?>
            <div class="alert alert-danger"><?= e($errorMsg) ?></div>
        <?php endif; ?>

        <?php if ($success): ?>
            <div class="alert alert-success">Your password has been updated. You can now log in.</div>
            <a href="login.php" class="btn btn-primary w-100">Go to login</a>
        <?php elseif ($reset): ?>
        <form method="post" novalidate>
            <?= csrf_field() ?>
            <input type="hidden" name="token" value="<?= e($token) ?>">
            <div class="mb-3">
                <label class="form-label">New password</label>
                <input type="password" name="password" class="form-control" required minlength="8" autocomplete="new-password">
            </div>
            <button type="submit" class="btn btn-primary w-100">Update password</button>
        </form>
        <?php endif; ?>

        <p class="auth-footer"><a href="login.php">Back to login</a></p>
    </div>
</div>
</body>
</html>
