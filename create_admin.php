<?php
/* =======================================================
   create_admin.php - create the SINGLE Administrator account
   =======================================================
   Run from the command line ONLY (not through the browser):

       php create_admin.php <username> <email> <password>

   The password is NOT hardcoded anywhere — you pass it here,
   and it is hashed with PHP's password_hash() before storage.
   This script guarantees exactly ONE admin account by removing
   any existing admin before creating the new one.
   ======================================================= */
require "config.php";

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("Access denied. Run from the command line:\n  php create_admin.php <username> <email> <password>\n");
}

$username = trim($argv[1] ?? '');
$email    = trim($argv[2] ?? '');
$password = $argv[3] ?? '';

if ($username === '' || $email === '' || $password === '') {
    exit("Usage: php create_admin.php <username> <email> <password>\n");
}
if (strlen($username) < USERNAME_MIN || strlen($username) > USERNAME_MAX) {
    exit("Username must be between " . USERNAME_MIN . " and " . USERNAME_MAX . " characters.\n");
}
if (strpos($email, '@') === false) {
    exit("Invalid email address.\n");
}
if (!preg_match('/^[A-Z]/', $password) || strlen($password) < PASSWORD_MIN) {
    exit("Password must start with an uppercase letter and be at least " . PASSWORD_MIN . " characters.\n");
}

$hash = password_hash($password, PASSWORD_DEFAULT);

// Exactly one admin: remove any existing admin account(s) first.
q($conn, "DELETE FROM users WHERE role='admin'");

$stmt = mysqli_prepare($conn, "INSERT INTO users (username, email, password, role, active) VALUES (?,?,?,'admin',1)");
mysqli_stmt_bind_param($stmt, "sss", $username, $email, $hash);
if (mysqli_stmt_execute($stmt)) {
    echo "Admin account created successfully.\n";
    echo "  Username: {$username}\n";
    echo "  Email:    {$email}\n";
    echo "  Role:     admin\n";
} else {
    echo "Error creating admin account: " . mysqli_error($conn) . "\n";
}
mysqli_stmt_close($stmt);
//afa
