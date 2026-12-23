<?php
include("../includes/auth_check.php");
include("../config/database.php");
include("../includes/seller_check.php");

$base_url = "/saltfarm_system";

if ($_SESSION['role'] != 'user') {
    header("Location: " . $base_url . "/auth/login.php");
    exit();
}

$user_id = intval($_SESSION['user_id']);
$seller = getSellerStatus($conn, $user_id);

$requested = $_GET['view'] ?? null;

if ($requested === 'selling' && $seller['status'] === 'approved') {
    $_SESSION['current_view'] = 'selling';
} else {
    $_SESSION['current_view'] = 'buying';
}

$redirect_to = $_SESSION['current_view'] === 'selling'
    ? $base_url . "/user/home.php"
    : $base_url . "/user/home.php";

header("Location: " . $redirect_to);
exit();
