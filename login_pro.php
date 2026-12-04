<?php

// Handles login (AJAX JSON) and real-time lockout status checks.
// Uses the tiered lockout and IP-block settings from config.php.
require "config.php";

function safePrepare($conn, $sql) {
    $stmt = $conn->prepare($sql);
    if ($stmt === false) {
        header("Content-Type: application/json");
        echo json_encode([
            "status"  => "error",
            "locked"  => false,
            "message" => "Database error: " . $conn->error
        ]);
        exit;
    }
    return $stmt;
}

// In-session failed-login counter (drives the "Forgot Password?" reveal).
// Counts wrong username OR wrong password, but never CAPTCHA failures.
function bump_login_failures() {
    $_SESSION["login_failures"] = ($_SESSION["login_failures"] ?? 0) + 1;
}
function should_show_forgot() {
    return ($_SESSION["login_failures"] ?? 0) >= FORGOT_AFTER_FAILS;
}

// =================================================================
// GET -> lockout status check (also tells the UI when to show
//        the "Forgot Password?" link)
// =================================================================
if ($_SERVER["REQUEST_METHOD"] === "GET") {

    header("Content-Type: application/json");
    header("Cache-Control: no-store, no-cache, must-revalidate");
    header("Pragma: no-cache");

    $username = trim($_GET["username"] ?? "");

    if ($username === "") {
        $stmt = safePrepare($conn, "SELECT lockout_until FROM users WHERE lockout_until IS NOT NULL");
        $stmt->execute();
        $result = $stmt->get_result();

        $now       = new DateTime();
        $anyLocked = false;

        while ($row = $result->fetch_assoc()) {
            if ($now < new DateTime($row["lockout_until"])) {
                $anyLocked = true;
                break;
            }
        }

        echo json_encode($anyLocked
            ? ["locked" => true, "message" => "An account is currently locked due to repeated failed login attempts."]
            : ["locked" => false]);

        $stmt->close();
        $conn->close();
        exit;
    }

    $stmt = safePrepare($conn, "SELECT failed_attempts, lockout_until FROM users WHERE username = ?");
    $stmt->bind_param("s", $username);
    $stmt->execute();
    $result = $stmt->get_result();

    if ($result->num_rows === 0) {
        echo json_encode(["locked" => false]);
        $stmt->close();
        $conn->close();
        exit;
    }

    $row = $result->fetch_assoc();
    $now = new DateTime();

    if (!empty($row["lockout_until"]) && $now < new DateTime($row["lockout_until"])) {
        $lockoutUntil = new DateTime($row["lockout_until"]);
        $secondsLeft  = $lockoutUntil->getTimestamp() - $now->getTimestamp();
        echo json_encode([
            "locked"            => true,
            "message"           => "Too many failed attempts. Try again in {$secondsLeft} second(s).",
            "seconds_remaining" => $secondsLeft,
            "show_forgot"       => true
        ]);
        $stmt->close();
        $conn->close();
        exit;
    }

    echo json_encode([
        "locked"      => false,
        "show_forgot" => should_show_forgot()
    ]);

    $stmt->close();
    $conn->close();
    exit;
}

// =================================================================
// POST -> actual login attempt
// =================================================================
$contentType   = $_SERVER["CONTENT_TYPE"] ?? "";
$isJsonRequest = strpos($contentType, "application/json") !== false;

if ($isJsonRequest) {
    $data     = json_decode(file_get_contents("php://input"), true);
    $username = trim($data["username"] ?? "");
    $password = $data["password"] ?? "";
    $captcha  = trim($data["captcha"] ?? "");
    $remember = !empty($data["remember"]);
} else {
    $username = trim($_POST["username"] ?? "");
    $password = $_POST["password"] ?? "";
    $captcha  = trim($_POST["captcha"] ?? "");
    $remember = !empty($_POST["remember"]);
}

function respond($status, $message, $extra = []) {
    global $isJsonRequest;

    // A failed attempt consumes the CAPTCHA, so return a fresh one.
    if ($status !== "success") {
        $extra["captcha_html"] = captcha_html(captcha_generate());
    }

    if ($isJsonRequest) {
        header("Content-Type: application/json");
        echo json_encode(array_merge([
            "status"   => $status,
            "message"  => $message,
            "redirect" => $status === "success" ? "dashboard.php" : null
        ], $extra));
    } else {
        if ($status === "success") {
            header("Location: dashboard.php", true, 302);
        } else {
            http_response_code(200);
            echo $message;
        }
    }
    exit;
}

if ($username === "" || $password === "") {
    respond("error", "Please complete all fields.");
}

// ---- Early lockout check (BEFORE CAPTCHA) ----
// A locked account must be rejected immediately on every attempt,
// even if the CAPTCHA is stale or wrong.
$lockEarly = safePrepare($conn, "SELECT lockout_until FROM users WHERE username = ?");
$lockEarly->bind_param("s", $username);
$lockEarly->execute();
$lockEarlyRes = $lockEarly->get_result();
if ($lockEarlyRes->num_rows > 0) {
    $lockEarlyRow = $lockEarlyRes->fetch_assoc();
    if (!empty($lockEarlyRow["lockout_until"])) {
        $lockUntil = new DateTime($lockEarlyRow["lockout_until"]);
        $nowE = new DateTime();
        if ($nowE < $lockUntil) {
            $secLeft = $lockUntil->getTimestamp() - $nowE->getTimestamp();
            respond("locked", "Too many failed attempts. Try again in {$secLeft} second(s).", [
                "seconds_remaining" => $secLeft,
                "show_forgot"       => true
            ]);
        }
    }
}
$lockEarly->close();

// ---- CAPTCHA verification (server-side) ----
$capStatus = captcha_verify($captcha);
if ($capStatus === 'empty') {
    respond("error", "Please enter the CAPTCHA code.");
} elseif ($capStatus === 'invalid') {
    respond("error", "Incorrect CAPTCHA. Please try again.");
}

// ---- IP blocking (rate limit: N failures in a rolling window) ----
$ip          = client_ip();
$ipRemaining = ip_block_remaining($conn, $ip);
if ($ipRemaining > 0) {
    respond("error", "Too many failed attempts from your IP address. Try again in " . ceil($ipRemaining / 60) . " minute(s).", [
        "ip_blocked"        => true,
        "seconds_remaining" => $ipRemaining
    ]);
}

$stmt = safePrepare(
    $conn,
    "SELECT id, username, email, password, failed_attempts, lockout_until, active
     FROM users WHERE username = ?"
);
$stmt->bind_param("s", $username);
$stmt->execute();
$result = $stmt->get_result();

if ($result->num_rows === 0) {
    record_failed_login($conn, $ip);
    bump_login_failures();
    respond("error", "Invalid username or password.", [
        "show_forgot" => should_show_forgot()
    ]);
}

$user = $result->fetch_assoc();

// Deactivated accounts are rejected before any further processing.
if ((int)$user["active"] === 0) {
    respond("error", "This account has been deactivated. Please contact the administrator.");
}

// Is this account currently locked out?
if (!empty($user["lockout_until"])) {
    $lockoutUntil = new DateTime($user["lockout_until"]);
    $now          = new DateTime();

    if ($now < $lockoutUntil) {
        $secondsLeft = $lockoutUntil->getTimestamp() - $now->getTimestamp();
        respond("locked", "Too many failed attempts. Try again in {$secondsLeft} second(s).", [
            "seconds_remaining" => $secondsLeft,
            "show_forgot"       => true
        ]);
    }

    // Lockout expired: clear the timestamp but keep the cumulative
    // failed_attempts so tiered escalation continues.
    $clear = safePrepare($conn, "UPDATE users SET lockout_until = NULL WHERE id = ?");
    $clear->bind_param("i", $user["id"]);
    $clear->execute();
    $clear->close();
}

// Correct password -> require email OTP before granting access.
if (password_verify($password, $user["password"])) {
    $clear = safePrepare($conn, "UPDATE users SET failed_attempts = 0, lockout_until = NULL WHERE id = ?");
    $clear->bind_param("i", $user["id"]);
    $clear->execute();
    $clear->close();

    unset($_SESSION["login_failures"]);

    [$token, $delivered, $sendError] = issue_email_otp($conn, 'login', (int)$user['id'], $user['email']);

    if (!$delivered) {
        respond("error", "We could not send the verification email. Please try again shortly.", [
            "show_forgot" => true
        ]);
    }

    $_SESSION['pending_login_remember'] = $remember;

    respond("otp_required", "A verification code has been sent to your registered Gmail address.", [
        "redirect" => "otp_verify.php?purpose=login&token=" . urlencode($token)
    ]);
}

// Wrong password from here on.
record_failed_login($conn, $ip);
bump_login_failures();

$newAttempts = (int)$user["failed_attempts"] + 1;

if ($newAttempts % FAILS_PER_TIER === 0) {
    // Hit a lockout tier (3, 6, 9, ... failures).
    $tier         = min(3, intdiv($newAttempts, FAILS_PER_TIER));
    $seconds      = lockout_seconds_for_tier($tier);
    $lockoutUntil = (new DateTime())->modify("+{$seconds} seconds")->format("Y-m-d H:i:s");

    $update = safePrepare($conn, "UPDATE users SET failed_attempts = ?, lockout_until = ? WHERE id = ?");
    $update->bind_param("isi", $newAttempts, $lockoutUntil, $user["id"]);
    $update->execute();
    $update->close();

    // Security notification on the first lockout tier (exactly 3 failed attempts).
    // Uses the account's registered email; delivery failure is logged and never
    // blocks the lockout. The early lockout check prevents re-sending on refresh.
    if ($tier === 1) {
        smtp_send_email(
            $user["email"],
            'VisiTrack Security Alert - Multiple Failed Login Attempts',
            security_alert_email_html($user["username"])
        );
    }

    respond("locked", "Too many failed attempts. Account locked for {$seconds} second(s).", [
        "seconds_remaining" => $seconds,
        "show_forgot"       => true
    ]);
}

$update = safePrepare($conn, "UPDATE users SET failed_attempts = ? WHERE id = ?");
$update->bind_param("ii", $newAttempts, $user["id"]);
$update->execute();
$update->close();

$attemptsLeft = FAILS_PER_TIER - ($newAttempts % FAILS_PER_TIER);
respond("error", "Invalid username or password. {$attemptsLeft} attempt(s) remaining before lockout.", [
    "attempts_left" => $attemptsLeft,
    "show_forgot"   => should_show_forgot()
]);
//sad
