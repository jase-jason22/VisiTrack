<?php
require "config.php"; require "layout.php"; require_login();

// ---- Actions: check out / delete ----
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $id = (int)($_POST['id'] ?? 0); $act = $_POST['action'] ?? '';
    if ($act === 'checkout') {
        q($conn, "UPDATE visits SET time_out=? WHERE id=? AND time_out IS NULL", "si", [date('Y-m-d H:i:s'), $id]);
        flash("Visitor checked out.");
    } elseif ($act === 'delete') {
        q($conn, "DELETE FROM visits WHERE id=?", "i", [$id]);
        flash("Record deleted.");
    }
    header("Location: " . (($_POST['back'] ?? '') === 'dashboard.php' ? 'dashboard.php' : 'visitors.php')); exit;
}

// ---- Filters ----
$search = trim($_GET['q'] ?? ''); $status = $_GET['status'] ?? ''; $date = $_GET['date'] ?? '';
$sql = "SELECT v.*, r.full_name rname, r.room_number room FROM visits v LEFT JOIN residents r ON r.id=v.resident_id WHERE 1";
$t = ""; $p = [];
if ($search !== '') {
    $sql .= " AND (v.visitor_name LIKE ? OR r.full_name LIKE ? OR r.room_number LIKE ?)";
    $like = "%$search%"; $t .= "sss"; array_push($p, $like, $like, $like);
}
if ($status === 'inside') $sql .= " AND v.time_out IS NULL";
elseif ($status === 'left') $sql .= " AND v.time_out IS NOT NULL";
if ($date !== '') { $sql .= " AND DATE(v.time_in)=?"; $t .= "s"; $p[] = $date; }
$sql .= " ORDER BY v.time_in DESC LIMIT 500";
$rows = q($conn, $sql, $t, $p);

// ---- CSV export ----
if (isset($_GET['export'])) {
    header('Content-Type: text/csv');
    header('Content-Disposition: attachment; filename="visitor_log_' . date('Ymd_His') . '.csv"');
    $o = fopen('php://output', 'w');
    fputcsv($o, ['Visitor', 'Contact', 'ID Presented', 'Resident', 'Room', 'Purpose', 'Notes', 'Time In', 'Time Out', 'Duration']);
    foreach ($rows as $v) fputcsv($o, [$v['visitor_name'], $v['contact'], $v['id_presented'], $v['rname'], $v['room'], $v['purpose'], $v['notes'], $v['time_in'], $v['time_out'], duration($v['time_in'], $v['time_out'])]);
    exit;
}

page_start("Visitor Log", "visitors.php"); ?>
<div class="topbar"><h2>Visitor log</h2><a class="btn" href="visitor_add.php">+ Check in visitor</a></div>

<form method="GET" class="filters">
    <input type="text" name="q" placeholder="Search visitor, resident or room" value="<?= e($search) ?>">
    <select name="status">
        <option value="">All status</option>
        <option value="inside" <?= $status === 'inside' ? 'selected' : '' ?>>Inside</option>
        <option value="left" <?= $status === 'left' ? 'selected' : '' ?>>Left</option>
    </select>
    <input type="date" name="date" value="<?= e($date) ?>">
    <button class="btn">Filter</button>
    <a class="btn gray" href="visitors.php">Reset</a>
    <button class="btn gray" name="export" value="1">Export CSV</button>
</form>

<div class="panel">
<?php if (!$rows): ?><p class="muted">No records found.</p><?php else: ?>
<table>
    <tr><th>Visitor</th><th>ID</th><th>Visiting</th><th>Purpose</th><th>Time in</th><th>Time out</th><th>Stayed</th><th>Status</th><th></th></tr>
    <?php foreach ($rows as $v): ?>
    <tr>
        <td><?= e($v['visitor_name']) ?><br><span class="muted"><?= e($v['contact']) ?></span></td>
        <td><?= e($v['id_presented']) ?></td>
        <td><?= e($v['rname'] ?? '(removed)') ?><br><span class="muted">Rm <?= e($v['room']) ?></span></td>
        <td><?= e($v['purpose']) ?></td>
        <td><?= fdt($v['time_in']) ?></td>
        <td><?= fdt($v['time_out']) ?></td>
        <td><?= duration($v['time_in'], $v['time_out']) ?></td>
        <td><span class="badge <?= $v['time_out'] ? 'out' : 'in' ?>"><?= $v['time_out'] ? 'Left' : 'Inside' ?></span></td>
        <td>
            <?php if (!$v['time_out']) checkout_form($v['id'], 'visitors.php'); ?>
            <form method="POST" onsubmit="return confirm('Delete this record permanently?')">
                <?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= $v['id'] ?>">
                <button class="btn red sm">Delete</button>
            </form>
        </td>
    </tr>
    <?php endforeach; ?>
</table>
<?php endif; ?>
</div>
<?php page_end(); ?>
//das
