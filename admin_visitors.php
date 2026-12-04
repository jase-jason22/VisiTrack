<?php
require "config.php"; require "admin_layout.php"; require_admin();

$search = trim($_GET['q'] ?? '');
$status = $_GET['status'] ?? '';
$date   = $_GET['date'] ?? '';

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

// CSV export
if (isset($_GET['export'])) {
    header('Content-Type: text/csv');
    header('Content-Disposition: attachment; filename="admin_visitor_log_' . date('Ymd_His') . '.csv"');
    $o = fopen('php://output', 'w');
    fputcsv($o, ['Visitor', 'Contact', 'ID Presented', 'Resident', 'Room', 'Purpose', 'Notes', 'Time In', 'Time Out', 'Duration']);
    foreach ($rows as $v) fputcsv($o, [$v['visitor_name'], $v['contact'], $v['id_presented'], $v['rname'], $v['room'], $v['purpose'], $v['notes'], $v['time_in'], $v['time_out'], duration($v['time_in'], $v['time_out'])]);
    exit;
}

admin_page_start("Visitor Management", "admin_visitors.php"); ?>
<div class="topbar">
    <div>
        <h2>Visitor Management</h2>
        <p>All visitor records across the system.</p>
    </div>
    <div class="top-actions">
        <a class="btn gray" href="admin_visitors.php?export=1&q=<?= urlencode($search) ?>&status=<?= urlencode($status) ?>&date=<?= urlencode($date) ?>">Export CSV</a>
    </div>
</div>

<form method="GET" class="filters">
    <input type="text" name="q" placeholder="Search visitor, resident or room" value="<?= e($search) ?>">
    <select name="status">
        <option value="">All status</option>
        <option value="inside" <?= $status === 'inside' ? 'selected' : '' ?>>Inside</option>
        <option value="left" <?= $status === 'left' ? 'selected' : '' ?>>Left</option>
    </select>
    <input type="date" name="date" value="<?= e($date) ?>">
    <button class="btn">Filter</button>
    <a class="btn gray" href="admin_visitors.php">Reset</a>
</form>

<div class="panel">
<?php if (!$rows): ?><p class="muted">No records found.</p><?php else: ?>
<table>
    <tr><th>Visitor</th><th>ID</th><th>Visiting</th><th>Purpose</th><th>Time in</th><th>Time out</th><th>Stayed</th><th>Status</th></tr>
    <?php foreach ($rows as $v): ?>
    <tr>
        <td><?= e($v['visitor_name']) ?><br><span class="muted"><?= e($v['contact']) ?></span></td>
        <td><?= e($v['id_presented']) ?></td>
        <td><?= e($v['rname'] ?? '(removed)') ?><br><span class="muted">Rm <?= e($v['room']) ?></span></td>
        <td><?= e($v['purpose']) ?></td>
        <td><?= fdt($v['time_in']) ?></td>
        <td><?= fdt($v['time_out']) ?></td>
        <td><?= duration($v['time_in'], $v['time_out']) ?></td>
        <td><span class="badge <?= $v['time_out'] ? 'gray' : 'green' ?>"><?= $v['time_out'] ? 'Left' : 'Inside' ?></span></td>
    </tr>
    <?php endforeach; ?>
</table>
<?php endif; ?>
</div>
<?php admin_page_end(); ?>
//istoy
