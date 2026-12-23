<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$base_url = "/saltfarm_system";

if (!isset($_SESSION['user_id'])) {
    header("Location: " . $base_url . "/auth/login.php");
    exit();
}

if (!isset($_SESSION['role'])) {
    session_unset();
    session_destroy();

    header("Location: " . $base_url . "/auth/login.php");
    exit();
}
?>