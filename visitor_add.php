<?php
require "config.php"; require "layout.php"; require_login();

$residents = q($conn, "SELECT id, full_name, room_number FROM residents ORDER BY full_name");
$ids      = ["School ID", "Driver's License", "National ID", "Passport", "Other ID"];
$purposes = ["Family visit", "Friend visit", "Delivery", "School / Org matter", "Other"];
$f = ['visitor_name' => '', 'contact' => '', 'id_presented' => '', 'resident_id' => '', 'purpose' => '', 'notes' => ''];
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    foreach ($f as $k => $_) $f[$k] = trim($_POST[$k] ?? '');

    if (strlen($f['visitor_name']) < 2)  $errors[] = "Visitor name is required.";
    elseif (strlen($f['visitor_name']) > NAME_MAX) $errors[] = "Visitor name must be " . NAME_MAX . " characters or fewer.";
    if (!in_array($f['id_presented'], $ids, true)) $errors[] = "Select the ID presented.";
    if (!in_array($f['purpose'], $purposes, true)) $errors[] = "Select the purpose of the visit.";
    if (!q($conn, "SELECT id FROM residents WHERE id=?", "i", [(int)$f['resident_id']])) $errors[] = "Select the resident being visited.";

    if (!$errors) {
        q($conn, "INSERT INTO visits (visitor_name, contact, id_presented, resident_id, purpose, notes, time_in, logged_by)
                  VALUES (?,?,?,?,?,?,?,?)", "sssisssi",
          [$f['visitor_name'], $f['contact'], $f['id_presented'], (int)$f['resident_id'], $f['purpose'], $f['notes'], date('Y-m-d H:i:s'), $_SESSION['user_id']]);
        flash("Visitor checked in.");
        header("Location: visitors.php?status=inside"); exit;
    }
}

page_start("Check-in", "visitor_add.php"); ?>
<h2>Check in a visitor</h2>
<?php if (!$residents): ?>
    <div class="msg error">No residents yet. <a href="residents.php">Add a resident first</a>.</div>
<?php endif; ?>
<?php if ($errors): ?><div class="msg error"><?php foreach ($errors as $er) echo e($er) . "<br>"; ?></div><?php endif; ?>

<div class="panel">
<form method="POST" class="form-grid">
    <?= csrf_field() ?>
    <div><label>Visitor name</label><input type="text" name="visitor_name" value="<?= e($f['visitor_name']) ?>"></div>
    <div><label>Contact number (optional)</label><input type="text" name="contact" value="<?= e($f['contact']) ?>"></div>
    <div><label>ID presented</label>
        <select name="id_presented"><option value="">-- Select --</option>
        <?php foreach ($ids as $i): ?><option <?= $f['id_presented'] === $i ? 'selected' : '' ?>><?= e($i) ?></option><?php endforeach; ?></select></div>
    <div><label>Resident being visited</label>
        <select name="resident_id"><option value="">-- Select --</option>
        <?php foreach ($residents as $r): ?><option value="<?= $r['id'] ?>" <?= $f['resident_id'] == $r['id'] ? 'selected' : '' ?>><?= e($r['full_name']) ?> (Rm <?= e($r['room_number']) ?>)</option><?php endforeach; ?></select></div>
    <div><label>Purpose</label>
        <select name="purpose"><option value="">-- Select --</option>
        <?php foreach ($purposes as $p): ?><option <?= $f['purpose'] === $p ? 'selected' : '' ?>><?= e($p) ?></option><?php endforeach; ?></select></div>
    <div class="full"><label>Notes (optional)</label><textarea name="notes" rows="2" maxlength="255"><?= e($f['notes']) ?></textarea></div>
    <div class="full"><button class="btn">Check in &rarr;</button></div>
</form>
</div>
<?php page_end(); ?>    
//dasd
