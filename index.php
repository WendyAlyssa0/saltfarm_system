<?php
session_start();

$base_url = "/saltfarm_system";

if (isset($_SESSION['user_id']) && isset($_SESSION['role'])) {
    if ($_SESSION['role'] == 'admin' || $_SESSION['role'] == 'superadmin') {
        header("Location: " . $base_url . "/admin/home.php");
    } else {
        header("Location: " . $base_url . "/user/home.php");
    }
} else {
    header("Location: " . $base_url . "/user/browse/browse_farms.php");
}

exit();
?>