<?php
require_once __DIR__ . '/../includes/functions.php';
$admin = require_admin();
$db = Database::getConnection();

$dailyMessages = $db->query(
    "SELECT DATE(created_at) as d, COUNT(*) as cnt FROM messages
     WHERE created_at > (NOW() - INTERVAL 14 DAY)
     GROUP BY DATE(created_at) ORDER BY d ASC"
)->fetchAll();

$dailySignups = $db->query(
    "SELECT DATE(created_at) as d, COUNT(*) as cnt FROM users
     WHERE created_at > (NOW() - INTERVAL 14 DAY)
     GROUP BY DATE(created_at) ORDER BY d ASC"
)->fetchAll();

$topConversations = $db->query(
    "SELECT c.title, u.name, COUNT(m.id) as msg_count
     FROM conversations c
     JOIN users u ON u.id = c.user_id
     JOIN messages m ON m.conversation_id = c.id
     GROUP BY c.id ORDER BY msg_count DESC LIMIT 10"
)->fetchAll();
?>
<!DOCTYPE html>
<html lang="en" data-theme="dark">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Analytics - <?= e(APP_NAME) ?></title>
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
<link rel="stylesheet" href="../assets/css/style.css">
</head>
<body class="admin-body">
<?php include __DIR__ . '/_nav.php'; ?>

<div class="container-fluid admin-content">
    <h1 class="h3 mb-4">Analytics</h1>

    <div class="row g-3 mb-4">
        <div class="col-md-6">
            <div class="card admin-card">
                <div class="card-header">Messages per day (last 14 days)</div>
                <div class="card-body">
                    <?php if (empty($dailyMessages)): ?>
                        <p class="text-muted mb-0">No data yet.</p>
                    <?php endif; ?>
                    <?php foreach ($dailyMessages as $row): ?>
                        <div class="d-flex justify-content-between border-bottom border-secondary py-1">
                            <span><?= e($row['d']) ?></span>
                            <strong><?= (int) $row['cnt'] ?></strong>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
        <div class="col-md-6">
            <div class="card admin-card">
                <div class="card-header">New signups per day (last 14 days)</div>
                <div class="card-body">
                    <?php if (empty($dailySignups)): ?>
                        <p class="text-muted mb-0">No data yet.</p>
                    <?php endif; ?>
                    <?php foreach ($dailySignups as $row): ?>
                        <div class="d-flex justify-content-between border-bottom border-secondary py-1">
                            <span><?= e($row['d']) ?></span>
                            <strong><?= (int) $row['cnt'] ?></strong>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
    </div>

    <div class="card admin-card">
        <div class="card-header">Most active conversations</div>
        <div class="table-responsive">
            <table class="table table-dark table-hover mb-0">
                <thead><tr><th>Title</th><th>User</th><th>Messages</th></tr></thead>
                <tbody>
                <?php foreach ($topConversations as $c): ?>
                    <tr>
                        <td><?= e($c['title']) ?></td>
                        <td><?= e($c['name']) ?></td>
                        <td><?= (int) $c['msg_count'] ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>
</body>
</html>
