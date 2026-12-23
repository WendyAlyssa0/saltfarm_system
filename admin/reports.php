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
    if ($value == '') return "None";
    return ucwords(str_replace("_", " ", $value));
}

function availabilityBadge($status)
{
    if ($status == 'available') {
        return "<span class='rp-badge rp-green'><span class='dot'></span> Available</span>";
    }
    return "<span class='rp-badge rp-gray'><span class='dot'></span> Not Available</span>";
}

function safeCountQuery($conn, $sql)
{
    $result = mysqli_query($conn, $sql);
    if (!$result) return 0;
    $row = mysqli_fetch_assoc($result);
    return intval($row['total'] ?? 0);
}

function safeSumQuery($conn, $sql)
{
    $result = mysqli_query($conn, $sql);
    if (!$result) return 0;
    $row = mysqli_fetch_assoc($result);
    return floatval($row['total'] ?? 0);
}

$totalUsers = safeCountQuery($conn, "SELECT COUNT(*) AS total FROM users WHERE role = 'user'");
$totalFarms = safeCountQuery($conn, "SELECT COUNT(*) AS total FROM farms");
$availableFarms = safeCountQuery($conn, "SELECT COUNT(*) AS total FROM farms WHERE availability_status = 'available'");
$totalOrders = safeCountQuery($conn, "SELECT COUNT(*) AS total FROM orders");
$pendingOrders = safeCountQuery($conn, "SELECT COUNT(*) AS total FROM orders WHERE order_status = 'pending'");
$completedOrders = safeCountQuery($conn, "SELECT COUNT(*) AS total FROM orders WHERE order_status = 'completed'");
$cancelledRejectedOrders = safeCountQuery($conn, "SELECT COUNT(*) AS total FROM orders WHERE order_status IN ('cancelled', 'rejected')");
$paymentReview = safeCountQuery($conn, "SELECT COUNT(*) AS total FROM payments WHERE payment_status = 'pending_verification'");
$totalSales = safeSumQuery($conn, "SELECT COALESCE(SUM(total_amount), 0) AS total FROM orders WHERE order_status = 'completed'");
$totalSoldSacks = safeSumQuery($conn, "SELECT COALESCE(SUM(CASE WHEN quantity IS NOT NULL AND quantity > 0 THEN quantity WHEN quantity_kg IS NOT NULL AND quantity_kg > 0 THEN quantity_kg ELSE 0 END), 0) AS total FROM orders WHERE order_status = 'completed'");
$totalStockSacks = safeSumQuery($conn, "SELECT COALESCE(SUM(current_stock), 0) AS total FROM inventory");
$averageOrderValue = $completedOrders > 0 ? ($totalSales / $completedOrders) : 0;

// Chart Data
$salesLabels = [];
$salesData = [];
$orderData = [];

for ($i = 5; $i >= 0; $i--) {
    $monthKey = date("Y-m", strtotime("-$i months"));
    $monthLabel = date("M", strtotime("-$i months"));
    $salesLabels[$monthKey] = $monthLabel;
    $salesData[$monthKey] = 0;
    $orderData[$monthKey] = 0;
}

$startMonth = date("Y-m-01", strtotime("-5 months"));

$monthlyQuery = mysqli_query($conn, "
    SELECT
        DATE_FORMAT(order_date, '%Y-%m') AS month_key,
        COUNT(*) AS total_orders,
        COALESCE(SUM(CASE WHEN order_status = 'completed' THEN total_amount ELSE 0 END), 0) AS total_sales
    FROM orders
    WHERE order_date >= '$startMonth'
    GROUP BY DATE_FORMAT(order_date, '%Y-%m')
    ORDER BY month_key ASC
");

if ($monthlyQuery) {
    while ($row = mysqli_fetch_assoc($monthlyQuery)) {
        $monthKey = $row['month_key'];
        if (isset($salesData[$monthKey])) {
            $salesData[$monthKey] = floatval($row['total_sales']);
            $orderData[$monthKey] = intval($row['total_orders']);
        }
    }
}

// Payment Summary Data
$paymentRows = [];
$paymentQuery = mysqli_query($conn, "
    SELECT payment_status, COUNT(*) AS total_count, COALESCE(SUM(amount), 0) AS total_amount
    FROM payments
    GROUP BY payment_status
    ORDER BY total_count DESC
");
if ($paymentQuery) {
    while ($row = mysqli_fetch_assoc($paymentQuery)) {
        $paymentRows[] = $row;
    }
}

// Sack Summary Data
$quantityRows = [];
$quantityQuery = mysqli_query($conn, "
    SELECT COUNT(*) AS total_orders, COALESCE(SUM(CASE WHEN quantity IS NOT NULL AND quantity > 0 THEN quantity WHEN quantity_kg IS NOT NULL AND quantity_kg > 0 THEN quantity_kg ELSE 0 END), 0) AS total_sacks, COALESCE(SUM(total_amount), 0) AS total_amount
    FROM orders
");
if ($quantityQuery) {
    while ($row = mysqli_fetch_assoc($quantityQuery)) {
        $quantityRows[] = $row;
    }
}

// Farm Performance Data
$farmRows = [];
$farmReportQuery = mysqli_query($conn, "
    SELECT
        farms.farm_id, farms.farm_name, farms.location, farms.availability_status,
        farmer.name AS farmer_name,
        COALESCE(farm_stock.total_stock, 0) AS current_stock,
        COUNT(orders.order_id) AS total_orders,
        COALESCE(SUM(CASE WHEN orders.order_status = 'completed' THEN 1 ELSE 0 END), 0) AS completed_orders,
        COALESCE(SUM(CASE WHEN orders.order_status = 'completed' THEN orders.total_amount ELSE 0 END), 0) AS completed_sales,
        COALESCE(SUM(CASE WHEN orders.order_status = 'completed' THEN CASE WHEN orders.quantity IS NOT NULL AND orders.quantity > 0 THEN orders.quantity WHEN orders.quantity_kg IS NOT NULL AND orders.quantity_kg > 0 THEN orders.quantity_kg ELSE 0 END ELSE 0 END), 0) AS sold_sacks
    FROM farms
    INNER JOIN users AS farmer ON farms.farmer_id = farmer.user_id
    LEFT JOIN (SELECT farm_id, SUM(current_stock) AS total_stock FROM inventory GROUP BY farm_id) AS farm_stock ON farms.farm_id = farm_stock.farm_id
    LEFT JOIN orders ON farms.farm_id = orders.farm_id
    GROUP BY farms.farm_id
    ORDER BY completed_sales DESC, total_orders DESC, farms.farm_name ASC
");
if ($farmReportQuery) {
    while ($row = mysqli_fetch_assoc($farmReportQuery)) {
        $farmRows[] = $row;
    }
}

include("../includes/header.php");
?>

<!-- Phosphor Icons for Aesthetic Look -->
<script src="https://unpkg.com/@phosphor-icons/web"></script>
<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@500;600;700;800&family=Inter:wght@400;500;600&display=swap" rel="stylesheet">

<style>
/* =====================================================
   REPORTS DASHBOARD | PREMIUM CLEAN DESIGN
   ===================================================== */
.rp-page {
    max-width: 1250px;
    margin: 8px auto 40px;
    font-family: 'Inter', -apple-system, BlinkMacSystemFont, sans-serif;
    color: #1e293b;
    display: grid;
    gap: 20px;
}

/* Page Header */
.rp-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 16px;
    padding-bottom: 16px;
    border-bottom: 1px solid #e2e8f0;
}
.rp-header-left h1 {
    margin: 0;
    font-family: 'Plus Jakarta Sans', sans-serif;
    font-size: 26px;
    font-weight: 800;
    color: #2B6F9F;
    letter-spacing: -0.5px;
}
.rp-header-left p {
    margin: 6px 0 0;
    font-size: 14px;
    color: #64748b;
    font-weight: 500;
}
.rp-header-actions {
    display: flex;
    align-items: center;
    gap: 10px;
}

/* Buttons */
.rp-btn {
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
.rp-btn:hover { background: #f8fafc; color: #0f172a; }
.rp-btn-primary {
    background: #2B6F9F;
    border-color: #2B6F9F;
    color: #fff;
    box-shadow: 0 4px 10px rgba(43, 111, 159, 0.2);
}
.rp-btn-primary:hover { background: #1e567d; border-color: #1e567d; color: #fff; transform: translateY(-1px); }
.rp-btn i { font-size: 16px; }

/* Summary Grid */
.rp-summary-grid {
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    gap: 16px;
}
.rp-stat {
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
.rp-stat-icon {
    width: 40px;
    height: 40px;
    border-radius: 10px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 20px;
    margin-bottom: 12px;
}
.rp-stat-label {
    font-size: 11px;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.5px;
    color: #64748b;
    margin-bottom: 6px;
}
.rp-stat-value {
    font-family: 'Plus Jakarta Sans', sans-serif;
    font-size: 24px;
    font-weight: 800;
    color: #0f172a;
    line-height: 1.2;
}
.rp-stat-sub {
    font-size: 12.5px;
    color: #94a3b8;
    font-weight: 500;
    margin-top: 6px;
}

/* Panels */
.rp-panel {
    background: #fff;
    border: 1px solid #e2e8f0;
    border-radius: 16px;
    box-shadow: 0 4px 15px -3px rgba(0,0,0,0.03);
    overflow: hidden;
}
.rp-panel-header {
    padding: 20px 24px;
    border-bottom: 1px solid #f1f5f9;
    display: flex;
    justify-content: space-between;
    align-items: center;
}
.rp-panel-title {
    margin: 0;
    font-family: 'Plus Jakarta Sans', sans-serif;
    font-size: 18px;
    font-weight: 800;
    color: #0f172a;
}
.rp-panel-subtitle {
    margin: 4px 0 0;
    font-size: 13px;
    color: #64748b;
    font-weight: 500;
}
.rp-panel-badge {
    background: #ecfdf5;
    color: #059669;
    padding: 6px 12px;
    border-radius: 99px;
    font-size: 13px;
    font-weight: 700;
}

/* Chart */
.rp-chart-box {
    height: 340px;
    padding: 24px;
    position: relative;
}

/* Split Grid Layout */
.rp-split-grid {
    display: grid;
    grid-template-columns: repeat(2, 1fr);
    gap: 20px;
}

/* Progress List */
.rp-progress-list {
    padding: 0;
    margin: 0;
    list-style: none;
}
.rp-progress-item {
    padding: 20px 24px;
    border-bottom: 1px solid #f1f5f9;
}
.rp-progress-item:last-child {
    border-bottom: none;
}
.rp-progress-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 10px;
}
.rp-progress-title {
    font-size: 14px;
    font-weight: 700;
    color: #0f172a;
}
.rp-progress-amount {
    font-family: 'Plus Jakarta Sans', sans-serif;
    font-size: 15px;
    font-weight: 800;
    color: #2B6F9F;
}
.rp-progress-track {
    width: 100%;
    height: 8px;
    background: #f1f5f9;
    border-radius: 99px;
    overflow: hidden;
    position: relative;
}
.rp-progress-fill {
    height: 100%;
    border-radius: 99px;
    transition: width 1s ease-in-out;
}
.rp-progress-sub {
    margin-top: 6px;
    font-size: 12px;
    color: #64748b;
    font-weight: 500;
    display: flex;
    justify-content: space-between;
}

/* Table Toolbar */
.rp-table-toolbar {
    padding: 20px 24px;
    display: flex;
    justify-content: space-between;
    align-items: center;
    border-bottom: 1px solid #f1f5f9;
    flex-wrap: wrap;
    gap: 16px;
}
.rp-search {
    position: relative;
    width: 280px;
}
.rp-search i {
    position: absolute;
    left: 14px;
    top: 50%;
    transform: translateY(-50%);
    color: #94a3b8;
    font-size: 16px;
}
.rp-search input {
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
.rp-search input:focus { border-color: #2B6F9F; background: #fff; box-shadow: 0 0 0 3px rgba(43, 111, 159, 0.1); }

/* Table */
.rp-table-wrap {
    overflow-x: auto;
}
.rp-table {
    width: 100%;
    min-width: 900px;
    border-collapse: collapse;
    table-layout: fixed;
}
.rp-table th {
    background: #f8fafc;
    color: #64748b;
    font-size: 11px;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.5px;
    padding: 16px 24px;
    border-bottom: 1px solid #e2e8f0;
    text-align: left;
}
.rp-table td {
    padding: 16px 24px;
    font-size: 13.5px;
    border-bottom: 1px solid #f1f5f9;
    vertical-align: middle;
    color: #1e293b;
    font-weight: 500;
}
.rp-table tr:hover { background: #f8fafc; }
.rp-table tr:last-child td { border-bottom: none; }

/* Alignments */
.rp-table th:nth-child(1), .rp-table td:nth-child(1) { width: 22%; }
.rp-table th:nth-child(2), .rp-table td:nth-child(2) { width: 18%; }
.rp-table th:nth-child(3), .rp-table td:nth-child(3) { width: 12%; text-align: center; }
.rp-table th:nth-child(4), .rp-table td:nth-child(4) { width: 12%; text-align: center; }
.rp-table th:nth-child(5), .rp-table td:nth-child(5) { width: 12%; text-align: center; }
.rp-table th:nth-child(6), .rp-table td:nth-child(6) { width: 12%; text-align: right; }
.rp-table th:nth-child(7), .rp-table td:nth-child(7) { width: 12%; text-align: center; }

/* Avatars */
.rp-avatar-group {
    display: flex;
    align-items: center;
    gap: 12px;
}
.rp-avatar {
    width: 36px;
    height: 36px;
    border-radius: 50%;
    background: #eff6ff;
    color: #2B6F9F;
    display: flex;
    align-items: center;
    justify-content: center;
    font-weight: 700;
    font-size: 13px;
    flex-shrink: 0;
}

/* Badges */
.rp-badge {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 6px 12px;
    border-radius: 99px;
    font-size: 11.5px;
    font-weight: 700;
    line-height: 1;
    white-space: nowrap;
}
.rp-badge .dot {
    width: 6px;
    height: 6px;
    border-radius: 50%;
}
.rp-green { background: #ecfdf5; color: #059669; }
.rp-green .dot { background: #059669; }
.rp-gray { background: #f1f5f9; color: #475569; }
.rp-gray .dot { background: #475569; }

/* Empty State */
.rp-empty {
    padding: 40px;
    text-align: center;
    color: #64748b;
    font-size: 14px;
}

/* Responsive */
@media (max-width: 1024px) {
    .rp-summary-grid { grid-template-columns: repeat(2, 1fr); }
    .rp-split-grid { grid-template-columns: 1fr; }
}
@media (max-width: 768px) {
    .rp-page { padding: 0 16px; }
    .rp-header { flex-direction: column; align-items: flex-start; }
    .rp-search { width: 100%; }
    .rp-table-toolbar { flex-direction: column; align-items: flex-start; }
}

/* =====================================================
   FIX FOR PRINT REPORT
   ===================================================== */
@media print {
    /* Reset page margins and background */
    @page { 
        size: portrait; 
        margin: 10mm; 
    }
    body { 
        background: #fff !important; 
        color: #000 !important;
        font-size: 11px !important;
    }
    
    /* Hide sidebars, topbars, and buttons */
    .sidebar, .topbar, .rp-header-actions, .rp-search, .rp-table-toolbar .rp-panel-subtitle {
        display: none !important;
    }
    
    /* Expand main content to full width */
    .main-content, .content-area, .rp-page { 
        margin: 0 !important; 
        padding: 0 !important; 
        width: 100% !important; 
        max-width: 100% !important; 
        box-shadow: none !important;
        display: block !important;
    }

    /* Compact Header */
    .rp-header { 
        border-bottom: 2px solid #000 !important; 
        padding-bottom: 8px !important; 
        margin-bottom: 15px !important;
    }
    .rp-header-left h1 { font-size: 20px !important; color: #000 !important; }
    .rp-header-left p { font-size: 12px !important; margin-top: 2px !important; }

    /* KPI Cards - Fit 4 in a row, shrink padding */
    .rp-summary-grid {
        display: grid !important;
        grid-template-columns: repeat(4, 1fr) !important;
        gap: 8px !important;
        margin-bottom: 15px !important;
    }
    .rp-stat {
        padding: 10px !important;
        border: 1px solid #ccc !important;
        box-shadow: none !important;
        border-radius: 6px !important;
    }
    .rp-stat-icon { display: none !important; } /* Hide icons to save space */
    .rp-stat-label { font-size: 9px !important; margin-bottom: 2px !important; color: #555 !important; }
    .rp-stat-value { font-size: 16px !important; color: #000 !important; }
    .rp-stat-sub { font-size: 10px !important; color: #666 !important; margin-top: 2px !important; }

    /* Chart - Shrink height drastically */
    .rp-chart-box { height: 180px !important; padding: 10px 0 !important; }
    
    /* Panels & Lists */
    .rp-panel { 
        border: 1px solid #ccc !important; 
        box-shadow: none !important; 
        margin-bottom: 15px !important; 
        page-break-inside: avoid; 
        border-radius: 6px !important;
    }
    .rp-panel-header { padding: 10px 15px !important; background: #f9f9f9 !important; }
    .rp-panel-title { font-size: 14px !important; color: #000 !important; }
    .rp-panel-badge { display: none !important; }

    /* Split Grid */
    .rp-split-grid { display: grid !important; grid-template-columns: 1fr 1fr !important; gap: 10px !important; }
    .rp-progress-item { padding: 10px 15px !important; border-bottom: 1px solid #eee !important; }
    .rp-progress-title { font-size: 12px !important; }
    .rp-progress-amount { font-size: 13px !important; color: #000 !important; }
    .rp-progress-sub { font-size: 10px !important; }

    /* Table - Shrink cells */
    .rp-table { min-width: 100% !important; }
    .rp-table th { padding: 8px 10px !important; font-size: 10px !important; background: #f0f0f0 !important; color: #000 !important; border-bottom: 1px solid #ccc !important; }
    .rp-table td { padding: 8px 10px !important; font-size: 11px !important; border-bottom: 1px solid #eee !important; }
    .rp-avatar { width: 24px !important; height: 24px !important; font-size: 10px !important; }
    .rp-badge { padding: 4px 8px !important; font-size: 9px !important; border: 1px solid #ccc !important; background: #fff !important; color: #000 !important; }
    
    /* Disable Hover effects */
    .rp-table tr:hover { background: transparent !important; }
}
</style>

<div class="rp-page">
    
    <!-- HEADER -->
    <header class="rp-header">
        <div class="rp-header-left">
            <h1>Reports & Analytics</h1>
            <p>Monitor system performance and track platform growth.</p>
        </div>
        <div class="rp-header-actions">
            <a href="home.php" class="rp-btn">
                <i class="ph ph-arrow-left"></i> Back
            </a>
            <button type="button" onclick="window.print()" class="rp-btn rp-btn-primary">
                <i class="ph ph-printer"></i> Print Report
            </button>
        </div>
    </header>

    <!-- KPI CARDS -->
    <div class="rp-summary-grid">
        <div class="rp-stat">
            <div class="rp-stat-icon" style="background:#ecfdf5; color:#059669;"><i class="ph ph-wallet"></i></div>
            <div class="rp-stat-label">Completed Sales</div>
            <div class="rp-stat-value"><?php echo moneyFormat($totalSales); ?></div>
            <div class="rp-stat-sub"><?php echo htmlspecialchars($completedOrders); ?> successful orders</div>
        </div>
        <div class="rp-stat">
            <div class="rp-stat-icon" style="background:#f8fafc; color:#475569;"><i class="ph ph-package"></i></div>
            <div class="rp-stat-label">System Stock</div>
            <div class="rp-stat-value"><?php echo formatNumber($totalStockSacks); ?> <span style="font-size:14px;color:#64748b;font-weight:600;">sacks</span></div>
            <div class="rp-stat-sub">Combined across all farms</div>
        </div>
        <div class="rp-stat">
            <div class="rp-stat-icon" style="background:#eff6ff; color:#2563eb;"><i class="ph ph-receipt"></i></div>
            <div class="rp-stat-label">Total Orders</div>
            <div class="rp-stat-value"><?php echo htmlspecialchars($totalOrders); ?></div>
            <div class="rp-stat-sub"><?php echo htmlspecialchars($pendingOrders); ?> pending · <?php echo htmlspecialchars($cancelledRejectedOrders); ?> cancelled</div>
        </div>
        <div class="rp-stat">
            <div class="rp-stat-icon" style="background:#f5f3ff; color:#7c3aed;"><i class="ph ph-users-three"></i></div>
            <div class="rp-stat-label">Farms & Users</div>
            <div class="rp-stat-value"><?php echo htmlspecialchars($totalFarms); ?> <span style="font-size:14px;color:#64748b;font-weight:600;">farms</span></div>
            <div class="rp-stat-sub"><?php echo htmlspecialchars($availableFarms); ?> available · <?php echo htmlspecialchars($totalUsers); ?> buyers</div>
        </div>
    </div>

    <!-- MONTHLY CHART -->
    <div class="rp-panel">
        <div class="rp-panel-header">
            <div>
                <h3 class="rp-panel-title">Revenue & Order Trends</h3>
                <p class="rp-panel-subtitle">Performance over the last 6 months</p>
            </div>
            <span class="rp-panel-badge">Avg. Order: <?php echo moneyFormat($averageOrderValue); ?></span>
        </div>
        <div class="rp-chart-box">
            <canvas id="monthlyReportChart"></canvas>
        </div>
    </div>

    <!-- SPLIT SUMMARIES -->
    <div class="rp-split-grid">
        
        <!-- Payment Summary -->
        <div class="rp-panel">
            <div class="rp-panel-header">
                <div>
                    <h3 class="rp-panel-title">Payment Breakdown</h3>
                    <p class="rp-panel-subtitle">Transaction status overview</p>
                </div>
            </div>
            <ul class="rp-progress-list">
                <?php if (!empty($paymentRows)) { 
                    $totalPaymentAmount = 0;
                    foreach ($paymentRows as $p) { $totalPaymentAmount += $p['total_amount']; }
                    
                    foreach ($paymentRows as $payment) { 
                        $percent = $totalPaymentAmount > 0 ? ($payment['total_amount'] / $totalPaymentAmount) * 100 : 0;
                        $barColor = '#2B6F9F';
                        $statusKey = strtolower($payment['payment_status']);
                        if ($statusKey == 'paid') $barColor = '#10B981';
                        elseif ($statusKey == 'pending_verification') $barColor = '#F59E0B';
                        elseif ($statusKey == 'unpaid') $barColor = '#EF4444';
                ?>
                    <li class="rp-progress-item">
                        <div class="rp-progress-header">
                            <span class="rp-progress-title"><?php echo htmlspecialchars(cleanLabel($payment['payment_status'])); ?></span>
                            <span class="rp-progress-amount"><?php echo moneyFormat($payment['total_amount']); ?></span>
                        </div>
                        <div class="rp-progress-track">
                            <div class="rp-progress-fill" style="width: <?php echo $percent; ?>%; background-color: <?php echo $barColor; ?>;"></div>
                        </div>
                        <div class="rp-progress-sub">
                            <span><?php echo htmlspecialchars($payment['total_count']); ?> transaction(s)</span>
                            <span><?php echo round($percent, 1); ?>%</span>
                        </div>
                    </li>
                <?php } } else { ?>
                    <li class="rp-empty">No payment records found.</li>
                <?php } ?>
            </ul>
        </div>

        <!-- Volume Summary -->
        <div class="rp-panel">
            <div class="rp-panel-header">
                <div>
                    <h3 class="rp-panel-title">Volume Summary</h3>
                    <p class="rp-panel-subtitle">Total sacks ordered across system</p>
                </div>
            </div>
            <ul class="rp-progress-list">
                <?php if (!empty($quantityRows)) { 
                    foreach ($quantityRows as $quantity) { 
                ?>
                    <li class="rp-progress-item" style="padding: 30px 24px;">
                        <div class="rp-progress-header" style="margin-bottom: 16px;">
                            <span class="rp-progress-title" style="font-size: 16px;">Total Ordered Sacks</span>
                            <span class="rp-progress-amount" style="font-size: 20px;">
                                <?php echo formatNumber($quantity['total_sacks']); ?> <span style="font-size: 14px; color: #64748b; font-weight: 500;">sacks</span>
                            </span>
                        </div>
                        <div class="rp-progress-track" style="height: 12px;">
                            <div class="rp-progress-fill" style="width: 100%; background: linear-gradient(90deg, #2B6F9F, #60A5FA);"></div>
                        </div>
                        <div class="rp-progress-sub" style="margin-top: 12px; font-size: 13px;">
                            <span>Across <?php echo htmlspecialchars($quantity['total_orders']); ?> total order(s)</span>
                            <span>Value: <?php echo moneyFormat($quantity['total_amount']); ?></span>
                        </div>
                    </li>
                <?php } } else { ?>
                    <li class="rp-empty">No order quantity records found.</li>
                <?php } ?>
            </ul>
        </div>
    </div>

    <!-- FARM PERFORMANCE TABLE -->
    <div class="rp-panel">
        <div class="rp-table-toolbar">
            <div>
                <h3 class="rp-panel-title">Farm Performance</h3>
                <p class="rp-panel-subtitle" style="margin-top: 4px;">Detailed breakdown per seller</p>
            </div>
            <div class="rp-search">
                <i class="ph ph-magnifying-glass"></i>
                <input type="text" id="farmReportSearch" placeholder="Search farm, owner, location...">
            </div>
        </div>

        <div id="farmReportNoResults" class="rp-empty" style="display:none;">
            <i class="ph ph-magnifying-glass" style="font-size:24px; display:block; margin-bottom:8px; color:#cbd5e1;"></i>
            No matching farm reports found.
        </div>

        <div class="rp-table-wrap" id="farmReportTableWrap">
            <table class="rp-table">
                <thead>
                    <tr>
                        <th>Farm</th>
                        <th>Farmer</th>
                        <th>Orders</th>
                        <th>Sold Sacks</th>
                        <th>Current Stock</th>
                        <th>Sales</th>
                        <th>Status</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (!empty($farmRows)) { ?>
                        <?php foreach ($farmRows as $farm) { ?>
                            <?php
                            $currentStockSacks = floatval($farm['current_stock'] ?? 0);
                            $soldSacks = floatval($farm['sold_sacks'] ?? 0);
                            $availability = $farm['availability_status'] ?? 'not_available';
                            $searchText = strtolower(
                                ($farm['farm_name'] ?? '') . ' ' . ($farm['location'] ?? '') . ' ' . ($farm['farmer_name'] ?? '') . ' ' . $availability . ' sack'
                            );
                            
                            // Get initials for avatar
                            $nameParts = explode(' ', trim($farm['farmer_name']));
                            $initials = strtoupper(substr($nameParts[0], 0, 1));
                            if (count($nameParts) > 1) {
                                $initials .= strtoupper(substr(end($nameParts), 0, 1));
                            }
                            ?>
                            <tr class="farm-report-row" data-search="<?php echo htmlspecialchars($searchText); ?>">
                                <td>
                                    <div style="font-weight: 700; color: #0f172a; font-size: 14px;"><?php echo htmlspecialchars($farm['farm_name']); ?></div>
                                    <div style="font-size: 12px; color: #64748b; margin-top: 2px;"><i class="ph ph-map-pin"></i> <?php echo htmlspecialchars($farm['location']); ?></div>
                                </td>
                                <td>
                                    <div class="rp-avatar-group">
                                        <div class="rp-avatar"><?php echo $initials; ?></div>
                                        <div style="font-weight: 600;"><?php echo htmlspecialchars($farm['farmer_name']); ?></div>
                                    </div>
                                </td>
                                <td>
                                    <div style="font-weight: 700; font-size: 14px;"><?php echo htmlspecialchars($farm['total_orders']); ?></div>
                                    <div style="font-size: 11.5px; color: #64748b;"><?php echo htmlspecialchars($farm['completed_orders']); ?> completed</div>
                                </td>
                                <td style="font-weight: 700; font-size: 14px; color: #2B6F9F;"><?php echo formatNumber($soldSacks); ?></td>
                                <td style="font-weight: 600; font-size: 14px;"><?php echo formatNumber($currentStockSacks); ?></td>
                                <td style="font-weight: 800; font-size: 14px;"><?php echo moneyFormat($farm['completed_sales']); ?></td>
                                <td><?php echo availabilityBadge($availability); ?></td>
                            </tr>
                        <?php } ?>
                    <?php } else { ?>
                        <tr>
                            <td colspan="7" class="rp-empty">No farm report records found.</td>
                        </tr>
                    <?php } ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const monthLabels = <?php echo json_encode(array_values($salesLabels)); ?>;
    const salesData = <?php echo json_encode(array_values($salesData)); ?>;
    const orderData = <?php echo json_encode(array_values($orderData)); ?>;

    const monthlyCanvas = document.getElementById('monthlyReportChart');
    if (monthlyCanvas) {
        const ctx = monthlyCanvas.getContext('2d');
        
        // Premium Gradient for Sales Line
        let gradient = ctx.createLinearGradient(0, 0, 0, 400);
        gradient.addColorStop(0, 'rgba(43, 111, 159, 0.25)');
        gradient.addColorStop(1, 'rgba(43, 111, 159, 0)');

        new Chart(ctx, {
            type: 'line',
            data: {
                labels: monthLabels,
                datasets: [
                    {
                        label: 'Completed Sales',
                        data: salesData,
                        tension: 0.4,
                        fill: true,
                        backgroundColor: gradient,
                        borderWidth: 3,
                        borderColor: '#2B6F9F',
                        pointRadius: 4,
                        pointHoverRadius: 6,
                        pointBackgroundColor: '#ffffff',
                        pointBorderColor: '#2B6F9F',
                        pointBorderWidth: 2,
                        yAxisID: 'y'
                    },
                    {
                        label: 'Orders',
                        data: orderData,
                        tension: 0.4,
                        borderWidth: 2,
                        borderColor: '#F59E0B',
                        borderDash: [5, 5],
                        pointRadius: 0,
                        pointHoverRadius: 4,
                        yAxisID: 'y1'
                    }
                ]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                interaction: {
                    mode: 'index',
                    intersect: false
                },
                plugins: {
                    legend: {
                        position: 'top',
                        align: 'end',
                        labels: {
                            usePointStyle: true,
                            boxWidth: 8,
                            boxHeight: 8,
                            padding: 20,
                            font: { family: 'Inter', size: 12, weight: '600' }
                        }
                    },
                    tooltip: {
                        backgroundColor: '#0F172A',
                        padding: 16,
                        titleFont: { size: 14, family: 'Inter', weight: 'bold' },
                        bodyFont: { size: 13, family: 'Inter' },
                        cornerRadius: 8,
                        boxPadding: 6,
                        callbacks: {
                            label: function(context) {
                                if (context.dataset.label === 'Completed Sales') {
                                    return ' ' + context.dataset.label + ': ₱' + Number(context.raw).toLocaleString();
                                }
                                return ' ' + context.dataset.label + ': ' + Number(context.raw).toLocaleString();
                            }
                        }
                    }
                },
                scales: {
                    x: {
                        grid: { display: false, drawBorder: false },
                        ticks: { color: '#64748B', font: { family: 'Inter', size: 12, weight: '500' } }
                    },
                    y: {
                        beginAtZero: true,
                        position: 'left',
                        grid: { color: '#F1F5F9', drawBorder: false },
                        ticks: {
                            color: '#64748B',
                            font: { family: 'Inter', size: 11 },
                            callback: function(value) { return '₱' + Number(value).toLocaleString(); }
                        }
                    },
                    y1: {
                        beginAtZero: true,
                        position: 'right',
                        grid: { drawOnChartArea: false },
                        ticks: { color: '#64748B', font: { family: 'Inter', size: 11 } }
                    }
                }
            }
        });
    }

    // Farm Search Functionality
    const searchInput = document.getElementById('farmReportSearch');
    const rows = document.querySelectorAll('.farm-report-row');
    const noResults = document.getElementById('farmReportNoResults');
    const tableWrap = document.getElementById('farmReportTableWrap');

    if (searchInput) {
        searchInput.addEventListener('input', function () {
            const keyword = this.value.toLowerCase().trim();
            let visibleCount = 0;

            rows.forEach(function (row) {
                const text = (row.getAttribute('data-search') || '').toLowerCase();
                if (keyword === '' || text.includes(keyword)) {
                    row.style.display = '';
                    visibleCount++;
                } else {
                    row.style.display = 'none';
                }
            });

            if (keyword !== '' && visibleCount === 0) {
                if (noResults) noResults.style.display = 'block';
                if (tableWrap) tableWrap.style.display = 'none';
            } else {
                if (noResults) noResults.style.display = 'none';
                if (tableWrap) tableWrap.style.display = 'block';
            }
        });
    }
});
</script>

<?php include("../includes/footer.php"); ?>