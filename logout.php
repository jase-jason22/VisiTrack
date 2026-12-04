<?php
require "config.php";

// Destroy all session data
$_SESSION = [];
session_destroy();

// Redirect to login with the appropriate expiry message.
$reason = $_GET['reason'] ?? '';
$to = $reason !== '' ? "login.php?expired=" . urlencode($reason) : "login.php";
header("Location: " . $to);
exit;
//saf
