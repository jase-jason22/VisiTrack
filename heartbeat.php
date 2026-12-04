<?php
// heartbeat.php - reports whether the session is still valid (and why it expired).
require "config.php";

header("Content-Type: application/json");
header("Cache-Control: no-store, no-cache, must-revalidate");
header("Pragma: no-cache");

echo json_encode([
    "expired" => !isset($_SESSION['user_id']),
    "reason"  => $_SESSION['expired_reason'] ?? ''
]);
//asff
