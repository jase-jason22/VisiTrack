<?php
require "config.php"; require "admin_layout.php"; require_admin();

// Accounts currently locked out
$locked = q($conn, "SELECT id, username, failed_attempts, lockout_until FROM users WHERE lockout_until IS NOT NULL ORDER BY lockout_until DESC");

// Accounts flagged (failed attempts but not currently locked)
$flagged = q($conn, "SELECT id, username, failed_attempts FROM users WHERE failed_attempts > 0 AND (lockout_until IS NULL OR lockout_until < NOW()) ORDER BY failed_attempts DESC");

// Recent failed login attempts (IP + timestamp)
$failedLogins = q($conn, "SELECT ip, attempted_at FROM failed_logins ORDER BY attempted_at DESC LIMIT 50");

$now = new DateTime();

admin_page_start("Security Monitoring", "admin_security.php"); ?>
<div class="topbar">
    <div>
        <h2>Security Monitoring</h2>
        <p>Monitor failed login attempts, lockouts, and account security activity.</p>
    </div>
</div>

<div class="panel">
    <div class="panel-title"><h2>Currently locked accounts</h2><span class="muted"><?= count($locked) ?> locked</span></div>
    <?php if (!$locked): ?><p class="muted">No accounts are currently locked.</p><?php else: ?>
    <table>
        <tr><th>Username</th><th>Failed attempts</th><th>Locked until</th><th>Time remaining</th></tr>
        <?php foreach ($locked as $u): ?>
        <tr>
            <td><?= e($u['username']) ?></td>
            <td><?= (int)$u['failed_attempts'] ?></td>
            <td><?= fdt($u['lockout_until']) ?></td>
            <td>
                <?php
                $left = strtotime($u['lockout_until']) - time();
                echo $left > 0 ? $left . 's' : '—';
                ?>
            </td>
        </tr>
        <?php endforeach; ?>
    </table>
    <?php endif; ?>
</div>

<div class="panel">
    <div class="panel-title"><h2>Flagged accounts</h2><span class="muted">Failed attempts, not locked</span></div>
    <?php if (!$flagged): ?><p class="muted">No flagged accounts.</p><?php else: ?>
    <table>
        <tr><th>Username</th><th>Failed attempts</th></tr>
        <?php foreach ($flagged as $u): ?>
        <tr><td><?= e($u['username']) ?></td><td><?= (int)$u['failed_attempts'] ?></td></tr>
        <?php endforeach; ?>
    </table>
    <?php endif; ?>
</div>

<div class="panel">
    <div class="panel-title"><h2>Recent failed login attempts</h2><span class="muted">Last <?= count($failedLogins) ?> entries</span></div>
    <?php if (!$failedLogins): ?><p class="muted">No failed login attempts recorded.</p><?php else: ?>
    <table>
        <tr><th>IP address</th><th>Attempted at</th></tr>
        <?php foreach ($failedLogins as $f): ?>
        <tr><td><?= e($f['ip']) ?></td><td><?= fdt($f['attempted_at']) ?></td></tr>
        <?php endforeach; ?>
    </table>
    <?php endif; ?>
</div>
<?php admin_page_end(); ?>
//adfa
