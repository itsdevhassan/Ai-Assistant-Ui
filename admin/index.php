<?php
require_once __DIR__ . '/../includes/functions.php';
$admin = require_admin();
$db = Database::getConnection();

$stats = [
    'total_users' => (int) $db->query('SELECT COUNT(*) FROM users')->fetchColumn(),
    'active_users_7d' => (int) $db->query("SELECT COUNT(*) FROM users WHERE last_login > (NOW() - INTERVAL 7 DAY)")->fetchColumn(),
    'total_conversations' => (int) $db->query('SELECT COUNT(*) FROM conversations')->fetchColumn(),
    'total_messages' => (int) $db->query('SELECT COUNT(*) FROM messages')->fetchColumn(),
    'ai_messages' => (int) $db->query("SELECT COUNT(*) FROM messages WHERE role = 'assistant' AND message_type = 'text'")->fetchColumn(),
    'image_generations' => (int) $db->query("SELECT COUNT(*) FROM messages WHERE message_type = 'image_result'")->fetchColumn(),
];

$recentUsers = $db->query('SELECT id, name, email, avatar, is_active, created_at FROM users ORDER BY created_at DESC LIMIT 8')->fetchAll();
?>
<!DOCTYPE html>
<html lang="en" data-theme="dark">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Admin Dashboard - <?= e(APP_NAME) ?></title>
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
<link rel="stylesheet" href="../assets/css/style.css">
</head>
<body class="admin-body">
<?php include __DIR__ . '/_nav.php'; ?>

<div class="container-fluid admin-content">
    <h1 class="h3 mb-4">Dashboard</h1>

    <div class="row g-3 mb-4">
        <div class="col-6 col-md-4 col-lg-2">
            <div class="stat-card">
                <div class="stat-value"><?= number_format($stats['total_users']) ?></div>
                <div class="stat-label">Total Users</div>
            </div>
        </div>
        <div class="col-6 col-md-4 col-lg-2">
            <div class="stat-card">
                <div class="stat-value"><?= number_format($stats['active_users_7d']) ?></div>
                <div class="stat-label">Active (7d)</div>
            </div>
        </div>
        <div class="col-6 col-md-4 col-lg-2">
            <div class="stat-card">
                <div class="stat-value"><?= number_format($stats['total_conversations']) ?></div>
                <div class="stat-label">Conversations</div>
            </div>
        </div>
        <div class="col-6 col-md-4 col-lg-2">
            <div class="stat-card">
                <div class="stat-value"><?= number_format($stats['total_messages']) ?></div>
                <div class="stat-label">Messages</div>
            </div>
        </div>
        <div class="col-6 col-md-4 col-lg-2">
            <div class="stat-card">
                <div class="stat-value"><?= number_format($stats['ai_messages']) ?></div>
                <div class="stat-label">AI Replies</div>
            </div>
        </div>
        <div class="col-6 col-md-4 col-lg-2">
            <div class="stat-card">
                <div class="stat-value"><?= number_format($stats['image_generations']) ?></div>
                <div class="stat-label">Images Generated</div>
            </div>
        </div>
    </div>

    <div class="card admin-card">
        <div class="card-header d-flex justify-content-between align-items-center">
            <span>Recent Registrations</span>
            <a href="users.php" class="btn btn-sm btn-outline-light">View all users</a>
        </div>
        <div class="table-responsive">
            <table class="table table-dark table-hover mb-0 align-middle">
                <thead><tr><th>Name</th><th>Email</th><th>Status</th><th>Joined</th></tr></thead>
                <tbody>
                <?php foreach ($recentUsers as $u): ?>
                    <tr>
                        <td><?= e($u['name']) ?></td>
                        <td><?= e($u['email']) ?></td>
                        <td>
                            <?php if ($u['is_active']): ?>
                                <span class="badge bg-success">Active</span>
                            <?php else: ?>
                                <span class="badge bg-secondary">Disabled</span>
                            <?php endif; ?>
                        </td>
                        <td><?= e(date('M j, Y', strtotime($u['created_at']))) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>
</body>
</html>
