<?php
// config.php - session, database (auto-created), tables, helpers
session_start();
date_default_timezone_set('Asia/Manila');

/* =======================================================
   Security / authentication settings (project spec)
   ======================================================= */
const USERNAME_MIN            = 6;    // minimum username length
const USERNAME_MAX            = 20;   // maximum username length
const PASSWORD_MIN            = 8;    // minimum password length
const NAME_MAX                = 50;   // maximum length of name fields
const FORGOT_AFTER_FAILS      = 2;    // failed logins before "Forgot Password?" appears
const FAILS_PER_TIER          = 3;    // failures that trigger each lockout tier
const LOCKOUT_TIER1_SECONDS   = 15;   // lockout tier 1
const LOCKOUT_TIER2_SECONDS   = 30;   // lockout tier 2
const LOCKOUT_TIER3_SECONDS   = 60;   // lockout tier 3
const OTP_EXPIRY_SECONDS      = 300;  // OTP expiry (5 minutes)
const OTP_LENGTH              = 6;    // number of digits in an OTP
const IDLE_TIMEOUT_SECONDS    = 15;   // inactivity timeout (10 seconds)
const SESSION_EXPIRY_SECONDS  = 10;   // fixed session expiration (10 seconds from login)
const IP_BLOCK_THRESHOLD      = 10;   // failures allowed in the window below
const IP_BLOCK_WINDOW_SECONDS = 600;  // IP block window (10 minutes)
const CAPTCHA_EXPIRY_SECONDS  = 300;  // CAPTCHA validity (5 minutes)
const OTP_RESEND_COOLDOWN     = 60;   // seconds between OTP resend requests

// Email credentials live in a separate file (see smtp_config.php).
require_once __DIR__ . '/smtp_config.php';

// Lockout duration for a given tier (1 -> 15s, 2 -> 30s, 3 -> 60s).
function lockout_seconds_for_tier($tier) {
    $t = max(1, min(3, (int)$tier));
    return [0, LOCKOUT_TIER1_SECONDS, LOCKOUT_TIER2_SECONDS, LOCKOUT_TIER3_SECONDS][$t];
}

// Placeholder security-question bank (section 5). Edit as needed.
function security_question_bank() {
    return [
        "What is your mother's maiden name?",
        "What was the name of your first pet?",
        "In what city were you born?",
        "What was the name of your first school?",
        "What is your favorite food?",
        "What was the make of your first car?",
        "What is your favorite book?",
        "What street did you grow up on?",
    ];
}

/* ---------- Session timeouts (10s inactivity + 10s fixed expiration) ---------- */
if (isset($_SESSION['user_id'])) {
    $now    = time();
    $reason = '';

    // Rule 2: fixed expiration — 10s after login, regardless of activity.
    if (isset($_SESSION['login_time']) && ($now - (int)$_SESSION['login_time'] > SESSION_EXPIRY_SECONDS)) {
        $reason = 'session';
    }
    // Rule 1: inactivity — 10s with no interaction.
    elseif (isset($_SESSION['last_activity']) && ($now - (int)$_SESSION['last_activity'] > IDLE_TIMEOUT_SECONDS)) {
        $reason = 'inactivity';
    }

    if ($reason !== '') {
        session_unset();
        session_destroy();
        session_start(); // clean session; the user must log in again
        $_SESSION['expired_reason'] = $reason;
    }
    $_SESSION['last_activity'] = $now;
}

$db_host = "localhost"; $db_user = "root"; $db_pass = ""; $db_name = "simple_login_system";

$conn = mysqli_connect($db_host, $db_user, $db_pass);
if (!$conn) die("Database connection failed: " . mysqli_connect_error());
mysqli_query($conn, "CREATE DATABASE IF NOT EXISTS `$db_name` CHARACTER SET utf8mb4");
mysqli_select_db($conn, $db_name);
mysqli_set_charset($conn, "utf8mb4");

mysqli_query($conn, "CREATE TABLE IF NOT EXISTS users (
    id INT AUTO_INCREMENT PRIMARY KEY,
    username VARCHAR(50) NOT NULL UNIQUE,
    email VARCHAR(100) NOT NULL,
    password VARCHAR(255) NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
)");
foreach (['failed_attempts' => "INT NOT NULL DEFAULT 0", 'lockout_until' => "DATETIME NULL", 'role' => "VARCHAR(20) NOT NULL DEFAULT 'user'", 'active' => "TINYINT NOT NULL DEFAULT 1", 'full_name' => "VARCHAR(100) NULL", 'date_of_birth' => "DATE NULL", 'gender' => "VARCHAR(20) NULL", 'contact_number' => "VARCHAR(30) NULL", 'address' => "VARCHAR(255) NULL"] as $c => $def) {
    $r = mysqli_query($conn, "SHOW COLUMNS FROM users LIKE '$c'");
    if ($r && mysqli_num_rows($r) === 0) mysqli_query($conn, "ALTER TABLE users ADD COLUMN $c $def");
}
// Backfill any pre-existing rows without a role/status.
mysqli_query($conn, "UPDATE users SET role='user' WHERE role IS NULL OR role=''");
mysqli_query($conn, "UPDATE users SET active=1 WHERE active IS NULL");

mysqli_query($conn, "CREATE TABLE IF NOT EXISTS residents (
    id INT AUTO_INCREMENT PRIMARY KEY,
    full_name VARCHAR(100) NOT NULL,
    room_number VARCHAR(20) NOT NULL,
    contact VARCHAR(30) NULL
)");
mysqli_query($conn, "CREATE TABLE IF NOT EXISTS visits (
    id INT AUTO_INCREMENT PRIMARY KEY,
    visitor_name VARCHAR(100) NOT NULL,
    contact VARCHAR(30) NULL,
    id_presented VARCHAR(50) NOT NULL,
    resident_id INT NULL,
    purpose VARCHAR(100) NOT NULL,
    notes VARCHAR(255) NULL,
    time_in DATETIME NOT NULL,
    time_out DATETIME NULL,
    logged_by INT NULL,
    INDEX (time_in), INDEX (time_out), INDEX (resident_id)
)");

// Security questions chosen at registration (answers are hashed)
mysqli_query($conn, "CREATE TABLE IF NOT EXISTS security_answers (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    question VARCHAR(255) NOT NULL,
    answer_hash VARCHAR(255) NOT NULL,
    UNIQUE KEY uq_user_question (user_id, question)
)");

// Password-reset OTPs
mysqli_query($conn, "CREATE TABLE IF NOT EXISTS password_resets (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    otp_hash VARCHAR(255) NOT NULL,
    expires_at DATETIME NOT NULL,
    used TINYINT NOT NULL DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX (user_id)
)");

// Per-IP failed login tracking (for IP blocking)
mysqli_query($conn, "CREATE TABLE IF NOT EXISTS failed_logins (
    id INT AUTO_INCREMENT PRIMARY KEY,
    ip VARCHAR(45) NOT NULL,
    attempted_at DATETIME NOT NULL,
    INDEX (ip, attempted_at)
)");

// Registrations awaiting email OTP verification (account is created only after verify)
mysqli_query($conn, "CREATE TABLE IF NOT EXISTS pending_registrations (
    id INT AUTO_INCREMENT PRIMARY KEY,
    username VARCHAR(50) NOT NULL,
    email VARCHAR(100) NOT NULL,
    password_hash VARCHAR(255) NOT NULL,
    security_data TEXT NOT NULL,
    full_name VARCHAR(100) NOT NULL DEFAULT '',
    date_of_birth DATE NULL,
    gender VARCHAR(20) NULL,
    contact_number VARCHAR(30) NULL,
    address VARCHAR(255) NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY (username),
    UNIQUE KEY (email)
)");
// Add personal-information columns to any pre-existing pending_registrations table.
foreach (['full_name' => "VARCHAR(100) NOT NULL DEFAULT ''", 'date_of_birth' => "DATE NULL", 'gender' => "VARCHAR(20) NULL", 'contact_number' => "VARCHAR(30) NULL", 'address' => "VARCHAR(255) NULL"] as $c => $def) {
    $r = mysqli_query($conn, "SHOW COLUMNS FROM pending_registrations LIKE '$c'");
    if ($r && mysqli_num_rows($r) === 0) mysqli_query($conn, "ALTER TABLE pending_registrations ADD COLUMN $c $def");
}

// Email OTP codes for login + registration verification
mysqli_query($conn, "CREATE TABLE IF NOT EXISTS email_otps (
    id INT AUTO_INCREMENT PRIMARY KEY,
    token VARCHAR(64) NOT NULL,
    purpose VARCHAR(20) NOT NULL,
    ref_id INT NOT NULL,
    email VARCHAR(100) NOT NULL,
    otp_hash VARCHAR(255) NOT NULL,
    expires_at DATETIME NOT NULL,
    used TINYINT NOT NULL DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY (token),
    INDEX (email, purpose)
)");

// ---------- helpers ----------
// Capitalize the first letter of each word in a name (handles spaces,
// hyphens and apostrophes); everything else is lowercased. Also trims
// and collapses repeated whitespace.
function title_case_name($name) {
    $name = strtolower(trim(preg_replace('/\s+/', ' ', (string)$name)));
    return preg_replace_callback('/(^|[\s\'\-])([a-z])/', function ($m) {
        return $m[1] . strtoupper($m[2]);
    }, $name);
}

function e($s) { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
function require_login() {
    if (!isset($_SESSION['user_id'])) {
        $reason = $_SESSION['expired_reason'] ?? '';
        unset($_SESSION['expired_reason']);
        header("Location: login.php" . ($reason !== '' ? '?expired=' . $reason : ''));
        exit;
    }
}
// Restrict a page to the Admin role (server-side RBAC).
function require_admin() {
    require_login();
    if (($_SESSION['role'] ?? '') !== 'admin') { header("Location: dashboard.php"); exit; }
}
// Whether the current authenticated user is an Admin.
function is_admin() { return ($_SESSION['role'] ?? '') === 'admin'; }
function csrf_field() {
    if (empty($_SESSION['csrf'])) $_SESSION['csrf'] = bin2hex(random_bytes(16));
    return '<input type="hidden" name="csrf" value="' . $_SESSION['csrf'] . '">';
}
function csrf_check() {
    if (!hash_equals($_SESSION['csrf'] ?? '', $_POST['csrf'] ?? '')) die("Invalid request. Go back and try again.");
}
function flash($msg, $type = 'success') { $_SESSION['flash'] = [$msg, $type]; }
function q($conn, $sql, $types = "", $p = []) {
    $s = mysqli_prepare($conn, $sql);
    if ($types) mysqli_stmt_bind_param($s, $types, ...$p);
    mysqli_stmt_execute($s);
    $r = mysqli_stmt_get_result($s);
    return $r === false ? true : mysqli_fetch_all($r, MYSQLI_ASSOC);
}
function fdt($d) { return $d ? date('M j, g:i A', strtotime($d)) : '—'; }
function duration($in, $out) {
    $s = max(0, strtotime($out ?: date('Y-m-d H:i:s')) - strtotime($in));
    $h = intdiv($s, 3600); $m = intdiv($s % 3600, 60);
    return ($h ? $h . 'h ' : '') . $m . 'm';
}
function client_ip() { return $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0'; }
function record_failed_login($conn, $ip) {
    q($conn, "INSERT INTO failed_logins (ip, attempted_at) VALUES (?, NOW())", "s", [$ip]);
}
// Seconds until this IP is allowed again (0 = not blocked). Rolling 10-minute window.
function ip_block_remaining($conn, $ip) {
    $cutoff = date('Y-m-d H:i:s', time() - IP_BLOCK_WINDOW_SECONDS);
    $rows = q($conn, "SELECT attempted_at FROM failed_logins WHERE ip=? AND attempted_at >= ? ORDER BY attempted_at DESC LIMIT " . (int)IP_BLOCK_THRESHOLD, "ss", [$ip, $cutoff]);
    if (count($rows) < IP_BLOCK_THRESHOLD) return 0;
    $oldest = end($rows);
    return max(0, strtotime($oldest['attempted_at']) + IP_BLOCK_WINDOW_SECONDS - time());
}

// ---------- CAPTCHA (scrambled letters & numbers; offline, no external keys) ----------
// Generates a random 6-character code (always contains an uppercase letter, a
// lowercase letter, and a digit), stores only its hash + expiry in the session,
// and returns the plain code for rendering.
function captcha_generate() {
    $upper = 'ABCDEFGHJKLMNPQRSTUVWXYZ'; // excludes I/O to avoid confusion
    $lower = 'abcdefghjkmnpqrstuvwxyz';  // excludes l/o
    $digit = '23456789';                 // excludes 0/1
    $all   = $upper . $lower . $digit;

    $code  = $upper[random_int(0, strlen($upper) - 1)];
    $code .= $lower[random_int(0, strlen($lower) - 1)];
    $code .= $digit[random_int(0, strlen($digit) - 1)];
    for ($i = 3; $i < 6; $i++) {
        $code .= $all[random_int(0, strlen($all) - 1)];
    }
    $code = str_shuffle($code);

    $_SESSION['captcha'] = [
        'hash'    => hash('sha256', $code),
        'expires' => time() + CAPTCHA_EXPIRY_SECONDS,
    ];
    return $code;
}

// Renders a code as scrambled HTML (rotated / offset / recolored characters) so it
// is harder for bots to scrape as plain text.
function captcha_html($code) {
    $colors = ['#e5e7eb', '#ffffff', '#9ca3af', '#d1d5db', '#f3f4f6'];
    $html = '';
    for ($i = 0; $i < strlen($code); $i++) {
        $rot  = random_int(-16, 16);
        $top  = random_int(-4, 4);
        $size = random_int(22, 28);
        $col  = $colors[array_rand($colors)];
        $html .= '<span style="display:inline-block;transform:rotate(' . $rot . 'deg);margin-top:' . $top . 'px;font-size:' . $size . 'px;color:' . $col . ';font-weight:700;">'
               . e($code[$i]) . '</span>';
    }
    return $html;
}

// Verifies a submitted code. Consumes the CAPTCHA (one-time use) and enforces expiry.
// Returns 'ok', 'empty', or 'invalid'.
function captcha_verify($answer) {
    $c = $_SESSION['captcha'] ?? null;
    unset($_SESSION['captcha']);
    $answer = trim((string)$answer);
    if ($answer === '') return 'empty';
    if (!$c || time() > (int)$c['expires']) return 'invalid';
    return hash_equals($c['hash'], hash('sha256', $answer)) ? 'ok' : 'invalid';
}

// ---------- Email OTP (Gmail SMTP) ----------
function generate_otp_code() {
    return str_pad((string)random_int(0, (int)str_repeat('9', OTP_LENGTH)), OTP_LENGTH, '0', STR_PAD_LEFT);
}

function mask_email($email) {
    $parts = explode('@', (string)$email);
    if (count($parts) !== 2) return (string)$email;
    $name = $parts[0];
    $masked = (strlen($name) <= 2)
        ? $name[0] . '***'
        : $name[0] . str_repeat('*', strlen($name) - 2) . substr($name, -1);
    return $masked . '@' . $parts[1];
}

function otp_email_html($otp) {
    $minutes = (int)(OTP_EXPIRY_SECONDS / 60);
    return '<div style="font-family:Arial,Helvetica,sans-serif;max-width:460px;margin:0 auto;padding:28px;background:#111114;color:#ffffff;border-radius:12px;border:1px solid #26262c;">'
        . '<h2 style="color:#9B6BFF;margin:0 0 6px;font-size:20px;">VisiTrack</h2>'
        . '<p style="margin:0 0 18px;color:#A1A1AA;">Your verification code is:</p>'
        . '<div style="font-size:32px;font-weight:700;letter-spacing:8px;text-align:center;padding:18px;background:#1a1b20;border-radius:8px;">' . $otp . '</div>'
        . '<p style="margin:18px 0 0;color:#A1A1AA;font-size:13px;">This code expires in ' . $minutes . ' minutes. If you did not request this, please ignore this email.</p>'
        . '</div>';
}

// Security-alert email sent when an account reaches 3 failed login attempts.
function security_alert_email_html($username) {
    return '<div style="font-family:Arial,Helvetica,sans-serif;max-width:460px;margin:0 auto;padding:28px;background:#111114;color:#ffffff;border-radius:12px;border:1px solid #26262c;">'
        . '<h2 style="color:#9B6BFF;margin:0 0 6px;font-size:20px;">VisiTrack</h2>'
        . '<p style="margin:0 0 16px;color:#A1A1AA;">Hello,</p>'
        . '<p style="margin:0 0 16px;color:#e5e7eb;">We detected <strong>3 consecutive incorrect password attempts</strong> on your VisiTrack account (<strong>' . e($username) . '</strong>).</p>'
        . '<p style="margin:0 0 16px;color:#e5e7eb;">For your security, your login has been temporarily restricted for <strong>15 seconds</strong>.</p>'
        . '<p style="margin:0 0 16px;color:#A1A1AA;">If this was not you, please reset your password using the Forgot Password feature as soon as possible.</p>'
        . '<p style="margin:0;color:#6b6b75;font-size:12px;">This is an automated security alert from VisiTrack. Please do not reply to this email.</p>'
        . '</div>';
}

// Notification email sent after a successful password reset.
function password_reset_email_html($reset_time) {
    return '<div style="font-family:Arial,Helvetica,sans-serif;max-width:460px;margin:0 auto;padding:28px;background:#111114;color:#ffffff;border-radius:12px;border:1px solid #26262c;">'
        . '<h2 style="color:#9B6BFF;margin:0 0 6px;font-size:20px;">VisiTrack</h2>'
        . '<p style="margin:0 0 18px;color:#A1A1AA;">Hello,</p>'
        . '<p style="margin:0 0 16px;color:#e5e7eb;">This is a security notification from VisiTrack.</p>'
        . '<p style="margin:0 0 16px;color:#e5e7eb;">Your account password has been successfully reset.</p>'
        . '<p style="margin:0 0 16px;color:#e5e7eb;"><strong>Reset Date and Time:</strong> ' . e($reset_time) . '</p>'
        . '<p style="margin:0 0 16px;color:#e5e7eb;">If you made this change, no further action is required.</p>'
        . '<p style="margin:0 0 16px;color:#e5e7eb;">If you did not reset your password, please contact the system administrator immediately to protect your account.</p>'
        . '<p style="margin:0 0 16px;color:#A1A1AA;">Thank you,<br>VisiTrack Security Team</p>'
        . '</div>';
}

// Log a mail-delivery error for server-side debugging (never exposes credentials).
function log_email_error($msg) {
    @file_put_contents(__DIR__ . '/email_error.log', date('[Y-m-d H:i:s]') . ' ' . $msg . "\n", FILE_APPEND);
}

// Send an email via Gmail SMTP using PHPMailer (port 587 + STARTTLS). Returns [ok, error].
function smtp_send_email($to, $subject, $htmlBody) {
    if (SMTP_USER === '' || SMTP_PASS === '') {
        log_email_error('SMTP not configured: SMTP_USER / SMTP_PASS are empty in smtp_config.php.');
        return [false, 'Email is not configured.'];
    }

    require_once __DIR__ . '/lib/phpmailer/Exception.php';
    require_once __DIR__ . '/lib/phpmailer/SMTP.php';
    require_once __DIR__ . '/lib/phpmailer/PHPMailer.php';

    $mail = new \PHPMailer\PHPMailer\PHPMailer(true);
    try {
        $mail->isSMTP();
        $mail->Host       = SMTP_HOST;
        $mail->Port       = SMTP_PORT;
        $mail->SMTPAuth   = true;
        $mail->Username   = SMTP_USER;
        $mail->Password   = SMTP_PASS;
        $mail->SMTPSecure = \PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS;
        $mail->Timeout    = 20;
        $mail->CharSet    = 'UTF-8';

        $mail->setFrom(SMTP_USER, MAIL_FROM_NAME);
        $mail->addAddress($to);
        $mail->isHTML(true);
        $mail->Subject = $subject;
        $mail->Body    = $htmlBody;
        $mail->AltBody = strip_tags($htmlBody);

        $mail->send();
        return [true, ''];
    } catch (\PHPMailer\PHPMailer\Exception $e) {
        log_email_error('PHPMailer error: ' . $mail->ErrorInfo);
        return [false, 'Could not send the email.'];
    }
}

// Generate, store and send an OTP. Returns [token, delivered, error].
function issue_email_otp($conn, $purpose, $ref_id, $email) {
    $otp     = generate_otp_code();
    $otpHash = password_hash($otp, PASSWORD_DEFAULT);
    $expires = date('Y-m-d H:i:s', time() + OTP_EXPIRY_SECONDS);
    $token   = bin2hex(random_bytes(24));

    // Invalidate any previous unused OTP for this purpose/ref.
    q($conn, "UPDATE email_otps SET used=1 WHERE purpose=? AND ref_id=? AND used=0", "si", [$purpose, $ref_id]);
    q($conn, "INSERT INTO email_otps (token, purpose, ref_id, email, otp_hash, expires_at) VALUES (?,?,?,?,?,?)",
        "ssisss", [$token, $purpose, $ref_id, $email, $otpHash, $expires]);

    [$ok, $error] = smtp_send_email($email, 'Your VisiTrack verification code', otp_email_html($otp));

    if (!$ok) {
        // Dev fallback: log the code to a file (never shown on the website).
        @file_put_contents(__DIR__ . '/otp_debug.log',
            date('[Y-m-d H:i:s]') . " purpose=$purpose email=$email otp=$otp\n", FILE_APPEND);
    }

    return [$token, $ok, $error];
}

// Seconds until a new OTP can be requested for this email/purpose (0 = allowed).
function otp_resend_remaining($conn, $email, $purpose) {
    $rows = q($conn, "SELECT created_at FROM email_otps WHERE email=? AND purpose=? ORDER BY id DESC LIMIT 1", "ss", [$email, $purpose]);
    if (!$rows) return 0;
    return max(0, OTP_RESEND_COOLDOWN - (time() - strtotime($rows[0]['created_at'])));
}
//fad
