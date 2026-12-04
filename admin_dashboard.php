<?php
require "config.php"; require "admin_layout.php"; require_admin();

$totalUsers   = (int)q($conn, "SELECT COUNT(*) c FROM users WHERE role='user'")[0]['c'];
$totalVisits  = (int)q($conn, "SELECT COUNT(*) c FROM visits")[0]['c'];
$activeInside = (int)q($conn, "SELECT COUNT(*) c FROM visits WHERE time_out IS NULL")[0]['c'];
$last7        = (int)q($conn, "SELECT COUNT(*) c FROM visits WHERE time_in >= ?", "s", [date('Y-m-d', strtotime('-6 days'))])[0]['c'];
$today        = (int)q($conn, "SELECT COUNT(*) c FROM visits WHERE DATE(time_in)=?", "s", [date('Y-m-d')])[0]['c'];

$base   = "SELECT v.*, r.full_name rname, r.room_number room FROM visits v LEFT JOIN residents r ON r.id=v.resident_id ";
$recent = q($conn, $base . "ORDER BY v.time_in DESC LIMIT 10");

// daily series for last 7 days
$days = []; for ($i = 6; $i >= 0; $i--) $days[] = date('Y-m-d', strtotime("-$i days"));
$drows = q($conn, "SELECT DATE(time_in) d, COUNT(*) c FROM visits WHERE time_in >= ? GROUP BY DATE(time_in)", "s", [date('Y-m-d', strtotime('-6 days'))]);
$map = []; foreach ($drows as $r) $map[$r['d']] = (int)$r['c'];
$series = []; foreach ($days as $d) $series[] = $map[$d] ?? 0;

$ico_users    = '<path d="M17 21v-2a4 4 0 0 0-4-4H7a4 4 0 0 0-4 4v2"/><circle cx="10" cy="7" r="4"/><path d="M21 21v-2a4 4 0 0 0-3-3.9M16 3.1a4 4 0 0 1 0 7.8"/>';
$ico_visits   = '<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><path d="M14 2v6h6M8 13h8M8 17h8"/>';
$ico_inside   = '<path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M19 8v6M22 11h-6"/>';
$ico_week     = '<rect x="3" y="4" width="18" height="18" rx="2"/><path d="M16 2v4M8 2v4M3 10h18"/>';

$cards = [
    [$totalUsers,   "Registered users", $ico_users,  ""],
    [$totalVisits,  "Total visitors",   $ico_visits, ""],
    [$activeInside, "Visitors inside",  $ico_inside, "green"],
    [$last7,        "Last 7 days",      $ico_week,   "amber"],
];

admin_page_start("Admin Overview", "admin_dashboard.php"); ?>
<div class="topbar">
    <div>
        <h2>Dashboard Overview</h2>
        <p>System-wide summary of users and visitor activity.</p>
    </div>
    <div class="top-actions">
        <a class="btn" href="admin_users.php">Manage users</a>
        <a class="btn gray" href="admin_visitors.php">View visitors</a>
    </div>
</div>

<div class="cards">
    <?php foreach ($cards as [$num, $label, $icon, $cls]): ?>
    <div class="card">
        <div class="card-icon <?= $cls ?>"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><?= $icon ?></svg></div>
        <div class="num"><?= (int)$num ?></div>
        <div class="lbl"><?= $label ?></div>
    </div>
    <?php endforeach; ?>
</div>

<div class="panel">
    <div class="panel-title"><h2>Recent visitor activity</h2><a href="admin_visitors.php">View all &rarr;</a></div>
    <?php if (!$recent): ?><p class="muted">No visits recorded yet.</p><?php else: ?>
    <table>
        <tr><th>Visitor</th><th>Visiting</th><th>Purpose</th><th>Time in</th><th>Time out</th><th>Status</th></tr>
        <?php foreach ($recent as $v): ?>
        <tr>
            <td><?= e($v['visitor_name']) ?></td>
            <td><strong><?= e($v['rname'] ?? '(removed)') ?></strong> <span class="muted">Rm <?= e($v['room']) ?></span></td>
            <td><?= e($v['purpose']) ?></td>
            <td><?= fdt($v['time_in']) ?></td>
            <td><?= fdt($v['time_out']) ?></td>
            <td><span class="badge <?= $v['time_out'] ? 'gray' : 'green' ?>"><?= $v['time_out'] ? 'Left' : 'Inside' ?></span></td>
        </tr>
        <?php endforeach; ?>
    </table>
    <?php endif; ?>
</div>

<div class="panel">
    <div class="panel-title"><h2>Daily visitors (last 7 days)</h2><span class="muted"><?= (int)$today ?> today</span></div>
    <table>
        <tr><th>Day</th><th>Visitors</th></tr>
        <?php foreach ($days as $i => $d): ?>
        <tr><td><?= date('D, M j', strtotime($d)) ?></td><td><?= (int)$series[$i] ?></td></tr>
        <?php endforeach; ?>
    </table>
</div>
<?php admin_page_end(); ?> 
//asdassf 
