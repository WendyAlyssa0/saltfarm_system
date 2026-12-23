<?php
include("../../includes/auth_check.php");
include("../../config/database.php");
include("../../includes/order_unit_helper.php");
include("../../includes/seller_check.php");

$base_url = "/saltfarm_system";

if ($_SESSION['role'] != 'user') {
    header("Location: " . $base_url . "/auth/login.php");
    exit();
}

requireApprovedSeller($conn, $base_url);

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

function proofPath($proof)
{
    if (empty($proof)) return "";
    if (strpos($proof, "uploads/") === 0) return "../../" . $proof;
    return "../../uploads/" . $proof;
}

function orderStatusBadge($status)
{
    $status = strtolower(trim((string)$status));

    if ($status === 'completed') return "<span class='fo-badge fo-green'>Completed</span>";
    if ($status === 'confirmed') return "<span class='fo-badge fo-blue'>Confirmed</span>";
    if ($status === 'scheduled') return "<span class='fo-badge fo-cyan'>Scheduled</span>";
    if ($status === 'delivered') return "<span class='fo-badge fo-green'>Delivered</span>";
    if ($status === 'out_for_delivery') return "<span class='fo-badge fo-blue'>Out for Delivery</span>";
    if ($status === 'ready_for_pickup') return "<span class='fo-badge fo-cyan'>Ready for Pickup</span>";
    if ($status === 'preparing') return "<span class='fo-badge fo-cyan'>Preparing</span>";
    if ($status === 'cancelled' || $status === 'rejected') return "<span class='fo-badge fo-gray'>Cancelled</span>";
    if ($status == 'on_hold') return "<span class='fo-badge fo-yellow'>On Hold</span>";

    return "<span class='fo-badge fo-orange'>Pending</span>";
}

function paymentStatusBadge($status)
{
    $status = strtolower(trim((string)$status));

    if ($status === 'paid') return "<span class='fo-badge fo-green'>Paid</span>";
    if ($status === 'pending_verification') return "<span class='fo-badge fo-orange'>For Review</span>";
    if ($status === 'rejected') return "<span class='fo-badge fo-red'>Rejected</span>";
    if ($status === 'unpaid') return "<span class='fo-badge fo-gray'>Unpaid</span>";

    return "<span class='fo-badge fo-gray'>No Payment</span>";
}

function fulfillmentLabel($type)
{
    $type = strtolower(trim((string)$type));
    if ($type === 'pickup') return "Pickup";
    if ($type === 'delivery') return "Delivery";
    return ucfirst(str_replace("_", " ", $type));
}

function paymentLabel($method)
{
    $method = strtolower(trim((string)$method));
    if ($method === 'bank_deposit') return "Bank";
    if ($method === 'cash') return "Cash";
    if ($method === '') return "Not set";
    return ucfirst(str_replace("_", " ", $method));
}

$farmQuery = mysqli_query($conn, "
    SELECT 
        farms.*,
        COALESCE(farm_stock.total_stock, 0) AS current_stock
    FROM farms
    LEFT JOIN (
        SELECT 
            farm_id,
            SUM(current_stock) AS total_stock
        FROM inventory
        GROUP BY farm_id
    ) AS farm_stock ON farms.farm_id = farm_stock.farm_id
    WHERE farms.farmer_id = '$user_id'
    LIMIT 1
");

if (!$farmQuery || mysqli_num_rows($farmQuery) == 0) {
    showAlertAndRedirect(
        "info",
        "No Farm Profile",
        "Please create your farm profile first before viewing farm orders.",
        "../farm/create_farm.php"
    );
}

$farm = mysqli_fetch_assoc($farmQuery);
$farm_id = intval($farm['farm_id']);
$current_stock_sacks = floatval($farm['current_stock'] ?? 0);

$ordersQuery = mysqli_query($conn, "
    SELECT
        orders.*,
        buyer.name AS buyer_name,
        buyer.email AS buyer_email,
        buyer.contact_number AS buyer_contact,
        payments.payment_method,
        payments.payment_status,
        payments.proof_of_payment,
        payments.payment_date,
        schedules.schedule_date,
        schedules.schedule_time,
        schedules.schedule_type
    FROM orders
    INNER JOIN users AS buyer ON orders.buyer_id = buyer.user_id
    LEFT JOIN payments ON orders.order_id = payments.order_id
    LEFT JOIN schedules ON orders.order_id = schedules.order_id
    WHERE orders.farm_id = '$farm_id'
    ORDER BY orders.order_date DESC, orders.order_id DESC
");

$orderRows = [];
$totalOrders = 0;
$pendingOrders = 0;
$paymentReview = 0;
$completedOrders = 0;
$totalSales = 0;

if ($ordersQuery) {
    while ($row = mysqli_fetch_assoc($ordersQuery)) {
        $orderRows[] = $row;
        $totalOrders++;

        if (($row['order_status'] ?? '') === 'pending') $pendingOrders++;
        if (($row['payment_status'] ?? '') === 'pending_verification') $paymentReview++;
        if (($row['order_status'] ?? '') === 'completed') {
            $completedOrders++;
            $totalSales += floatval($row['total_amount']);
        }
    }
}

include("../../includes/header.php");
?>

<script src="https://unpkg.com/@phosphor-icons/web"></script>
<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@500;600;700;800&family=Inter:wght@400;500;600&display=swap" rel="stylesheet">

<style>
/* =====================================================
   FARM ORDERS | PREMIUM CLEAN DESIGN
   ===================================================== */
.fo-page {
    max-width: 1040px;
    margin: 8px auto 40px;
    font-family: 'Inter', -apple-system, BlinkMacSystemFont, sans-serif;
    color: #1e293b;
    display: grid;
    gap: 20px;
}

/* Page Header */
.fo-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 16px;
    padding-bottom: 16px;
    border-bottom: 1px solid #e2e8f0;
}
.fo-header-left h1 {
    margin: 0;
    font-family: 'Plus Jakarta Sans', sans-serif;
    font-size: 26px;
    font-weight: 800;
    color: #2B6F9F;
    letter-spacing: -0.5px;
}
.fo-header-left p {
    margin: 6px 0 0;
    font-size: 14px;
    color: #64748b;
    font-weight: 500;
}
.fo-header-actions {
    display: flex;
    align-items: center;
    gap: 10px;
}

/* Buttons */
.fo-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 6px;
    height: 38px;
    padding: 0 16px;
    border-radius: 8px;
    border: 1px solid #cbd5e1;
    background: #fff;
    color: #475569;
    font-size: 13px;
    font-weight: 600;
    text-decoration: none;
    transition: all 0.2s;
    cursor: pointer;
}
.fo-btn:hover { background: #f8fafc; color: #0f172a; }
.fo-btn-primary {
    background: #2B6F9F;
    border-color: #2B6F9F;
    color: #fff;
    box-shadow: 0 4px 10px rgba(43, 111, 159, 0.2);
}
.fo-btn-primary:hover { background: #1e567d; border-color: #1e567d; color: #fff; transform: translateY(-1px); }
.fo-btn i { font-size: 16px; }

/* Cards */
.fo-card {
    background: #fff;
    border: 1px solid #e2e8f0;
    border-radius: 16px;
    box-shadow: 0 4px 15px -3px rgba(0,0,0,0.03);
    overflow: hidden;
}

/* Farm Info Bar */
.fo-farm-info {
    padding: 24px;
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 16px;
}
.fo-farm-info-left h2 {
    margin: 0 0 4px;
    font-family: 'Plus Jakarta Sans', sans-serif;
    font-size: 20px;
    font-weight: 800;
    color: #0f172a;
}
.fo-farm-info-left p {
    margin: 0;
    font-size: 13.5px;
    color: #64748b;
    font-weight: 500;
}
.fo-farm-info-right {
    display: flex;
    gap: 10px;
    flex-wrap: wrap;
}
.fo-pill {
    display: inline-flex;
    align-items: center;
    padding: 8px 14px;
    border-radius: 8px;
    font-size: 12.5px;
    font-weight: 700;
}
.fo-pill-green { background: #ecfdf5; color: #059669; }
.fo-pill-gray { background: #f1f5f9; color: #475569; }
.fo-pill-blue { background: #f0f9ff; color: #2B6F9F; border: 1px solid #bae6fd; }

/* Summary Grid */
.fo-summary-grid {
    display: grid;
    grid-template-columns: repeat(5, 1fr);
    gap: 16px;
}
.fo-stat {
    background: #fff;
    border: 1px solid #e2e8f0;
    border-radius: 16px;
    padding: 20px;
    box-shadow: 0 4px 15px -3px rgba(0,0,0,0.03);
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    text-align: center;
}
.fo-stat-label {
    font-size: 11px;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.5px;
    color: #64748b;
    margin-bottom: 8px;
}
.fo-stat-value {
    font-family: 'Plus Jakarta Sans', sans-serif;
    font-size: 24px;
    font-weight: 800;
    color: #0f172a;
    line-height: 1.2;
}
.fo-stat-value.highlight { color: #2B6F9F; }

/* Toolbar (Search) - Removed border-bottom */
.fo-toolbar {
    padding: 24px 24px 16px;
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 16px;
}
.fo-toolbar h3 {
    margin: 0;
    font-family: 'Plus Jakarta Sans', sans-serif;
    font-size: 18px;
    font-weight: 800;
    color: #0f172a;
}
.fo-search {
    position: relative;
    width: 280px;
}
.fo-search i {
    position: absolute;
    left: 14px;
    top: 50%;
    transform: translateY(-50%);
    color: #94a3b8;
    font-size: 16px;
}
.fo-search input {
    width: 100%;
    height: 42px;
    padding: 0 14px 0 40px;
    border: 1px solid #e2e8f0;
    border-radius: 99px;
    background: #f8fafc;
    color: #0f172a;
    font-size: 13px;
    outline: none;
    transition: all 0.2s;
}
.fo-search input:focus { border-color: #2B6F9F; background: #fff; box-shadow: 0 0 0 3px rgba(43, 111, 159, 0.1); }

/* Filters */
.fo-filters {
    display: flex;
    flex-wrap: wrap;
    gap: 8px;
    padding: 0 24px 24px;
    align-items: center;
}
.fo-filter-btn {
    padding: 8px 16px;
    border: 1px solid #e2e8f0;
    border-radius: 99px;
    background: #fff;
    color: #475569;
    font-size: 13px;
    font-weight: 600;
    cursor: pointer;
    transition: all 0.2s;
    white-space: nowrap;
    flex-shrink: 0;
}
.fo-filter-btn:hover { background: #f8fafc; border-color: #cbd5e1; }
.fo-filter-btn.active { background: #2B6F9F; border-color: #2B6F9F; color: #fff; box-shadow: 0 2px 8px rgba(43, 111, 159, 0.25); }

/* Order List & Cards */
.fo-list {
    display: grid;
    gap: 16px;
}
.fo-order-card {
    background: #fff;
    border: 1px solid #e2e8f0;
    border-radius: 16px;
    box-shadow: 0 4px 15px -3px rgba(0,0,0,0.03);
    padding: 24px;
    transition: all 0.2s;
}
.fo-order-card:hover { border-color: #cbd5e1; box-shadow: 0 8px 25px -5px rgba(0,0,0,0.05); }
.fo-order-card.hidden { display: none !important; }

.fo-order-top {
    display: flex;
    justify-content: space-between;
    align-items: flex-start;
    flex-wrap: wrap;
    gap: 16px;
    padding-bottom: 20px;
    border-bottom: 1px solid #f1f5f9;
    margin-bottom: 20px;
}
.fo-order-id {
    margin: 0;
    font-family: 'Plus Jakarta Sans', sans-serif;
    font-size: 18px;
    font-weight: 800;
    color: #0f172a;
}
.fo-order-date {
    font-size: 13px;
    color: #64748b;
    font-weight: 500;
    margin-top: 4px;
}
.fo-order-actions {
    display: flex;
    align-items: center;
    gap: 10px;
    flex-wrap: wrap;
}

/* Badges */
.fo-badge {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    padding: 6px 12px;
    border-radius: 8px;
    font-size: 11px;
    font-weight: 700;
    letter-spacing: 0.3px;
}
.fo-green { background: #ecfdf5; color: #059669; }
.fo-blue { background: #eff6ff; color: #2563eb; }
.fo-cyan { background: #ecfeff; color: #0891b2; }
.fo-orange { background: #fff7ed; color: #ea580c; }
.fo-yellow { background: #fefce8; color: #ca8a04; }
.fo-red { background: #fef2f2; color: #dc2626; }
.fo-gray { background: #f1f5f9; color: #475569; }

/* Order Details Grid */
.fo-order-grid {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: 24px;
    margin-bottom: 20px;
}
.fo-label {
    font-size: 11px;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.5px;
    color: #64748b;
    margin-bottom: 6px;
}
.fo-value {
    font-size: 14px;
    font-weight: 600;
    color: #0f172a;
    line-height: 1.5;
}
.fo-sub {
    display: block;
    font-size: 12.5px;
    color: #64748b;
    font-weight: 500;
    margin-top: 4px;
}

/* Order Footer */
.fo-order-footer {
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 16px;
    padding-top: 16px;
    border-top: 1px solid #f1f5f9;
}
.fo-footer-meta {
    display: flex;
    align-items: center;
    gap: 16px;
    font-size: 13px;
    color: #64748b;
    font-weight: 500;
}
.fo-footer-meta span {
    display: flex;
    align-items: center;
    gap: 6px;
}
.fo-footer-meta i { font-size: 16px; }

/* Empty States */
.fo-empty {
    padding: 60px 20px;
    text-align: center;
    background: #fff;
    border: 1px dashed #cbd5e1;
    border-radius: 16px;
    color: #64748b;
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
}
.fo-empty i {
    font-size: 40px;
    color: #cbd5e1;
    margin-bottom: 12px;
}
.fo-empty h3 {
    margin: 0 0 8px;
    font-size: 18px;
    color: #0f172a;
    font-weight: 800;
}

/* Responsive */
@media (max-width: 900px) {
    .fo-summary-grid { grid-template-columns: repeat(3, 1fr); }
    .fo-order-grid { grid-template-columns: repeat(2, 1fr); }
}
@media (max-width: 650px) {
    .fo-summary-grid { grid-template-columns: 1fr 1fr; }
    .fo-header { flex-direction: column; align-items: flex-start; }
    .fo-toolbar { flex-direction: column; align-items: flex-start; padding-bottom: 12px; }
    .fo-search { width: 100%; }
    .fo-order-grid { grid-template-columns: 1fr; gap: 16px; }
    .fo-farm-info { flex-direction: column; align-items: flex-start; }
}
</style>

<div class="fo-page">

    <!-- HEADER -->
    <header class="fo-header">
        <div class="fo-header-left">
            <h1>Farm Orders</h1>
            <p>Manage and track all orders placed for your farm.</p>
        </div>
        <div class="fo-header-actions">
            <a href="../home.php" class="fo-btn">
                <i class="ph ph-arrow-left"></i> Back
            </a>
            <a href="../farm/my_farm.php" class="fo-btn fo-btn-primary">
                <i class="ph ph-storefront"></i> My Farm
            </a>
        </div>
    </header>

    <!-- FARM INFO -->
    <div class="fo-card fo-farm-info">
        <div class="fo-farm-info-left">
            <h2><?php echo htmlspecialchars($farm['farm_name']); ?></h2>
            <p><i class="ph ph-map-pin"></i> <?php echo htmlspecialchars($farm['location']); ?></p>
        </div>
        <div class="fo-farm-info-right">
            <?php if (($farm['availability_status'] ?? '') === 'available') { ?>
                <span class="fo-pill fo-pill-green"><i class="ph-fill ph-check-circle" style="margin-right:4px;"></i> Available</span>
            <?php } else { ?>
                <span class="fo-pill fo-pill-gray"><i class="ph-fill ph-x-circle" style="margin-right:4px;"></i> Not Available</span>
            <?php } ?>
            <span class="fo-pill fo-pill-blue">Stock: <?php echo formatNumber($current_stock_sacks); ?> sack(s)</span>
        </div>
    </div>

    <!-- SUMMARY STATS -->
    <div class="fo-summary-grid">
        <div class="fo-stat">
            <span class="fo-stat-label">Total Orders</span>
            <span class="fo-stat-value"><?php echo $totalOrders; ?></span>
        </div>
        <div class="fo-stat">
            <span class="fo-stat-label">Pending</span>
            <span class="fo-stat-value <?php echo $pendingOrders > 0 ? 'highlight' : ''; ?>"><?php echo $pendingOrders; ?></span>
        </div>
        <div class="fo-stat">
            <span class="fo-stat-label">For Review</span>
            <span class="fo-stat-value <?php echo $paymentReview > 0 ? 'highlight' : ''; ?>"><?php echo $paymentReview; ?></span>
        </div>
        <div class="fo-stat">
            <span class="fo-stat-label">Completed</span>
            <span class="fo-stat-value"><?php echo $completedOrders; ?></span>
        </div>
        <div class="fo-stat">
            <span class="fo-stat-label">Total Sales</span>
            <span class="fo-stat-value highlight"><?php echo moneyFormat($totalSales); ?></span>
        </div>
    </div>

    <!-- TOOLBAR & FILTERS -->
    <div class="fo-card">
        <div class="fo-toolbar">
            <h3>Orders</h3>
            <div class="fo-search">
                <i class="ph ph-magnifying-glass"></i>
                <input type="text" id="farmOrderSearchInput" placeholder="Search orders...">
            </div>
        </div>
        
        <div class="fo-filters">
            <button type="button" class="fo-filter-btn active" data-filter="all">All</button>
            <button type="button" class="fo-filter-btn" data-filter="pending">Pending</button>
            <button type="button" class="fo-filter-btn" data-filter="confirmed">Confirmed</button>
            <button type="button" class="fo-filter-btn" data-filter="scheduled">Scheduled</button>
            <button type="button" class="fo-filter-btn" data-filter="preparing">Preparing</button>
            <button type="button" class="fo-filter-btn" data-filter="ready_for_pickup">Ready for Pickup</button>
            <button type="button" class="fo-filter-btn" data-filter="out_for_delivery">Out for Delivery</button>
            <button type="button" class="fo-filter-btn" data-filter="completed">Completed</button>
            <button type="button" class="fo-filter-btn" data-filter="cancelled">Cancelled</button>
            <button type="button" class="fo-filter-btn" data-filter="on_hold">On Hold</button>
        </div>
    </div>

    <div id="farmOrderNoResults" class="fo-empty" style="display:none;">
        <i class="ph ph-magnifying-glass"></i>
        <h3>No matching orders</h3>
        <p>Try a different search term or filter.</p>
    </div>

    <!-- ORDER LIST -->
    <?php if ($totalOrders > 0) { ?>
        <div class="fo-list" id="farmOrdersList">
            <?php foreach ($orderRows as $order) { ?>
                <?php
                $order_quantity_sacks = floatval($order['quantity'] ?? 0);
                $order_status = $order['order_status'] ?? 'pending';
                $payment_status = $order['payment_status'] ?? 'unpaid';
                $payment_method = $order['payment_method'] ?? '';
                $payment_label = paymentLabel($payment_method);
                $proof = $order['proof_of_payment'] ?? '';
                $proof_link = proofPath($proof);
                $schedule_date = $order['schedule_date'] ?? '';
                $schedule_time = $order['schedule_time'] ?? '';
                $fulfillment = fulfillmentLabel($order['fulfillment_type'] ?? '');
                $order_date_text = !empty($order['order_date']) ? date("M d, Y", strtotime($order['order_date'])) : '-';

                $schedule_text = "Not set";
                if (!empty($schedule_date)) {
                    $schedule_text = date("M d, Y", strtotime($schedule_date));
                    if (!empty($schedule_time) && $schedule_time !== '00:00:00') {
                        $schedule_text .= " at " . date("h:i A", strtotime($schedule_time));
                    }
                }

                $proof_text = !empty($proof) ? "Proof uploaded" : "No proof";

                $searchText = strtolower(
                    $order['order_id'] . ' ' .
                    ($order['buyer_name'] ?? '') . ' ' .
                    ($order['buyer_email'] ?? '') . ' ' .
                    ($order['buyer_contact'] ?? '') . ' ' .
                    ($order_status ?? '') . ' ' .
                    ($payment_status ?? '') . ' ' .
                    ($payment_label ?? '') . ' ' .
                    ($fulfillment ?? '') . ' ' .
                    ($schedule_text ?? '')
                );
                ?>

                <div class="fo-order-card" data-status="<?php echo htmlspecialchars($order_status); ?>" data-search="<?php echo htmlspecialchars($searchText); ?>">
                    
                    <!-- CARD TOP -->
                    <div class="fo-order-top">
                        <div>
                            <h4 class="fo-order-id">ORD-<?php echo str_pad($order['order_id'], 5, "0", STR_PAD_LEFT); ?></h4>
                            <div class="fo-order-date"><i class="ph ph-calendar-blank"></i> <?php echo $order_date_text; ?></div>
                        </div>
                        <div class="fo-order-actions">
                            <?php echo orderStatusBadge($order_status); ?>
                            <?php echo paymentStatusBadge($payment_status); ?>
                            <a href="farm_order_details.php?order_id=<?php echo intval($order['order_id']); ?>" class="fo-btn fo-btn-primary" style="margin-left: 8px;">
                                View <i class="ph ph-arrow-right"></i>
                            </a>
                        </div>
                    </div>

                    <!-- CARD BODY -->
                    <div class="fo-order-grid">
                        <div>
                            <div class="fo-label">Buyer</div>
                            <div class="fo-value">
                                <?php echo htmlspecialchars($order['buyer_name']); ?>
                                <span class="fo-sub"><?php echo htmlspecialchars($order['buyer_email']); ?></span>
                            </div>
                        </div>

                        <div>
                            <div class="fo-label"><?php echo (($order['order_unit'] ?? 'sack') === 'kg') ? 'Kilograms' : 'Sacks'; ?></div>
                            <div class="fo-value">
                                <?php echo formatNumber(sf_orderDisplayQty($order)); ?> <?php echo sf_orderDisplayUnitLabel($order); ?>
                            </div>
                        </div>

                        <div>
                            <div class="fo-label">Amount</div>
                            <div class="fo-value">
                                <?php echo moneyFormat($order['total_amount']); ?>
                                <span class="fo-sub"><?php echo moneyFormat(sf_orderDisplayUnitPrice($order)); ?> / <?php echo sf_orderDisplayUnitLabelShort($order); ?></span>
                            </div>
                        </div>

                        <div>
                            <div class="fo-label">Fulfillment</div>
                            <div class="fo-value"><?php echo htmlspecialchars($fulfillment); ?></div>
                        </div>

                        <div>
                            <div class="fo-label">Payment</div>
                            <div class="fo-value"><?php echo htmlspecialchars($payment_label); ?></div>
                        </div>

                        <div>
                            <div class="fo-label">Schedule</div>
                            <div class="fo-value"><?php echo htmlspecialchars($schedule_text); ?></div>
                        </div>
                    </div>

                    <!-- CARD FOOTER -->
                    <div class="fo-order-footer">
                        <div class="fo-footer-meta">
                            <span><i class="ph ph-receipt"></i> <?php echo htmlspecialchars($proof_text); ?></span>
                            <?php if (!empty($order['buyer_contact'])) { ?>
                                <span><i class="ph ph-phone"></i> <?php echo htmlspecialchars($order['buyer_contact']); ?></span>
                            <?php } ?>
                        </div>

                        <div>
                            <?php if (!empty($proof_link)) { ?>
                                <a href="<?php echo htmlspecialchars($proof_link); ?>" target="_blank" class="fo-btn" style="height:32px; padding: 0 12px; font-size: 12px;">
                                    <i class="ph ph-image"></i> View Proof
                                </a>
                            <?php } ?>
                        </div>
                    </div>

                </div>
            <?php } ?>
        </div>
    <?php } else { ?>
        <div class="fo-empty">
            <i class="ph ph-package"></i>
            <h3>No farm orders</h3>
            <p>When buyers place orders, they will appear here.</p>
        </div>
    <?php } ?>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const searchInput = document.getElementById('farmOrderSearchInput');
    const orderCards = document.querySelectorAll('.fo-order-card');
    const noResultsBox = document.getElementById('farmOrderNoResults');
    const orderList = document.getElementById('farmOrdersList');
    const filterButtons = document.querySelectorAll('.fo-filter-btn');

    let activeFilter = 'all';

    function applyFilters() {
        const keyword = searchInput ? searchInput.value.toLowerCase().trim() : '';
        let visibleCount = 0;

        orderCards.forEach(function (card) {
            const text = (card.getAttribute('data-search') || '').toLowerCase();
            const status = card.getAttribute('data-status') || 'pending';

            const matchesSearch = keyword === '' || text.includes(keyword);
            
            let matchesFilter = true;
            if (activeFilter !== 'all') {
                if (activeFilter === 'cancelled') {
                    matchesFilter = (status === 'cancelled' || status === 'rejected');
                } else {
                    matchesFilter = (status === activeFilter);
                }
            }

            if (matchesSearch && matchesFilter) {
                card.classList.remove('hidden');
                visibleCount++;
            } else {
                card.classList.add('hidden');
            }
        });

        if (visibleCount === 0 && (keyword !== '' || activeFilter !== 'all')) {
            if (noResultsBox) noResultsBox.style.display = 'flex';
            if (orderList) orderList.style.display = 'none';
        } else {
            if (noResultsBox) noResultsBox.style.display = 'none';
            if (orderList) orderList.style.display = 'grid';
        }
    }

    if (searchInput) {
        searchInput.addEventListener('input', applyFilters);
    }

    filterButtons.forEach(function(button) {
        button.addEventListener('click', function() {
            filterButtons.forEach(b => b.classList.remove('active'));
            this.classList.add('active');
            activeFilter = this.getAttribute('data-filter') || 'all';
            applyFilters();
        });
    });
});
</script>

<?php include("../../includes/footer.php"); ?>