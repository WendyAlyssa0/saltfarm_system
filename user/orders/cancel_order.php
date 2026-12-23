<?php
include("../../includes/auth_check.php");
include("../../config/database.php");
include("../../includes/notify_helper.php");
require_once("../../includes/product_order_stock.php");

$base_url = "/saltfarm_system";

if ($_SESSION['role'] != 'user') {
    header("Location: " . $base_url . "/auth/login.php");
    exit();
}

$user_id = intval($_SESSION['user_id']);


function showAlertAndRedirect($icon, $title, $text, $redirect)
{
    $_SESSION['flash_modal'] = [
        'icon' => $icon,
        'title' => $title,
        'text' => $text
    ];

    header("Location: " . $redirect, true, 303);
    exit();
}


// SECURITY FIX: Only accept POST requests
if (!isset($_POST['cancel_order']) || !isset($_POST['order_id'])) {
    showAlertAndRedirect(
        "error",
        "Invalid Request",
        "No order was selected.",
        "my_orders.php"
    );
}

// SECURITY FIX: Validate CSRF Token
if (!isset($_POST['checkout_csrf']) || !hash_equals($_SESSION['checkout_csrf'] ?? '', $_POST['checkout_csrf'])) {
    showAlertAndRedirect(
        "error",
        "Security Error",
        "Your session expired. Please refresh the page and try again.",
        "my_orders.php"
    );
}

$order_id = intval($_POST['order_id']);

$orderQuery = mysqli_query($conn, "
    SELECT
        orders.order_id,
        orders.buyer_id,
        orders.farm_id,
        orders.order_status,
        orders.product_id,
        farms.farmer_id,
        farms.farm_name
    FROM orders
    INNER JOIN farms ON orders.farm_id = farms.farm_id
    WHERE orders.order_id = '$order_id'
    AND orders.buyer_id = '$user_id'
    LIMIT 1
");

if (!$orderQuery || mysqli_num_rows($orderQuery) == 0) {
    showAlertAndRedirect(
        "error",
        "Order Not Found",
        "The selected order could not be found.",
        "my_orders.php"
    );
}

$order = mysqli_fetch_assoc($orderQuery);
$order_status = strtolower(trim((string)$order['order_status']));

if ($order_status != 'pending') {
    showAlertAndRedirect(
        "warning",
        "Cannot Cancel",
        "Only pending orders can be cancelled.",
        "order_details.php?order_id=$order_id"
    );
}

mysqli_begin_transaction($conn);

try {
    // Recheck the status under a lock to avoid racing Seller confirmation.
    $locked = mysqli_query($conn, "SELECT order_status, product_id FROM orders
        WHERE order_id = '$order_id' AND buyer_id = '$user_id' LIMIT 1 FOR UPDATE");
    $lockedRow = $locked ? mysqli_fetch_assoc($locked) : null;
    if (!$lockedRow || ($lockedRow['order_status'] ?? '') !== 'pending') {
        throw new Exception('Only pending orders can be cancelled.');
    }
    $updateOrder = mysqli_query($conn, "
        UPDATE orders
        SET order_status = 'cancelled'
        WHERE order_id = '$order_id'
        AND buyer_id = '$user_id'
        AND order_status = 'pending'
    ");

    if (!$updateOrder) {
        throw new Exception(mysqli_error($conn));
    }

    if (mysqli_affected_rows($conn) < 1) {
        throw new Exception("This order could not be cancelled.");
    }

    if (!empty($lockedRow['product_id'])) {
        sfReleaseProductOrder($conn, $order_id);
    }

    notifyUser(
        $conn,
        $order['farmer_id'],
        "An order was cancelled. Order ID: " . $order_id,
        'seller'
    );

    mysqli_commit($conn);

    showAlertAndRedirect(
        "success",
        "Order Cancelled",
        "Your order was cancelled.",
        "my_orders.php"
    );
} catch (Exception $e) {
    mysqli_rollback($conn);

    showAlertAndRedirect(
        "error",
        "Cancel Failed",
        $e->getMessage(),
        "order_details.php?order_id=$order_id"
    );
}
?>