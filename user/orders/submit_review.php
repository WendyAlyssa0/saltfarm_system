<?php

include("../../includes/auth_check.php");
include("../../config/database.php");
include("../../includes/notify_helper.php");

if ($_SESSION['role'] != 'user') {
    header("Location: ../../auth/login.php");
    exit();
}

$buyer_id = intval($_SESSION['user_id']);

if (!isset($_POST['submit_review']) || !isset($_POST['order_id'])) {
    header("Location: my_orders.php");
    exit();
}

$order_id = intval($_POST['order_id']);
$rating = intval($_POST['rating'] ?? 0);
$comment = trim($_POST['comment'] ?? '');

if (strlen($comment) > 1000) {
    $comment = substr($comment, 0, 1000);
}

$orderQuery = mysqli_query($conn, "
    SELECT order_id, farm_id, order_status
    FROM orders
    WHERE order_id = '$order_id'
    AND buyer_id = '$buyer_id'
    LIMIT 1
");

$order = ($orderQuery && mysqli_num_rows($orderQuery) > 0) ? mysqli_fetch_assoc($orderQuery) : null;

if ($order && $order['order_status'] === 'completed' && $rating >= 1 && $rating <= 5) {
    $farm_id = intval($order['farm_id']);
    $comment_safe = mysqli_real_escape_string($conn, $comment);
    $comment_sql = $comment !== '' ? "'$comment_safe'" : "NULL";

    $existingReviewCheck = mysqli_query($conn, "SELECT review_id FROM product_reviews WHERE order_id = '$order_id' LIMIT 1");
    $isNewReview = !$existingReviewCheck || mysqli_num_rows($existingReviewCheck) === 0;

    mysqli_query($conn, "
        INSERT INTO product_reviews (order_id, farm_id, buyer_id, rating, comment)
        VALUES ('$order_id', '$farm_id', '$buyer_id', '$rating', $comment_sql)
        ON DUPLICATE KEY UPDATE rating = '$rating', comment = $comment_sql, created_at = NOW()
    ");

    if ($isNewReview) {
        $farmerQuery = mysqli_query($conn, "SELECT farmer_id FROM farms WHERE farm_id = '$farm_id' LIMIT 1");
        $farmerRow = $farmerQuery ? mysqli_fetch_assoc($farmerQuery) : null;

        if ($farmerRow) {
            $stars = str_repeat('★', $rating);
            notifyUser(
                $conn,
                intval($farmerRow['farmer_id']),
                "New product review ($stars) on order #" . $order_id . ".",
                'seller'
            );
        }
    }
}

header("Location: order_details.php?order_id=" . $order_id);
exit();
?>
