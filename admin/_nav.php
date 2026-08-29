<nav class="navbar admin-navbar navbar-expand-lg">
    <div class="container-fluid">
        <a class="navbar-brand" href="index.php"><i class="fa-solid fa-shield-halved"></i> Admin Panel</a>
        <div class="d-flex gap-2">
            <a href="index.php" class="nav-link-admin <?= basename($_SERVER['PHP_SELF']) === 'index.php' ? 'active' : '' ?>">Dashboard</a>
            <a href="users.php" class="nav-link-admin <?= basename($_SERVER['PHP_SELF']) === 'users.php' ? 'active' : '' ?>">Users</a>
            <a href="analytics.php" class="nav-link-admin <?= basename($_SERVER['PHP_SELF']) === 'analytics.php' ? 'active' : '' ?>">Analytics</a>
            <a href="../chat.php" class="nav-link-admin">Back to App</a>
            <a href="../auth/logout.php" class="nav-link-admin text-danger">Logout</a>
        </div>
    </div>
</nav>
