<?php
require "config.php";

// Already logged in? Nothing to recover.
if (isset($_SESSION['user_id'])) {
    header("Location: dashboard.php");
    exit;
}

$errors = [];
$done   = false;

// Generate (or regenerate) a fresh OTP, invalidate the previous one, and email it.
// Returns [delivered, error].
function issue_otp($conn, $uid) {
    $u = q($conn, "SELECT email FROM users WHERE id=?", "i", [$uid]);
    if (!$u) return [false, 'Account not found.'];
    $email = $u[0]['email'];

    $otp     = generate_otp_code();
    $otpHash = password_hash($otp, PASSWORD_DEFAULT);
    $expires = date('Y-m-d H:i:s', time() + OTP_EXPIRY_SECONDS);

    q($conn, "DELETE FROM password_resets WHERE user_id=?", "i", [$uid]);
    q($conn, "INSERT INTO password_resets (user_id, otp_hash, expires_at) VALUES (?,?,?)", "iss", [$uid, $otpHash, $expires]);

    [$ok, $error] = smtp_send_email($email, 'Your VisiTrack verification code', otp_email_html($otp));

    if (!$ok) {
        @file_put_contents(__DIR__ . '/otp_debug.log', date('[Y-m-d H:i:s]') . " purpose=reset email=$email otp=$otp\n", FILE_APPEND);
    }

    $_SESSION['fp_otp_expires'] = time() + OTP_EXPIRY_SECONDS;

    return [$ok, $error];
}

/* =======================================================
   Process POST (steps: 1 identify, 2 questions, resend, 3 reset)
   ======================================================= */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['step'] ?? '';

    // ---- Step 1: identify the account by username ----
    if ($action === '1') {
        $username = trim($_POST['username'] ?? '');
        if ($username === '') {
            $errors[] = "Enter your username.";
        } else {
            $user = q($conn, "SELECT id FROM users WHERE username=?", "s", [$username]);
            if (!$user) {
                $errors[] = "No account found with that username.";
            } else {
                $_SESSION['fp_user_id'] = (int)$user[0]['id'];
                unset($_SESSION['fp_otp'], $_SESSION['fp_otp_expires'],
                      $_SESSION['fp_new_question'], $_SESSION['fp_new_answer_hash']);
            }
        }
    }

    // ---- Step 2: choose a new security question and answer ----
    elseif ($action === '2') {
        $uid = $_SESSION['fp_user_id'] ?? 0;

        $selQuestion = trim($_POST['question'] ?? '');
        $answer      = trim($_POST['answer'] ?? '');
        $confirm     = trim($_POST['answer_confirm'] ?? '');

        $bank = security_question_bank();

        if ($selQuestion === '') {
            $errors[] = "Please choose a security question.";
        } elseif (!in_array($selQuestion, $bank, true)) {
            $errors[] = "Invalid security question selected.";
        } elseif ($answer === '' || $confirm === '') {
            $errors[] = "Please enter and re-enter your answer.";
        } elseif (strtolower($answer) !== strtolower($confirm)) {
            $errors[] = "Answers do not match. Please try again.";
        } else {
            // Stage the new question/answer in the session. It is only saved
            // to the database after the email OTP is verified in step 3.
            $_SESSION['fp_new_question']    = $selQuestion;
            $_SESSION['fp_new_answer_hash'] = password_hash(strtolower($answer), PASSWORD_DEFAULT);

            [$sent, $sendError] = issue_otp($conn, $uid);
            if (!$sent) {
                $errors[] = "We could not send the verification email. Please try again.";
                unset($_SESSION['fp_otp_expires']);
            }
        }
    }

    // ---- Resend OTP (regenerates and invalidates the previous code) ----
    elseif ($action === 'resend') {
        [$sent, $sendError] = issue_otp($conn, $_SESSION['fp_user_id'] ?? 0);
        if (!$sent) {
            $errors[] = "We could not send the verification email. Please try again.";
        }
    }

    // ---- Step 3: verify the OTP and set a new password ----
    elseif ($action === '3') {
        $uid     = $_SESSION['fp_user_id'] ?? 0;
        $otp     = trim($_POST['otp'] ?? '');
        $newPass = $_POST['password'] ?? '';
        $confirm = $_POST['confirm_password'] ?? '';

        $validOtp = false;
        $expired  = false;
        $resets = q($conn, "SELECT id, otp_hash, expires_at FROM password_resets WHERE user_id=? AND used=0 ORDER BY id DESC LIMIT 1", "i", [$uid]);
        if ($resets) {
            $r = $resets[0];
            if (strtotime($r['expires_at']) <= time()) {
                $expired = true;
            } elseif (password_verify($otp, $r['otp_hash'])) {
                $validOtp = true;
            }
        }

        if ($expired) {
            $errors[] = "Your OTP has expired. Please request a new OTP.";
        } elseif (!$validOtp) {
            $errors[] = "Invalid code. Please try again.";
        } elseif (strlen($newPass) < PASSWORD_MIN) {
            $errors[] = "New password must be at least " . PASSWORD_MIN . " characters.";
        } elseif (!preg_match('/^[A-Z]/', $newPass)) {
            $errors[] = "New password must start with an uppercase letter.";
        } elseif (!preg_match('/[A-Z]/', $newPass)) {
            $errors[] = "New password must contain at least one uppercase letter.";
        } elseif (!preg_match('/[a-z]/', $newPass)) {
            $errors[] = "New password must contain at least one lowercase letter.";
        } elseif (!preg_match('/[0-9]/', $newPass)) {
            $errors[] = "New password must contain at least one number.";
        } elseif (!preg_match('/[^A-Za-z0-9]/', $newPass)) {
            $errors[] = "New password must contain at least one special character.";
        } elseif ($newPass !== $confirm) {
            $errors[] = "Passwords do not match.";
        } else {
            $hash = password_hash($newPass, PASSWORD_DEFAULT);
            q($conn, "UPDATE users SET password=? WHERE id=?", "si", [$hash, $uid]);

            // Persist the new security question/answer chosen in step 2.
            if (isset($_SESSION['fp_new_question'], $_SESSION['fp_new_answer_hash'])) {
                q($conn, "DELETE FROM security_answers WHERE user_id=?", "i", [$uid]);
                q($conn, "INSERT INTO security_answers (user_id, question, answer_hash) VALUES (?,?,?)",
                    "iss", [$uid, $_SESSION['fp_new_question'], $_SESSION['fp_new_answer_hash']]);
            }

            q($conn, "UPDATE password_resets SET used=1 WHERE user_id=? AND used=0", "i", [$uid]);

            // Send a security notification to the account's email (best-effort).
            // A delivery failure must not undo the already-successful reset.
            $userRow = q($conn, "SELECT email FROM users WHERE id=?", "i", [$uid]);
            if ($userRow) {
                $resetTime = date('F j, Y, g:i A');
                [$mailOk, $mailErr] = smtp_send_email(
                    $userRow[0]['email'],
                    'VisiTrack Security Alert: Your Password Has Been Reset',
                    password_reset_email_html($resetTime)
                );
                if (!$mailOk) {
                    log_email_error('Password-reset notification failed for user #' . $uid . ': ' . $mailErr);
                }
            }

            unset($_SESSION['fp_user_id'], $_SESSION['fp_otp'], $_SESSION['fp_otp_expires'],
                  $_SESSION['fp_new_question'], $_SESSION['fp_new_answer_hash']);
            $done = true;
        }
    }
}

/* =======================================================
   Determine which step to render
   ======================================================= */
$step = 1;
if (isset($_SESSION['fp_user_id'])) {
    $step = isset($_SESSION['fp_otp_expires']) ? 3 : 2;
}

$bank = [];
if ($step === 2) {
    $bank = security_question_bank();
}

$otpRemaining = max(0, (int)($_SESSION['fp_otp_expires'] ?? 0) - time());
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Forgot Password - VisiTrack</title>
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
        <span>
            <span class="brand-name">Visi<span>Track</span></span>
            <span class="brand-sub" style="display:block;font-size:12.5px;color:var(--muted);margin-top:2px;">Dormitory &amp; Apartment Visitor Tracking System</span>
        </span>
    </a>

<?php if ($done): ?>

    <div class="auth-success">
        <div class="success-icon">
            <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><path d="M20 6L9 17l-5-5"/></svg>
        </div>
        <h1>Password updated</h1>
        <p>You can now sign in with your new password.</p>
        <a href="login.php" class="auth-btn">Go to sign in</a>
    </div>

<?php elseif ($step === 3): ?>

    <header class="auth-head">
        <h1>Reset password</h1>
        <p>Enter the code below and choose a new password.</p>
    </header>

    <?php if ($errors): ?><div class="msg error"><?php foreach ($errors as $er) echo e($er) . "<br>"; ?></div><?php endif; ?>

    <p class="fp-note">A verification code has been sent to your registered email address. Enter it below to reset your password.</p>

    <div class="otp-timer" id="otpTimer">OTP expires in --:--</div>

    <form method="POST" id="resetForm">
        <input type="hidden" name="step" value="3">
        <div class="field">
            <label for="otp">One-time code</label>
            <div class="input-group">
                <span class="icon-left">
                    <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="8" cy="15" r="4"/><path d="M10.85 12.15 19 4M18 5l2 2M15 8l2 2"/></svg>
                </span>
                <input type="text" name="otp" id="otp" placeholder="6-digit code" maxlength="6" inputmode="numeric" autocomplete="one-time-code">
            </div>
        </div>
        <div class="field">
            <label for="password">New password</label>
            <div class="input-group has-toggle">
                <span class="icon-left">
                    <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="4" y="10" width="16" height="10" rx="2"/><path d="M8 10V7a4 4 0 0 1 8 0v3"/></svg>
                </span>
                <input type="password" name="password" id="password" placeholder="New password (min <?= PASSWORD_MIN ?> characters)">
                <button type="button" class="input-toggle" id="togglePassword" aria-label="Show password">
                    <svg class="eye-open" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M1 12s4-7 11-7 11 7 11 7-4 7-11 7-11-7-11-7Z"/><circle cx="12" cy="12" r="3"/></svg>
                    <svg class="eye-closed" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19m-6.72-1.07a3 3 0 1 1-4.24-4.24"/><path d="M1 1l22 22"/></svg>
                </button>
            </div>
        </div>

        <ul class="pw-checklist" id="pwChecklist">
            <li id="chk-length"><span class="pw-icon"></span><span>At least 8 characters</span></li>
            <li id="chk-start-upper"><span class="pw-icon"></span><span>Starts with an uppercase letter</span></li>
            <li id="chk-upper"><span class="pw-icon"></span><span>Contains an uppercase letter</span></li>
            <li id="chk-lower"><span class="pw-icon"></span><span>Contains a lowercase letter</span></li>
            <li id="chk-number"><span class="pw-icon"></span><span>Contains a number</span></li>
            <li id="chk-special"><span class="pw-icon"></span><span>Contains a special character</span></li>
        </ul>

        <div class="field">
            <label for="confirm_password">Confirm new password</label>
            <div class="input-group has-toggle">
                <span class="icon-left">
                    <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="4" y="10" width="16" height="10" rx="2"/><path d="M8 10V7a4 4 0 0 1 8 0v3"/></svg>
                </span>
                <input type="password" name="confirm_password" id="confirm_password" placeholder="Re-enter new password">
                <button type="button" class="input-toggle" id="toggleConfirmPassword" aria-label="Show password">
                    <svg class="eye-open" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M1 12s4-7 11-7 11 7 11 7-4 7-11 7-11-7-11-7Z"/><circle cx="12" cy="12" r="3"/></svg>
                    <svg class="eye-closed" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19m-6.72-1.07a3 3 0 1 1-4.24-4.24"/><path d="M1 1l22 22"/></svg>
                </button>
            </div>
        </div>
        <div class="field-error" id="resetError"></div>
        <button type="submit" class="auth-btn" id="resetBtn">Reset password</button>
    </form>

    <form method="POST" class="otp-resend">
        <input type="hidden" name="step" value="resend">
        <button type="submit">Resend OTP</button>
    </form>

    <div class="fp-back"><a href="login.php">Back to login</a></div>

<?php elseif ($step === 2): ?>

    <header class="auth-head">
        <h1>Choose a new security question</h1>
        <p>Select a question and provide a new answer.</p>
    </header>

    <?php if ($errors): ?><div class="msg error"><?php foreach ($errors as $er) echo e($er) . "<br>"; ?></div><?php endif; ?>

    <form method="POST" id="secForm">
        <input type="hidden" name="step" value="2">
        <div class="qa-item">
            <div class="qa-label">Question</div>
            <select name="question" id="question" class="qa-select">
                <option value="">Select a question</option>
                <?php foreach ($bank as $b): ?>
                    <option value="<?= e($b) ?>"><?= e($b) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="qa-item">
            <div class="qa-label">Your Answer</div>
            <input type="text" name="answer" id="answer" placeholder="Your answer">
        </div>
        <div class="qa-item">
            <div class="qa-label">Re-enter Answer</div>
            <input type="text" name="answer_confirm" id="answer_confirm" placeholder="Re-enter your answer">
        </div>
        <div class="field-error" id="secError"></div>
        <button type="submit" class="auth-btn">Verify answer</button>
    </form>

    <div class="fp-back"><a href="login.php">Back to login</a></div>

<?php else: ?>

    <header class="auth-head">
        <h1>Forgot password</h1>
        <p>Enter your username to recover your account.</p>
    </header>

    <?php if ($errors): ?><div class="msg error"><?php foreach ($errors as $er) echo e($er) . "<br>"; ?></div><?php endif; ?>

    <form method="POST">
        <input type="hidden" name="step" value="1">
        <div class="field">
            <label for="username">Username</label>
            <div class="input-group">
                <span class="icon-left">
                    <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="8" r="4"/><path d="M4 20c0-4 4-6 8-6s8 2 8 6"/></svg>
                </span>
                <input type="text" name="username" id="username" placeholder="Enter your username">
            </div>
        </div>
        <button type="submit" class="auth-btn">Continue</button>
    </form>

    <div class="fp-back"><a href="login.php">Back to login</a></div>

<?php endif; ?>

</div>
</div>

<?php if ($step === 3): ?>
<script>
// Show/hide password toggles
function bindToggle(btnId, inputId) {
    const btn = document.getElementById(btnId);
    const input = document.getElementById(inputId);
    if (!btn || !input) return;
    btn.addEventListener('click', function() {
        const show = input.type === 'password';
        input.type = show ? 'text' : 'password';
        btn.classList.toggle('showing', show);
    });
}
bindToggle('togglePassword', 'password');
bindToggle('toggleConfirmPassword', 'confirm_password');

// Password strength checklist + reset validation
(function () {
    var pass = document.getElementById('password');
    var confirmEl = document.getElementById('confirm_password');
    var resetError = document.getElementById('resetError');
    var form = document.getElementById('resetForm');

    function setDone(id, done) {
        var el = document.getElementById(id);
        if (el) el.classList.toggle('done', done);
    }
    function updateChecklist() {
        var v = pass.value;
        setDone('chk-length', v.length >= <?= (int)PASSWORD_MIN ?>);
        setDone('chk-start-upper', /^[A-Z]/.test(v));
        setDone('chk-upper', /[A-Z]/.test(v));
        setDone('chk-lower', /[a-z]/.test(v));
        setDone('chk-number', /[0-9]/.test(v));
        setDone('chk-special', /[^A-Za-z0-9]/.test(v));
    }
    pass.addEventListener('input', updateChecklist);
    updateChecklist();

    if (form) {
        form.addEventListener('submit', function (e) {
            var v = pass.value;
            var msg = '';
            if (v.length < <?= (int)PASSWORD_MIN ?>) msg = 'New password must be at least <?= (int)PASSWORD_MIN ?> characters.';
            else if (!/^[A-Z]/.test(v)) msg = 'New password must start with an uppercase letter.';
            else if (!/[A-Z]/.test(v)) msg = 'New password must contain at least one uppercase letter.';
            else if (!/[a-z]/.test(v)) msg = 'New password must contain at least one lowercase letter.';
            else if (!/[0-9]/.test(v)) msg = 'New password must contain at least one number.';
            else if (!/[^A-Za-z0-9]/.test(v)) msg = 'New password must contain at least one special character.';
            else if (v !== confirmEl.value) msg = 'Passwords do not match.';

            if (msg) {
                resetError.textContent = msg;
                e.preventDefault();
            } else {
                resetError.textContent = '';
            }
        });
    }
})();

(function () {
    var timerEl = document.getElementById('otpTimer');
    var btn = document.getElementById('resetBtn');
    var remaining = <?= (int)$otpRemaining ?>;

    function pad(n) { return n.toString().padStart(2, '0'); }
    function render(s) {
        timerEl.textContent = 'OTP expires in ' + pad(Math.floor(s / 60)) + ':' + pad(s % 60);
    }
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
            if (remaining <= 0) {
                clearInterval(interval);
                expire();
            } else {
                render(remaining);
            }
        }, 1000);
    }
})();
</script>
<?php endif; ?>

<?php if ($step === 2): ?>
<script>
// Client-side validation for the security question step (server still authoritative).
(function () {
    var form = document.getElementById('secForm');
    if (!form) return;
    form.addEventListener('submit', function (e) {
        var err = document.getElementById('secError');
        var sel = document.getElementById('question');
        var ans = document.getElementById('answer');
        var con = document.getElementById('answer_confirm');
        err.textContent = '';

        if (sel && sel.value === '') {
            err.textContent = 'Please choose a question.';
            e.preventDefault();
            return;
        }
        if (!ans.value.trim() || !con.value.trim()) {
            err.textContent = 'Please enter and re-enter your answer.';
            e.preventDefault();
            return;
        }
        if (ans.value.trim().toLowerCase() !== con.value.trim().toLowerCase()) {
            err.textContent = 'Answers do not match. Please try again.';
            e.preventDefault();
            return;
        }
    });
})();
</script>
<?php endif; ?>

</body>
</html>
//sdad
