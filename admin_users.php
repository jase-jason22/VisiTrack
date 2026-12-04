<?php
require "config.php"; require "admin_layout.php"; require_admin();

// ---- Deactivate / activate accounts (admin only) ----
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $id  = (int)($_POST['id'] ?? 0);
    $act = $_POST['action'] ?? '';

    if (($act === 'deactivate' || $act === 'activate') && $id) {
        $target = q($conn, "SELECT role FROM users WHERE id=?", "i", [$id]);
        if ($target && $target[0]['role'] === 'admin') {
            flash("You cannot deactivate the administrator account.", "error");
        } else {
            $val = $act === 'deactivate' ? 0 : 1;
            q($conn, "UPDATE users SET active=? WHERE id=?", "ii", [$val, $id]);
            flash($act === 'deactivate' ? "Account deactivated." : "Account activated.");
        }
    }
    header("Location: admin_users.php"); exit;
}

$search = trim($_GET['q'] ?? '');
$sql = "SELECT id, username, email, role, active, failed_attempts, created_at FROM users WHERE 1";
$t = ""; $p = [];
if ($search !== '') {
    $sql .= " AND (username LIKE ? OR email LIKE ?)";
    $like = "%$search%"; $t .= "ss"; array_push($p, $like, $like);
}
$sql .= " ORDER BY (role='admin') DESC, username";
$users = q($conn, $sql, $t, $p);

admin_page_start("User Management", "admin_users.php"); ?>
<div class="topbar">
    <div>
        <h2>User Management</h2>
        <p>View, search, and manage registered accounts.</p>
    </div>
</div>

<form method="GET" class="filters">
    <input type="text" name="q" placeholder="Search by username or email" value="<?= e($search) ?>">
    <button class="btn">Search</button>
    <?php if ($search !== ''): ?><a class="btn gray" href="admin_users.php">Reset</a><?php endif; ?>
</form>

<div class="panel">
<?php if (!$users): ?><p class="muted">No users found.</p><?php else: ?>
<table>
    <tr><th>Username</th><th>Email</th><th>Role</th><th>Status</th><th>Failed attempts</th><th>Joined</th><th></th></tr>
    <?php foreach ($users as $u): ?>
    <tr>
        <td><?= e($u['username']) ?></td>
        <td><?= e($u['email']) ?></td>
        <td><span class="badge <?= $u['role'] === 'admin' ? 'purple' : 'gray' ?>"><?= e($u['role']) ?></span></td>
        <td><span class="badge <?= $u['active'] ? 'green' : 'red' ?>"><?= $u['active'] ? 'Active' : 'Deactivated' ?></span></td>
        <td><?= (int)$u['failed_attempts'] ?></td>
        <td><?= fdt($u['created_at']) ?></td>
        <td>
            <?php if ($u['role'] !== 'admin'): ?>
            <form method="POST" onsubmit="return confirm('<?= $u['active'] ? 'Deactivate' : 'Activate' ?> this account?')">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="<?= $u['active'] ? 'deactivate' : 'activate' ?>">
                <input type="hidden" name="id" value="<?= (int)$u['id'] ?>">
                <button class="btn <?= $u['active'] ? 'red' : 'green' ?> sm"><?= $u['active'] ? 'Deactivate' : 'Activate' ?></button>
            </form>
            <?php else: ?><span class="muted">—</span><?php endif; ?>
        </td>
    </tr>
    <?php endforeach; ?>
</table>
<?php endif; ?>
</div>
<?php admin_page_end(); ?>
//afdaad
