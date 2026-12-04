<?php
require "config.php";

if (isset($_SESSION['user_id'])) { header("Location: dashboard.php"); exit; }

$purpose = $_GET['purpose'] ?? $_POST['purpose'] ?? '';
$token   = $_GET['token'] ?? $_POST['token'] ?? '';
if (!in_array($purpose, ['login', 'register'], true)) {
    header("Location: login.php"); exit;
}

$errors = [];
$record = null;
if ($token !== '') {
    $rows = q($conn, "SELECT * FROM email_otps WHERE token=? AND purpose=? AND used=0 LIMIT 1", "ss", [$token, $purpose]);
    if ($rows) $record = $rows[0];
}

// ---- Resend OTP ----
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'resend') {
    if (!$record) {
        header("Location: login.php"); exit;
    }
    $wait = otp_resend_remaining($conn, $record['email'], $purpose);
    if ($wait > 0) {
        $errors[] = "Please wait {$wait} second(s) before requesting a new code.";
    } else {
        [$newToken, $delivered, $sendError] = issue_email_otp($conn, $purpose, (int)$record['ref_id'], $record['email']);
        if ($delivered) {
            header("Location: otp_verify.php?purpose=" . urlencode($purpose) . "&token=" . urlencode($newToken));
            exit;
        }
        $errors[] = "Failed to send the verification email. Please try again.";
    }
}

// ---- Verify OTP ----
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'verify') {
    $otp = trim($_POST['otp'] ?? '');

    if (!$record) {
        $errors[] = "This verification link is invalid or has already been used.";
    } elseif (strtotime($record['expires_at']) <= time()) {
        $errors[] = "Your OTP has expired. Please request a new OTP.";
    } elseif ($otp === '' || !password_verify($otp, $record['otp_hash'])) {
        $errors[] = "Invalid code. Please try again.";
    } else {
        // Valid OTP.
        if ($purpose === 'login') {
            $u = q($conn, "SELECT id, username, email, role, active FROM users WHERE id=?", "i", [$record['ref_id']]);
            if (!$u) {
                $errors[] = "Account not found. Please log in again.";
            } elseif ((int)$u[0]['active'] === 0) {
                $errors[] = "This account has been deactivated. Please contact the administrator.";
            } else {
                q($conn, "UPDATE email_otps SET used=1 WHERE id=?", "i", [$record['id']]);
                $_SESSION['user_id']       = $u[0]['id'];
                $_SESSION['username']      = $u[0]['username'];
                $_SESSION['email']         = $u[0]['email'];
                $_SESSION['role']          = ($u[0]['role'] ?: 'user');
                $_SESSION['last_activity'] = time();
                $_SESSION['login_time']    = time(); // fixed expiration anchor
                unset($_SESSION['login_failures']);

                if (!empty($_SESSION['pending_login_remember'])) {
                    $p = session_get_cookie_params();
                    setcookie(session_name(), session_id(), time() + 2592000, $p['path'], $p['domain'], $p['secure'], $p['httponly']);
                }
                unset($_SESSION['pending_login_remember']);

                $target = ($_SESSION['role'] === 'admin') ? 'admin_dashboard.php' : 'dashboard.php';
                header("Location: " . $target); exit;
            }
        } else { // register
            $pend = q($conn, "SELECT * FROM pending_registrations WHERE id=?", "i", [$record['ref_id']]);
            if (!$pend) {
                $errors[] = "Registration data not found. Please register again.";
            } else {
                $p = $pend[0];
                $pendingFullName = $p['full_name'] ?? '';
                $pendingDob      = $p['date_of_birth'] ?? null;
                $pendingGender   = $p['gender'] ?? null;
                $pendingContact  = $p['contact_number'] ?? null;
                $pendingAddress  = $p['address'] ?? null;
                $ins = mysqli_prepare($conn, "INSERT INTO users (username, email, password, role, full_name, date_of_birth, gender, contact_number, address) VALUES (?,?,?,'user',?,?,?,?,?)");
                mysqli_stmt_bind_param($ins, "ssssssss", $p['username'], $p['email'], $p['password_hash'], $pendingFullName, $pendingDob, $pendingGender, $pendingContact, $pendingAddress);
                if (mysqli_stmt_execute($ins)) {
                    $uid = mysqli_insert_id($conn);
                    mysqli_stmt_close($ins);

                    $sec = json_decode($p['security_data'], true);
                    if (is_array($sec)) {
                        $ins2 = mysqli_prepare($conn, "INSERT INTO security_answers (user_id, question, answer_hash) VALUES (?,?,?)");
                        foreach ($sec as $pair) {
                            mysqli_stmt_bind_param($ins2, "iss", $uid, $pair[0], $pair[1]);
                            mysqli_stmt_execute($ins2);
                        }
                        mysqli_stmt_close($ins2);
                    }

                    q($conn, "UPDATE email_otps SET used=1 WHERE id=?", "i", [$record['id']]);
                    q($conn, "DELETE FROM pending_registrations WHERE id=?", "i", [$p['id']]);

                    header("Location: login.php?verified=1"); exit;
                } else {
                    mysqli_stmt_close($ins);
                    $errors[] = "Something went wrong. Please try again.";
                }
            }
        }
    }
}

$remaining   = $record ? max(0, strtotime($record['expires_at']) - time()) : 0;
$maskedEmail = $record ? mask_email($record['email']) : '';
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Email Verification - VisiTrack</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="auth.css">
</head>
<body>

<div class="auth-page auth-page--center">
<div class="auth-card">

    <a class="brand-logo" href="login.php">
        <svg class="logo-icon" viewBox="0 0 64 64" fill="none" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
            <path d="M32 6 L58 26 H50 V54 H14 V26 H6 Z" stroke="currentColor" stroke-width="3.5" stroke-linejoin="round"/>
            <circle cx="32" cy="34" r="6" fill="currentColor"/>
            <path d="M22 48 c0 -8 20 -8 20 0" stroke="currentColor" stroke-width="3.5" fill="none" stroke-linecap="round"/>
            <circle cx="47" cy="18" r="6" fill="#9B6BFF"/>
        </svg>
        <span class="brand-name">Visi<span>Track</span></span>
    </a>

    <header class="auth-head">
        <h1>Verify your email</h1>
        <p><?= $maskedEmail
            ? 'A verification code has been sent to <strong>' . e($maskedEmail) . '</strong>. Please check your inbox.'
            : 'Enter the verification code sent to your email.' ?></p>
    </header>

    <?php if ($errors): ?><div class="msg error"><?php foreach ($errors as $er) echo e($er) . "<br>"; ?></div><?php endif; ?>

    <?php if ($record): ?>
        <div class="otp-timer" id="otpTimer">OTP expires in --:--</div>

        <form method="POST">
            <input type="hidden" name="action" value="verify">
            <input type="hidden" name="purpose" value="<?= e($purpose) ?>">
            <input type="hidden" name="token" value="<?= e($token) ?>">
            <div class="field">
                <label for="otp">Verification code</label>
                <div class="input-group otp-input">
                    <input type="text" name="otp" id="otp" placeholder="000000" maxlength="6" inputmode="numeric" autocomplete="one-time-code">
                </div>
            </div>
            <button type="submit" class="auth-btn" id="verifyBtn">Verify</button>
        </form>

        <form method="POST" class="otp-resend">
            <input type="hidden" name="action" value="resend">
            <input type="hidden" name="purpose" value="<?= e($purpose) ?>">
            <input type="hidden" name="token" value="<?= e($token) ?>">
            <button type="submit">Resend OTP</button>
        </form>

        <div class="fp-back"><a href="<?= $purpose === 'register' ? 'register.php' : 'login.php' ?>">Back</a></div>
    <?php else: ?>
        <p class="auth-alt">Your verification link is invalid or has expired.</p>
        <a href="<?= $purpose === 'register' ? 'register.php' : 'login.php' ?>" class="auth-btn">Go back</a>
    <?php endif; ?>

</div>
</div>

<?php if ($record): ?>
<script>
(function () {
    var timerEl = document.getElementById('otpTimer');
    var btn = document.getElementById('verifyBtn');
    var remaining = <?= (int)$remaining ?>;

    function pad(n) { return n.toString().padStart(2, '0'); }
    function render(s) { timerEl.textContent = 'OTP expires in ' + pad(Math.floor(s / 60)) + ':' + pad(s % 60); }
    function expire() {
        timerEl.textContent = 'Your OTP has expired. Please request a new OTP.';
        timerEl.classList.add('expired');
        if (btn) { btn.disabled = true; btn.style.opacity = '0.5'; btn.style.cursor = 'not-allowed'; }
    }

    if (remaining <= 0) {
        expire();
    } else {
        render(remaining);
        var interval = setInterval(function () {
            remaining--;
            if (remaining <= 0) { clearInterval(interval); expire(); }
            else { render(remaining); }
        }, 1000);
    }
})();
</script>
<?php endif; ?>

</body>
</html>
//fasf
