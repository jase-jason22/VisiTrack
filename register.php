<?php
require "config.php";

// If already logged in, go straight to dashboard
if (isset($_SESSION['user_id'])) {
    header("Location: dashboard.php");
    exit;
}

$errors = [];
$bank = security_question_bank();
$gender_options = ['Male', 'Female', 'Other'];

// Step 1 — Personal Information
$full_name = '';
$dob       = '';
$gender    = '';
$contact   = '';
$address   = '';
// Step 2 — Account Information
$username = '';
$email    = '';
$password = '';
$confirm_password = '';
// Step 3 — Security questions (3)
$questions = ['', '', ''];
$answers   = ['', '', ''];

$activeStep = 1;

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // ---- Read input ----
    $full_name = title_case_name($_POST['full_name'] ?? '');
    $dob       = trim($_POST['date_of_birth'] ?? '');
    $gender    = trim($_POST['gender'] ?? '');
    $contact   = trim($_POST['contact_number'] ?? '');
    $address   = trim($_POST['address'] ?? '');

    $username         = trim($_POST['username'] ?? '');
    $email            = trim($_POST['email'] ?? '');
    $password         = $_POST['password'] ?? '';
    $confirm_password = $_POST['confirm_password'] ?? '';

    $questions = array_map('trim', $_POST['question'] ?? []);
    $answers   = array_map('trim', $_POST['answer'] ?? []);
    $questions = array_pad(array_values($questions), 3, '');
    $answers   = array_pad(array_values($answers), 3, '');

    $step1Err = false;
    $step2Err = false;
    $step3Err = false;

    // ---- Step 1: Personal Information ----
    if ($full_name === '') {
        $errors[] = "Full name is required."; $step1Err = true;
    } elseif (!preg_match('/^[A-Za-z\' -]+$/', $full_name)) {
        $errors[] = "Full name must contain letters only. Numbers and invalid special characters are not allowed."; $step1Err = true;
    }

    if ($dob === '') {
        $errors[] = "Date of birth is required."; $step1Err = true;
    } else {
        $ts = strtotime($dob);
        if ($ts === false || date('Y-m-d', $ts) !== $dob) {
            $errors[] = "Please enter a valid date of birth."; $step1Err = true;
        } elseif ($ts > time()) {
            $errors[] = "Date of birth cannot be in the future."; $step1Err = true;
        }
    }

    if ($gender === '') {
        $errors[] = "Please select your gender."; $step1Err = true;
    } elseif (!in_array($gender, $gender_options, true)) {
        $errors[] = "Invalid gender selected."; $step1Err = true;
    }

    if ($contact === '') {
        $errors[] = "Contact number is required."; $step1Err = true;
    } elseif (!preg_match('/^[0-9+\-() ]+$/', $contact)) {
        $errors[] = "Contact number must contain only digits, spaces, +, -, and parentheses."; $step1Err = true;
    } else {
        $digits = preg_replace('/\D/', '', $contact);
        if (strlen($digits) < 7 || strlen($digits) > 15) {
            $errors[] = "Contact number must be between 7 and 15 digits."; $step1Err = true;
        }
    }

    if ($address === '') {
        $errors[] = "Complete address is required."; $step1Err = true;
    } elseif (strlen($address) < 5) {
        $errors[] = "Please enter a complete address."; $step1Err = true;
    }

    // ---- Step 2: Account Information ----
    if ($username === '') {
        $errors[] = "Username is required."; $step2Err = true;
    } elseif (strlen($username) < USERNAME_MIN) {
        $errors[] = "Username must be at least " . USERNAME_MIN . " characters."; $step2Err = true;
    } elseif (strlen($username) > USERNAME_MAX) {
        $errors[] = "Username must be at most " . USERNAME_MAX . " characters."; $step2Err = true;
    }

    if ($email === '') {
        $errors[] = "Email is required."; $step2Err = true;
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $errors[] = "Please enter a valid email address."; $step2Err = true;
    }

    if ($password === '') {
        $errors[] = "Password is required."; $step2Err = true;
    } elseif (!preg_match('/^[A-Z]/', $password)) {
        $errors[] = "The first letter of the password must be uppercase."; $step2Err = true;
    } elseif (strlen($password) < PASSWORD_MIN) {
        $errors[] = "Password must be at least " . PASSWORD_MIN . " characters."; $step2Err = true;
    }

    if ($password !== $confirm_password) {
        $errors[] = "Passwords do not match."; $step2Err = true;
    }

    // ---- Step 3: Security questions (3 distinct, all answered) ----
    if (in_array('', $questions, true)) {
        $errors[] = "Please choose all 3 security questions."; $step3Err = true;
    } elseif (count(array_unique($questions)) !== 3) {
        $errors[] = "Security questions must be different from each other."; $step3Err = true;
    } else {
        foreach ($questions as $q) {
            if (!in_array($q, $bank, true)) { $errors[] = "Invalid security question selected."; $step3Err = true; break; }
        }
    }

    if (in_array('', $answers, true)) {
        $errors[] = "Please answer all 3 security questions."; $step3Err = true;
    }

    // ---- CAPTCHA verification (server-side) ----
    $capStatus = captcha_verify($_POST['captcha'] ?? '');
    if ($capStatus === 'empty') {
        $errors[] = "Please enter the CAPTCHA code."; $step3Err = true;
    } elseif ($capStatus === 'invalid') {
        $errors[] = "Incorrect CAPTCHA. Please try again."; $step3Err = true;
    }

    // ---- Check if username or email already exists ----
    if (empty($errors)) {
        // Remove abandoned pending registrations (older than 1 hour).
        q($conn, "DELETE FROM pending_registrations WHERE created_at < (NOW() - INTERVAL 1 HOUR)");

        $taken = false;
        $check = mysqli_prepare($conn, "SELECT id FROM users WHERE username = ? OR email = ?");
        mysqli_stmt_bind_param($check, "ss", $username, $email);
        mysqli_stmt_execute($check);
        mysqli_stmt_store_result($check);
        if (mysqli_stmt_num_rows($check) > 0) $taken = true;
        mysqli_stmt_close($check);

        if (!$taken) {
            $check2 = mysqli_prepare($conn, "SELECT id FROM pending_registrations WHERE username = ? OR email = ?");
            mysqli_stmt_bind_param($check2, "ss", $username, $email);
            mysqli_stmt_execute($check2);
            mysqli_stmt_store_result($check2);
            if (mysqli_stmt_num_rows($check2) > 0) $taken = true;
            mysqli_stmt_close($check2);
        }

        if ($taken) { $errors[] = "Username or email is already taken."; $step2Err = true; }
    }

    // ---- Store pending registration + send OTP (account created after verify) ----
    if (empty($errors)) {
        $hashed_password = password_hash($password, PASSWORD_DEFAULT);

        // 3 security answers, each hashed (normalized to lowercase).
        $sec = [];
        foreach ($questions as $i => $qtext) {
            $sec[] = [$qtext, password_hash(strtolower($answers[$i]), PASSWORD_DEFAULT)];
        }
        $secJson = json_encode($sec);

        $stmt = mysqli_prepare($conn, "INSERT INTO pending_registrations (username, email, password_hash, security_data, full_name, date_of_birth, gender, contact_number, address) VALUES (?,?,?,?,?,?,?,?,?)");
        mysqli_stmt_bind_param($stmt, "sssssssss", $username, $email, $hashed_password, $secJson, $full_name, $dob, $gender, $contact, $address);
        if (mysqli_stmt_execute($stmt)) {
            $pendingId = mysqli_insert_id($conn);
            mysqli_stmt_close($stmt);

            [$token, $delivered, $sendError] = issue_email_otp($conn, 'register', (int)$pendingId, $email);
            if ($delivered) {
                header("Location: otp_verify.php?purpose=register&token=" . urlencode($token));
                exit;
            }
            // Roll back so the user can retry with a corrected email.
            q($conn, "DELETE FROM pending_registrations WHERE id=?", "i", [$pendingId]);
            q($conn, "UPDATE email_otps SET used=1 WHERE token=?", "s", [$token]);
            $errors[] = "We could not send the verification email. Please check the email address and try again.";
            $step2Err = true;
        } else {
            mysqli_stmt_close($stmt);
            $errors[] = "Something went wrong. Please try again.";
            $step3Err = true;
        }
    }

    // Show the earliest step that has an error.
    $activeStep = $step1Err ? 1 : ($step2Err ? 2 : ($step3Err ? 3 : 1));
}

$captcha_code = captcha_generate();
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Register - VisiTrack</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
<link rel="stylesheet" href="auth.css">
</head>
<body>

<div class="auth-page">

    <!-- LEFT: form -->
    <main class="auth-main">
        <div class="auth-card auth-card--wide">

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
                <h1>Create Account</h1>
                <p>Complete the steps below to register for a VisiTrack account.</p>
            </header>

            <div class="social-row">
                <button type="button" class="social-btn" onclick="socialNote('Google')">
                    <svg viewBox="0 0 24 24" width="16" height="16" aria-hidden="true"><path fill="#4285F4" d="M23.49 12.27c0-.79-.07-1.54-.19-2.27H12v4.51h6.47c-.29 1.48-1.14 2.73-2.4 3.58v3h3.86c2.26-2.09 3.56-5.17 3.56-8.82z"/><path fill="#34A853" d="M12 24c3.24 0 5.95-1.08 7.93-2.91l-3.86-3c-1.08.72-2.45 1.16-4.07 1.16-3.13 0-5.78-2.11-6.73-4.96H1.29v3.09C3.26 21.3 7.31 24 12 24z"/><path fill="#FBBC05" d="M5.27 14.29c-.25-.72-.38-1.49-.38-2.29s.14-1.57.38-2.29V6.62H1.29C.47 8.24 0 10.06 0 12s.47 3.76 1.29 5.38l3.98-3.09z"/><path fill="#EA4335" d="M12 4.75c1.77 0 3.35.61 4.6 1.8l3.42-3.42C17.95 1.19 15.24 0 12 0 7.31 0 3.26 2.7 1.29 6.62l3.98 3.09C6.22 6.86 8.87 4.75 12 4.75z"/></svg>
                    <span>Sign up with Google</span>
                </button>
                <button type="button" class="social-btn" onclick="socialNote('Facebook')">
                    <svg viewBox="0 0 24 24" width="16" height="16" aria-hidden="true"><path fill="#1877F2" d="M24 12.073c0-6.627-5.373-12-12-12s-12 5.373-12 12c0 5.99 4.388 10.954 10.125 11.854v-8.385H7.078v-3.47h3.047V9.43c0-3.007 1.792-4.669 4.533-4.669 1.312 0 2.686.235 2.686.235v2.953H15.83c-1.491 0-1.956.925-1.956 1.874v2.25h3.328l-.532 3.47h-2.796v8.385C19.612 23.027 24 18.062 24 12.073z"/></svg>
                    <span>Sign up with Facebook</span>
                </button>
            </div>
            <p class="social-note" id="socialNote" style="display:none;"></p>

            <div class="divider"><span>OR</span></div>

            <?php if (!empty($errors)): ?>
                <div class="msg error">
                    <?php foreach ($errors as $e) echo htmlspecialchars($e) . "<br>"; ?>
                </div>
            <?php endif; ?>

            <form method="POST" id="registerForm" novalidate>

                <!-- Progress indicator -->
                <div class="wizard-steps">
                    <div class="wizard-step<?= $activeStep === 1 ? ' active' : ($activeStep > 1 ? ' completed' : '') ?>" data-step="1">
                        <div class="wizard-dot"><span class="num">1</span>
                            <svg class="check" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><path d="M20 6L9 17l-5-5"/></svg>
                        </div>
                        <div class="wizard-label">Personal Information</div>
                    </div>
                    <div class="wizard-step<?= $activeStep === 2 ? ' active' : ($activeStep > 2 ? ' completed' : '') ?>" data-step="2">
                        <div class="wizard-dot"><span class="num">2</span>
                            <svg class="check" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><path d="M20 6L9 17l-5-5"/></svg>
                        </div>
                        <div class="wizard-label">Account Information</div>
                    </div>
                    <div class="wizard-step<?= $activeStep === 3 ? ' active' : '' ?>" data-step="3">
                        <div class="wizard-dot"><span class="num">3</span>
                            <svg class="check" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="3" stroke-linecap="round" stroke-linejoin="round"><path d="M20 6L9 17l-5-5"/></svg>
                        </div>
                        <div class="wizard-label">Security Questions</div>
                    </div>
                </div>

                <!-- STEP 1: Personal Information -->
                <div class="wizard-panel<?= $activeStep === 1 ? ' active' : '' ?>" data-step="1">
                    <div class="form-section">
                        <div class="field">
                            <label for="full_name">Full Name</label>
                            <div class="input-group">
                                <span class="icon-left">
                                    <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="8" r="4"/><path d="M4 20c0-4 4-6 8-6s8 2 8 6"/></svg>
                                </span>
                                <input type="text" id="full_name" name="full_name" placeholder="Enter your full name" maxlength="100"
                                       value="<?= e($full_name) ?>">
                            </div>
                            <div class="field-error" id="fullNameError"></div>
                        </div>

                        <div class="field">
                            <label for="date_of_birth">Date of Birth</label>
                            <div class="input-group">
                                <span class="icon-left">
                                    <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="4" width="18" height="18" rx="2"/><path d="M16 2v4M8 2v4M3 10h18"/></svg>
                                </span>
                                <input type="date" id="date_of_birth" name="date_of_birth" max="<?= date('Y-m-d') ?>" value="<?= e($dob) ?>">
                            </div>
                            <div class="field-error" id="dobError"></div>
                        </div>

                        <div class="field">
                            <label for="gender">Gender</label>
                            <div class="input-group">
                                <span class="icon-left">
                                    <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M17 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"/><circle cx="9" cy="7" r="4"/><path d="M23 21v-2a4 4 0 0 0-3-3.87"/><path d="M16 3.13a4 4 0 0 1 0 7.75"/></svg>
                                </span>
                                <select id="gender" name="gender">
                                    <option value="">Select gender</option>
                                    <?php foreach ($gender_options as $g): ?>
                                        <option value="<?= e($g) ?>" <?= $gender === $g ? 'selected' : '' ?>><?= e($g) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="field-error" id="genderError"></div>
                        </div>

                        <div class="field">
                            <label for="contact_number">Contact Number</label>
                            <div class="input-group">
                                <span class="icon-left">
                                    <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07 19.5 19.5 0 0 1-6-6 19.79 19.79 0 0 1-3.07-8.67A2 2 0 0 1 4.11 2h3a2 2 0 0 1 2 1.72c.13.96.36 1.9.7 2.81a2 2 0 0 1-.45 2.11L8.09 9.91a16 16 0 0 0 6 6l1.27-1.27a2 2 0 0 1 2.11-.45c.91.34 1.85.57 2.81.7A2 2 0 0 1 22 16.92z"/></svg>
                                </span>
                                <input type="text" id="contact_number" name="contact_number" inputmode="tel" placeholder="Enter your contact number" maxlength="20"
                                       value="<?= e($contact) ?>">
                            </div>
                            <div class="field-error" id="contactError"></div>
                        </div>

                        <div class="field">
                            <label for="address">Complete Address</label>
                            <div class="input-group">
                                <span class="icon-left">
                                    <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0 1 18 0z"/><circle cx="12" cy="10" r="3"/></svg>
                                </span>
                                <input type="text" id="address" name="address" placeholder="Enter your complete address" maxlength="255"
                                       value="<?= e($address) ?>">
                            </div>
                            <div class="field-error" id="addressError"></div>
                        </div>
                    </div>
                </div>

                <!-- STEP 2: Account Information -->
                <div class="wizard-panel<?= $activeStep === 2 ? ' active' : '' ?>" data-step="2">
                    <div class="form-section">
                        <div class="field">
                            <label for="username">Username</label>
                            <div class="input-group">
                                <span class="icon-left">
                                    <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="8" r="4"/><path d="M4 20c0-4 4-6 8-6s8 2 8 6"/></svg>
                                </span>
                                <input type="text" id="username" name="username" placeholder="Choose a username (6-20 characters)" maxlength="20"
                                       value="<?= e($username) ?>">
                            </div>
                            <div class="field-error" id="usernameError"></div>
                        </div>

                        <div class="field">
                            <label for="email">Email Address</label>
                            <div class="input-group">
                                <span class="icon-left">
                                    <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="3" y="5" width="18" height="14" rx="2"/><path d="M3 7l9 6 9-6"/></svg>
                                </span>
                                <input type="text" id="email" name="email" placeholder="Enter your email address"
                                       value="<?= e($email) ?>">
                            </div>
                            <div class="field-error" id="emailError"></div>
                        </div>

                        <div class="field">
                            <label for="password">Password</label>
                            <div class="input-group has-toggle">
                                <span class="icon-left">
                                    <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="4" y="10" width="16" height="10" rx="2"/><path d="M8 10V7a4 4 0 0 1 8 0v3"/></svg>
                                </span>
                                <input type="password" id="password" name="password" placeholder="First letter uppercase, min 8 characters">
                                <button type="button" class="input-toggle" id="togglePassword" aria-label="Show password">
                                    <svg class="eye-open" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M1 12s4-7 11-7 11 7 11 7-4 7-11 7-11-7-11-7Z"/><circle cx="12" cy="12" r="3"/></svg>
                                    <svg class="eye-closed" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19m-6.72-1.07a3 3 0 1 1-4.24-4.24"/><path d="M1 1l22 22"/></svg>
                                </button>
                            </div>
                            <div class="field-error" id="passwordError"></div>
                        </div>

                        <div class="field">
                            <label for="confirm_password">Confirm Password</label>
                            <div class="input-group has-toggle">
                                <span class="icon-left">
                                    <svg width="17" height="17" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect x="4" y="10" width="16" height="10" rx="2"/><path d="M8 10V7a4 4 0 0 1 8 0v3"/></svg>
                                </span>
                                <input type="password" id="confirm_password" name="confirm_password" placeholder="Re-enter your password">
                                <button type="button" class="input-toggle" id="toggleConfirmPassword" aria-label="Show password">
                                    <svg class="eye-open" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M1 12s4-7 11-7 11 7 11 7-4 7-11 7-11-7-11-7Z"/><circle cx="12" cy="12" r="3"/></svg>
                                    <svg class="eye-closed" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19m-6.72-1.07a3 3 0 1 1-4.24-4.24"/><path d="M1 1l22 22"/></svg>
                                </button>
                            </div>
                            <div class="field-error" id="confirmError"></div>
                        </div>
                    </div>
                </div>

                <!-- STEP 3: Security Questions -->
                <div class="wizard-panel<?= $activeStep === 3 ? ' active' : '' ?>" data-step="3">
                    <div class="form-section">
                        <h2 class="section-title">Security Questions</h2>
                        <p class="section-hint">Choose 3 different questions and answer each one. You'll need these to recover your account.</p>

                        <?php for ($i = 0; $i < 3; $i++): ?>
                            <div class="qa-item">
                                <div class="qa-label">Security Question <?= $i + 1 ?></div>
                                <div class="qa-stack">
                                    <select name="question[]" id="question_<?= $i ?>" class="qa-select">
                                        <option value="">Choose a question</option>
                                        <?php foreach ($bank as $b): ?>
                                            <option value="<?= e($b) ?>" <?= $questions[$i] === $b ? 'selected' : '' ?>><?= e($b) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                    <input type="text" name="answer[]" id="answer_<?= $i ?>" placeholder="Your Answer" value="<?= e($answers[$i]) ?>">
                                </div>
                            </div>
                        <?php endfor; ?>
                        <div class="field-error" id="securityError"></div>

                        <div class="captcha-block">
                            <label for="captcha">CAPTCHA verification</label>
                            <div class="captcha-row">
                                <div class="captcha-question" id="captchaQuestion"><?= captcha_html($captcha_code) ?></div>
                                <button type="button" class="captcha-refresh" id="captchaRefresh" title="New CAPTCHA" aria-label="New CAPTCHA">
                                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 12a9 9 0 0 1 9-9 9.75 9.75 0 0 1 6.74 2.74L21 8"/><path d="M21 3v5h-5"/><path d="M21 12a9 9 0 0 1-9 9 9.75 9.75 0 0 1-6.74-2.74L3 16"/><path d="M8 16H3v5"/></svg>
                                </button>
                                <div class="input-group">
                                    <span class="icon-left">
                                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M20 13c0 5-3.5 7.5-8 9.5-4.5-2-8-4.5-8-9.5V6l8-3 8 3z"/><path d="m9 12 2 2 4-4"/></svg>
                                    </span>
                                    <input type="text" name="captcha" id="captcha" placeholder="Enter the characters shown" autocomplete="off" maxlength="6">
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Navigation -->
                <div class="wizard-nav">
                    <button type="button" class="auth-btn auth-btn--ghost" id="backBtn"<?= $activeStep === 1 ? ' hidden' : '' ?>>Back</button>
                    <button type="button" class="auth-btn" id="nextBtn"<?= $activeStep === 3 ? ' hidden' : '' ?>>Next</button>
                    <button type="submit" class="auth-btn" id="registerBtn"<?= $activeStep === 3 ? '' : ' hidden' ?>>Register</button>
                </div>
            </form>

            <p class="auth-alt">Already have an account? <a href="login.php">Sign in</a></p>

        </div>

        <div class="auth-footer">&copy; <?= date('Y') ?> VisiTrack</div>
    </main>

    <!-- RIGHT: branding panel -->
    <aside class="auth-brand">
        <a class="brand-logo" href="login.php">
            <svg class="logo-icon" viewBox="0 0 64 64" fill="none" xmlns="http://www.w3.org/2000/svg" aria-hidden="true">
                <path d="M32 6 L58 26 H50 V54 H14 V26 H6 Z" stroke="currentColor" stroke-width="3.5" stroke-linejoin="round"/>
                <circle cx="32" cy="34" r="6" fill="currentColor"/>
                <path d="M22 48 c0 -8 20 -8 20 0" stroke="currentColor" stroke-width="3.5" fill="none" stroke-linecap="round"/>
                <circle cx="47" cy="18" r="6" fill="#9B6BFF"/>
            </svg>
            <span class="brand-name">Visi<span>Track</span></span>
        </a>

        <div class="brand-copy">
            <h2>Dormitory &amp; Apartment<br>Visitor Tracking System</h2>
            <p>Secure, organized, and convenient visitor management for your building.</p>
        </div>
    </aside>
</div>

<script>
(function () {
    "use strict";

    // Social login is not configured yet (UI only).
    window.socialNote = function (provider) {
        var el = document.getElementById('socialNote');
        el.textContent = provider + ' sign-in is not configured yet.';
        el.style.display = 'block';
    };

    var INITIAL_STEP = <?= (int)$activeStep ?>;
    var form = document.getElementById('registerForm');
    var backBtn = document.getElementById('backBtn');
    var nextBtn = document.getElementById('nextBtn');
    var registerBtn = document.getElementById('registerBtn');

    function titleCaseName(str) {
        return str.toLowerCase().replace(/(^|[\s'-])([a-z])/g, function (m, b, c) {
            return b + c.toUpperCase();
        });
    }

    function setError(id, msg) {
        var el = document.getElementById(id);
        if (el) el.textContent = msg;
    }

    function showStep(n) {
        document.querySelectorAll('.wizard-panel').forEach(function (p) {
            p.classList.toggle('active', parseInt(p.getAttribute('data-step'), 10) === n);
        });
        document.querySelectorAll('.wizard-step').forEach(function (s) {
            var sn = parseInt(s.getAttribute('data-step'), 10);
            s.classList.toggle('active', sn === n);
            s.classList.toggle('completed', sn < n);
        });
        backBtn.hidden = (n === 1);
        nextBtn.hidden = (n === 3);
        registerBtn.hidden = (n !== 3);
        var card = document.querySelector('.auth-card');
        if (card) card.scrollIntoView({ behavior: 'smooth', block: 'start' });
    }

    // ---------- Step 1 validation ----------
    function validateStep1() {
        var ok = true;
        var fullName = document.getElementById('full_name').value.trim();
        var dob = document.getElementById('date_of_birth').value.trim();
        var gender = document.getElementById('gender').value;
        var contact = document.getElementById('contact_number').value.trim();
        var address = document.getElementById('address').value.trim();

        setError('fullNameError', ''); setError('dobError', ''); setError('genderError', '');
        setError('contactError', ''); setError('addressError', '');

        if (fullName === '') {
            setError('fullNameError', 'Full name is required.'); ok = false;
        } else if (!/^[A-Za-z' -]+$/.test(fullName)) {
            setError('fullNameError', 'Full name must contain letters only. Numbers and invalid special characters are not allowed.'); ok = false;
        }

        if (dob === '') {
            setError('dobError', 'Date of birth is required.'); ok = false;
        }

        if (gender === '') {
            setError('genderError', 'Please select your gender.'); ok = false;
        }

        if (contact === '') {
            setError('contactError', 'Contact number is required.'); ok = false;
        } else if (!/^[0-9+\-() ]+$/.test(contact)) {
            setError('contactError', 'Contact number must contain only digits, spaces, +, -, and parentheses.'); ok = false;
        } else {
            var d = contact.replace(/\D/g, '');
            if (d.length < 7 || d.length > 15) {
                setError('contactError', 'Contact number must be between 7 and 15 digits.'); ok = false;
            }
        }

        if (address === '') {
            setError('addressError', 'Complete address is required.'); ok = false;
        } else if (address.length < 5) {
            setError('addressError', 'Please enter a complete address.'); ok = false;
        }

        return ok;
    }

    // ---------- Step 2 validation ----------
    function validateStep2() {
        var ok = true;
        var username = document.getElementById('username').value.trim();
        var email = document.getElementById('email').value.trim();
        var password = document.getElementById('password').value;
        var confirm = document.getElementById('confirm_password').value;

        setError('usernameError', ''); setError('emailError', '');
        setError('passwordError', ''); setError('confirmError', '');

        if (username === '') {
            setError('usernameError', 'Username is required.'); ok = false;
        } else if (username.length < 6) {
            setError('usernameError', 'Username must be at least 6 characters.'); ok = false;
        } else if (username.length > 20) {
            setError('usernameError', 'Username must be at most 20 characters.'); ok = false;
        }

        if (email === '') {
            setError('emailError', 'Email is required.'); ok = false;
        } else if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email)) {
            setError('emailError', 'Please enter a valid email address.'); ok = false;
        }

        if (password === '') {
            setError('passwordError', 'Password is required.'); ok = false;
        } else if (!/^[A-Z]/.test(password)) {
            setError('passwordError', 'The first letter of the password must be uppercase.'); ok = false;
        } else if (password.length < 8) {
            setError('passwordError', 'Password must be at least 8 characters.'); ok = false;
        }

        if (password !== confirm) {
            setError('confirmError', 'Passwords do not match.'); ok = false;
        }

        return ok;
    }

    // ---------- Step 3 validation ----------
    function hasDuplicates(arr) {
        for (var i = 0; i < arr.length; i++) {
            for (var j = i + 1; j < arr.length; j++) {
                if (arr[i] === arr[j]) return true;
            }
        }
        return false;
    }

    function validateStep3() {
        var ok = true;
        var q = [], a = [];
        for (var i = 0; i < 3; i++) {
            q.push(document.getElementById('question_' + i).value);
            a.push(document.getElementById('answer_' + i).value.trim());
        }
        setError('securityError', '');

        if (q.indexOf('') !== -1) {
            setError('securityError', 'Please choose all 3 security questions.'); ok = false;
        } else if (hasDuplicates(q)) {
            setError('securityError', 'Security questions must be different from each other.'); ok = false;
        }

        if (a.indexOf('') !== -1) {
            setError('securityError', 'Please answer all 3 security questions.'); ok = false;
        }

        return ok;
    }

    // ---------- Real-time field behaviors ----------
    function bindToggle(btnId, inputId) {
        var btn = document.getElementById(btnId);
        var input = document.getElementById(inputId);
        if (!btn || !input) return;
        btn.addEventListener('click', function () {
            var show = input.type === 'password';
            input.type = show ? 'text' : 'password';
            btn.classList.toggle('showing', show);
        });
    }
    bindToggle('togglePassword', 'password');
    bindToggle('toggleConfirmPassword', 'confirm_password');

    // Full name: auto-capitalize + validate while typing.
    document.getElementById('full_name').addEventListener('input', function () {
        var pos = this.selectionStart;
        var formatted = titleCaseName(this.value);
        if (formatted !== this.value) {
            this.value = formatted;
            this.selectionStart = this.selectionEnd = pos;
        }
        var err = document.getElementById('fullNameError');
        if (this.value !== '' && !/^[A-Za-z' -]+$/.test(this.value)) {
            err.textContent = 'Full name must contain letters only. Numbers and invalid special characters are not allowed.';
        } else if (err.textContent === 'Full name must contain letters only. Numbers and invalid special characters are not allowed.') {
            err.textContent = '';
        }
    });

    // Password: first letter must be uppercase (real-time).
    document.getElementById('password').addEventListener('input', function () {
        var val = this.value;
        var err = document.getElementById('passwordError');
        if (val !== '' && !/^[A-Z]/.test(val)) {
            err.textContent = 'The first letter of the password must be uppercase.';
        } else if (err.textContent === 'The first letter of the password must be uppercase.') {
            err.textContent = '';
        }
    });

    // Security questions: a question picked in one dropdown is disabled elsewhere.
    function syncQuestions() {
        var selects = Array.prototype.slice.call(document.querySelectorAll('.qa-select'));
        var chosen = selects.map(function (s) { return s.value; }).filter(Boolean);
        selects.forEach(function (s) {
            Array.prototype.forEach.call(s.options, function (o) {
                o.disabled = o.value !== '' && o.value !== s.value && chosen.indexOf(o.value) !== -1;
            });
        });
    }
    document.querySelectorAll('.qa-select').forEach(function (s) {
        s.addEventListener('change', syncQuestions);
    });
    syncQuestions();

    // CAPTCHA refresh.
    document.getElementById('captchaRefresh').addEventListener('click', function () {
        this.classList.remove('spin');
        void this.offsetWidth;
        this.classList.add('spin');
        fetch('captcha_refresh.php?_=' + Date.now(), { cache: 'no-store' })
            .then(function (r) { return r.json(); })
            .then(function (data) {
                if (data.html) {
                    document.getElementById('captchaQuestion').innerHTML = data.html;
                    document.getElementById('captcha').value = '';
                }
            });
    });

    // ---------- Navigation ----------
    nextBtn.addEventListener('click', function () {
        var current = parseInt(document.querySelector('.wizard-panel.active').getAttribute('data-step'), 10);
        if (current === 1 && !validateStep1()) return;
        if (current === 2 && !validateStep2()) return;
        showStep(current + 1);
    });

    backBtn.addEventListener('click', function () {
        var current = parseInt(document.querySelector('.wizard-panel.active').getAttribute('data-step'), 10);
        showStep(current - 1);
    });

    // ---------- Final submit ----------
    form.addEventListener('submit', function (e) {
        if (!validateStep1()) { e.preventDefault(); showStep(1); return; }
        if (!validateStep2()) { e.preventDefault(); showStep(2); return; }
        if (!validateStep3()) { e.preventDefault(); showStep(3); return; }
        if (document.getElementById('captcha').value.trim() === '') {
            e.preventDefault(); showStep(3); return;
        }
        registerBtn.disabled = true;
        registerBtn.textContent = 'Creating account...';
    });

    // ---------- Init ----------
    showStep(INITIAL_STEP);
})();
</script>
</body>
</html>
//fasf
