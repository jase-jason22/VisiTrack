<?php
require "config.php"; require "layout.php"; require_login();

/* ---------- helpers (dashboard only) ---------- */
function cnt($conn, $sql, $t = "", $p = []) { return (int)q($conn, $sql, $t, $p)[0]['c']; }

// Percentage chip: [text, css class]
function chip($now, $prev) {
    if ($prev == 0) return $now > 0 ? ['New', 'up'] : ['No data', 'flat'];
    $p = (int)round(($now - $prev) / $prev * 100);
    if ($p > 0) return [$p . '% up', 'up'];
    if ($p < 0) return [abs($p) . '% down', 'down'];
    return ['No change', 'flat'];
}

// Counts per day for the last $days days, oldest first. $col is a fixed internal column name.
function daily_series($conn, $col, $days = 7) {
    $start = date('Y-m-d', strtotime('-' . ($days - 1) . ' days'));
    $rows = q($conn, "SELECT DATE($col) d, COUNT(*) c FROM visits WHERE $col >= ? GROUP BY DATE($col)", "s", [$start]);
    $map = [];
    foreach ($rows as $r) $map[$r['d']] = (int)$r['c'];
    $out = [];
    for ($i = $days - 1; $i >= 0; $i--) $out[] = $map[date('Y-m-d', strtotime("-$i days"))] ?? 0;
    return $out;
}

// Tiny bar chart for the stat cards
function spark($vals, $color) {
    $max = max(1, max($vals));
    $h = '<div class="spark" style="--c:' . $color . '">';
    foreach ($vals as $v) {
        $px = max(4, (int)round($v / $max * 32));
        $h .= '<i class="' . ($v ? '' : 'dim') . '" style="height:' . $px . 'px"></i>';
    }
    return $h . '</div>';
}

/* ---------- numbers ---------- */
$today = date('Y-m-d'); $yest = date('Y-m-d', strtotime('-1 day'));
$monthStart = date('Y-m-01');
$prevMonthStart = date('Y-m-01', strtotime('first day of last month'));

$inToday   = cnt($conn, "SELECT COUNT(*) c FROM visits WHERE DATE(time_in)=?",  "s", [$today]);
$inYest    = cnt($conn, "SELECT COUNT(*) c FROM visits WHERE DATE(time_in)=?",  "s", [$yest]);
$outToday  = cnt($conn, "SELECT COUNT(*) c FROM visits WHERE DATE(time_out)=?", "s", [$today]);
$outYest   = cnt($conn, "SELECT COUNT(*) c FROM visits WHERE DATE(time_out)=?", "s", [$yest]);
$inside    = cnt($conn, "SELECT COUNT(*) c FROM visits WHERE time_out IS NULL");
$monthNow  = cnt($conn, "SELECT COUNT(*) c FROM visits WHERE time_in >= ?", "s", [$monthStart]);
$monthPrev = cnt($conn, "SELECT COUNT(*) c FROM visits WHERE time_in >= ? AND time_in < ?", "ss", [$prevMonthStart, $monthStart]);
$resCount  = cnt($conn, "SELECT COUNT(*) c FROM residents");

$inSeries  = daily_series($conn, 'time_in');
$outSeries = daily_series($conn, 'time_out');

/* last 6 months of visits */
$months = [];
for ($i = 5; $i >= 0; $i--) {
    $k = date('Y-m', strtotime($i === 0 ? 'first day of this month' : "first day of -$i month"));
    $months[$k] = 0;
}
$mrows = q($conn, "SELECT DATE_FORMAT(time_in,'%Y-%m') m, COUNT(*) c FROM visits WHERE time_in >= ? GROUP BY m",
           "s", [date('Y-m-01', strtotime('first day of -5 month'))]);
foreach ($mrows as $r) if (isset($months[$r['m']])) $months[$r['m']] = (int)$r['c'];
$maxMonth = max(1, max($months));
$curMonthKey = date('Y-m');

/* purposes this month -> donut */
$purp = q($conn, "SELECT purpose, COUNT(*) c FROM visits WHERE time_in >= ? GROUP BY purpose ORDER BY c DESC", "s", [$monthStart]);
$purpTotal = 0; foreach ($purp as $r) $purpTotal += (int)$r['c'];
$legend = array_slice($purp, 0, 4);
if (count($purp) > 4) {
    $rest = 0; foreach (array_slice($purp, 4) as $r) $rest += (int)$r['c'];
    $legend[] = ['purpose' => 'Other', 'c' => $rest];
}
$palette = ['#7841E8', '#F5B02E', '#2FBF71', '#9B6BFF', '#c9c9d6'];
$stops = []; $acc = 0;
foreach ($legend as $i => $r) {
    $from = $acc; $acc += $purpTotal ? $r['c'] / $purpTotal * 100 : 0;
    $stops[] = $palette[$i] . ' ' . round($from, 2) . '% ' . round($acc, 2) . '%';
}
$donutBg = $purpTotal ? 'conic-gradient(' . implode(', ', $stops) . ')' : 'conic-gradient(#ECECF3 0 100%)';

/* tables */
$base   = "SELECT v.*, r.full_name rname, r.room_number room FROM visits v LEFT JOIN residents r ON r.id=v.resident_id ";
$now    = q($conn, $base . "WHERE v.time_out IS NULL ORDER BY v.time_in DESC");
$recent = q($conn, $base . "ORDER BY v.time_in DESC LIMIT 8");

$hour = (int)date('G');
$greet = $hour < 12 ? 'Good Morning' : ($hour < 18 ? 'Good Afternoon' : 'Good Evening');

$ico_cal = '<rect x="3" y="4" width="18" height="18" rx="2"/><path d="M16 2v4M8 2v4M3 10h18"/>';

$cards = [
    [chip($inToday, $inYest),   "Today Visitors In",   $inToday,  $inSeries,  '#7841E8'],
    [chip($outToday, $outYest), "Today Visitors Out",  $outToday, $outSeries, '#E0524D'],
    [['Live', 'live'],          "Visitors Inside Now", $inside,   $inSeries,  '#2FBF71'],
    [chip($monthNow, $monthPrev), "Monthly Visitors",  $monthNow, array_values($months), '#F5A25D'],
];

page_start("Dashboard", "dashboard.php"); ?>
<div class="dash-head">
    <div>
        <h2><?= $greet ?>, <?= e($_SESSION['username']) ?> &#128075;</h2>
        <p>Manage your visitors with VisiTrack and keep your building organized.</p>
    </div>
    <div class="top-actions">
        <a class="btn" href="visitor_add.php">+ Check in visitor</a>
        <div class="date-chip"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><?= $ico_cal ?></svg><?= date('M j, Y') ?></div>
    </div>
</div>

<div class="dash-grid">
<div class="dash-main">

    <div class="stat-cards">
        <?php foreach ($cards as [$ch, $label, $num, $series, $color]): ?>
        <div class="stat-card">
            <span class="chip <?= $ch[1] ?>"><?= e($ch[0]) ?></span>
            <div class="stat-label"><?= e($label) ?></div>
            <div class="stat-row">
                <div class="num"><?= (int)$num ?></div>
                <?= spark($series, $color) ?>
            </div>
        </div>
        <?php endforeach; ?>
    </div>

    <div class="panel">
        <div class="panel-title"><h2>Statistics (Total Visitors)</h2><span class="muted">Last 6 months</span></div>
        <div class="stats-cols">
            <?php foreach ($months as $k => $n): ?>
            <div class="stats-col <?= $k === $curMonthKey ? 'current' : '' ?>">
                <div class="s-label"><?= date('M Y', strtotime($k . '-01')) ?></div>
                <div class="s-num"><?= (int)$n ?></div>
                <div class="s-bar" style="height:<?= max(6, (int)round($n / $maxMonth * 55)) ?>%"></div>
            </div>
            <?php endforeach; ?>
        </div>
    </div>

    <div class="panel inside">
        <div class="panel-title"><h2>Currently inside</h2><span class="chip live"><?= (int)$inside ?> inside</span></div>
        <?php if (!$now): ?>
            <p class="muted">No visitors inside right now.</p>
        <?php else: ?>
        <table>
            <tr><th>Visitor</th><th>Visiting</th><th>Purpose</th><th>Time in</th><th>Stayed</th><th></th></tr>
            <?php foreach ($now as $v): ?>
            <tr>
                <td><div class="who"><span class="ini"><?= e(substr($v['visitor_name'], 0, 1)) ?></span><?= e($v['visitor_name']) ?></div></td>
                <td><strong><?= e($v['rname'] ?? '(removed)') ?></strong> <span class="room">Rm <?= e($v['room']) ?></span></td>
                <td><?= e($v['purpose']) ?></td>
                <td><?= fdt($v['time_in']) ?></td>
                <td><?= duration($v['time_in'], null) ?></td>
                <td><?php checkout_form($v['id'], 'dashboard.php'); ?></td>
            </tr>
            <?php endforeach; ?>
        </table>
        <?php endif; ?>
    </div>

    <div class="panel">
        <div class="panel-title"><h2>Recent activity</h2><a href="visitors.php">View all &rarr;</a></div>
        <?php if (!$recent): ?><p class="muted">No visits recorded yet.</p><?php else: ?>
        <table>
            <tr><th>Visitor</th><th>Visiting</th><th>Time in</th><th>Time out</th><th>Status</th></tr>
            <?php foreach ($recent as $v): ?>
            <tr>
                <td><div class="who"><span class="ini"><?= e(substr($v['visitor_name'], 0, 1)) ?></span><?= e($v['visitor_name']) ?></div></td>
                <td><strong><?= e($v['rname'] ?? '(removed)') ?></strong> <span class="room">Rm <?= e($v['room']) ?></span></td>
                <td><?= fdt($v['time_in']) ?></td>
                <td><?= fdt($v['time_out']) ?></td>
                <td><span class="badge <?= $v['time_out'] ? 'out' : 'in' ?>"><?= $v['time_out'] ? 'Left' : 'Inside' ?></span></td>
            </tr>
            <?php endforeach; ?>
        </table>
        <?php endif; ?>
    </div>

</div>

<aside class="dash-side">

    <div class="panel">
        <div class="panel-title"><h2>Visits by Purpose</h2><span class="muted">This month</span></div>
        <div class="donut-wrap">
            <div class="donut" style="background:<?= $donutBg ?>">
                <div class="donut-hole"><div><strong><?= (int)$purpTotal ?></strong>visits this month</div></div>
            </div>
        </div>
        <?php if ($legend): ?>
        <ul class="legend">
            <?php foreach ($legend as $i => $r): ?>
            <li><span class="dot" style="background:<?= $palette[$i] ?>"></span><span class="l-name"><?= e($r['purpose']) ?></span><span class="l-val"><?= (int)$r['c'] ?></span></li>
            <?php endforeach; ?>
        </ul>
        <?php else: ?><p class="muted" style="text-align:center">No visits recorded this month.</p><?php endif; ?>
    </div>

    <div class="panel">
        <div class="panel-title"><h2>Quick actions</h2></div>
        <div class="quick">
            <a class="btn" href="visitor_add.php">+ Check in visitor</a>
            <a class="btn gray" href="visitors.php">Open visitor log</a>
            <a class="btn gray" href="residents.php">Manage residents</a>
            <div class="res-count"><span>Registered residents</span><strong><?= (int)$resCount ?></strong></div>
        </div>
    </div>

</aside>
</div>
<?php page_end(); ?>
//asd
