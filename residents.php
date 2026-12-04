<?php
require "config.php"; require "layout.php"; require_login();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $act = $_POST['action'] ?? ''; $id = (int)($_POST['id'] ?? 0);
    if ($act === 'save') {
        $name = trim($_POST['full_name'] ?? ''); $room = trim($_POST['room_number'] ?? ''); $contact = trim($_POST['contact'] ?? '');
        if ($name === '' || $room === '') { flash("Name and room number are required.", "error"); }
        elseif (strlen($name) > NAME_MAX) { flash("Name must be " . NAME_MAX . " characters or fewer.", "error"); }
        elseif ($id) { q($conn, "UPDATE residents SET full_name=?, room_number=?, contact=? WHERE id=?", "sssi", [$name, $room, $contact, $id]); flash("Resident updated."); }
        else { q($conn, "INSERT INTO residents (full_name, room_number, contact) VALUES (?,?,?)", "sss", [$name, $room, $contact]); flash("Resident added."); }
    } elseif ($act === 'delete') {
        if (q($conn, "SELECT id FROM visits WHERE resident_id=? LIMIT 1", "i", [$id])) flash("Can't delete: this resident has visit history.", "error");
        else { q($conn, "DELETE FROM residents WHERE id=?", "i", [$id]); flash("Resident deleted."); }
    }
    header("Location: residents.php"); exit;
}

$edit = isset($_GET['edit']) ? (q($conn, "SELECT * FROM residents WHERE id=?", "i", [(int)$_GET['edit']])[0] ?? null) : null;
$list = q($conn, "SELECT r.*, (SELECT COUNT(*) FROM visits v WHERE v.resident_id=r.id AND v.time_out IS NULL) inside
                  FROM residents r ORDER BY room_number, full_name");

page_start("Residents", "residents.php"); ?>
<h2>Residents</h2>
<div class="panel">
    <h2><?= $edit ? 'Edit resident' : 'Add resident' ?></h2>
    <form method="POST" class="form-grid">
        <?= csrf_field() ?><input type="hidden" name="action" value="save"><input type="hidden" name="id" value="<?= (int)($edit['id'] ?? 0) ?>">
        <div><label>Full name</label><input type="text" name="full_name" value="<?= e($edit['full_name'] ?? '') ?>"></div>
        <div><label>Room number</label><input type="text" name="room_number" value="<?= e($edit['room_number'] ?? '') ?>"></div>
        <div><label>Contact (optional)</label><input type="text" name="contact" value="<?= e($edit['contact'] ?? '') ?>"></div>
        <div class="full"><button class="btn"><?= $edit ? 'Save changes' : 'Add resident' ?></button>
            <?php if ($edit): ?><a class="btn gray" href="residents.php">Cancel</a><?php endif; ?></div>
    </form>
</div>

<div class="panel">
<?php if (!$list): ?><p class="muted">No residents yet.</p><?php else: ?>
<table>
    <tr><th>Name</th><th>Room</th><th>Contact</th><th>Visitors inside</th><th></th></tr>
    <?php foreach ($list as $r): ?>
    <tr>
        <td><?= e($r['full_name']) ?></td><td><?= e($r['room_number']) ?></td><td><?= e($r['contact']) ?></td><td><?= (int)$r['inside'] ?></td>
        <td>
            <a class="btn sm" href="residents.php?edit=<?= $r['id'] ?>">Edit</a>
            <form method="POST" onsubmit="return confirm('Delete this resident?')">
                <?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= $r['id'] ?>">
                <button class="btn red sm">Delete</button>
            </form>
        </td>
    </tr>
    <?php endforeach; ?>
</table>
<?php endif; ?>
</div>
<?php page_end(); ?>
//asdaf
