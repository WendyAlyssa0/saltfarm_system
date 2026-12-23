<?php

include("../../includes/auth_check.php");
include("../../config/database.php");
include("../../includes/notify_helper.php");

if ($_SESSION['role'] != 'user') {
    header("Location: ../../auth/login.php");
    exit();
}

$buyer_id = intval($_SESSION['user_id']);

if (!isset($_POST['mark_received']) || !isset($_POST['order_id'])) {
    header("Location: my_orders.php");
    exit();
}

$order_id = intval($_POST['order_id']);

$orderQuery = mysqli_query($conn, "
    SELECT orders.order_status, orders.fulfillment_type, farms.farmer_id
    FROM orders
    INNER JOIN farms ON orders.farm_id = farms.farm_id
    WHERE orders.order_id = '$order_id'
    AND orders.buyer_id = '$buyer_id'
    LIMIT 1
");

$order = ($orderQuery && mysqli_num_rows($orderQuery) > 0) ? mysqli_fetch_assoc($orderQuery) : null;

if (!$order) {
    header("Location: my_orders.php");
    exit();
}

$status = $order['order_status'];
$is_pickup = $order['fulfillment_type'] === 'pickup';

$canConfirm = $status === 'delivered' || ($is_pickup && $status === 'ready_for_pickup');

if ($canConfirm) {
    mysqli_query($conn, "
        UPDATE orders
        SET order_status = 'completed', buyer_received_at = NOW()
        WHERE order_id = '$order_id'
    ");

    notifyUser($conn, $order['farmer_id'], "Buyer confirmed receipt of order #" . $order_id . ".", 'seller');
}

header("Location: order_details.php?order_id=" . $order_id);
exit();
?>
