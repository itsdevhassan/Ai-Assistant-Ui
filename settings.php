<?php
require_once __DIR__ . '/includes/functions.php';
$user = require_login();
?>
<!DOCTYPE html>
<html lang="en" data-theme="dark">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Settings - <?= e(APP_NAME) ?></title>
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
<link rel="stylesheet" href="assets/css/style.css">
</head>
<body class="settings-body">
<div class="settings-shell">
    <a href="chat.php" class="settings-back"><i class="fa-solid fa-arrow-left"></i> Back to chat</a>
    <h1 class="settings-title">Settings</h1>

    <div id="settingsAlert" class="alert d-none"></div>

    <div class="settings-tabs">
        <button class="settings-tab active" data-tab="account">Account</button>
        <button class="settings-tab" data-tab="appearance">Appearance</button>
        <button class="settings-tab" data-tab="chat">Chat</button>
        <button class="settings-tab" data-tab="privacy">Privacy</button>
    </div>

    <!-- Account -->
    <div class="settings-panel active" id="panel-account">
        <div class="settings-card">
            <h3>Profile</h3>
            <p class="desc">Update your display name.</p>
            <form id="profileForm">
                <?= csrf_field() ?>
                <div class="mb-3">
                    <label class="form-label">Name</label>
                    <input type="text" name="name" class="form-control" value="<?= e($user['name']) ?>" required minlength="2">
                </div>
                <div class="mb-3">
                    <label class="form-label">Email</label>
                    <input type="email" class="form-control" value="<?= e($user['email']) ?>" disabled>
                    <div class="form-text">Email cannot be changed.</div>
                </div>
                <button class="btn btn-primary">Save changes</button>
            </form>
        </div>

        <div class="settings-card">
            <h3>Password</h3>
            <p class="desc">Change your account password.</p>
            <form id="passwordForm">
                <?= csrf_field() ?>
                <div class="mb-3">
                    <label class="form-label">Current password</label>
                    <input type="password" name="current_password" class="form-control" required>
                </div>
                <div class="mb-3">
                    <label class="form-label">New password</label>
                    <input type="password" name="new_password" class="form-control" required minlength="8">
                </div>
                <button class="btn btn-primary">Update password</button>
            </form>
        </div>
    </div>

    <!-- Appearance -->
    <div class="settings-panel" id="panel-appearance">
        <div class="settings-card">
            <h3>Theme</h3>
            <p class="desc">Choose how <?= e(APP_NAME) ?> looks on this device.</p>
            <div class="theme-options">
                <div class="theme-option" data-theme-choice="light"><i class="fa-solid fa-sun"></i> Light</div>
                <div class="theme-option" data-theme-choice="dark"><i class="fa-solid fa-moon"></i> Dark</div>
                <div class="theme-option" data-theme-choice="system"><i class="fa-solid fa-desktop"></i> System</div>
            </div>
        </div>
    </div>

    <!-- Chat -->
    <div class="settings-panel" id="panel-chat">
        <div class="settings-card">
            <h3>Chat preferences</h3>
            <p class="desc">These are saved on this device.</p>
            <div class="switch-row">
                <div><div class="label">Enter to send</div><div class="sub">Press Enter to send messages, Shift+Enter for a new line.</div></div>
                <div class="form-check form-switch"><input class="form-check-input" type="checkbox" id="prefEnterSend" checked></div>
            </div>
            <div class="switch-row">
                <div><div class="label">Show timestamps</div><div class="sub">Display the time next to each message.</div></div>
                <div class="form-check form-switch"><input class="form-check-input" type="checkbox" id="prefTimestamps" checked></div>
            </div>
        </div>
    </div>

    <!-- Privacy -->
    <div class="settings-panel" id="panel-privacy">
        <div class="settings-card">
            <h3>Clear chat history</h3>
            <p class="desc">Permanently delete all of your conversations.</p>
            <button class="btn btn-outline-light" id="clearHistoryBtn"><i class="fa-solid fa-broom"></i> Clear all conversations</button>
        </div>
        <div class="settings-card danger-zone">
            <h3>Delete account</h3>
            <p class="desc">This permanently deletes your account, all conversations, and uploaded files. This cannot be undone.</p>
            <button class="btn btn-outline-danger" id="deleteAccountBtn"><i class="fa-solid fa-trash"></i> Delete my account</button>
        </div>
    </div>
</div>

<script>window.APP_CONFIG = { appUrl: <?= json_encode(APP_URL) ?>, csrfToken: <?= json_encode(csrf_token()) ?>, userTheme: <?= json_encode($user['theme_preference'] ?? 'dark') ?> };</script>
<script src="assets/js/theme.js"></script>
<script src="assets/js/settings.js"></script>
</body>
</html>
