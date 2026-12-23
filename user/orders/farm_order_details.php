<?php
include("../../includes/auth_check.php");
include("../../config/database.php");
include("../../includes/order_unit_helper.php");
include("../../includes/delivery_estimate.php");
include("../../includes/sms_notify.php");
include("../../includes/notify_helper.php");
include("../../includes/seller_check.php");
require_once("../../includes/product_order_stock.php");

$base_url = "/saltfarm_system";

if ($_SESSION['role'] != 'user') {
    header("Location: " . $base_url . "/auth/login.php");
    exit();
}

requireApprovedSeller($conn, $base_url);

$user_id = intval($_SESSION['user_id']);
$error = null;
if (empty($_SESSION['seller_order_csrf'])) {
    $_SESSION['seller_order_csrf'] = bin2hex(random_bytes(32));
}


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


function formatNumber($number)
{
    return rtrim(rtrim(number_format((float)$number, 2), '0'), '.');
}

function moneyFormat($number)
{
    return "₱" . number_format((float)$number, 2);
}

function orderStatusBadge($status)
{
    $status = strtolower(trim((string)$status));
    if ($status == 'completed') return "<span class='fod-badge fod-green'>Completed</span>";
    if ($status == 'confirmed') return "<span class='fod-badge fod-blue'>Confirmed</span>";
    if ($status == 'scheduled') return "<span class='fod-badge fod-cyan'>Scheduled</span>";
    if ($status == 'delivered') return "<span class='fod-badge fod-green'>Delivered</span>";
    if ($status == 'out_for_delivery') return "<span class='fod-badge fod-blue'>Out for Delivery</span>";
    if ($status == 'ready_for_pickup') return "<span class='fod-badge fod-cyan'>Ready for Pickup</span>";
    if ($status == 'preparing') return "<span class='fod-badge fod-cyan'>Preparing</span>";
    if ($status == 'cancelled' || $status == 'rejected') return "<span class='fod-badge fod-gray'>Cancelled</span>";
    if ($status == 'on_hold') return "<span class='fod-badge fod-yellow'>On Hold</span>";
    return "<span class='fod-badge fod-orange'>Pending</span>";
}

function paymentStatusBadge($status)
{
    $status = strtolower(trim((string)$status));
    if ($status == 'paid') return "<span class='fod-badge fod-green'>Paid</span>";
    if ($status == 'pending_verification') return "<span class='fod-badge fod-orange'>For Review</span>";
    if ($status == 'rejected') return "<span class='fod-badge fod-red'>Rejected</span>";
    if ($status == 'unpaid') return "<span class='fod-badge fod-gray'>Unpaid</span>";
    return "<span class='fod-badge fod-gray'>No Payment</span>";
}

function fulfillmentLabel($type)
{
    $type = strtolower(trim((string)$type));
    if ($type == 'pickup') return "Pickup";
    if ($type == 'delivery') return "Delivery";
    return ucfirst(str_replace("_", " ", $type));
}

function paymentLabel($method)
{
    $method = strtolower(trim((string)$method));
    if ($method == 'bank_deposit') return "Bank";
    if ($method == 'cash') return "Cash";
    if ($method == '') return "Not set";
    return ucfirst(str_replace("_", " ", $method));
}

function paymentStatusLabel($status)
{
    $status = strtolower(trim((string)$status));
    if ($status == 'pending_verification') return "For review";
    if ($status == '') return "Not set";
    return ucfirst(str_replace("_", " ", $status));
}

function proofPath($proof)
{
    if (empty($proof)) return "";
    if (strpos($proof, "uploads/") === 0) return "../../" . $proof;
    return "../../uploads/" . $proof;
}

function getWarehouseStocks($conn, $farm_id, $lockRows = false)
{
    $farm_id = intval($farm_id);
    $warehouses = [];
    if ($lockRows) {
        $query = mysqli_query($conn, "SELECT farm_warehouses.warehouse_id, farm_warehouses.warehouse_name, farm_warehouses.warehouse_number, inventory.inventory_id, COALESCE(inventory.current_stock, 0) AS current_stock FROM inventory INNER JOIN farm_warehouses ON inventory.warehouse_id = farm_warehouses.warehouse_id AND inventory.farm_id = farm_warehouses.farm_id WHERE inventory.farm_id = '$farm_id' AND farm_warehouses.status = 'active' ORDER BY farm_warehouses.warehouse_number ASC, farm_warehouses.warehouse_id ASC FOR UPDATE");
    } else {
        $query = mysqli_query($conn, "SELECT farm_warehouses.warehouse_id, farm_warehouses.warehouse_name, farm_warehouses.warehouse_number, inventory.inventory_id, COALESCE(inventory.current_stock, 0) AS current_stock FROM farm_warehouses LEFT JOIN inventory ON farm_warehouses.warehouse_id = inventory.warehouse_id AND farm_warehouses.farm_id = inventory.farm_id WHERE farm_warehouses.farm_id = '$farm_id' AND farm_warehouses.status = 'active' ORDER BY farm_warehouses.warehouse_number ASC, farm_warehouses.warehouse_id ASC");
    }
    if ($query) { while ($row = mysqli_fetch_assoc($query)) { $warehouses[] = $row; } }
    return $warehouses;
}

function totalWarehouseStock($warehouses)
{
    $total = 0;
    foreach ($warehouses as $warehouse) { $total += floatval($warehouse['current_stock'] ?? 0); }
    return $total;
}

function deductStockByWarehouseOrder($conn, $farm_id, $quantity_sacks)
{
    $farm_id = intval($farm_id);
    $quantity_sacks = round(floatval($quantity_sacks), 2);
    if ($quantity_sacks <= 0) throw new Exception("Invalid order quantity.");
    $warehouses = getWarehouseStocks($conn, $farm_id, true);
    $total_stock = totalWarehouseStock($warehouses);
    if ($total_stock + 0.001 < $quantity_sacks) throw new Exception("Not enough farm stock to confirm this order.");
    $remaining = $quantity_sacks;
    $deductionDetails = [];
    foreach ($warehouses as $warehouse) {
        if ($remaining <= 0.001) break;
        $inventory_id = intval($warehouse['inventory_id'] ?? 0);
        $current_stock = floatval($warehouse['current_stock'] ?? 0);
        if ($inventory_id <= 0 || $current_stock <= 0) continue;
        // Preserve stock already assigned to salt products; legacy orders use only unallocated warehouse stock.
        $farmKgPerSack = sfFarmKgPerSack($conn, $farm_id);
        $legacyFree = sfLegacyUnallocatedSacks($conn, (int)$warehouse['warehouse_id'], $farmKgPerSack, $current_stock);
        $deduct_amount = min($legacyFree, $remaining);
        $deduct_amount = round($deduct_amount, 2);
        if ($deduct_amount <= 0) continue;
        $updateStock = mysqli_query($conn, "UPDATE inventory SET current_stock = current_stock - '$deduct_amount', last_updated = NOW() WHERE inventory_id = '$inventory_id' AND current_stock + 0.001 >= '$deduct_amount'");
        if (!$updateStock || mysqli_affected_rows($conn) < 1) throw new Exception("Unable to deduct stock from " . $warehouse['warehouse_name'] . ".");
        $deductionDetails[] = $warehouse['warehouse_name'] . ": " . formatNumber($deduct_amount) . " sack(s)";
        $remaining = round($remaining - $deduct_amount, 2);
    }
    if ($remaining > 0.001) throw new Exception("Stock deduction was incomplete. Please check inventory.");
    return implode(", ", $deductionDetails);
}

if (!isset($_GET['order_id'])) { showAlertAndRedirect("error", "Invalid Request", "No order was selected.", "farm_orders.php"); }

$order_id = intval($_GET['order_id']);

$orderQuery = mysqli_query($conn, "
    SELECT orders.*, products.product_name AS ordered_product_name, farms.farm_id, farms.farm_name, farms.location AS farm_location, farms.contact_info AS farm_contact, farms.farmer_id,
        buyer.user_id AS buyer_user_id, buyer.name AS buyer_name, buyer.email AS buyer_email, buyer.contact_number AS buyer_contact,
        payments.payment_id, payments.payment_method, payments.payment_status, payments.proof_of_payment, payments.payment_date
    FROM orders
    INNER JOIN farms ON orders.farm_id = farms.farm_id
    LEFT JOIN products ON products.product_id = orders.product_id
    INNER JOIN users AS buyer ON orders.buyer_id = buyer.user_id
    LEFT JOIN payments ON orders.order_id = payments.order_id
    WHERE orders.order_id = '$order_id' AND farms.farmer_id = '$user_id' LIMIT 1
");

if (!$orderQuery || mysqli_num_rows($orderQuery) == 0) { showAlertAndRedirect("error", "Order Not Found", "The selected farm order could not be found.", "farm_orders.php"); }

$order = mysqli_fetch_assoc($orderQuery);

$farm_id = intval($order['farm_id']);
$buyer_id = intval($order['buyer_id']);
$order_quantity_sacks = round(floatval($order['quantity'] ?? 0), 2);
$order_status = $order['order_status'] ?? 'pending';
$payment_method = $order['payment_method'] ?? '';
$payment_status = $order['payment_status'] ?? 'unpaid';
$proof_path = proofPath($order['proof_of_payment'] ?? '');

$schedule = null;
$scheduleQuery = mysqli_query($conn, "SELECT * FROM schedules WHERE order_id = '$order_id' LIMIT 1");
if ($scheduleQuery && mysqli_num_rows($scheduleQuery) > 0) { $schedule = mysqli_fetch_assoc($scheduleQuery); }

if (isset($_POST['confirm_order'])) {
    if (!hash_equals((string)$_SESSION['seller_order_csrf'], (string)($_POST['seller_order_csrf'] ?? ''))) {
        $error = 'Security token expired. Refresh and try again.';
    } else {
    mysqli_begin_transaction($conn);
    try {
        $lockedOrderQuery = mysqli_query($conn, "SELECT orders.order_status, orders.quantity, orders.product_id, orders.buyer_id, payments.payment_method, payments.payment_status FROM orders INNER JOIN farms ON orders.farm_id = farms.farm_id LEFT JOIN payments ON orders.order_id = payments.order_id WHERE orders.order_id = '$order_id' AND farms.farmer_id = '$user_id' LIMIT 1 FOR UPDATE");
        if (!$lockedOrderQuery || mysqli_num_rows($lockedOrderQuery) == 0) throw new Exception("Order could not be verified.");
        $lockedOrder = mysqli_fetch_assoc($lockedOrderQuery);
        $lockedStatus = $lockedOrder['order_status'] ?? '';
        if ($lockedStatus != 'pending') throw new Exception("Only pending orders can be confirmed.");
        $lockedQuantitySacks = round(floatval($lockedOrder['quantity'] ?? 0), 2);
        $deductionSummary = !empty($lockedOrder['product_id'])
            ? sfConfirmReservedProductOrder($conn, $order_id, $farm_id)
            : deductStockByWarehouseOrder($conn, $farm_id, $lockedQuantitySacks);
        $updateOrder = mysqli_query($conn, "UPDATE orders SET order_status = 'confirmed' WHERE order_id = '$order_id'");
        if (!$updateOrder) throw new Exception(mysqli_error($conn));
        if (($lockedOrder['payment_method'] ?? '') == 'cash') {
            $updatePayment = mysqli_query($conn, "UPDATE payments SET payment_status = 'paid', payment_date = NOW() WHERE order_id = '$order_id'");
            if (!$updatePayment) throw new Exception(mysqli_error($conn));
        }
        notifyUser($conn, $buyer_id, "Your order has been confirmed. Order ID: " . $order_id, 'buyer');
        mysqli_commit($conn);
        showAlertAndRedirect("success", "Order Confirmed", "Stock deducted: " . $deductionSummary, "farm_order_details.php?order_id=$order_id");
    } catch (Exception $e) {
        mysqli_rollback($conn);
        $error = $e->getMessage();
    }
    }
}

if (isset($_POST['reject_order'])) {
    if (!hash_equals((string)$_SESSION['seller_order_csrf'], (string)($_POST['seller_order_csrf'] ?? ''))) {
        $error = 'Security token expired. Refresh and try again.';
    } else {
        mysqli_begin_transaction($conn);
        try {
            $lockedResult = mysqli_query($conn, "SELECT o.order_status, o.product_id FROM orders o
                JOIN farms f ON f.farm_id = o.farm_id
                WHERE o.order_id = '$order_id' AND f.farmer_id = '$user_id'
                LIMIT 1 FOR UPDATE");
            $locked = $lockedResult ? mysqli_fetch_assoc($lockedResult) : null;
            if (!$locked || $locked['order_status'] !== 'pending') {
                throw new Exception('Only pending orders can be cancelled.');
            }
            $updateReject = mysqli_query($conn, "UPDATE orders SET order_status = 'cancelled'
                WHERE order_id = '$order_id' AND order_status = 'pending'");
            if (!$updateReject || mysqli_affected_rows($conn) !== 1) {
                throw new Exception('Order could not be cancelled.');
            }
            if (!empty($locked['product_id'])) {
                sfReleaseProductOrder($conn, $order_id);
            }
            notifyUser($conn, $buyer_id, "Your order has been cancelled by the seller. Order ID: " . $order_id, 'buyer');
            mysqli_commit($conn);
            showAlertAndRedirect('success', 'Order Cancelled', 'The order was cancelled.', 'farm_orders.php');
        } catch (Throwable $e) {
            mysqli_rollback($conn);
            $error = $e->getMessage();
        }
    }
}

if (isset($_POST['verify_payment'])) {
    if ($payment_method != 'bank_deposit') { $error = "Only bank payments can be verified manually."; }
    elseif ($payment_status != 'pending_verification') { $error = "Only payments for review can be verified."; }
    elseif (empty($order['proof_of_payment'])) { $error = "The buyer has not uploaded proof of payment yet."; }
    else {
        $updatePayment = mysqli_query($conn, "UPDATE payments SET payment_status = 'paid', payment_date = NOW() WHERE order_id = '$order_id'");
        if ($updatePayment) {
            notifyUser($conn, $buyer_id, "Your payment has been verified. Order ID: " . $order_id, 'buyer');
            showAlertAndRedirect("success", "Payment Verified", "Payment was marked as paid.", "farm_order_details.php?order_id=$order_id");
        } else { $error = mysqli_error($conn); }
    }
}

if (isset($_POST['reject_payment'])) {
    if ($payment_method != 'bank_deposit') { $error = "Only bank payments can be rejected manually."; }
    elseif ($payment_status != 'pending_verification') { $error = "Only payments for review can be rejected."; }
    else {
        $updatePayment = mysqli_query($conn, "UPDATE payments SET payment_status = 'rejected' WHERE order_id = '$order_id'");
        if ($updatePayment) {
            notifyUser($conn, $buyer_id, "Your payment proof was rejected. Please upload a clear valid proof. Order ID: " . $order_id, 'buyer');
            showAlertAndRedirect("success", "Payment Rejected", "The payment proof was rejected.", "farm_order_details.php?order_id=$order_id");
        } else { $error = mysqli_error($conn); }
    }
}

if (isset($_POST['set_schedule'])) {
    if ($order_status != 'confirmed' && $order_status != 'scheduled') { $error = "Only confirmed or scheduled orders can be scheduled."; }
    else {
        $schedule_date = trim($_POST['schedule_date'] ?? '');
        $schedule_time = trim($_POST['schedule_time'] ?? '');
        $schedule_type = $order['fulfillment_type'];
        $today = date('Y-m-d');
        $parsedDate = DateTimeImmutable::createFromFormat('!Y-m-d', $schedule_date);
        $validDate = $parsedDate !== false
        && $parsedDate->format('Y-m-d') === $schedule_date;

    if ($schedule_date === '') {
        $error = "Please select a schedule date.";
 } elseif (!$validDate) {
        $error = "Please enter a valid schedule date.";
 } elseif ($schedule_date < $today) {
        $error = "Schedule date cannot be in the past.";
 } else {

            $schedule_date_safe = mysqli_real_escape_string($conn, $schedule_date);
            $schedule_time_safe = mysqli_real_escape_string($conn, $schedule_time);
            $schedule_type_safe = mysqli_real_escape_string($conn, $schedule_type);
            $checkSchedule = mysqli_query($conn, "SELECT schedule_id FROM schedules WHERE order_id = '$order_id' LIMIT 1");
            if ($checkSchedule && mysqli_num_rows($checkSchedule) > 0) {
                $saveSchedule = mysqli_query($conn, "UPDATE schedules SET schedule_date = '$schedule_date_safe', schedule_time = '$schedule_time_safe', schedule_type = '$schedule_type_safe' WHERE order_id = '$order_id'");
            } else {
                $saveSchedule = mysqli_query($conn, "INSERT INTO schedules (order_id, schedule_date, schedule_time, schedule_type) VALUES ('$order_id', '$schedule_date_safe', '$schedule_time_safe', '$schedule_type_safe')");
            }
            if (!$saveSchedule) { $error = mysqli_error($conn); }
            else {
                mysqli_query($conn, "UPDATE orders SET order_status = 'scheduled' WHERE order_id = '$order_id'");
                notifyUser($conn, $buyer_id, "Your order has been scheduled on " . $schedule_date . ". Order ID: " . $order_id, 'buyer');
                showAlertAndRedirect("success", "Schedule Saved", "The schedule was saved.", "farm_order_details.php?order_id=$order_id");
            }
        }
    }
}

if (isset($_POST['mark_preparing'])) {
    if (!in_array($order_status, ['confirmed', 'scheduled'], true)) { $error = "Only confirmed orders can be marked as preparing."; }
    else {
        $updatePreparing = mysqli_query($conn, "UPDATE orders SET order_status = 'preparing' WHERE order_id = '$order_id'");
        if ($updatePreparing) {
            notifyUser($conn, $buyer_id, "Your order is now being prepared. Order ID: " . $order_id, 'buyer');
            showAlertAndRedirect("success", "Order Marked as Preparing", "The buyer has been notified.", "farm_order_details.php?order_id=$order_id");
        } else { $error = mysqli_error($conn); }
    }
}

if (isset($_POST['mark_ready_for_pickup'])) {
    if ($order_status != 'preparing') { $error = "Only orders being prepared can be marked ready."; }
    else {
        $updateReady = mysqli_query($conn, "UPDATE orders SET order_status = 'ready_for_pickup' WHERE order_id = '$order_id'");
        if ($updateReady) {
            $is_pickup_order = ($order['fulfillment_type'] ?? '') === 'pickup';
            $readyMessage = $is_pickup_order ? "Your order is ready for pickup. Order ID: " . $order_id : "Your order is ready for delivery and will be out for delivery soon. Order ID: " . $order_id;
            notifyUser($conn, $buyer_id, $readyMessage, 'buyer');
            showAlertAndRedirect("success", "Order Marked as Ready", "The buyer has been notified.", "farm_order_details.php?order_id=$order_id");
        } else { $error = mysqli_error($conn); }
    }
}

if (isset($_POST['mark_out_for_delivery'])) {
    if ($order_status != 'ready_for_pickup' || ($order['fulfillment_type'] ?? '') !== 'delivery') { $error = "Only delivery orders that are ready for pickup can be marked out for delivery."; }
    else {
        $updateOut = mysqli_query($conn, "UPDATE orders SET order_status = 'out_for_delivery' WHERE order_id = '$order_id'");
        if ($updateOut) {
            notifyUser($conn, $buyer_id, "Your order is out for delivery. Order ID: " . $order_id, 'buyer');
            if (!empty($order['delivery_address'])) { sendSms($order['buyer_contact'] ?? '', "Your Salt Farm order #" . $order_id . " is out for delivery.", $conn); }
            showAlertAndRedirect("success", "Order Marked Out for Delivery", "The buyer has been notified.", "farm_order_details.php?order_id=$order_id");
        } else { $error = mysqli_error($conn); }
    }
}

if (isset($_POST['mark_delivered'])) {
    $isPickupOrder = ($order['fulfillment_type'] ?? '') === 'pickup';
    $validFromStatus = $isPickupOrder ? in_array($order_status, ['confirmed', 'scheduled', 'preparing', 'ready_for_pickup'], true) : $order_status == 'out_for_delivery';
    if (!$validFromStatus) {
        $error = $isPickupOrder ? "This pickup order isn't ready to be marked delivered yet." : "Only orders that are out for delivery can be marked as delivered.";
    } else {
        $updateDelivered = mysqli_query($conn, "UPDATE orders SET order_status = 'delivered' WHERE order_id = '$order_id'");
        if ($updateDelivered) {
            notifyUser($conn, $buyer_id, "Your order has been delivered. Please confirm you received it. Order ID: " . $order_id, 'buyer');
            sendSms($order['buyer_contact'] ?? '', "Your Salt Farm order #" . $order_id . " has been delivered.", $conn);
            showAlertAndRedirect("success", "Order Marked as Delivered", "The buyer has been notified and can now confirm receipt.", "farm_order_details.php?order_id=$order_id");
        } else { $error = mysqli_error($conn); }
    }
}

if (isset($_POST['put_on_hold'])) {
    $hold_reason = trim($_POST['hold_reason'] ?? '');
    if (in_array($order_status, ['completed', 'delivered', 'cancelled', 'rejected'], true)) { $error = "This order can no longer be put on hold."; }
    elseif ($hold_reason === '') { $error = "Please provide a reason for putting this order on hold."; }
    else {
        $hold_reason_safe = mysqli_real_escape_string($conn, $hold_reason);
        $previous_status_safe = mysqli_real_escape_string($conn, $order_status);
        $updateHold = mysqli_query($conn, "UPDATE orders SET order_status = 'on_hold', previous_status = '$previous_status_safe', hold_reason = '$hold_reason_safe' WHERE order_id = '$order_id'");
        if ($updateHold) {
            notifyUser($conn, $buyer_id, "Your order has been put on hold. Reason: " . $hold_reason_safe . ". Order ID: " . $order_id, 'buyer');
            showAlertAndRedirect("success", "Order Put On Hold", "The buyer has been notified with your reason.", "farm_order_details.php?order_id=$order_id");
        } else { $error = mysqli_error($conn); }
    }
}

if (isset($_POST['resume_from_hold'])) {
    if ($order_status != 'on_hold') { $error = "Only orders on hold can be resumed."; }
    else {
        $previous_status = $order['previous_status'] ?? '';
        if (empty($previous_status) || $previous_status === 'on_hold') {
            $hasScheduleRow = mysqli_query($conn, "SELECT schedule_id FROM schedules WHERE order_id = '$order_id' LIMIT 1");
            $resume_status = ($hasScheduleRow && mysqli_num_rows($hasScheduleRow) > 0) ? 'scheduled' : 'confirmed';
        } else { $resume_status = $previous_status; }
        $resume_status_safe = mysqli_real_escape_string($conn, $resume_status);
        $updateResume = mysqli_query($conn, "UPDATE orders SET order_status = '$resume_status_safe', previous_status = NULL, hold_reason = NULL WHERE order_id = '$order_id'");
        if ($updateResume) {
            notifyUser($conn, $buyer_id, "Your order is no longer on hold and is back in progress. Order ID: " . $order_id, 'buyer');
            showAlertAndRedirect("success", "Order Resumed", "The order is active again and the buyer has been notified.", "farm_order_details.php?order_id=$order_id");
        } else { $error = mysqli_error($conn); }
    }
}

$warehouses = getWarehouseStocks($conn, $farm_id, false);
$total_stock_sacks = totalWarehouseStock($warehouses);
$can_confirm = $order_status == 'pending' && $total_stock_sacks + 0.001 >= $order_quantity_sacks;
if (!empty($order['product_id']) && $order_status === 'pending') {
    $resCheck = mysqli_query($conn, "SELECT COALESCE(SUM(reserved_kg), 0) AS reserved_kg
        FROM product_order_reservations WHERE order_id = '$order_id' AND reservation_status = 'reserved'");
    $reservedForOrder = $resCheck ? (float)(mysqli_fetch_assoc($resCheck)['reserved_kg'] ?? 0) : 0.0;
    $can_confirm = $reservedForOrder > 0 && $reservedForOrder + 0.00001 >= (float)$order['quantity_kg'];
}
$is_delivery_order = ($order['fulfillment_type'] ?? '') === 'delivery';
$is_pickup_order = ($order['fulfillment_type'] ?? '') === 'pickup';

$has_pending_actions = $order_status == 'pending';
$has_payment_actions = $order_status == 'pending' && $payment_method == 'bank_deposit' && $payment_status == 'pending_verification';
$has_schedule_actions = $order_status == 'confirmed' || $order_status == 'scheduled';
$has_preparing_action = $order_status == 'confirmed' || $order_status == 'scheduled';
$has_ready_action = $order_status == 'preparing';
$has_out_for_delivery_action = $is_delivery_order && $order_status == 'ready_for_pickup';
$has_mark_delivered_action = ($is_delivery_order && $order_status == 'out_for_delivery') || ($is_pickup_order && in_array($order_status, ['confirmed', 'scheduled', 'preparing', 'ready_for_pickup'], true));
$has_hold_actions = !in_array($order_status, ['completed', 'delivered', 'cancelled', 'rejected', 'on_hold'], true);
$has_resume_actions = $order_status == 'on_hold';
$show_actions_panel = $has_pending_actions || $has_payment_actions || $has_schedule_actions || $has_preparing_action || $has_ready_action || $has_out_for_delivery_action || $has_mark_delivered_action || $has_hold_actions || $has_resume_actions;

include("../../includes/header.php");
?>

<!-- Add Phosphor Icons -->
<script src="https://unpkg.com/@phosphor-icons/web"></script>
<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>

<style>
/* =====================================================
   FARM ORDER DETAILS | PREMIUM CLEAN DESIGN
   ===================================================== */
.fod-page {
    max-width: 1080px; 
    margin: 8px auto 40px; 
    display: grid;
    gap: 20px;
    font-family: 'Inter', -apple-system, BlinkMacSystemFont, sans-serif;
    color: #1e293b;
}

/* Required field asterisk */
.fod-required {
    color: #dc2626;
    font-weight: 700;
    margin-left: 3px;
}


/* Panels */
.fod-panel {
    background: #ffffff;
    border: 1px solid #e2e8f0;
    border-radius: 16px;
    box-shadow: 0 4px 15px -3px rgba(0,0,0,0.03);
    overflow: hidden;
}

/* Header */
.fod-head {
    padding: 20px 24px;
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 16px;
    border-bottom: 1px solid #f1f5f9;
}
.fod-title {
    margin: 0;
    font-family: 'Plus Jakarta Sans', sans-serif;
    font-size: 24px;
    font-weight: 800;
    color: #2B6F9F;
    display: flex;
    align-items: center;
    gap: 10px;
}
.fod-title i { font-size: 26px; }

/* Buttons */
.fod-btn {
    display: inline-flex; align-items: center; justify-content: center; gap: 6px;
    height: 38px; padding: 0 16px;
    border: 1px solid #e2e8f0; border-radius: 8px;
    background: #fff; color: #475569; font-size: 13px; font-weight: 600;
    text-decoration: none; transition: all 0.2s;
}
.fod-btn i { font-size: 16px; }
.fod-btn:hover { background: #f8fafc; color: #0f172a; border-color: #cbd5e1; }
.fod-btn-primary { background: #2B6F9F; color: #fff; border-color: #2B6F9F; }
.fod-btn-primary:hover { background: #1e567d; border-color: #1e567d; color: #fff; }

/* Summary */
.fod-summary { padding: 24px; }
.fod-summary-top {
    display: flex;
    justify-content: space-between;
    align-items: flex-start;
    gap: 16px;
    flex-wrap: wrap;
    margin-bottom: 16px;
}
.fod-order-code {
    margin: 0 0 4px;
    font-family: 'Plus Jakarta Sans', sans-serif;
    font-size: 28px;
    font-weight: 800;
    color: #0f172a;
    letter-spacing: -0.5px;
}
.fod-date {
    font-size: 13px;
    color: #64748b;
    font-weight: 500;
}
.fod-badges { display: flex; gap: 8px; flex-wrap: wrap; }

.fod-badge {
    display: inline-flex;
    align-items: center;
    padding: 6px 12px;
    border-radius: 8px;
    font-size: 11px;
    font-weight: 700;
    letter-spacing: 0.3px;
}
.fod-green { background: #ecfdf5; color: #059669; }
.fod-blue { background: #eff6ff; color: #2563eb; }
.fod-cyan { background: #ecfeff; color: #0891b2; }
.fod-orange { background: #fff7ed; color: #ea580c; }
.fod-yellow { background: #fefce8; color: #ca8a04; }
.fod-red { background: #fef2f2; color: #dc2626; }
.fod-gray { background: #f1f5f9; color: #475569; }

/* Chips */
.fod-chips { display: flex; gap: 10px; flex-wrap: wrap; margin-top: 16px; }
.fod-chip {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 8px 14px;
    border-radius: 8px;
    border: 1px solid #e2e8f0;
    background: #ffffff;
    color: #334155;
    font-size: 13px;
    font-weight: 600;
    box-shadow: 0 1px 2px rgba(0,0,0,0.02);
}
.fod-chip i { font-size: 16px; color: #94a3b8; }

/* Hold Box */
.fod-hold-box {
    background: #fff7ed;
    border: 1px solid #fed7aa;
    border-radius: 12px;
    padding: 16px;
    margin-top: 20px;
}
.fod-hold-title {
    font-size: 13px;
    font-weight: 800;
    color: #9a3412;
    margin-bottom: 6px;
    display: flex;
    align-items: center;
    gap: 6px;
}
.fod-hold-text { font-size: 13px; color: #9a3412; line-height: 1.5; }

/* Grid Layout */
.fod-grid {
    display: grid;
    grid-template-columns: minmax(0, 1fr) 340px;
    gap: 20px;
    align-items: start;
}
.fod-grid.single { grid-template-columns: 1fr; }

/* Card Headers */
.fod-card-head {
    padding: 20px 24px;
    border-bottom: 1px solid #f1f5f9;
    background: #fcfdfe;
}
.fod-card-title {
    margin: 0;
    font-family: 'Plus Jakarta Sans', sans-serif;
    font-size: 18px;
    font-weight: 800;
    color: #2B6F9F;
}

/* Info List */
.fod-info-list { padding: 0 24px; display: flex; flex-direction: column; }
.fod-info-row {
    display: grid;
    grid-template-columns: 130px minmax(0, 1fr);
    gap: 16px;
    padding: 16px 0;
    border-bottom: 1px dashed #e2e8f0;
}
.fod-info-row:last-child { border-bottom: none; }
.fod-info-label {
    font-size: 11px;
    text-transform: uppercase;
    letter-spacing: 0.5px;
    color: #64748b;
    font-weight: 700;
    padding-top: 2px;
}
.fod-info-value {
    font-size: 14px;
    color: #0f172a;
    font-weight: 600;
    line-height: 1.5;
    overflow-wrap: anywhere;
}
.fod-mini-sub {
    display: block;
    margin-top: 4px;
    font-size: 13px;
    color: #64748b;
    font-weight: 500;
}

/* Amount Box */
.fod-amount-box {
    background: #f0f9ff;
    border: 1px solid #bae6fd;
    border-radius: 12px;
    padding: 20px 24px;
    margin: 24px;
}
.fod-mini-label {
    font-size: 12px;
    color: #0284c7;
    font-weight: 800;
    text-transform: uppercase;
    letter-spacing: 0.5px;
    margin-bottom: 4px;
}
.fod-amount-value {
    font-family: 'Plus Jakarta Sans', sans-serif;
    font-size: 32px;
    font-weight: 800;
    color: #0c4a6e;
}

/* Proof Box */
.fod-proof-box {
    background: #f8fafc;
    border: 1px solid #e2e8f0;
    border-radius: 12px;
    padding: 16px;
    margin: 0 24px 24px;
}
.fod-proof-image {
    width: 100%;
    max-height: 220px;
    object-fit: contain;
    background: #ffffff;
    border: 1px solid #e2e8f0;
    border-radius: 8px;
    margin-top: 12px;
}

/* =====================================================
   ACTIONS PANEL
   ===================================================== */
.fod-action-stack { 
    padding: 24px; 
    display: flex; 
    flex-direction: column; 
    gap: 16px; 
}

/* Stock Info Box (Simplified) */
.fod-stock-box {
    background: #f0f9ff;
    border: 1px solid #bae6fd;
    border-radius: 10px;
    padding: 14px 16px;
    display: flex;
    flex-direction: column;
    justify-content: center;
}
.fod-stock-label {
    font-size: 11px;
    font-weight: 800;
    color: #0284c7;
    text-transform: uppercase;
    letter-spacing: 0.5px;
    margin-bottom: 4px;
    display: flex;
    align-items: center;
    gap: 6px;
}
.fod-stock-val {
    font-size: 18px;
    font-weight: 800;
    color: #0c4a6e;
}

/* Buttons inside actions */
.fod-action-stack .btn {
    width: 100%;
    height: 44px;
    border-radius: 8px;
    font-weight: 600;
    font-size: 14px;
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    transition: all 0.2s;
    border-width: 1px;
}
.fod-action-stack .btn i { font-size: 18px; }

.fod-action-stack .btn-primary { background: #2B6F9F; border-color: #2B6F9F; color: #fff; box-shadow: 0 4px 10px rgba(43, 111, 159, 0.2); }
.fod-action-stack .btn-primary:hover { background: #1e567d; border-color: #1e567d; transform: translateY(-1px); box-shadow: 0 6px 14px rgba(43, 111, 159, 0.3); }

.fod-action-stack .btn-success { background: #059669; border-color: #059669; color: #fff; box-shadow: 0 4px 10px rgba(5, 150, 105, 0.2); }
.fod-action-stack .btn-success:hover { background: #047857; border-color: #047857; transform: translateY(-1px); box-shadow: 0 6px 14px rgba(5, 150, 105, 0.3); }

.fod-action-stack .btn-outline-danger { color: #dc2626; border-color: #fecaca; background: #fff; }
.fod-action-stack .btn-outline-danger:hover { background: #fef2f2; border-color: #dc2626; }

.fod-action-stack .btn-outline-warning { color: #ca8a04; border-color: #fef08a; background: #fff; }
.fod-action-stack .btn-outline-warning:hover { background: #fefce8; border-color: #ca8a04; }

.fod-action-stack .btn-outline-success { color: #059669; border-color: #a7f3d0; background: #fff; }
.fod-action-stack .btn-outline-success:hover { background: #ecfdf5; border-color: #059669; }

/* Forms in Actions */
.fod-schedule-box {
    background: #ffffff;
    border: 1px solid #e2e8f0;
    border-radius: 12px;
    padding: 16px;
    margin-bottom: 4px;
    box-shadow: 0 2px 8px rgba(0,0,0,0.02);
}
.fod-note-box {
    background: #f8fafc;
    border: 1px solid #e2e8f0;
    border-radius: 8px;
    padding: 12px;
    margin-bottom: 8px;
}
.form-label {
    font-size: 12px;
    font-weight: 600;
    color: #475569;
    margin-bottom: 6px;
    display: block;
}
.form-control {
    width: 100%;
    height: 40px;
    border: 1px solid #e2e8f0;
    border-radius: 8px;
    padding: 0 12px;
    font-size: 13px;
    background: #f8fafc;
    color: #0f172a;
    outline: none;
    transition: all 0.2s;
}
.form-control:focus {
    background: #fff;
    border-color: #2B6F9F;
    box-shadow: 0 0 0 3px rgba(43, 111, 159, 0.1);
}

/* Alerts */
.alert {
    border-radius: 8px;
    font-size: 13px;
    font-weight: 500;
    padding: 12px 16px;
    margin-bottom: 16px;
    border: 1px solid transparent;
}
.alert-danger { background: #fef2f2; color: #b91c1c; border-color: #fecaca; }
.alert-warning { background: #fefce8; color: #854d0e; border-color: #fef08a; }

/* Responsive */
@media (max-width: 950px) {
    .fod-grid { grid-template-columns: 1fr; }
}
@media (max-width: 650px) {
    .fod-info-row { grid-template-columns: 1fr; gap: 4px; padding: 12px 0; }
    .fod-order-code { font-size: 24px; }
    .fod-title { font-size: 20px; }
    .fod-page { margin-top: 0; }
    .fod-amount-box { margin: 16px; }
}
</style>

<div class="fod-page">

    <!-- HEADER -->
    <div class="fod-panel fod-head">
        <h1 class="fod-title"><i class="ph ph-receipt"></i> Order Details</h1>
        <?php if (!empty($order['ordered_product_name'])): ?>
            <p style="font-weight:700;color:#1e567d">Product: <?php echo htmlspecialchars($order['ordered_product_name'], ENT_QUOTES, 'UTF-8'); ?></p>
        <?php endif; ?>
        <a href="farm_orders.php" class="fod-btn">
            <i class="ph ph-arrow-left"></i> Back
        </a>
    </div>

    <?php if (!empty($error)) { ?>
        <div class="alert alert-danger"><?php echo htmlspecialchars($error); ?></div>
    <?php } ?>

    <!-- SUMMARY -->
    <div class="fod-panel fod-summary">
        <div class="fod-summary-top">
            <div>
                <h2 class="fod-order-code">ORD-<?php echo str_pad($order_id, 5, "0", STR_PAD_LEFT); ?></h2>
                <div class="fod-date">
                    <?php echo !empty($order['order_date']) ? date("M d, Y h:i A", strtotime($order['order_date'])) : '-'; ?>
                </div>
            </div>

            <div class="fod-badges">
                <?php echo orderStatusBadge($order_status); ?>
                <?php echo paymentStatusBadge($payment_status); ?>
            </div>
        </div>

        <div class="fod-chips">
            <span class="fod-chip"><i class="ph-fill ph-user"></i> <?php echo htmlspecialchars($order['buyer_name']); ?></span>
            <span class="fod-chip"><i class="ph-fill ph-package"></i> <?php echo formatNumber(sf_orderDisplayQty($order)); ?> <?php echo sf_orderDisplayUnitLabel($order); ?></span>
            <span class="fod-chip"><i class="ph-fill ph-wallet"></i> <?php echo moneyFormat($order['total_amount']); ?></span>
        </div>
        
        <?php if ($order_status === 'on_hold' && !empty($order['hold_reason'])): ?>
            <div class="fod-hold-box">
                <div class="fod-hold-title"><i class="ph-fill ph-pause-circle"></i> Order is currently on hold</div>
                <div class="fod-hold-text"><strong>Reason:</strong> <?php echo htmlspecialchars($order['hold_reason']); ?></div>
            </div>
        <?php endif; ?>
    </div>

    <!-- MAIN CONTENT -->
    <div class="fod-grid <?php echo !$show_actions_panel ? 'single' : ''; ?>">
        
        <!-- LEFT COLUMN: ORDER INFO -->
        <div class="fod-panel">
            <div class="fod-card-head">
                <h3 class="fod-card-title">Order Info</h3>
            </div>

            <div class="fod-info-list">
                <div class="fod-info-row">
                    <div class="fod-info-label">Farm</div>
                    <div class="fod-info-value">
                        <?php echo htmlspecialchars($order['farm_name']); ?>
                        <span class="fod-mini-sub"><?php echo htmlspecialchars($order['farm_location']); ?></span>
                    </div>
                </div>

                <div class="fod-info-row">
                    <div class="fod-info-label">Buyer</div>
                    <div class="fod-info-value">
                        <?php echo htmlspecialchars($order['buyer_name']); ?>
                        <span class="fod-mini-sub"><?php echo htmlspecialchars($order['buyer_email']); ?></span>
                        <span class="fod-mini-sub"><?php echo !empty($order['buyer_contact']) ? htmlspecialchars($order['buyer_contact']) : 'No contact number'; ?></span>
                    </div>
                </div>

                <div class="fod-info-row">
                    <div class="fod-info-label"><?php echo (($order['order_unit'] ?? 'sack') === 'kg') ? 'Kilograms' : 'Sacks'; ?></div>
                    <div class="fod-info-value">
                        <?php echo formatNumber(sf_orderDisplayQty($order)); ?> <?php echo sf_orderDisplayUnitLabel($order); ?>
                    </div>
                </div>

                <div class="fod-info-row">
                    <div class="fod-info-label">Price</div>
                    <div class="fod-info-value">
                        <?php echo moneyFormat(sf_orderDisplayUnitPrice($order)); ?> / <?php echo sf_orderDisplayUnitLabelShort($order); ?>
                        <span class="fod-mini-sub">Total: <?php echo moneyFormat($order['total_amount']); ?></span>
                    </div>
                </div>

                <div class="fod-info-row">
                    <div class="fod-info-label">Fulfillment</div>
                    <div class="fod-info-value"><?php echo htmlspecialchars(fulfillmentLabel($order['fulfillment_type'])); ?></div>
                </div>

                <?php if (($order['fulfillment_type'] ?? '') === 'delivery' && !empty($order['delivery_address'])) { ?>
                    <div class="fod-info-row">
                        <div class="fod-info-label">Deliver To</div>
                        <div class="fod-info-value">
                            <?php echo htmlspecialchars($order['delivery_address']); ?>
                            <?php if (!empty($order['distance_km'])) { ?>
                                <span class="fod-mini-sub"><?php echo formatNumber($order['distance_km']); ?> km away &middot; Delivery fee: <?php echo moneyFormat($order['delivery_fee'] ?? 0); ?></span>
                            <?php } ?>
                        </div>
                    </div>
                <?php } ?>

                <div class="fod-info-row">
                    <div class="fod-info-label">Payment</div>
                    <div class="fod-info-value">
                        <?php echo htmlspecialchars(paymentLabel($payment_method)); ?>
                        <span class="fod-mini-sub"><?php echo htmlspecialchars(paymentStatusLabel($payment_status)); ?></span>
                    </div>
                </div>

                <div class="fod-info-row">
                    <div class="fod-info-label">Schedule</div>
                    <div class="fod-info-value">
                        <?php if (!empty($schedule)) { ?>
                            <?php echo date("M d, Y", strtotime($schedule['schedule_date'])); ?>
                            <?php if (!empty($schedule['schedule_time']) && $schedule['schedule_time'] != '00:00:00') { ?>
                                <span class="fod-mini-sub"><?php echo date("h:i A", strtotime($schedule['schedule_time'])); ?></span>
                            <?php } ?>
                        <?php } else { ?>
                            Not set
                        <?php } ?>
                    </div>
                </div>

                <div class="fod-info-row">
                    <div class="fod-info-label">Payment Date</div>
                    <div class="fod-info-value">
                        <?php if (!empty($order['payment_date'])) { ?>
                            <?php echo date("M d, Y h:i A", strtotime($order['payment_date'])); ?>
                        <?php } else { ?>
                            Not set
                        <?php } ?>
                    </div>
                </div>
            </div>

            <div class="fod-amount-box">
                <div class="fod-mini-label">Total Amount</div>
                <div class="fod-amount-value"><?php echo moneyFormat($order['total_amount']); ?></div>
            </div>

            <?php if (!empty($order['proof_of_payment'])) { ?>
                <div class="fod-proof-box">
                    <div class="fod-mini-label">Proof of Payment</div>
                    <a href="<?php echo htmlspecialchars($proof_path); ?>" target="_blank" class="fod-btn" style="margin-top:12px;">
                        <i class="ph ph-file-pdf"></i> View Proof
                    </a>
                    <?php
                    $proof_ext = strtolower(pathinfo($order['proof_of_payment'], PATHINFO_EXTENSION));
                    if (in_array($proof_ext, ['jpg', 'jpeg', 'png', 'webp'])) {
                        ?>
                        <img src="<?php echo htmlspecialchars($proof_path); ?>" class="fod-proof-image" alt="Proof of Payment">
                    <?php } ?>
                </div>
            <?php } ?>
        </div>

        <!-- RIGHT COLUMN: ACTIONS -->
        <?php if ($show_actions_panel) { ?>
            <div class="fod-panel">
                <div class="fod-card-head">
                    <h3 class="fod-card-title">Actions</h3>
                </div>

                <div class="fod-action-stack">
                    <form method="POST" id="orderActionForm" style="display:flex; flex-direction:column; gap:12px;">
                        <input type="hidden" name="seller_order_csrf" value="<?php echo htmlspecialchars($_SESSION['seller_order_csrf'], ENT_QUOTES, 'UTF-8'); ?>">
                        
                        <?php if ($order_status == 'pending') { ?>
                            <!-- Simplified Stock Box -->
                            <div class="fod-stock-box">
                                <div class="fod-stock-label"><i class="ph ph-archive-box"></i> <?= !empty($order['product_id']) ? 'Shared Warehouse Stock (Product Stock Reserved)' : 'Available Stock' ?></div>
                                <div class="fod-stock-val"><?php echo formatNumber($total_stock_sacks); ?> sack(s)</div>
                            </div>

                            <?php if (!$can_confirm) { ?>
                                <div class="alert alert-warning" style="margin-bottom: 4px;">Not enough stock to confirm.</div>
                            <?php } ?>

                            <button type="button" class="btn btn-success confirm-submit" data-action="confirm_order" data-title="Confirm Order?" data-text="This will deduct the order from <?= !empty($order['product_id']) ? 'its reserved product stock and shared warehouse inventory' : 'shared inventory' ?>." data-confirm="Yes, confirm" <?php echo !$can_confirm ? 'disabled' : ''; ?>>
                                <i class="ph ph-check-circle"></i> Confirm Order
                            </button>

                            <button type="button" class="btn btn-outline-danger confirm-submit" data-action="reject_order" data-title="Cancel Order?" data-text="Are you sure you want to cancel this order?" data-confirm="Yes, cancel">
                                <i class="ph ph-x-circle"></i> Cancel Order
                            </button>
                        <?php } ?>

                        <?php if ($has_payment_actions) { ?>
                            <div style="border-top: 1px dashed #e2e8f0; margin: 8px 0;"></div>
                            <button type="button" class="btn btn-primary confirm-submit" data-action="verify_payment" data-title="Verify Payment?" data-text="Mark this bank payment as paid?" data-confirm="Yes, verify">
                                <i class="ph ph-seal-check"></i> Verify Payment
                            </button>
                            <button type="button" class="btn btn-outline-danger confirm-submit" data-action="reject_payment" data-title="Reject Proof?" data-text="The buyer will need to upload a new proof." data-confirm="Yes, reject">
                                <i class="ph ph-x-square"></i> Reject Proof
                            </button>
                        <?php } ?>

                        <?php if ($has_schedule_actions) { ?>
                            <div class="fod-schedule-box">
                                <div class="fod-stock-label" style="margin-bottom: 12px; color: #0f172a;"><?php echo htmlspecialchars(fulfillmentLabel($order['fulfillment_type'])); ?> Schedule</div>
                                <div style="margin-bottom: 12px;">                                    
                                    <label class="form-label">Schedule Date</label>
                                    <input type="date" name="schedule_date" class="form-control" min="<?php echo date('Y-m-d'); ?>" value="<?php echo !empty($schedule['schedule_date']) ? htmlspecialchars($schedule['schedule_date']) : ''; ?>">

                                </div>
                                <div style="margin-bottom: 16px;">                                    
                                    <label class="form-label">Schedule Time (Optional)</label>
                                    <input type="time" name="schedule_time" class="form-control" value="<?php echo !empty($schedule['schedule_time']) ? htmlspecialchars($schedule['schedule_time']) : ''; ?>">
                                </div>
                                <button type="submit" name="set_schedule" class="btn btn-primary" style="width:100%;">Save Schedule</button>
                            </div>
                        <?php } ?>

                        <?php if ($has_preparing_action) { ?>
                            <button type="button" class="btn btn-primary confirm-submit" data-action="mark_preparing" data-title="Mark as Preparing?" data-text="The buyer will be notified their order is being prepared." data-confirm="Yes, mark preparing">
                                <i class="ph ph-package"></i> Mark as Preparing
                            </button>
                        <?php } ?>

                        <?php if ($has_ready_action) { ?>
                            <button type="button" class="btn btn-primary confirm-submit" data-action="mark_ready_for_pickup" data-title="Mark as Ready?" data-text="<?php echo $is_pickup_order ? 'The buyer will be notified their order is ready for pickup.' : 'The buyer will be notified their order is ready for delivery.'; ?>" data-confirm="Yes, mark ready">
                                <i class="ph ph-check-square"></i> Mark as Ready
                            </button>
                        <?php } ?>

                        <?php if ($has_out_for_delivery_action) { ?>
                            <button type="button" class="btn btn-primary confirm-submit" data-action="mark_out_for_delivery" data-title="Mark Out for Delivery?" data-text="The buyer will be notified their order is on the way." data-confirm="Yes, out for delivery">
                                <i class="ph ph-truck"></i> Out for Delivery
                            </button>
                        <?php } ?>

                        <?php if ($has_mark_delivered_action) { ?>
                            <button type="button" class="btn btn-success confirm-submit" data-action="mark_delivered" data-title="Mark as Delivered?" data-text="<?php echo $is_pickup_order ? 'The buyer will be notified their order was picked up, and can confirm receipt.' : 'The buyer will be notified their order was delivered, and can confirm receipt.'; ?>" data-confirm="Yes, mark delivered">
                                <i class="ph ph-check-circle"></i> Mark as Delivered
                            </button>
                        <?php } ?>

                        <?php if ($has_hold_actions) { ?>
                            <div style="border-top: 1px dashed #e2e8f0; margin: 8px 0;"></div>
                            <button type="button" class="btn btn-outline-warning" id="putOnHoldButton">
                                <i class="ph ph-pause-circle"></i> Put On Hold
                            </button>
                        <?php } ?>

                        <?php if ($has_resume_actions) { ?>
                            <button type="button" class="btn btn-outline-success confirm-submit" data-action="resume_from_hold" data-title="Resume Order?" data-text="The order will become active again and the buyer will be notified." data-confirm="Yes, resume">
                                <i class="ph ph-play-circle"></i> Resume Order
                            </button>
                        <?php } ?>

                        <input type="hidden" name="hold_reason" id="holdReasonInput">
                    </form>
                </div>
            </div>
        <?php } ?>
    </div>
</div>

<script>
document.querySelectorAll('.confirm-submit').forEach(function (button) {
    button.addEventListener('click', function () {
        if (this.disabled) return;

        const form = document.getElementById('orderActionForm');
        const actionName = this.getAttribute('data-action');
        const title = this.getAttribute('data-title');
        const text = this.getAttribute('data-text');
        const confirmText = this.getAttribute('data-confirm');

        Swal.fire({
            icon: 'warning',
            title: title,
            text: text,
            showCancelButton: true,
            confirmButtonText: confirmText,
            cancelButtonText: 'Cancel',
            confirmButtonColor: '#2B6F9F',
            cancelButtonColor: '#64748b'
        }).then(function (result) {
            if (result.isConfirmed) {
                const hiddenInput = document.createElement('input');
                hiddenInput.type = 'hidden';
                hiddenInput.name = actionName;
                hiddenInput.value = '1';
                form.appendChild(hiddenInput);
                form.submit();
            }
        });
    });
});

const putOnHoldButton = document.getElementById('putOnHoldButton');
if (putOnHoldButton) {
    putOnHoldButton.addEventListener('click', function () {
        const form = document.getElementById('orderActionForm');
        const holdReasonInput = document.getElementById('holdReasonInput');

        Swal.fire({
            icon: 'question',
            title: 'Put Order On Hold',
            input: 'textarea',
            inputLabel: 'Reason (shown to the buyer)',
            inputPlaceholder: 'e.g. Waiting for additional stock verification.',
            showCancelButton: true,
            confirmButtonText: 'Put On Hold',
            cancelButtonText: 'Cancel',
            confirmButtonColor: '#ca8a04',
            cancelButtonColor: '#64748b',
            inputValidator: function (value) {
                if (!value || !value.trim()) {
                    return 'Please provide a reason.';
                }
            }
        }).then(function (result) {
            if (result.isConfirmed) {
                holdReasonInput.value = result.value;
                const hiddenInput = document.createElement('input');
                hiddenInput.type = 'hidden';
                hiddenInput.name = 'put_on_hold';
                hiddenInput.value = '1';
                form.appendChild(hiddenInput);
                form.submit();
            }
        });
    });
}
</script>

<?php include("../../includes/footer.php"); ?>