<?php

include("../../includes/auth_check.php");
include("../../config/database.php");
include("../../includes/order_unit_helper.php");
include("../../includes/order_timeline.php");

$base_url = "/saltfarm_system";

if ($_SESSION['role'] != 'user') {
    header("Location: " . $base_url . "/auth/login.php");
    exit();
}

$user_id = intval($_SESSION['user_id']);

// SECURITY FIX: Ensure CSRF token exists
if (empty($_SESSION['checkout_csrf'])) {
    $_SESSION['checkout_csrf'] = bin2hex(random_bytes(32));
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

function cleanLabel($value)
{
    $value = strtolower(trim((string)$value));

    if ($value == 'bank_deposit') {
        return "Bank";
    }

    if ($value == 'pending_verification') {
        return "For review";
    }

    if ($value == '') {
        return "Not set";
    }

    return ucfirst(str_replace("_", " ", $value));
}

function fulfillmentLabel($type)
{
    $type = strtolower(trim((string)$type));

    if ($type == 'pickup') {
        return "Pickup";
    }

    if ($type == 'delivery') {
        return "Delivery";
    }

    return cleanLabel($type);
}

function paymentLabel($method)
{
    $method = strtolower(trim((string)$method));

    if ($method == 'bank_deposit') {
        return "Bank";
    }

    if ($method == 'cash') {
        return "Cash";
    }

    return cleanLabel($method);
}

function orderStatusBadge($status)
{
    $status = strtolower(trim((string)$status));

    if ($status == 'completed') {
        return "<span class='sf-pill sf-green'>Completed</span>";
    } elseif ($status == 'confirmed') {
        return "<span class='sf-pill sf-blue'>Confirmed</span>";
    } elseif ($status == 'scheduled') {
        return "<span class='sf-pill sf-cyan'>Scheduled</span>";
    } elseif ($status == 'delivered') {
        return "<span class='sf-pill sf-green'>Delivered</span>";
    } elseif ($status == 'out_for_delivery') {
        return "<span class='sf-pill sf-blue'>Out for Delivery</span>";
    } elseif ($status == 'ready_for_pickup') {
        return "<span class='sf-pill sf-cyan'>Ready for Pickup</span>";
    } elseif ($status == 'preparing') {
        return "<span class='sf-pill sf-cyan'>Preparing</span>";
    } elseif ($status == 'cancelled' || $status == 'rejected') {
        return "<span class='sf-pill sf-gray'>Cancelled</span>";
    } elseif ($status == 'on_hold') {
        return "<span class='sf-pill sf-yellow'>On Hold</span>";
    }

    return "<span class='sf-pill sf-orange'>Pending</span>";
}

function paymentStatusBadge($status)
{
    $status = strtolower(trim((string)$status));

    if ($status == 'paid') {
        return "<span class='sf-pill sf-green'>Paid</span>";
    } elseif ($status == 'pending_verification') {
        return "<span class='sf-pill sf-orange'>For Review</span>";
    } elseif ($status == 'rejected') {
        return "<span class='sf-pill sf-red'>Rejected</span>";
    } elseif ($status == 'unpaid') {
        return "<span class='sf-pill sf-gray'>Unpaid</span>";
    }

    return "<span class='sf-pill sf-gray'>No Payment</span>";
}

function proofPath($proof)
{
    if (empty($proof)) {
        return "";
    }

    if (strpos($proof, "uploads/") === 0) {
        return "../../" . $proof;
    }

    return "../../uploads/" . $proof;
}

if (!isset($_GET['order_id'])) {
    showAlertAndRedirect(
        "error",
        "Invalid Request",
        "No order was selected.",
        "my_orders.php"
    );
}

$order_id = intval($_GET['order_id']);

$orderQuery = mysqli_query($conn, "
    SELECT 
        orders.*,
        products.product_name AS ordered_product_name,
        farms.farm_name,
        farms.location,
        farms.contact_info,
        farms.farm_photo,
        farms.farmer_id,
        users.name AS farmer_name,
        users.email AS farmer_email,
        users.contact_number AS farmer_contact,
        payments.payment_id,
        payments.payment_method,
        payments.payment_status,
        payments.proof_of_payment,
        payments.payment_date,
        schedules.schedule_id,
        schedules.schedule_type,
        schedules.schedule_date,
        schedules.schedule_time
    FROM orders
    INNER JOIN farms ON orders.farm_id = farms.farm_id
    LEFT JOIN products ON products.product_id = orders.product_id
    INNER JOIN users ON farms.farmer_id = users.user_id
    LEFT JOIN payments ON orders.order_id = payments.order_id
    LEFT JOIN schedules ON orders.order_id = schedules.order_id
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

$order_quantity_sacks = floatval($order['quantity'] ?? 0);

if ($order_quantity_sacks <= 0 && floatval($order['quantity_kg'] ?? 0) > 0) {
    $order_quantity_sacks = floatval($order['quantity_kg']) / 50;
}

$order_quantity_sacks = round($order_quantity_sacks, 2);
$order_status = $order['order_status'] ?? 'pending';
$payment_status = $order['payment_status'] ?? 'unpaid';
$payment_method = $order['payment_method'] ?? '';
$payment_method_label = paymentLabel($payment_method);

$farm_photo_path = "";
if (!empty($order['farm_photo'])) {
    $farm_photo_path = "../../" . $order['farm_photo'];
}

$proof_file_path = proofPath($order['proof_of_payment'] ?? '');

$has_schedule = !empty($order['schedule_date']);
$schedule_text = "Not set";

if ($has_schedule) {
    $schedule_text = date("M d, Y", strtotime($order['schedule_date']));

    if (!empty($order['schedule_time']) && $order['schedule_time'] != '00:00:00') {
        $schedule_text .= " - " . date("h:i A", strtotime($order['schedule_time']));
    }
}

$canUploadProof = (
    $payment_method == 'bank_deposit' &&
    ($payment_status == 'unpaid' || $payment_status == 'rejected') &&
    $order_status != 'cancelled' &&
    $order_status != 'rejected' &&
    $order_status != 'completed'
);

$canCancel = ($order_status == 'pending');
$canPrintReceipt = ($order_status == 'completed' && $payment_status == 'paid');

include("../../includes/header.php");
?>

<!-- Add Phosphor Icons -->
<script src="https://unpkg.com/@phosphor-icons/web"></script>

<style>

.sf-order-details-page {
    max-width: 1080px; 
    margin: 0 auto; 
    display: grid;
    gap: 20px; 
    font-family: 'Inter', -apple-system, BlinkMacSystemFont, sans-serif;
    color: #1e293b;
}

/* Panels */
.sf-panel {
    background: #ffffff;
    border: 1px solid #e2e8f0; 
    border-radius: 16px; 
    box-shadow: 0 4px 15px -3px rgba(0,0,0,0.03);
    overflow: hidden;
}

/* Header */
.sf-head {
    padding: 20px 24px; 
    border-bottom: 1px solid #e2e8f0; 
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 16px;
    flex-wrap: wrap;
}
.sf-title {
    margin: 0;
    font-family: 'Plus Jakarta Sans', sans-serif;
    font-size: 24px; 
    font-weight: 800;
    color: #2B6F9F; /* Premium Blue */
    letter-spacing: -0.5px;
    display: flex;
    align-items: center;
    gap: 10px;
}
.sf-title i { font-size: 26px; }

/* Buttons */
.sf-btn-sm {
    display: inline-flex; align-items: center; gap: 6px;
    border-radius: 8px; padding: 8px 16px; font-size: 13px; font-weight: 600;
    text-decoration: none; transition: all 0.2s; box-shadow: none;
}
.sf-btn-sm i { font-size: 16px; }
.btn-outline-secondary {
    color: #475569; border: 1px solid #cbd5e1; background: #fff;
}
.btn-outline-secondary:hover { background: #f8fafc; color: #0f172a; }

/* Summary Card */
.sf-summary { padding: 24px; }
.sf-summary-top {
    display: flex; justify-content: space-between; align-items: flex-start; gap: 16px; flex-wrap: wrap;
}
.sf-order-code {
    margin: 0;
    font-family: 'Plus Jakarta Sans', sans-serif;
    font-size: 28px; 
    font-weight: 800;
    color: #0f172a;
    letter-spacing: -0.5px;
}
.sf-date {
    margin-top: 4px; 
    font-size: 13px; 
    color: #64748b;
    font-weight: 500;
}
.sf-chip-row { display: flex; gap: 8px; flex-wrap: wrap; align-items: center; margin-top: 16px; }
.sf-pill {
    display: inline-flex;
    align-items: center;
    padding: 6px 12px; 
    border-radius: 8px; 
    font-size: 11px; 
    font-weight: 700;
    letter-spacing: 0.3px;
    white-space: nowrap;
}
.sf-green { background: #ecfdf5; color: #059669; }
.sf-blue { background: #eff6ff; color: #2563eb; }
.sf-cyan { background: #ecfeff; color: #0891b2; }
.sf-orange { background: #fff7ed; color: #ea580c; }
.sf-yellow { background: #fefce8; color: #ca8a04; }
.sf-red { background: #fef2f2; color: #dc2626; }
.sf-gray { background: #f1f5f9; color: #475569; }

.sf-chip {
    display: inline-flex;
    align-items: center;
    gap: 6px; 
    padding: 6px 12px; 
    border-radius: 8px; 
    border: 1px solid #e2e8f0; 
    background: #f8fafc;
    color: #475569;
    font-size: 12.5px; 
    font-weight: 600;
    white-space: nowrap;
}
.sf-chip i { font-size: 14px; color: #94a3b8; }

/* Timeline Section */
.sf-timeline-panel { padding: 24px; }
.sf-timeline-panel .ot-track { padding: 10px 0; }
.sf-timeline-panel .ot-dot { width: 24px; height: 24px; font-size: 10px; border: 2px solid #fff; box-shadow: 0 0 0 1px #e2e8f0; }
.sf-timeline-panel .ot-step.ot-done .ot-dot { background: #10b981; box-shadow: 0 0 0 1px #10b981; }
.sf-timeline-panel .ot-step.ot-active .ot-dot { background: #0f172a; box-shadow: 0 0 0 1px #0f172a; }
.sf-timeline-panel .ot-line { top: 12px; height: 1px; background: #e2e8f0; }
.sf-timeline-panel .ot-line-done { background: #10b981; }
.sf-timeline-panel .ot-label { margin-top: 8px; font-size: 11px; font-weight: 600; }

/* Review Section */
.sf-review-panel { padding: 24px; }
.sf-card-head { margin-bottom: 16px; }
.sf-card-title { margin: 0; font-size: 16px; font-weight: 800; color: #0f172a; }
.star-picker { font-size: 28px; color: #cbd5e1; margin-bottom: 16px; display: flex; gap: 6px; }
.star-pick { cursor: pointer; transition: color 0.1s; }
.star-pick:hover { color: #f59e0b; }

/* Form Controls */
.form-control {
    border-radius: 8px; border: 1px solid #e2e8f0; font-size: 14px;
    padding: 12px 16px; background: #f8fafc; transition: all 0.2s;
    width: 100%; resize: vertical;
}
.form-control:focus { border-color: #2B6F9F; background: #fff; box-shadow: 0 0 0 3px rgba(43,111,159,0.1); outline: none; }
.btn-primary {
    background: #2B6F9F; border: none; border-radius: 8px; color: #fff;
    padding: 10px 20px; font-size: 13px; font-weight: 600; transition: all 0.2s;
    display: inline-flex; align-items: center; gap: 6px;
}
.btn-primary:hover { background: #1e567d; transform: translateY(-1px); box-shadow: 0 4px 12px rgba(43,111,159,0.2); }

/* Main Grid */
.sf-main-grid {
    display: grid;
    grid-template-columns: minmax(0, 1fr) 340px; 
    gap: 20px; 
    align-items: start;
}

/* Order Info List */
.sf-info-list { padding: 24px; }
.sf-info-row {
    display: grid;
    grid-template-columns: 130px minmax(0, 1fr); 
    gap: 16px; 
    padding: 16px 0; 
    border-bottom: 1px solid #f1f5f9; 
}
.sf-info-row:first-child { padding-top: 0; }
.sf-info-row:last-child { padding-bottom: 0; border-bottom: none; }

.sf-info-label {
    font-size: 11px; 
    text-transform: uppercase;
    letter-spacing: 0.5px; 
    color: #64748b;
    font-weight: 700;
}
.sf-info-value {
    font-size: 14px; 
    color: #0f172a;
    font-weight: 600;
    line-height: 1.5; 
    overflow-wrap: anywhere;
}
.sf-mini-sub {
    display: block;
    margin-top: 4px; 
    font-size: 12.5px; 
    color: #64748b;
    font-weight: 500;
}

/* Amount Box */
.sf-amount-box {
    background: #f0f9ff;
    border: 1px solid #e0f2fe; 
    border-radius: 12px; 
    padding: 20px; 
    margin-top: 24px;
}
.sf-amount-box .sf-mini-label { font-size: 11px; color: #0284c7; font-weight: 700; text-transform: uppercase; letter-spacing: 0.5px; }
.sf-amount-value { font-family: 'Plus Jakarta Sans', sans-serif; font-size: 28px; font-weight: 800; color: #0c4a6e; margin-top: 4px; }

/* Sidebar (Farm Info) */
.sf-farm-photo { width: 100%; height: 180px; object-fit: cover; display: block; }
.sf-farm-photo-empty { height: 180px; display: flex; flex-direction: column; align-items: center; justify-content: center; color: #94a3b8; background: #f8fafc; gap: 8px; }
.sf-side-body { padding: 20px; }
.sf-farm-name { margin: 0 0 12px; font-family: 'Plus Jakarta Sans', sans-serif; font-size: 18px; font-weight: 800; color: #0f172a; }
.sf-side-line { display: flex; align-items: flex-start; gap: 10px; color: #475569; font-size: 13px; font-weight: 500; margin-bottom: 12px; line-height: 1.5; }
.sf-side-line i { color: #94a3b8; font-size: 18px; margin-top: 1px; flex-shrink: 0; }

/* Sidebar Actions */
.sf-action-list { display: grid; gap: 10px; margin-top: 24px; padding-top: 20px; border-top: 1px solid #f1f5f9; }
.sf-action-list .btn {
    width: 100%; border-radius: 8px; padding: 10px; font-size: 13px; font-weight: 600;
    display: flex; align-items: center; justify-content: center; gap: 8px; transition: all 0.2s;
}
.sf-action-list .btn i { font-size: 16px; }
.sf-action-list .btn-primary { background: #2B6F9F; border-color: #2B6F9F; color: #fff; }
.sf-action-list .btn-primary:hover { background: #1e567d; border-color: #1e567d; }
.sf-action-list .btn-outline-primary { color: #2B6F9F; border-color: #cbd5e1; background: #fff; }
.sf-action-list .btn-outline-primary:hover { background: #f0f9ff; border-color: #2B6F9F; }
.sf-action-list .btn-outline-danger { color: #dc2626; border-color: #fecaca; background: #fff; }
.sf-action-list .btn-outline-danger:hover { background: #fef2f2; border-color: #dc2626; }
.sf-action-list .btn-outline-secondary { color: #475569; border-color: #e2e8f0; background: #fff; }
.sf-action-list .btn-outline-secondary:hover { background: #f8fafc; border-color: #cbd5e1; }

/* Responsive */
@media (max-width: 950px) {
    .sf-main-grid { grid-template-columns: 1fr; }
}
@media (max-width: 650px) {
    .sf-info-row { grid-template-columns: 1fr; gap: 4px; }
    .sf-order-code { font-size: 24px; }
    .sf-title { font-size: 20px; }
}
</style>

<div class="sf-order-details-page">

    <div class="sf-panel sf-head">
        <h1 class="sf-title"><i class="ph ph-receipt"></i> Order Details</h1>
        <?php if (!empty($order['ordered_product_name'])): ?>
            <p style="font-weight:700;color:#1e567d">Product: <?php echo htmlspecialchars($order['ordered_product_name'], ENT_QUOTES, 'UTF-8'); ?></p>
        <?php endif; ?>
        <a href="my_orders.php" class="btn btn-outline-secondary sf-btn-sm">
            <i class="ph ph-arrow-left"></i> Back
        </a>
    </div>

    <!-- SUMMARY -->
    <div class="sf-panel sf-summary">
        <div class="sf-summary-top">
            <div>
                <h2 class="sf-order-code">ORD-<?php echo str_pad($order['order_id'], 5, "0", STR_PAD_LEFT); ?></h2>
                <div class="sf-date">
                    <?php echo !empty($order['order_date']) ? date("M d, Y h:i A", strtotime($order['order_date'])) : '-'; ?>
                </div>
            </div>

            <div class="sf-chip-row" style="margin-top: 0;">
                <?php echo orderStatusBadge($order_status); ?>
                <?php echo paymentStatusBadge($payment_status); ?>
            </div>
        </div>

        <div class="sf-chip-row">
            <span class="sf-chip"><i class="ph ph-storefront"></i> <?php echo htmlspecialchars($order['farm_name']); ?></span>
            <span class="sf-chip"><i class="ph ph-package"></i> <?php echo formatNumber(sf_orderDisplayQty($order)); ?> <?php echo sf_orderDisplayUnitLabel($order); ?></span>
            <span class="sf-chip"><i class="ph ph-wallet"></i> <?php echo moneyFormat($order['total_amount']); ?></span>
        </div>
    </div>

    <!-- TIMELINE -->
    <div class="sf-panel sf-timeline-panel">
        <?php renderOrderTimeline($order_status, $order['fulfillment_type'] ?? 'pickup'); ?>

        <?php
        $is_pickup_buyer = ($order['fulfillment_type'] ?? '') === 'pickup';
        $canConfirmReceipt = $order_status === 'delivered' || ($is_pickup_buyer && $order_status === 'ready_for_pickup');
        ?>

        <?php if ($canConfirmReceipt) { ?>
            <form method="POST" action="mark_received.php" style="margin-top: 20px; text-align: right;">
                <input type="hidden" name="order_id" value="<?php echo intval($order['order_id']); ?>">
                <button type="submit" name="mark_received" class="btn btn-success" style="border-radius: 8px; padding: 10px 20px; font-weight: 600;">
                    <i class="ph ph-check-circle"></i> Order Received
                </button>
            </form>
        <?php } elseif ($order_status === 'completed') { ?>
            <div style="margin-top: 20px; text-align: right; color: #059669; font-weight: 600; font-size: 13px; display: flex; align-items: center; justify-content: flex-end; gap: 6px;">
                <i class="ph-fill ph-check-circle" style="font-size: 18px;"></i> You confirmed receipt of this order.
            </div>
        <?php } ?>
    </div>

    <!-- REVIEW FORM -->
    <?php if ($order_status === 'completed') {
        $reviewQuery = mysqli_query($conn, "SELECT * FROM product_reviews WHERE order_id = '" . intval($order['order_id']) . "' LIMIT 1");
        $existingReview = ($reviewQuery && mysqli_num_rows($reviewQuery) > 0) ? mysqli_fetch_assoc($reviewQuery) : null;
        ?>
        <div class="sf-panel sf-review-panel">
            <div class="sf-card-head">
                <h3 class="sf-card-title"><?php echo $existingReview ? 'Your Review' : 'Leave a Review'; ?></h3>
            </div>

            <form method="POST" action="submit_review.php" id="reviewForm">
                <input type="hidden" name="order_id" value="<?php echo intval($order['order_id']); ?>">
                <input type="hidden" name="rating" id="ratingInput" value="<?php echo $existingReview ? intval($existingReview['rating']) : 5; ?>">

                <div class="star-picker">
                    <?php for ($s = 1; $s <= 5; $s++) { ?>
                        <i class="ph-fill ph-star star-pick" data-value="<?php echo $s; ?>" style="cursor: pointer; transition: color 0.1s;"></i>
                    <?php } ?>
                </div>

                <textarea name="comment" class="form-control mb-3" rows="3" maxlength="1000" placeholder="Share your experience with this seller/product..."><?php echo $existingReview ? htmlspecialchars($existingReview['comment']) : ''; ?></textarea>

                <div style="display: flex; align-items: center; gap: 16px;">
                    <button type="submit" name="submit_review" class="btn btn-primary">
                        <?php echo $existingReview ? 'Update Review' : 'Submit Review'; ?>
                    </button>

                    <?php if ($existingReview) { ?>
                        <span style="font-size: 12.5px; color: #94a3b8; font-weight: 500;">
                            Reviewed on <?php echo date("M d, Y", strtotime($existingReview['created_at'])); ?>
                        </span>
                    <?php } ?>
                </div>
            </form>
        </div>

        <script>
        (function () {
            const stars = document.querySelectorAll('.star-pick');
            const ratingInput = document.getElementById('ratingInput');

            function paintStars(value) {
                stars.forEach(function (star) {
                    const starValue = parseInt(star.getAttribute('data-value'), 10);
                    star.style.color = starValue <= value ? '#f59e0b' : '#cbd5e1';
                });
            }

            stars.forEach(function (star) {
                star.addEventListener('click', function () {
                    const value = parseInt(star.getAttribute('data-value'), 10);
                    ratingInput.value = value;
                    paintStars(value);
                });
            });

            paintStars(parseInt(ratingInput.value, 10));
        })();
        </script>
    <?php } ?>

    <!-- MAIN GRID: ORDER INFO & SIDEBAR -->
    <div class="sf-main-grid">
        <div class="sf-panel">
            <div class="sf-head" style="padding: 20px 24px 0; border-bottom: none;">
                <h3 class="sf-card-title">Order Info</h3>
            </div>

            <div class="sf-info-list">
                <div class="sf-info-row">
                    <div class="sf-info-label">Farm</div>
                    <div class="sf-info-value">
                        <?php echo htmlspecialchars($order['farm_name']); ?>
                        <span class="sf-mini-sub"><?php echo htmlspecialchars($order['location']); ?></span>
                    </div>
                </div>

                <div class="sf-info-row">
                    <div class="sf-info-label">Farmer</div>
                    <div class="sf-info-value">
                        <?php echo htmlspecialchars($order['farmer_name']); ?>
                        <span class="sf-mini-sub"><?php echo htmlspecialchars($order['farmer_email']); ?></span>
                        <span class="sf-mini-sub">
                            <?php echo !empty($order['farmer_contact']) ? htmlspecialchars($order['farmer_contact']) : htmlspecialchars($order['contact_info']); ?>
                        </span>
                    </div>
                </div>

                <div class="sf-info-row">
                    <div class="sf-info-label">Sacks</div>
                    <div class="sf-info-value">
                        <?php echo formatNumber(sf_orderDisplayQty($order)); ?> <?php echo sf_orderDisplayUnitLabel($order); ?>
                    </div>
                </div>

                <div class="sf-info-row">
                    <div class="sf-info-label">Price</div>
                    <div class="sf-info-value">
                        <?php echo moneyFormat(sf_orderDisplayUnitPrice($order)); ?> / <?php echo sf_orderDisplayUnitLabelShort($order); ?>
                        <?php if (!empty($order['delivery_fee']) && floatval($order['delivery_fee']) > 0) { ?>
                            <span class="sf-mini-sub">Subtotal: <?php echo moneyFormat($order['total_amount'] - $order['delivery_fee']); ?></span>
                            <span class="sf-mini-sub">Delivery Fee: <?php echo moneyFormat($order['delivery_fee']); ?></span>
                            <span class="sf-mini-sub"><strong>Total: <?php echo moneyFormat($order['total_amount']); ?></strong></span>
                        <?php } else { ?>
                            <span class="sf-mini-sub">Total: <?php echo moneyFormat($order['total_amount']); ?></span>
                        <?php } ?>
                    </div>
                </div>

                <div class="sf-info-row">
                    <div class="sf-info-label">Fulfillment</div>
                    <div class="sf-info-value">
                        <?php echo htmlspecialchars(fulfillmentLabel($order['fulfillment_type'])); ?>
                        <?php if (($order['fulfillment_type'] ?? '') === 'delivery' && !empty($order['delivery_address'])) { ?>
                            <span class="sf-mini-sub"><?php echo htmlspecialchars($order['delivery_address']); ?></span>
                        <?php } ?>
                    </div>
                </div>

                <div class="sf-info-row">
                    <div class="sf-info-label">Payment</div>
                    <div class="sf-info-value">
                        <?php echo htmlspecialchars($payment_method_label); ?>
                        <span class="sf-mini-sub"><?php echo htmlspecialchars(cleanLabel($payment_status)); ?></span>
                    </div>
                </div>

                <div class="sf-info-row">
                    <div class="sf-info-label">Schedule</div>
                    <div class="sf-info-value"><?php echo htmlspecialchars($schedule_text); ?></div>
                </div>

                <div class="sf-info-row">
                    <div class="sf-info-label">Payment Date</div>
                    <div class="sf-info-value">
                        <?php if (!empty($order['payment_date'])) { ?>
                            <?php echo date("M d, Y h:i A", strtotime($order['payment_date'])); ?>
                        <?php } else { ?>
                            Not set
                        <?php } ?>
                    </div>
                </div>
            </div>

            <div style="padding: 0 24px 24px;">
                <div class="sf-amount-box">
                    <div class="sf-mini-label">Total</div>
                    <div class="sf-amount-value"><?php echo moneyFormat($order['total_amount']); ?></div>
                </div>
            </div>
        </div>

        <!-- Sidebar (Farm Card & Actions) -->
        <div class="sf-panel">
            <?php if (!empty($farm_photo_path)) { ?>
                <img src="<?php echo htmlspecialchars($farm_photo_path); ?>" alt="Farm Photo" class="sf-farm-photo">
            <?php } else { ?>
                <div class="sf-farm-photo-empty">
                    <i class="ph ph-image" style="font-size: 32px;"></i>
                    <span style="font-size: 13px; font-weight: 500;">No farm photo</span>
                </div>
            <?php } ?>

            <div class="sf-side-body">
                <h3 class="sf-farm-name"><?php echo htmlspecialchars($order['farm_name']); ?></h3>

                <div class="sf-side-line">
                    <i class="ph ph-map-pin"></i>
                    <span><?php echo htmlspecialchars($order['location']); ?></span>
                </div>

                <div class="sf-side-line">
                    <i class="ph ph-user"></i>
                    <span><?php echo htmlspecialchars($order['farmer_name']); ?></span>
                </div>

                <div class="sf-side-line">
                    <i class="ph ph-phone"></i>
                    <span><?php echo !empty($order['farmer_contact']) ? htmlspecialchars($order['farmer_contact']) : htmlspecialchars($order['contact_info']); ?></span>
                </div>

                <div class="sf-action-list">
                    <?php if ($canUploadProof) { ?>
                        <a href="../payments/upload_proof.php?order_id=<?php echo $order['order_id']; ?>" class="btn btn-primary">
                            <i class="ph ph-upload-simple"></i> Upload Proof
                        </a>
                    <?php } ?>

                    <?php if ($canCancel) { ?>             
                            <form method="POST" action="cancel_order.php" style="display:block; margin:0;" onsubmit="return saltConfirmSubmit(event, this, 'Are you sure you want to cancel this order?')">
                            <input type="hidden" name="checkout_csrf" value="<?php echo $_SESSION['checkout_csrf'] ?? ''; ?>">
                            <input type="hidden" name="order_id" value="<?php echo $order['order_id']; ?>">
                            <button type="submit" name="cancel_order" class="btn btn-outline-danger">
                                <i class="ph ph-x-circle"></i> Cancel Order
                            </button>
                        </form>
                    <?php } ?>

                    <?php if ($canPrintReceipt) { ?>
                        <a href="print_receipt.php?order_id=<?php echo $order['order_id']; ?>" class="btn btn-outline-primary">
                            <i class="ph ph-receipt"></i> Print Receipt
                        </a>
                    <?php } ?>

                    <a href="my_orders.php" class="btn btn-outline-secondary">
                        <i class="ph ph-list-dashes"></i> My Orders
                    </a>
                </div>
            </div>
        </div>
    </div>
</div>

<?php include("../../includes/footer.php"); ?>