<?php
// captcha_refresh.php - generates a fresh CAPTCHA and returns its scrambled HTML.
require "config.php";

header("Content-Type: application/json");
header("Cache-Control: no-store, no-cache, must-revalidate");
header("Pragma: no-cache");

echo json_encode(["html" => captcha_html(captcha_generate())]);
//dasd
