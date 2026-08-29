<?php
require_once __DIR__ . '/../includes/functions.php';
$admin = require_admin();
$db = Database::getConnection();

$notice = null;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['csrf_token'] ?? null)) {
        $notice = ['type' => 'danger', 'text' => 'Invalid request.'];
    } else {
        $targetId = (int) ($_POST['user_id'] ?? 0);
        $op = $_POST['op'] ?? '';

        if ($targetId === (int) $admin['id'] && in_array($op, ['disable', 'delete'], true)) {
            $notice = ['type' => 'danger', 'text' => 'You cannot disable or delete your own admin account.'];
        } elseif ($op === 'enable') {
            $db->prepare('UPDATE users SET is_active = 1 WHERE id = :id')->execute(['id' => $targetId]);
            $notice = ['type' => 'success', 'text' => 'User enabled.'];
        } elseif ($op === 'disable') {
            $db->prepare('UPDATE users SET is_active = 0 WHERE id = :id')->execute(['id' => $targetId]);
            $notice = ['type' => 'success', 'text' => 'User disabled.'];
        } elseif ($op === 'delete') {
            $db->prepare('DELETE FROM users WHERE id = :id')->execute(['id' => $targetId]);
            $notice = ['type' => 'success', 'text' => 'User and all their data deleted.'];
        } elseif ($op === 'make_admin') {
            $db->prepare('UPDATE users SET is_admin = 1 WHERE id = :id')->execute(['id' => $targetId]);
            $notice = ['type' => 'success', 'text' => 'User promoted to admin.'];
        }
    }
}

$search = clean_str($_GET['q'] ?? '');
if ($search !== '') {
    $stmt = $db->prepare('SELECT * FROM users WHERE name LIKE :q OR email LIKE :q ORDER BY created_at DESC LIMIT 100');
    $stmt->execute(['q' => '%' . $search . '%']);
} else {
    $stmt = $db->query('SELECT * FROM users ORDER BY created_at DESC LIMIT 100');
}
$users = $stmt->fetchAll();
?>
<!DOCTYPE html>
<html lang="en" data-theme="dark">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Manage Users - <?= e(APP_NAME) ?></title>
<link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css">
<link rel="stylesheet" href="../assets/css/style.css">
</head>
<body class="admin-body">
<?php include __DIR__ . '/_nav.php'; ?>

<div class="container-fluid admin-content">
    <div class="d-flex justify-content-between align-items-center mb-3 flex-wrap gap-2">
        <h1 class="h3 mb-0">Users</h1>
        <form class="d-flex" method="get">
            <input type="text" name="q" class="form-control me-2" placeholder="Search name or email" value="<?= e($search) ?>">
            <button class="btn btn-outline-light">Search</button>
        </form>
    </div>

    <?php if ($notice): ?>
        <div class="alert alert-<?= e($notice['type']) ?>"><?= e($notice['text']) ?></div>
    <?php endif; ?>

    <div class="card admin-card">
        <div class="table-responsive">
            <table class="table table-dark table-hover mb-0 align-middle">
                <thead><tr><th>Name</th><th>Email</th><th>Role</th><th>Status</th><th>Joined</th><th>Last login</th><th>Actions</th></tr></thead>
                <tbody>
                <?php foreach ($users as $u): ?>
                    <tr>
                        <td><?= e($u['name']) ?></td>
                        <td><?= e($u['email']) ?></td>
                        <td><?= (int) $u['is_admin'] ? '<span class="badge bg-info">Admin</span>' : 'User' ?></td>
                        <td><?= (int) $u['is_active'] ? '<span class="badge bg-success">Active</span>' : '<span class="badge bg-secondary">Disabled</span>' ?></td>
                        <td><?= e(date('M j, Y', strtotime($u['created_at']))) ?></td>
                        <td><?= $u['last_login'] ? e(time_ago($u['last_login'])) : '—' ?></td>
                        <td class="d-flex gap-1 flex-wrap">
                            <form method="post" onsubmit="return confirm('Are you sure?');">
                                <?= csrf_field() ?>
                                <input type="hidden" name="user_id" value="<?= (int) $u['id'] ?>">
                                <?php if ($u['is_active']): ?>
                                    <button name="op" value="disable" class="btn btn-sm btn-outline-warning">Disable</button>
                                <?php else: ?>
                                    <button name="op" value="enable" class="btn btn-sm btn-outline-success">Enable</button>
                                <?php endif; ?>
                            </form>
                            <?php if (!$u['is_admin']): ?>
                            <form method="post" onsubmit="return confirm('Make this user an admin?');">
                                <?= csrf_field() ?>
                                <input type="hidden" name="user_id" value="<?= (int) $u['id'] ?>">
                                <button name="op" value="make_admin" class="btn btn-sm btn-outline-info">Make admin</button>
                            </form>
                            <?php endif; ?>
                            <form method="post" onsubmit="return confirm('Permanently delete this user and all their data?');">
                                <?= csrf_field() ?>
                                <input type="hidden" name="user_id" value="<?= (int) $u['id'] ?>">
                                <button name="op" value="delete" class="btn btn-sm btn-outline-danger">Delete</button>
                            </form>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>
</body>
</html>
