<?php
include("../includes/auth_check.php");
include("../config/database.php");

if ($_SESSION['role'] != 'admin' && $_SESSION['role'] != 'superadmin') {
    header("Location: ../auth/login.php");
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
    if ($value == 'bank_deposit') return "Bank";
    if ($value == 'pending_verification') return "For Review";
    if ($value == '') return "Not set";
    return ucfirst(str_replace("_", " ", $value));
}

function fulfillmentLabel($type)
{
    $type = strtolower(trim((string)$type));
    if ($type == 'pickup') return "Pickup";
    if ($type == 'delivery') return "Delivery";
    return cleanLabel($type);
}

function paymentLabel($method)
{
    $method = strtolower(trim((string)$method));
    if ($method == 'bank_deposit') return "Bank";
    if ($method == 'cash') return "Cash";
    return cleanLabel($method);
}

function orderStatusBadge($status)
{
    $status = strtolower(trim((string)$status));
    if ($status == 'completed') return "<span class='vo-badge vo-green'>Completed</span>";
    if ($status == 'confirmed') return "<span class='vo-badge vo-blue'>Confirmed</span>";
    if ($status == 'scheduled') return "<span class='vo-badge vo-cyan'>Scheduled</span>";
    if ($status == 'delivered') return "<span class='vo-badge vo-green'>Delivered</span>";
    if ($status == 'out_for_delivery') return "<span class='vo-badge vo-blue'>Out for Delivery</span>";
    if ($status == 'ready_for_pickup') return "<span class='vo-badge vo-cyan'>Ready for Pickup</span>";
    if ($status == 'preparing') return "<span class='vo-badge vo-cyan'>Preparing</span>";
    if ($status == 'cancelled' || $status == 'rejected') return "<span class='vo-badge vo-gray'>Cancelled</span>";
    if ($status == 'on_hold') return "<span class='vo-badge vo-yellow'>On Hold</span>";
    return "<span class='vo-badge vo-orange'>Pending</span>";
}

function paymentStatusBadge($status)
{
    $status = strtolower(trim((string)$status));
    if ($status == 'paid') return "<span class='vo-badge vo-green'>Paid</span>";
    if ($status == 'pending_verification') return "<span class='vo-badge vo-orange'>For Review</span>";
    if ($status == 'rejected') return "<span class='vo-badge vo-red'>Rejected</span>";
    if ($status == 'unpaid') return "<span class='vo-badge vo-gray'>Unpaid</span>";
    return "<span class='vo-badge vo-gray'>No Payment</span>";
}

function proofPath($proof)
{
    if (empty($proof)) return "";
    if (strpos($proof, "uploads/") === 0) return "../" . $proof;
    return "../uploads/" . $proof;
}

function safeCountQuery($conn, $sql) {
    $res = mysqli_query($conn, $sql);
    return $res ? intval(mysqli_fetch_assoc($res)['total'] ?? 0) : 0;
}
function safeSumQuery($conn, $sql) {
    $res = mysqli_query($conn, $sql);
    return $res ? floatval(mysqli_fetch_assoc($res)['total'] ?? 0) : 0;
}

$totalOrders = safeCountQuery($conn, "SELECT COUNT(*) AS total FROM orders");
$pendingOrders = safeCountQuery($conn, "SELECT COUNT(*) AS total FROM orders WHERE order_status = 'pending'");
$completedOrders = safeCountQuery($conn, "SELECT COUNT(*) AS total FROM orders WHERE order_status = 'completed'");
$paymentReview = safeCountQuery($conn, "SELECT COUNT(*) AS total FROM payments WHERE payment_status = 'pending_verification'");
$totalSales = safeSumQuery($conn, "SELECT COALESCE(SUM(total_amount), 0) AS total FROM orders WHERE order_status = 'completed'");

$ordersQuery = mysqli_query($conn, "
    SELECT 
        orders.*,
        farms.farm_name,
        farms.location AS farm_location,
        seller.name AS farmer_name,
        buyer.name AS buyer_name,
        payments.payment_method,
        payments.payment_status,
        payments.proof_of_payment,
        COALESCE(farm_stock.total_stock, 0) AS current_stock,
        schedules.schedule_date,
        schedules.schedule_time,
        schedules.schedule_type
    FROM orders
    INNER JOIN farms ON orders.farm_id = farms.farm_id
    INNER JOIN users AS seller ON farms.farmer_id = seller.user_id
    INNER JOIN users AS buyer ON orders.buyer_id = buyer.user_id
    LEFT JOIN payments ON orders.order_id = payments.order_id
    LEFT JOIN (
        SELECT farm_id, SUM(current_stock) AS total_stock
        FROM inventory
        GROUP BY farm_id
    ) AS farm_stock ON farms.farm_id = farm_stock.farm_id
    LEFT JOIN schedules ON orders.order_id = schedules.order_id
    ORDER BY farms.farm_name ASC, orders.order_date DESC, orders.order_id DESC
");

$farmGroups = [];
if ($ordersQuery) {
    while ($row = mysqli_fetch_assoc($ordersQuery)) {
        $farm_id = intval($row['farm_id']);
        $order_status = strtolower(trim((string)($row['order_status'] ?? 'pending')));
        $payment_status = strtolower(trim((string)($row['payment_status'] ?? 'unpaid')));
        $order_quantity_sacks = floatval($row['quantity'] ?? 0);
        $order_date_timestamp = !empty($row['order_date']) ? strtotime($row['order_date']) : 0;

        if ($order_quantity_sacks <= 0 && floatval($row['quantity_kg'] ?? 0) > 0) {
            $order_quantity_sacks = floatval($row['quantity_kg']);
        }
        $order_quantity_sacks = round($order_quantity_sacks, 2);

        if (!isset($farmGroups[$farm_id])) {
            $farmGroups[$farm_id] = [
                'farm_id' => $farm_id,
                'farm_name' => $row['farm_name'] ?? 'Unnamed Farm',
                'farm_location' => $row['farm_location'] ?? 'No location',
                'farmer_name' => $row['farmer_name'] ?? 'Unknown Seller',
                'current_stock' => floatval($row['current_stock'] ?? 0),
                'orders' => [],
                'order_count' => 0,
                'total_sacks' => 0,
                'completed_sales' => 0,
                'latest_order_time' => 0
            ];
        }

        $farmGroups[$farm_id]['orders'][] = $row;
        $farmGroups[$farm_id]['order_count']++;
        $farmGroups[$farm_id]['total_sacks'] += $order_quantity_sacks;

        if ($order_status == 'completed') {
            $farmGroups[$farm_id]['completed_sales'] += floatval($row['total_amount'] ?? 0);
        }

        if ($order_date_timestamp > $farmGroups[$farm_id]['latest_order_time']) {
            $farmGroups[$farm_id]['latest_order_time'] = $order_date_timestamp;
        }
    }
}

$farmGroups = array_values($farmGroups);
usort($farmGroups, function ($a, $b) {
    return $b['latest_order_time'] <=> $a['latest_order_time'];
});

include("../includes/header.php");
?>

<!-- Phosphor Icons for Aesthetic Look -->
<script src="https://unpkg.com/@phosphor-icons/web"></script>
<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@500;600;700;800&family=Inter:wght@400;500;600&display=swap" rel="stylesheet">

<style>
/* =====================================================
   VIEW ORDERS | PREMIUM CLEAN DESIGN
   ===================================================== */
.vo-page {
    max-width: 1200px;
    margin: 8px auto 40px;
    font-family: 'Inter', -apple-system, BlinkMacSystemFont, sans-serif;
    color: #1e293b;
    display: grid;
    gap: 20px;
}

/* Page Header */
.vo-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 16px;
    padding-bottom: 16px;
    border-bottom: 1px solid #e2e8f0;
}
.vo-header-left h1 {
    margin: 0;
    font-family: 'Plus Jakarta Sans', sans-serif;
    font-size: 26px;
    font-weight: 800;
    color: #2B6F9F;
    letter-spacing: -0.5px;
}
.vo-header-left p {
    margin: 6px 0 0;
    font-size: 14px;
    color: #64748b;
    font-weight: 500;
}
.vo-header-actions {
    display: flex;
    align-items: center;
    gap: 10px;
}

/* Buttons */
.vo-btn {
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
.vo-btn:hover { background: #f8fafc; color: #0f172a; }
.vo-btn-primary {
    background: #2B6F9F;
    border-color: #2B6F9F;
    color: #fff;
    box-shadow: 0 4px 10px rgba(43, 111, 159, 0.2);
}
.vo-btn-primary:hover { background: #1e567d; border-color: #1e567d; color: #fff; transform: translateY(-1px); }

/* Summary Grid */
.vo-summary-grid {
    display: grid;
    grid-template-columns: repeat(5, 1fr);
    gap: 16px;
}
.vo-stat {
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
    transition: all 0.2s;
}
.vo-stat-icon {
    width: 40px;
    height: 40px;
    border-radius: 10px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 20px;
    margin-bottom: 12px;
}
.vo-stat-label {
    font-size: 11px;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.5px;
    color: #64748b;
    margin-bottom: 6px;
}
.vo-stat-value {
    font-family: 'Plus Jakarta Sans', sans-serif;
    font-size: 24px;
    font-weight: 800;
    color: #0f172a;
    line-height: 1.2;
}
.vo-stat-value.highlight {
    color: #2B6F9F;
}

/* Toolbar & Filters */
.vo-toolbar {
    background: #fff;
    border: 1px solid #e2e8f0;
    border-radius: 16px;
    padding: 20px 24px;
    box-shadow: 0 4px 15px -3px rgba(0,0,0,0.03);
}
.vo-toolbar-top {
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 16px;
    margin-bottom: 20px;
}
.vo-toolbar-title {
    margin: 0;
    font-family: 'Plus Jakarta Sans', sans-serif;
    font-size: 18px;
    font-weight: 800;
    color: #0f172a;
}
.vo-search {
    position: relative;
    width: 280px;
}
.vo-search i {
    position: absolute;
    left: 14px;
    top: 50%;
    transform: translateY(-50%);
    color: #94a3b8;
    font-size: 16px;
}
.vo-search input {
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
.vo-search input:focus { border-color: #2B6F9F; background: #fff; box-shadow: 0 0 0 3px rgba(43, 111, 159, 0.1); }

.vo-filters {
    display: flex;
    flex-wrap: wrap;
    gap: 8px;
}
.vo-filter-btn {
    padding: 8px 16px;
    border: 1px solid #e2e8f0;
    border-radius: 99px;
    background: #fff;
    color: #475569;
    font-size: 13px;
    font-weight: 600;
    cursor: pointer;
    transition: all 0.2s;
}
.vo-filter-btn:hover { background: #f8fafc; border-color: #cbd5e1; }
.vo-filter-btn.active { background: #2B6F9F; border-color: #2B6F9F; color: #fff; box-shadow: 0 2px 8px rgba(43, 111, 159, 0.25); }

/* Accordion List */
.vo-list {
    display: grid;
    gap: 12px;
}

.vo-card {
    background: #fff;
    border: 1px solid #e2e8f0;
    border-radius: 16px;
    box-shadow: 0 2px 10px rgba(0,0,0,0.02);
    overflow: hidden;
    transition: all 0.2s;
}
.vo-card.hidden { display: none !important; }
.vo-card.open { border-color: #cbd5e1; box-shadow: 0 8px 25px -5px rgba(0,0,0,0.05); }

.vo-card-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    padding: 20px 24px;
    cursor: pointer;
    background: #fff;
    border: none;
    width: 100%;
    text-align: left;
    transition: background 0.2s;
    gap: 16px;
}
.vo-card-header:hover { background: #f8fafc; }

.vo-farm-info {
    flex: 1;
    min-width: 0;
}
.vo-farm-name {
    margin: 0 0 6px;
    font-family: 'Plus Jakarta Sans', sans-serif;
    font-size: 17px;
    font-weight: 800;
    color: #0f172a;
}
.vo-farm-meta {
    display: flex;
    flex-wrap: wrap;
    gap: 16px;
    font-size: 13px;
    color: #64748b;
    font-weight: 500;
}
.vo-farm-meta span { display: flex; align-items: center; gap: 6px; }
.vo-farm-meta i { color: #94a3b8; font-size: 15px; }

/* Header Stats */
.vo-header-stats {
    display: flex;
    align-items: center;
    gap: 24px;
    flex-shrink: 0;
}
.vo-h-stat {
    display: flex;
    flex-direction: column;
    align-items: center;
    text-align: center;
}
.vo-h-stat-label {
    font-size: 10px;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.5px;
    color: #94a3b8;
    margin-bottom: 2px;
}
.vo-h-stat-value {
    font-family: 'Plus Jakarta Sans', sans-serif;
    font-size: 14px;
    font-weight: 800;
    color: #0f172a;
}
.vo-h-stat-value.blue { color: #2B6F9F; }

/* Chevron Toggle */
.vo-chevron {
    display: flex;
    align-items: center;
    justify-content: center;
    width: 36px;
    height: 36px;
    border-radius: 50%;
    background: #f1f5f9;
    color: #64748b;
    transition: all 0.3s ease;
    flex-shrink: 0;
}
.vo-card.open .vo-chevron {
    transform: rotate(180deg);
    background: #2B6F9F;
    color: #fff;
}

/* Expanded Content */
.vo-body {
    display: none;
    border-top: 1px solid #f1f5f9;
    background: #fff;
}
.vo-card.open .vo-body {
    display: block;
}

/* Table Styles */
.vo-table-wrap {
    overflow-x: auto;
}
.vo-table {
    width: 100%;
    border-collapse: collapse;
    min-width: 900px;
}
.vo-table th {
    background: #f8fafc;
    color: #64748b;
    font-size: 11px;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.5px;
    padding: 14px 24px;
    border-bottom: 1px solid #e2e8f0;
    text-align: left;
    white-space: nowrap;
}
.vo-table td {
    padding: 16px 24px;
    vertical-align: middle;
    font-size: 13px;
    border-bottom: 1px solid #f1f5f9;
    color: #1e293b;
    font-weight: 500;
}
.vo-table tbody tr:hover { background: #f8fafc; }
.vo-table tbody tr:last-child td { border-bottom: none; }
.vo-table th:nth-child(1), .vo-table td:nth-child(1) { width: 12%; text-align: left; }
.vo-table th:nth-child(2), .vo-table td:nth-child(2) { width: 18%; text-align: left; }
.vo-table th:nth-child(3), .vo-table td:nth-child(3) { width: 10%; text-align: center; }
.vo-table th:nth-child(4), .vo-table td:nth-child(4) { width: 12%; text-align: right; }
.vo-table th:nth-child(5), .vo-table td:nth-child(5) { width: 12%; text-align: center; }
.vo-table th:nth-child(6), .vo-table td:nth-child(6) { width: 12%; text-align: center; }
.vo-table th:nth-child(7), .vo-table td:nth-child(7) { width: 14%; text-align: center; }
.vo-table th:nth-child(8), .vo-table td:nth-child(8) { width: 10%; text-align: center; }

/* FIX: Hide table rows when filtered out */
.vo-record-row.hidden {
    display: none !important;
}

/* Badges */
.vo-badge {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    padding: 5px 10px;
    border-radius: 99px;
    font-size: 11px;
    font-weight: 700;
    line-height: 1;
    white-space: nowrap;
}
.vo-green { background: #ecfdf5; color: #059669; }
.vo-blue { background: #eff6ff; color: #2563eb; }
.vo-cyan { background: #ecfeff; color: #0891b2; }
.vo-orange { background: #fff7ed; color: #ea580c; }
.vo-yellow { background: #fefce8; color: #ca8a04; }
.vo-red { background: #fef2f2; color: #dc2626; }
.vo-gray { background: #f1f5f9; color: #475569; }

.vo-empty {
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
.vo-empty i {
    font-size: 40px;
    color: #cbd5e1;
    margin-bottom: 12px;
}
.vo-empty h3 {
    margin: 0 0 8px;
    font-size: 18px;
    color: #0f172a;
    font-weight: 800;
}

/* Responsive */
@media (max-width: 1024px) {
    .vo-summary-grid { grid-template-columns: repeat(3, 1fr); }
    .vo-header-stats { gap: 16px; }
    .vo-card-header { flex-direction: column; align-items: flex-start; }
    .vo-header-stats { width: 100%; justify-content: space-between; margin-top: 12px; }
    .vo-chevron { position: absolute; right: 24px; top: 24px; }
}
@media (max-width: 768px) {
    .vo-page { padding: 0 16px; }
    .vo-header { flex-direction: column; align-items: flex-start; }
    .vo-summary-grid { grid-template-columns: repeat(2, 1fr); }
    .vo-toolbar-top { flex-direction: column; align-items: flex-start; }
    .vo-search { width: 100%; }
    .vo-h-stat { flex: 1; }
}
</style>

<div class="vo-page">
    
    <header class="vo-header">
        <div class="vo-header-left">
            <h1>View Orders</h1>
            <p>Monitor and track all orders across the platform.</p>
        </div>
        <div class="vo-header-actions">
            <a href="home.php" class="vo-btn">
                <i class="ph ph-arrow-left"></i> Back
            </a>
        </div>
    </header>

    <!-- SUMMARY STATS (Dynamic via JS) -->
    <div class="vo-summary-grid">
        <div class="vo-stat">
            <div class="vo-stat-icon" style="background:#eff6ff; color:#2563eb;"><i class="ph ph-receipt"></i></div>
            <div class="vo-stat-label">Total Orders</div>
            <div class="vo-stat-value" id="top-stat-total"><?php echo $totalOrders; ?></div>
        </div>
        <div class="vo-stat">
            <div class="vo-stat-icon" style="background:#fff7ed; color:#ea580c;"><i class="ph ph-hourglass"></i></div>
            <div class="vo-stat-label">Pending</div>
            <div class="vo-stat-value <?php echo $pendingOrders > 0 ? 'highlight' : ''; ?>" id="top-stat-pending"><?php echo $pendingOrders; ?></div>
        </div>
        <div class="vo-stat">
            <div class="vo-stat-icon" style="background:#fff7ed; color:#ea580c;"><i class="ph ph-credit-card"></i></div>
            <div class="vo-stat-label">Review</div>
            <div class="vo-stat-value <?php echo $paymentReview > 0 ? 'highlight' : ''; ?>" id="top-stat-review"><?php echo $paymentReview; ?></div>
        </div>
        <div class="vo-stat">
            <div class="vo-stat-icon" style="background:#ecfdf5; color:#059669;"><i class="ph ph-check-circle"></i></div>
            <div class="vo-stat-label">Completed</div>
            <div class="vo-stat-value" id="top-stat-completed"><?php echo $completedOrders; ?></div>
        </div>
        <div class="vo-stat">
            <div class="vo-stat-icon" style="background:#eff6ff; color:#2563eb;"><i class="ph ph-currency-circle-dollar"></i></div>
            <div class="vo-stat-label">Sales</div>
            <div class="vo-stat-value highlight" id="top-stat-sales"><?php echo moneyFormat($totalSales); ?></div>
        </div>
    </div>

    <!-- TOOLBAR -->
    <div class="vo-toolbar">
        <div class="vo-toolbar-top">
            <h2 class="vo-toolbar-title">Farms</h2>
            <div class="vo-search">
                <i class="ph ph-magnifying-glass"></i>
                <input type="text" id="adminOrderSearch" placeholder="Search farm or record...">
            </div>
        </div>

        <div class="vo-filters">
            <button type="button" class="vo-filter-btn active" data-filter="all">All</button>
            <button type="button" class="vo-filter-btn" data-filter="pending">Pending</button>
            <button type="button" class="vo-filter-btn" data-filter="confirmed">Confirmed</button>
            <button type="button" class="vo-filter-btn" data-filter="scheduled">Scheduled</button>
            <button type="button" class="vo-filter-btn" data-filter="completed">Completed</button>
            <button type="button" class="vo-filter-btn" data-filter="cancelled">Cancelled</button>
            <button type="button" class="vo-filter-btn" data-filter="rejected">Rejected</button>
            <button type="button" class="vo-filter-btn" data-filter="payment_review">Payment Review</button>
        </div>
    </div>

    <div id="adminOrderNoResults" class="vo-empty" style="display:none;">
        <i class="ph ph-magnifying-glass"></i>
        <h3>No matching records found</h3>
        <p>Try a different search term or filter.</p>
    </div>

    <?php if (!empty($farmGroups)) { ?>
        <div class="vo-list" id="farmGroupList">
            <?php foreach ($farmGroups as $group) { ?>
                <?php
                $farmSearchText = strtolower(
                    ($group['farm_name'] ?? '') . ' ' .
                    ($group['farm_location'] ?? '') . ' ' .
                    ($group['farmer_name'] ?? '') . ' sack'
                );
                ?>
                <div class="vo-card" data-farm-search="<?php echo htmlspecialchars($farmSearchText); ?>">
                    
                    <button type="button" class="vo-card-header" aria-expanded="false">
                        <!-- Left Side -->
                        <div class="vo-farm-info">
                            <h3 class="vo-farm-name"><?php echo htmlspecialchars($group['farm_name']); ?></h3>
                            <div class="vo-farm-meta">
                                <span><i class="ph ph-map-pin"></i> <?php echo htmlspecialchars($group['farm_location']); ?></span>
                                <span><i class="ph ph-user"></i> <?php echo htmlspecialchars($group['farmer_name']); ?></span>
                            </div>
                        </div>

                        <!-- Right Side Stats -->
                        <div class="vo-header-stats">
                            <div class="vo-h-stat">
                                <span class="vo-h-stat-label">Records</span>
                                <span class="vo-h-stat-value farm-records"><?php echo intval($group['order_count']); ?></span>
                            </div>
                            <div class="vo-h-stat">
                                <span class="vo-h-stat-label">Stock</span>
                                <span class="vo-h-stat-value"><?php echo formatNumber($group['current_stock']); ?></span>
                            </div>
                            <div class="vo-h-stat">
                                <span class="vo-h-stat-label">Sacks</span>
                                <span class="vo-h-stat-value farm-sacks"><?php echo formatNumber($group['total_sacks']); ?></span>
                            </div>
                            <div class="vo-h-stat">
                                <span class="vo-h-stat-label">Sales</span>
                                <span class="vo-h-stat-value blue farm-sales"><?php echo moneyFormat($group['completed_sales']); ?></span>
                            </div>
                            <div class="vo-chevron">
                                <i class="ph ph-caret-down"></i>
                            </div>
                        </div>
                    </button>

                    <!-- Expanded Table -->
                    <div class="vo-body">
                        <div class="vo-table-wrap">
                            <table class="vo-table">
                                <thead>
                                    <tr>
                                        <th>Order ID</th>
                                        <th>Buyer</th>
                                        <th>Sacks</th>
                                        <th>Amount</th>
                                        <th>Fulfillment</th>
                                        <th>Status</th>
                                        <th>Payment</th>
                                        <th>Proof</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($group['orders'] as $order) { ?>
                                        <?php
                                        $order_id = intval($order['order_id']);
                                        $order_quantity_sacks = floatval($order['quantity'] ?? 0);
                                        if ($order_quantity_sacks <= 0 && floatval($order['quantity_kg'] ?? 0) > 0) {
                                            $order_quantity_sacks = floatval($order['quantity_kg']);
                                        }
                                        $order_quantity_sacks = round($order_quantity_sacks, 2);
                                        $order_status = strtolower(trim((string)($order['order_status'] ?? 'pending')));
                                        $payment_status = strtolower(trim((string)($order['payment_status'] ?? 'unpaid')));
                                        $payment_method = paymentLabel($order['payment_method'] ?? '');
                                        $fulfillment = fulfillmentLabel($order['fulfillment_type'] ?? '');
                                        $proof_link = proofPath($order['proof_of_payment'] ?? '');
                                        $payment_filter = ($payment_status == 'pending_verification') ? 'payment_review' : $payment_status;
                                        
                                        $is_completed_sale = ($order_status == 'completed') ? floatval($order['total_amount']) : 0;

                                        $recordSearchText = strtolower(
                                            $order_id . ' ' . ($group['farm_name'] ?? '') . ' ' . ($group['farm_location'] ?? '') . ' ' .
                                            ($group['farmer_name'] ?? '') . ' ' . ($order['buyer_name'] ?? '') . ' ' .
                                            $order_status . ' ' . $payment_status . ' ' . $payment_method . ' ' . $fulfillment . ' sack'
                                        );
                                        ?>
                                        <tr class="vo-record-row" 
                                            data-status="<?php echo htmlspecialchars($order_status); ?>" 
                                            data-payment="<?php echo htmlspecialchars($payment_filter); ?>" 
                                            data-search="<?php echo htmlspecialchars($recordSearchText); ?>"
                                            data-sacks="<?php echo $order_quantity_sacks; ?>"
                                            data-amount="<?php echo $order['total_amount']; ?>"
                                            data-completed-sale="<?php echo $is_completed_sale; ?>">
                                            <td><strong>ORD-<?php echo str_pad($order_id, 5, "0", STR_PAD_LEFT); ?></strong></td>
                                            <td><?php echo htmlspecialchars($order['buyer_name']); ?></td>
                                            <td><?php echo formatNumber($order_quantity_sacks); ?></td>
                                            <td><strong><?php echo moneyFormat($order['total_amount']); ?></strong></td>
                                            <td><?php echo htmlspecialchars($fulfillment); ?></td>
                                            <td><?php echo orderStatusBadge($order_status); ?></td>
                                            <td>
                                                <?php echo paymentStatusBadge($payment_status); ?>
                                                <span style="display:block; font-size:11.5px; color:#64748b; margin-top:4px; font-weight:600;"><?php echo htmlspecialchars($payment_method); ?></span>
                                            </td>
                                            <td>
                                                <?php if (!empty($proof_link)) { ?>
                                                    <a href="<?php echo htmlspecialchars($proof_link); ?>" target="_blank" class="vo-btn" style="height:28px; padding:0 10px; font-size:11px; color:#2B6F9F;">View</a>
                                                <?php } else { ?>
                                                    <span style="color:#94a3b8; font-style:italic; font-size:12px;">None</span>
                                                <?php } ?>
                                            </td>
                                        </tr>
                                    <?php } ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            <?php } ?>
        </div>
    <?php } else { ?>
        <div class="vo-empty">
            <i class="ph ph-receipt"></i>
            <h3>No orders found</h3>
            <p>When buyers place orders, they will appear here.</p>
        </div>
    <?php } ?>

</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const searchInput = document.getElementById('adminOrderSearch');
    const filterButtons = document.querySelectorAll('.vo-filter-btn');
    const farmGroups = document.querySelectorAll('.vo-card');
    const noResults = document.getElementById('adminOrderNoResults');
    const farmGroupList = document.getElementById('farmGroupList');
    let activeFilter = 'all';

    function setFarmOpen(farmGroup, isOpen) {
        const toggleButton = farmGroup.querySelector('.vo-card-header');
        if (isOpen) {
            farmGroup.classList.add('open');
            if (toggleButton) toggleButton.setAttribute('aria-expanded', 'true');
        } else {
            farmGroup.classList.remove('open');
            if (toggleButton) toggleButton.setAttribute('aria-expanded', 'false');
        }
    }

    document.querySelectorAll('.vo-card-header').forEach(function (button) {
        button.addEventListener('click', function () {
            const farmGroup = this.closest('.vo-card');
            const isOpen = farmGroup.classList.contains('open');
            setFarmOpen(farmGroup, !isOpen);
        });
    });

    function formatMoneyJS(amount) {
        return '₱' + parseFloat(amount).toLocaleString('en-US', {minimumFractionDigits: 2, maximumFractionDigits: 2});
    }

    function applyFilters() {
        const keyword = searchInput ? searchInput.value.toLowerCase().trim() : '';
        const isFiltered = keyword !== '' || activeFilter !== 'all';
        let visibleFarmCount = 0;

        // Top Stats Variables
        let topTotal = 0;
        let topPending = 0;
        let topReview = 0;
        let topCompleted = 0;
        let topSales = 0;

        farmGroups.forEach(function (farmGroup) {
            const farmSearch = (farmGroup.getAttribute('data-farm-search') || '').toLowerCase();
            const farmMatchesSearch = keyword === '' || farmSearch.includes(keyword);
            const rows = farmGroup.querySelectorAll('.vo-record-row');
            
            let visibleRowCount = 0;
            let farmSacksSum = 0;
            let farmSalesSum = 0;

            rows.forEach(function (row) {
                const rowSearch = (row.getAttribute('data-search') || '').toLowerCase();
                const status = row.getAttribute('data-status') || '';
                const payment = row.getAttribute('data-payment') || '';
                const matchesSearch = keyword === '' || farmMatchesSearch || rowSearch.includes(keyword);
                
                let matchesFilter = true;
                if (activeFilter !== 'all') {
                    if (activeFilter === 'payment_review') {
                        matchesFilter = payment === 'payment_review';
                    } else {
                        matchesFilter = status === activeFilter;
                    }
                }

                if (matchesSearch && matchesFilter) {
                    row.classList.remove('hidden');
                    visibleRowCount++;
                    
                    // Add to farm header sums
                    farmSacksSum += parseFloat(row.getAttribute('data-sacks') || 0);
                    farmSalesSum += parseFloat(row.getAttribute('data-completed-sale') || 0);

                    // Add to top stats
                    topTotal++;
                    if (status === 'pending') topPending++;
                    if (status === 'completed') topCompleted++;
                    if (status === 'completed') topSales += parseFloat(row.getAttribute('data-amount') || 0);
                    if (payment === 'pending_verification') topReview++;
                } else {
                    row.classList.add('hidden');
                }
            });

            // Update farm header stats based on filtered rows
            if (visibleRowCount > 0) {
                const recEl = farmGroup.querySelector('.farm-records');
                const sackEl = farmGroup.querySelector('.farm-sacks');
                const saleEl = farmGroup.querySelector('.farm-sales');
                
                if (recEl) recEl.textContent = visibleRowCount;
                if (sackEl) sackEl.textContent = farmSacksSum.toFixed(2).replace(/\.00$/, '');
                if (saleEl) saleEl.textContent = formatMoneyJS(farmSalesSum);
            }

            if (visibleRowCount > 0) {
                farmGroup.classList.remove('hidden');
                visibleFarmCount++;
                if (isFiltered) setFarmOpen(farmGroup, true);
            } else {
                farmGroup.classList.add('hidden');
            }
        });

        // Update the top stats cards
        document.getElementById('top-stat-total').textContent = topTotal;
        document.getElementById('top-stat-pending').textContent = topPending;
        document.getElementById('top-stat-review').textContent = topReview;
        document.getElementById('top-stat-completed').textContent = topCompleted;
        document.getElementById('top-stat-sales').textContent = formatMoneyJS(topSales);

        if (isFiltered && visibleFarmCount === 0) {
            if (noResults) noResults.style.display = 'flex';
            if (farmGroupList) farmGroupList.style.display = 'none';
        } else {
            if (noResults) noResults.style.display = 'none';
            if (farmGroupList) farmGroupList.style.display = 'grid';
        }
    }

    if (searchInput) searchInput.addEventListener('input', applyFilters);

    filterButtons.forEach(function (button) {
        button.addEventListener('click', function () {
            filterButtons.forEach(function (btn) { btn.classList.remove('active'); });
            this.classList.add('active');
            activeFilter = this.getAttribute('data-filter') || 'all';
            applyFilters();
        });
    });
});
</script>

<?php include("../includes/footer.php"); ?>