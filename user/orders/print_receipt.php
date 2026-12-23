<?php
include("../../includes/auth_check.php");
include("../../config/database.php");
include("../../includes/order_unit_helper.php");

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

function statusBadge($status)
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
    }

    return "<span class='sf-pill sf-orange'>Pending</span>";
}

function paymentBadge($status)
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

function orderDetailsLink($order, $user_id)
{
    if (intval($order['farmer_id']) == intval($user_id)) {
        return "farm_order_details.php?order_id=" . intval($order['order_id']);
    }

    return "order_details.php?order_id=" . intval($order['order_id']);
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
        farms.farm_name,
        farms.location,
        farms.contact_info,
        farms.farmer_id,
        buyer.name AS buyer_name,
        buyer.email AS buyer_email,
        buyer.contact_number AS buyer_contact,
        farmer.name AS farmer_name,
        farmer.email AS farmer_email,
        farmer.contact_number AS farmer_contact,
        payments.payment_method,
        payments.payment_status,
        payments.payment_date,
        schedules.schedule_date,
        schedules.schedule_time,
        schedules.schedule_type
    FROM orders
    INNER JOIN farms ON orders.farm_id = farms.farm_id
    INNER JOIN users AS buyer ON orders.buyer_id = buyer.user_id
    INNER JOIN users AS farmer ON farms.farmer_id = farmer.user_id
    LEFT JOIN payments ON orders.order_id = payments.order_id
    LEFT JOIN schedules ON orders.order_id = schedules.order_id
    WHERE orders.order_id = '$order_id'
    AND (
        orders.buyer_id = '$user_id'
        OR farms.farmer_id = '$user_id'
    )
    LIMIT 1
");

if (!$orderQuery || mysqli_num_rows($orderQuery) == 0) {
    showAlertAndRedirect(
        "error",
        "Receipt Not Found",
        "The selected receipt could not be found.",
        "my_orders.php"
    );
}

$order = mysqli_fetch_assoc($orderQuery);

$order_status = $order['order_status'] ?? 'pending';
$payment_status = $order['payment_status'] ?? 'unpaid';
$payment_method = $order['payment_method'] ?? '';
$order_quantity_sacks = floatval($order['quantity'] ?? 0);
$price_per_sack = floatval($order['price_per_unit'] ?? 0);
$total_amount = floatval($order['total_amount'] ?? 0);

if ($order_quantity_sacks <= 0 && floatval($order['quantity_kg'] ?? 0) > 0) {
    $order_quantity_sacks = floatval($order['quantity_kg']);
}

$order_quantity_sacks = round($order_quantity_sacks, 2);

if ($total_amount <= 0 && $order_quantity_sacks > 0 && $price_per_sack > 0) {
    $total_amount = round($order_quantity_sacks * $price_per_sack, 2);
}

$delivery_fee_amount = floatval($order['delivery_fee'] ?? 0);
$subtotal_amount = round($total_amount - $delivery_fee_amount, 2);

$receipt_date_source = !empty($order['order_date']) ? strtotime($order['order_date']) : time();
$receipt_no = "SF-" . date("Ymd", $receipt_date_source) . "-" . str_pad($order_id, 5, "0", STR_PAD_LEFT);
$details_link = orderDetailsLink($order, $user_id);
$back_link = intval($order['farmer_id']) == $user_id ? "farm_orders.php" : "my_orders.php";

if ($order_status != 'completed') {
    showAlertAndRedirect(
        "warning",
        "Receipt Not Available",
        "Receipt can only be printed after the order is completed.",
        $details_link
    );
}

if ($payment_status != 'paid') {
    showAlertAndRedirect(
        "warning",
        "Payment Not Paid",
        "Receipt can only be printed after payment is marked as paid.",
        $details_link
    );
}

include("../../includes/header.php");
?>

<!-- Add Phosphor Icons -->
<script src="https://unpkg.com/@phosphor-icons/web"></script>

<style>
/* =====================================================
   PREMIUM RECEIPT DESIGN
   ===================================================== */
.sf-print-page {
    max-width: 850px; 
    margin: 0 auto; 
    display: grid;
    gap: 20px;
    font-family: 'Inter', -apple-system, BlinkMacSystemFont, sans-serif;
    color: #1e293b;
}

/* Action Bar */
.sf-print-actions {
    display: flex;
    justify-content: space-between;
    gap: 12px; 
    flex-wrap: wrap;
    align-items: center;
}
.sf-print-actions-left,
.sf-print-actions-right {
    display: flex;
    gap: 10px; 
    flex-wrap: wrap;
}
.sf-print-actions .btn {
    border-radius: 8px; 
    padding: 10px 18px; 
    font-size: 13px; 
    font-weight: 600;
    display: inline-flex; align-items: center; gap: 6px;
    transition: all 0.2s;
}
.sf-print-actions .btn i { font-size: 16px; }
.sf-print-actions .btn-outline-secondary { color: #475569; border-color: #cbd5e1; background: #fff; }
.sf-print-actions .btn-outline-secondary:hover { background: #f8fafc; color: #0f172a; }
.sf-print-actions .btn-outline-primary { color: #2B6F9F; border-color: #cbd5e1; background: #fff; }
.sf-print-actions .btn-outline-primary:hover { background: #f0f9ff; border-color: #2B6F9F; }
.sf-print-actions .btn-primary { background: #2B6F9F; border-color: #2B6F9F; color: #fff; }
.sf-print-actions .btn-primary:hover { background: #1e567d; border-color: #1e567d; }

/* Receipt Container */
.sf-receipt {
    background: #ffffff;
    border: 1px solid #e2e8f0; 
    border-radius: 16px; 
    box-shadow: 0 10px 30px -10px rgba(0,0,0,0.05); 
    overflow: hidden;
}

/* Header */
.sf-receipt-top {
    padding: 30px 36px; 
    display: flex;
    justify-content: space-between;
    gap: 24px; 
    align-items: flex-start;
    flex-wrap: wrap;
    border-bottom: 1px solid #e2e8f0;
}
.sf-brand-title {
    margin: 0 0 4px;
    font-family: 'Plus Jakarta Sans', sans-serif;
    font-size: 24px; 
    font-weight: 800;
    color: #2B6F9F; /* Premium Blue */
    letter-spacing: -0.5px;
}
.sf-brand-subtitle {
    margin: 0; 
    font-size: 13px; 
    color: #64748b;
    font-weight: 500;
}
.sf-receipt-meta {
    text-align: right;
}
.sf-receipt-label {
    font-size: 11px; 
    text-transform: uppercase;
    letter-spacing: 1px; 
    color: #94a3b8;
    font-weight: 700;
}
.sf-receipt-number {
    margin-top: 4px; 
    font-family: 'Plus Jakarta Sans', sans-serif;
    font-size: 18px; 
    font-weight: 800;
    color: #0f172a;
}

/* Body */
.sf-receipt-body {
    padding: 30px 36px; 
}

/* Sections */
.sf-section {
    padding-bottom: 24px; 
    margin-bottom: 24px; 
    border-bottom: 1px dashed #e2e8f0;
}
.sf-section:last-child {
    border-bottom: none;
    margin-bottom: 0;
    padding-bottom: 0;
}
.sf-section-title {
    margin: 0 0 16px; 
    font-size: 12px; 
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 1px;
    color: #64748b;
    display: flex; align-items: center; gap: 6px;
}
.sf-section-title i { font-size: 16px; color: #94a3b8; }

/* Grid Layouts */
.sf-party-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr)); 
    gap: 24px; 
}
.sf-info-grid {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr)); 
    gap: 24px; 
}

/* Info Items */
.sf-info-item {
    display: flex;
    flex-direction: column;
    gap: 4px;
}
.sf-info-label {
    font-size: 11px; 
    font-weight: 700;
    color: #94a3b8;
    text-transform: uppercase;
    letter-spacing: 0.5px; 
}
.sf-info-value {
    font-size: 14px; 
    font-weight: 600;
    color: #0f172a;
    line-height: 1.5; 
    overflow-wrap: anywhere;
}
.sf-info-sub {
    display: block;
    font-size: 12.5px; 
    font-weight: 500;
    color: #64748b;
    margin-top: 2px;
}

/* Pills */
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
.sf-red { background: #fef2f2; color: #dc2626; }
.sf-gray { background: #f1f5f9; color: #475569; }

/* Table */
.sf-items-table-wrap {
    width: 100%;
}
.sf-items-table {
    width: 100%;
    border-collapse: collapse;
    margin: 0;
}
.sf-items-table th {
    color: #64748b;
    font-size: 11px; 
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.5px; 
    padding: 12px 0; 
    border-bottom: 2px solid #e2e8f0; 
    text-align: left;
}
.sf-items-table td {
    padding: 16px 0; 
    color: #0f172a;
    font-size: 14px; 
    font-weight: 600;
    border-bottom: 1px solid #f1f5f9; 
    vertical-align: middle;
}
.sf-items-table tr:last-child td {
    border-bottom: none;
}
.sf-text-right {
    text-align: right !important;
}
.sf-muted {
    display: block;
    margin-top: 4px; 
    color: #64748b;
    font-size: 12.5px; 
    font-weight: 500;
}

/* Totals */
.sf-total-area {
    display: flex;
    justify-content: flex-end;
    margin-top: 20px; 
}
.sf-total-box {
    width: 320px; 
    max-width: 100%;
    background: #f8fafc;
    border: 1px solid #e2e8f0; 
    border-radius: 12px; 
    padding: 20px; 
}
.sf-total-row {
    display: flex;
    justify-content: space-between;
    gap: 16px; 
    color: #64748b;
    font-size: 13px; 
    font-weight: 600;
    margin-bottom: 12px; 
}
.sf-total-row:last-child {
    border-top: 1px dashed #cbd5e1; 
    padding-top: 16px; 
    margin-bottom: 0;
    color: #0f172a;
    font-family: 'Plus Jakarta Sans', sans-serif;
    font-size: 18px; 
    font-weight: 800;
}

/* Footer */
.sf-footer-note {
    text-align: center;
    color: #94a3b8;
    font-size: 12px; 
    line-height: 1.6; 
    margin-top: 24px; 
    font-weight: 500;
}

/* Responsive */
@media (max-width: 800px) {
    .sf-party-grid, .sf-info-grid {
        grid-template-columns: 1fr; 
        gap: 16px;
    }
    .sf-receipt-meta {
        text-align: left;
    }
    .sf-receipt-top {
        padding: 24px;
    }
    .sf-receipt-body {
        padding: 24px;
    }
}

/* Print Styles */
@media print {
    body {
        background: #ffffff !important;
    }

    .sidebar,
    .topbar,
    .navbar,
    .sf-print-actions,
    header,
    footer,
    .no-print {
        display: none !important;
    }

    .main-content,
    main,
    .content {
        margin: 0 !important;
        padding: 0 !important;
        width: 100% !important;
    }

    .sf-print-page {
        max-width: 100% !important;
        margin: 0 !important;
    }

    .sf-receipt {
        border: none !important;
        box-shadow: none !important;
        border-radius: 0 !important;
    }

    .sf-party-box,
    .sf-info-item,
    .sf-total-box,
    .sf-items-table-wrap {
        break-inside: avoid;
    }
}
</style>

<div class="sf-print-page">

    <div class="sf-print-actions no-print">
        <div class="sf-print-actions-left">
            <a href="<?php echo htmlspecialchars($back_link); ?>" class="btn btn-outline-secondary">
                <i class="ph ph-arrow-left"></i> Back
            </a>

            <a href="<?php echo htmlspecialchars($details_link); ?>" class="btn btn-outline-primary">
                <i class="ph ph-eye"></i> View Order
            </a>
        </div>

        <div class="sf-print-actions-right">
            <button type="button" class="btn btn-primary" onclick="window.print()">
                <i class="ph ph-printer"></i> Print Receipt
            </button>
        </div>
    </div>

    <div class="sf-receipt">
        <!-- Header -->
        <div class="sf-receipt-top">
            <div>
                <h1 class="sf-brand-title">Salt Farm Management System</h1>
                <p class="sf-brand-subtitle">Official Receipt</p>
            </div>

            <div class="sf-receipt-meta">
                <div class="sf-receipt-label">Receipt No.</div>
                <div class="sf-receipt-number"><?php echo htmlspecialchars($receipt_no); ?></div>
                <div class="sf-brand-subtitle" style="margin-top: 6px;">Printed: <?php echo date("M d, Y h:i A"); ?></div>
            </div>
        </div>

        <!-- Body -->
        <div class="sf-receipt-body">
            
            <!-- Status -->
            <div class="sf-section">
                <div class="sf-info-grid">
                    <div class="sf-info-item">
                        <div class="sf-info-label">Order ID</div>
                        <div class="sf-info-value">ORD-<?php echo str_pad($order_id, 5, "0", STR_PAD_LEFT); ?></div>
                    </div>

                    <div class="sf-info-item">
                        <div class="sf-info-label">Order Status</div>
                        <div class="sf-info-value"><?php echo statusBadge($order_status); ?></div>
                    </div>

                    <div class="sf-info-item">
                        <div class="sf-info-label">Payment Status</div>
                        <div class="sf-info-value"><?php echo paymentBadge($payment_status); ?></div>
                    </div>

                    <div class="sf-info-item">
                        <div class="sf-info-label">Method</div>
                        <div class="sf-info-value"><?php echo htmlspecialchars(paymentLabel($payment_method)); ?></div>
                    </div>
                </div>
            </div>

            <!-- Parties -->
            <div class="sf-section">
                <h3 class="sf-section-title"><i class="ph ph-users"></i> Buyer and Seller</h3>
                <div class="sf-party-grid">
                    <div class="sf-info-item">
                        <div class="sf-info-label">Buyer</div>
                        <div class="sf-info-value"><?php echo htmlspecialchars($order['buyer_name']); ?></div>
                        <div class="sf-info-sub"><?php echo htmlspecialchars($order['buyer_email']); ?></div>
                        <div class="sf-info-sub"><?php echo !empty($order['buyer_contact']) ? htmlspecialchars($order['buyer_contact']) : 'No contact number'; ?></div>
                    </div>

                    <div class="sf-info-item">
                        <div class="sf-info-label">Seller</div>
                        <div class="sf-info-value"><?php echo htmlspecialchars($order['farmer_name']); ?></div>
                        <div class="sf-info-sub"><?php echo htmlspecialchars($order['farmer_email']); ?></div>
                        <div class="sf-info-sub"><?php echo !empty($order['farmer_contact']) ? htmlspecialchars($order['farmer_contact']) : htmlspecialchars($order['contact_info']); ?></div>
                    </div>
                </div>
            </div>

            <!-- Details -->
            <div class="sf-section">
                <h3 class="sf-section-title"><i class="ph ph-map-pin"></i> Farm and Schedule</h3>
                <div class="sf-info-grid">
                    <div class="sf-info-item">
                        <div class="sf-info-label">Farm</div>
                        <div class="sf-info-value"><?php echo htmlspecialchars($order['farm_name']); ?></div>
                    </div>

                    <div class="sf-info-item">
                        <div class="sf-info-label">Location</div>
                        <div class="sf-info-value"><?php echo htmlspecialchars($order['location']); ?></div>
                    </div>

                    <div class="sf-info-item">
                        <div class="sf-info-label">Fulfillment</div>
                        <div class="sf-info-value">
                            <?php echo htmlspecialchars(fulfillmentLabel($order['fulfillment_type'])); ?>
                        </div>
                        <?php if (($order['fulfillment_type'] ?? '') === 'delivery' && !empty($order['delivery_address'])) { ?>
                            <div class="sf-info-sub"><?php echo htmlspecialchars($order['delivery_address']); ?></div>
                        <?php } ?>
                    </div>

                    <div class="sf-info-item">
                        <div class="sf-info-label">Schedule Date</div>
                        <div class="sf-info-value">
                            <?php if (!empty($order['schedule_date'])) { ?>
                                <?php echo date("M d, Y", strtotime($order['schedule_date'])); ?>
                            <?php } else { ?>
                                Not set
                            <?php } ?>
                        </div>
                        <?php if (!empty($order['schedule_time']) && $order['schedule_time'] != '00:00:00') { ?>
                            <div class="sf-info-sub"><?php echo date("h:i A", strtotime($order['schedule_time'])); ?></div>
                        <?php } ?>
                    </div>
                </div>
            </div>

            <!-- Items -->
            <div class="sf-section">
                <h3 class="sf-section-title"><i class="ph ph-package"></i> Order Items</h3>
                <div class="sf-items-table-wrap">
                    <table class="sf-items-table">
                        <thead>
                            <tr>
                                <th>Description</th>
                                <th>Quantity</th>
                                <th class="sf-text-right">Price</th>
                                <th class="sf-text-right">Amount</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr>
                                <td>
                                    Salt Order
                                    <span class="sf-muted"><?php echo htmlspecialchars($order['farm_name']); ?></span>
                                </td>
                                <td>
                                    <?php echo formatNumber(sf_orderDisplayQty($order)); ?> <?php echo sf_orderDisplayUnitLabel($order); ?>
                                </td>
                                <td class="sf-text-right">
                                    <?php echo moneyFormat(sf_orderDisplayUnitPrice($order)); ?> / <?php echo sf_orderDisplayUnitLabelShort($order); ?>
                                </td>
                                <td class="sf-text-right">
                                    <?php echo moneyFormat($subtotal_amount); ?>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>

                <div class="sf-total-area">
                    <div class="sf-total-box">
                        <div class="sf-total-row">
                            <span>Subtotal</span>
                            <strong><?php echo moneyFormat($subtotal_amount); ?></strong>
                        </div>

                        <?php if ($delivery_fee_amount > 0) { ?>
                            <div class="sf-total-row">
                                <span>Delivery Fee</span>
                                <strong><?php echo moneyFormat($delivery_fee_amount); ?></strong>
                            </div>
                        <?php } ?>

                        <div class="sf-total-row">
                            <span>Total Paid</span>
                            <strong><?php echo moneyFormat($total_amount); ?></strong>
                        </div>
                    </div>
                </div>
            </div>

            <div class="sf-footer-note">
                Generated by Salt Farm Management System.
            </div>
        </div>
    </div>
</div>

<?php include("../../includes/footer.php"); ?>