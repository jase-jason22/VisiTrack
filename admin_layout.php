<?php
function admin_page_start($title, $active = '') {
    $links = [
        'admin_dashboard.php' => ['Overview',  '<rect x="3" y="3" width="7" height="7" rx="1.5"/><rect x="14" y="3" width="7" height="7" rx="1.5"/><rect x="3" y="14" width="7" height="7" rx="1.5"/><rect x="14" y="14" width="7" height="7" rx="1.5"/>'],
        'admin_users.php'     => ['Users',     '<path d="M17 21v-2a4 4 0 0 0-4-4H7a4 4 0 0 0-4 4v2"/><circle cx="10" cy="7" r="4"/><path d="M21 21v-2a4 4 0 0 0-3-3.9M16 3.1a4 4 0 0 1 0 7.8"/>'],
        'admin_visitors.php'  => ['Visitors',  '<path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/><path d="M14 2v6h6M8 13h8M8 17h8"/>'],
        'admin_security.php'  => ['Security',  '<path d="M12 2 20 5v6c0 5-3.5 8.5-8 10-4.5-1.5-8-5-8-10V5z"/><path d="m9 12 2 2 4-4"/>'],
    ];
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title><?= e($title) ?> - VisiTrack Admin</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="admin.css?v=<?= @filemtime(__DIR__ . '/admin.css') ?>">
</head>
<body>
<div class="layout">

    <aside class="sidebar">
        <div class="sidebar-brand">
            <svg class="brand-mark" viewBox="0 0 64 64" fill="none" xmlns="http://www.w3.org/2000/svg">
                <path d="M32 6 L58 26 H50 V54 H14 V26 H6 Z" stroke="currentColor" stroke-width="3.5" stroke-linejoin="round"/>
                <circle cx="32" cy="34" r="6" fill="currentColor"/>
                <path d="M22 48 c0 -8 20 -8 20 0" stroke="currentColor" stroke-width="3.5" fill="none" stroke-linecap="round"/>
                <circle cx="47" cy="18" r="6" fill="#9B6BFF"/>
            </svg>
            <span class="brand-text">Visi<span>Track</span></span>
            <span class="brand-badge">Admin</span>
        </div>

        <nav class="side-nav">
            <div class="nav-section">Administration</div>
            <?php foreach ($links as $f => [$l, $icon]): ?>
                <a href="<?= $f ?>" class="nav-item <?= $f === $active ? 'active' : '' ?>">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><?= $icon ?></svg>
                    <span><?= $l ?></span>
                </a>
            <?php endforeach; ?>

            <div class="nav-section">System</div>
            <a href="dashboard.php" class="nav-item">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 12h4l3 8 4-16 3 8h4"/></svg>
                <span>User Dashboard</span>
            </a>
            <a href="logout.php" id="logoutBtn" class="nav-item nav-logout">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4M16 17l5-5-5-5M21 12H9"/></svg>
                <span>Logout</span>
            </a>
        </nav>
    </aside>

    <div class="main">
        <header class="topnav">
            <button class="sidebar-toggle" id="sidebarToggle" aria-label="Toggle menu">
                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round"><path d="M3 6h18M3 12h18M3 18h18"/></svg>
            </button>
            <h1 class="page-title"><?= e($title) ?></h1>
            <div class="topnav-actions">
                <div class="user-chip">
                    <span class="avatar"><?= strtoupper(substr(e($_SESSION['username'] ?? 'A'), 0, 1)) ?></span>
                    <div>
                        <div class="uname"><?= e($_SESSION['username'] ?? '') ?></div>
                        <div class="role-tag">Administrator</div>
                    </div>
                </div>
            </div>
        </header>

        <main class="container">
<?php
    if (!empty($_SESSION['flash'])) {
        [$m, $t] = $_SESSION['flash']; unset($_SESSION['flash']);
        echo "<div class='msg " . e($t) . "'>" . e($m) . "</div>";
    }
}
function admin_page_end() { ?>
        </main>
    </div>
</div>
<script>
document.getElementById('sidebarToggle').addEventListener('click', function() {
    document.body.classList.toggle('sidebar-open');
});
document.getElementById('logoutBtn').addEventListener('click', function(e) {
    if (!confirm('Are you sure you want to logout?')) e.preventDefault();
});

// Session timeouts (server-enforced): 10s inactivity + fixed 10s from login.
(function () {
    var IDLE_MS = <?= (int)(IDLE_TIMEOUT_SECONDS * 1000) ?>;
    var FIXED_MS = <?= (int)max(0, (($_SESSION['login_time'] ?? 0) + SESSION_EXPIRY_SECONDS - time()) * 1000) ?>;
    var idleTimer = null, lastPing = 0, pending = false, done = false;

    function go(reason) {
        if (done) return;
        done = true;
        window.location.href = 'logout.php?reason=' + reason;
    }

    function ping() {
        if (pending) return;
        var now = Date.now();
        if (now - lastPing < 2000) return; // debounce heartbeats
        lastPing = now;
        pending = true;
        fetch('heartbeat.php?_=' + now, { cache: 'no-store' })
            .then(function (r) { return r.json(); })
            .then(function (d) {
                pending = false;
                if (d && d.expired) go(d.reason || 'session');
            })
            .catch(function () { pending = false; });
    }

    function resetIdle() {
        clearTimeout(idleTimer);
        ping();
        idleTimer = setTimeout(function () { go('inactivity'); }, IDLE_MS);
    }

    ['mousemove', 'mousedown', 'click', 'keydown', 'scroll', 'touchstart'].forEach(function (ev) {
        document.addEventListener(ev, resetIdle, { passive: true });
    });

    // Fixed expiration: fires 10s after login, NOT reset by activity.
    setTimeout(function () { go('session'); }, FIXED_MS);

    resetIdle();
})();
</script>
</body>
</html>
<?php } ?>
//adfd
