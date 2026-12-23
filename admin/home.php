<?php
include("../includes/auth_check.php");
include("../config/database.php");

if ($_SESSION['role'] != 'admin' && $_SESSION['role'] != 'superadmin') {
    header("Location: ../auth/login.php");
    exit();
}

$isSuperAdmin = ($_SESSION['role'] === 'superadmin');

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

function orderStatusBadge($status)
{
    $status = strtolower(trim((string)$status));

    if ($status == 'completed') return "<span class='db-badge db-green'>Completed</span>";
    if ($status == 'confirmed') return "<span class='db-badge db-blue'>Confirmed</span>";
    if ($status == 'scheduled') return "<span class='db-badge db-cyan'>Scheduled</span>";
    if ($status == 'delivered') return "<span class='db-badge db-green'>Delivered</span>";
    if ($status == 'out_for_delivery') return "<span class='db-badge db-blue'>Out for Delivery</span>";
    if ($status == 'ready_for_pickup') return "<span class='db-badge db-cyan'>Ready for Pickup</span>";
    if ($status == 'preparing') return "<span class='db-badge db-cyan'>Preparing</span>";
    if ($status == 'cancelled' || $status == 'rejected') return "<span class='db-badge db-gray'>Cancelled</span>";

    return "<span class='db-badge db-orange'>Pending</span>";
}

function paymentStatusBadge($status)
{
    $status = strtolower(trim((string)$status));

    if ($status == 'paid') return "<span class='db-badge db-green'>Paid</span>";
    if ($status == 'pending_verification') return "<span class='db-badge db-orange'>For Review</span>";
    if ($status == 'rejected') return "<span class='db-badge db-red'>Rejected</span>";
    if ($status == 'unpaid') return "<span class='db-badge db-gray'>Unpaid</span>";

    return "<span class='db-badge db-gray'>No Payment</span>";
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
$totalAdmins = safeCountQuery($conn, "SELECT COUNT(*) AS total FROM users WHERE role = 'admin'");
$pendingSellersHome = safeCountQuery($conn, "SELECT COUNT(*) AS total FROM users WHERE role = 'user' AND seller_status = 'pending'");
$totalFarms = safeCountQuery($conn, "SELECT COUNT(*) AS total FROM farms");
$availableFarms = safeCountQuery($conn, "SELECT COUNT(*) AS total FROM farms WHERE availability_status = 'available'");
$totalOrders = safeCountQuery($conn, "SELECT COUNT(*) AS total FROM orders");
$pendingOrders = safeCountQuery($conn, "SELECT COUNT(*) AS total FROM orders WHERE order_status = 'pending'");
$completedOrders = safeCountQuery($conn, "SELECT COUNT(*) AS total FROM orders WHERE order_status = 'completed'");
$paymentReview = safeCountQuery($conn, "SELECT COUNT(*) AS total FROM payments WHERE payment_status = 'pending_verification'");
$totalSales = safeSumQuery($conn, "SELECT COALESCE(SUM(total_amount), 0) AS total FROM orders WHERE order_status = 'completed'");
$totalStockSacks = safeSumQuery($conn, "SELECT COALESCE(SUM(current_stock), 0) AS total FROM inventory");

$recentOrders = mysqli_query($conn, "
    SELECT 
        orders.*,
        farms.farm_name,
        farms.location,
        seller.name AS seller_name,
        buyer.name AS buyer_name,
        payments.payment_status,
        payments.payment_method
    FROM orders
    INNER JOIN farms ON orders.farm_id = farms.farm_id
    INNER JOIN users AS seller ON farms.farmer_id = seller.user_id
    INNER JOIN users AS buyer ON orders.buyer_id = buyer.user_id
    LEFT JOIN payments ON orders.order_id = payments.order_id
    ORDER BY orders.order_date DESC, orders.order_id DESC
    LIMIT 8
");

$salesLabels = [];
$salesData = [];

for ($i = 5; $i >= 0; $i--) {
    $monthKey = date("Y-m", strtotime("-$i months"));
    $monthLabel = date("M", strtotime("-$i months"));
    $salesLabels[$monthKey] = $monthLabel;
    $salesData[$monthKey] = 0;
}

$startMonth = date("Y-m-01", strtotime("-5 months"));

$monthlySalesQuery = mysqli_query($conn, "
    SELECT 
        DATE_FORMAT(order_date, '%Y-%m') AS sales_month,
        COALESCE(SUM(total_amount), 0) AS total_sales
    FROM orders
    WHERE order_status = 'completed'
    AND order_date >= '$startMonth'
    GROUP BY DATE_FORMAT(order_date, '%Y-%m')
    ORDER BY sales_month ASC
");

if ($monthlySalesQuery) {
    while ($row = mysqli_fetch_assoc($monthlySalesQuery)) {
        if (isset($salesData[$row['sales_month']])) {
            $salesData[$row['sales_month']] = floatval($row['total_sales']);
        }
    }
}

$chartLabels = array_values($salesLabels);
$chartSales = array_values($salesData);

include("../includes/header.php");
?>

<!-- Phosphor Icons for Aesthetic Look -->
<script src="https://unpkg.com/@phosphor-icons/web"></script>
<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@500;600;700;800&family=Inter:wght@400;500;600&display=swap" rel="stylesheet">

<style>
/* =====================================================
   SOFT UI DASHBOARD (REFERENCE MATCH)
===================================================== */
.db-wrapper {
    background: #F4F7FB;
    min-height: 100vh;
    font-family: 'Inter', sans-serif;
    padding-bottom: 40px;
}

/* Page Header */
.db-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 24px;
}
.db-title {
    margin: 0;
    font-family: 'Plus Jakarta Sans', sans-serif;
    font-size: 28px;
    font-weight: 800;
    color: #2B6F9F; 
}

/* Stats Grid */
.db-stats-grid {
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    gap: 20px;
    margin-bottom: 32px;
}

/* Base Card */
.db-card {
    background: #FFFFFF;
    border-radius: 20px;
    padding: 24px;
    box-shadow: 0 10px 30px -10px rgba(0, 0, 0, 0.05);
    border: 1px solid #F1F5F9;
    display: flex;
    flex-direction: column;
    align-items: center; /* Centers horizontally */
    text-align: center; /* Centers text */
    position: relative;
    overflow: hidden;
    transition: transform 0.2s ease, box-shadow 0.2s ease;
}
.db-card:hover {
    transform: translateY(-4px);
    box-shadow: 0 15px 35px -10px rgba(0, 0, 0, 0.08);
}

/* Indicator Dot */
.db-dot {
    position: absolute;
    top: 20px;
    right: 20px;
    width: 8px;
    height: 8px;
    border-radius: 50%;
    background: #CBD5E1;
}

/* Card Content */
.db-card-icon {
    width: 48px;
    height: 48px;
    border-radius: 14px;
    background: #F8FAFC;
    color: #2B6F9F;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 24px;
    margin-bottom: 16px;
}
.db-card-title {
    font-size: 12px;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.5px;
    color: #64748B;
    margin-bottom: 8px;
}
.db-card-value {
    font-family: 'Plus Jakarta Sans', sans-serif;
    font-size: 28px;
    font-weight: 800;
    color: #0F172A;
    line-height: 1.1;
    margin-bottom: 4px;
}
.db-card-sub {
    font-size: 13px;
    color: #94A3B8;
    font-weight: 500;
}

/* Main Content Container (Floating Card style) */
.db-main-container {
    background: #FFFFFF;
    border-radius: 24px;
    padding: 32px;
    box-shadow: 0 20px 40px -10px rgba(0,0,0,0.03);
    border: 1px solid #F1F5F9;
    margin-bottom: 24px;
}

/* Table Toolbar */
.db-toolbar {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 24px;
}
.db-toolbar h3 {
    margin: 0;
    font-family: 'Plus Jakarta Sans', sans-serif;
    font-size: 20px;
    font-weight: 800;
    color: #0f172a;
}
.db-search {
    position: relative;
    width: 260px;
}
.db-search input {
    width: 100%;
    height: 42px;
    padding: 0 16px 0 40px;
    border: 1px solid #E2E8F0;
    border-radius: 12px;
    background: #F8FAFC;
    font-size: 13px;
    outline: none;
    transition: all 0.2s;
}
.db-search input:focus {
    background: #fff;
    border-color: #2B6F9F;
    box-shadow: 0 0 0 3px rgba(43,111,159,0.1);
}
.db-search i {
    position: absolute;
    left: 14px;
    top: 50%;
    transform: translateY(-50%);
    color: #94A3B8;
    font-size: 16px;
}

/* Modern Table */
.db-table {
    width: 100%;
    border-collapse: collapse;
}
.db-table th {
    text-align: left;
    padding: 16px 20px;
    font-size: 11px;
    font-weight: 700;
    text-transform: uppercase;
    color: #64748B;
    border-bottom: 1px solid #F1F5F9;
    background: transparent;
}
.db-table td {
    padding: 16px 20px;
    font-size: 14px;
    font-weight: 500;
    color: #1E293B;
    border-bottom: 1px solid #F1F5F9;
    vertical-align: middle;
}
.db-table tbody tr:hover { background: #F8FAFC; }
.db-table tbody tr:last-child td { border-bottom: none; }

/* Table Avatars */
.db-avatar {
    width: 36px; height: 36px; border-radius: 50%;
    background: #EFF6FF; color: #2B6F9F;
    display: flex; align-items: center; justify-content: center;
    font-weight: 700; font-size: 13px; margin-right: 12px;
    flex-shrink: 0;
}
.db-user-cell { display: flex; align-items: center; }

/* Badges */
.db-badge {
    display: inline-flex;
    padding: 6px 12px;
    border-radius: 8px;
    font-size: 11.5px;
    font-weight: 700;
}
.db-green { background: #ECFDF5; color: #059669; }
.db-blue { background: #EFF6FF; color: #2563EB; }
.db-cyan { background: #ECFEFF; color: #0891B2; }
.db-orange { background: #FFF7ED; color: #EA580C; }
.db-red { background: #FEF2F2; color: #DC2626; }
.db-gray { background: #F1F5F9; color: #475569; }

/* Chart Card */
.db-chart-card {
    background: #fff;
    border-radius: 24px;
    padding: 24px;
    box-shadow: 0 20px 40px -10px rgba(0,0,0,0.03);
    border: 1px solid #F1F5F9;
}
.db-chart-header {
    display: flex; justify-content: space-between; align-items: center; margin-bottom: 24px;
}
.db-chart-title { margin: 0; font-size: 18px; font-weight: 800; font-family: 'Plus Jakarta Sans', sans-serif; }

/* Responsive */
@media (max-width: 1024px) {
    .db-stats-grid { grid-template-columns: repeat(2, 1fr); }
}
@media (max-width: 768px) {
    .db-stats-grid { grid-template-columns: 1fr; }
    .db-header { flex-direction: column; align-items: flex-start; gap: 16px; }
    .db-toolbar { flex-direction: column; align-items: flex-start; gap: 16px; }
    .db-search { width: 100%; }
}
</style>

<div class="db-wrapper">
    
    <!-- HEADER -->
    <header class="db-header">
        <h1 class="db-title"><?php echo $isSuperAdmin ? 'Super Admin Dashboard' : 'Admin Dashboard'; ?></h1>
        <a href="manage_users.php" class="admin-btn" style="display: inline-flex; align-items: center; gap: 8px; background: #2B6F9F; color: #fff; padding: 10px 20px; border-radius: 8px; font-size: 13px; font-weight: 600; text-decoration: none;">
            <i class="ph ph-users"></i> Manage Users
        </a>
    </header>

    <!-- STATS GRID (Top 4 matching reference) -->
    <div class="db-stats-grid">
        
        <!-- Total Users (Now White like the rest) -->
        <div class="db-card">
            <div class="db-dot"></div>
            <div class="db-card-icon" style="background:#EFF6FF; color:#2563EB;"><i class="ph ph-users"></i></div>
            <div class="db-card-title">Total Users</div>
            <div class="db-card-value"><?php echo number_format($totalUsers); ?></div>
            <div class="db-card-sub">Registered buyers</div>
        </div>

        <!-- Completed Orders -->
        <div class="db-card">
            <div class="db-dot"></div>
            <div class="db-card-icon" style="background:#ECFDF5; color:#059669;"><i class="ph ph-check-circle"></i></div>
            <div class="db-card-title">Completed Orders</div>
            <div class="db-card-value"><?php echo number_format($completedOrders); ?></div>
            <div class="db-card-sub">Successfully fulfilled</div>
        </div>

        <!-- Total Orders -->
        <div class="db-card">
            <div class="db-dot"></div>
            <div class="db-card-icon" style="background:#EFF6FF; color:#2563EB;"><i class="ph ph-receipt"></i></div>
            <div class="db-card-title">Total Orders</div>
            <div class="db-card-value"><?php echo number_format($totalOrders); ?></div>
            <div class="db-card-sub"><?php echo $pendingOrders; ?> pending action</div>
        </div>

        <!-- Registered Farms -->
        <div class="db-card">
            <div class="db-dot"></div>
            <div class="db-card-icon" style="background:#F5F3FF; color:#7C3AED;"><i class="ph ph-plant"></i></div>
            <div class="db-card-title">Registered Farms</div>
            <div class="db-card-value"><?php echo number_format($totalFarms); ?></div>
            <div class="db-card-sub">Active sellers</div>
        </div>
    </div>

    <!-- SECONDARY STATS GRID -->
    <div class="db-stats-grid" style="grid-template-columns: repeat(4, 1fr); margin-top: -12px; margin-bottom: 32px;">
        <div class="db-card" style="padding: 16px;">
            <div class="db-card-title" style="margin-bottom: 4px; font-size: 10px;">System Stock</div>
            <div class="db-card-value" style="font-size: 20px;"><?php echo formatNumber($totalStockSacks); ?> <span style="font-size:12px;color:#64748b;">sacks</span></div>
        </div>
        <div class="db-card" style="padding: 16px;">
            <div class="db-card-title" style="margin-bottom: 4px; font-size: 10px;">Pending Sellers</div>
            <div class="db-card-value" style="font-size: 20px;"><?php echo number_format($pendingSellersHome); ?></div>
        </div>
        <div class="db-card" style="padding: 16px;">
            <div class="db-card-title" style="margin-bottom: 4px; font-size: 10px;">Payment Review</div>
            <div class="db-card-value" style="font-size: 20px;"><?php echo number_format($paymentReview); ?></div>
        </div>
        <div class="db-card" style="padding: 16px;">
            <div class="db-card-title" style="margin-bottom: 4px; font-size: 10px;">Completed Sales</div>
            <div class="db-card-value" style="font-size: 20px;"><?php echo moneyFormat($totalSales); ?></div>
        </div>
    </div>

    <!-- MAIN CONTENT CONTAINER (Floating Table) -->
    <div class="db-main-container">
        <div class="db-toolbar">
            <h3>Recent Orders</h3>
            <div class="db-search">
                <i class="ph ph-magnifying-glass"></i>
                <input type="text" id="adminRecentOrderSearch" placeholder="Search orders...">
            </div>
        </div>

        <div id="adminRecentNoResults" class="text-center py-4" style="display:none; color: #64748b;">
            No matching recent orders found.
        </div>

        <div style="overflow-x: auto;" id="adminRecentTableWrap">
            <table class="db-table">
                <thead>
                    <tr>
                        <th>Order ID</th>
                        <th>Buyer</th>
                        <th>Farm</th>
                        <th>Amount</th>
                        <th>Status</th>
                        <th>Payment</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if ($recentOrders && mysqli_num_rows($recentOrders) > 0) { ?>
                        <?php while ($order = mysqli_fetch_assoc($recentOrders)) { 
                            $order_status = $order['order_status'] ?? 'pending';
                            $payment_status = $order['payment_status'] ?? 'unpaid';
                            
                            // Get initials for avatar
                            $buyer_parts = explode(' ', trim($order['buyer_name']));
                            $buyer_initials = strtoupper(substr($buyer_parts[0], 0, 1));
                            if (count($buyer_parts) > 1) $buyer_initials .= strtoupper(substr(end($buyer_parts), 0, 1));
                        ?>
                            <tr class="admin-order-row" data-search="<?php echo strtolower($order['order_id'] . ' ' . $order['buyer_name'] . ' ' . $order['farm_name']); ?>">
                                <td><strong>ORD-<?php echo str_pad($order['order_id'], 5, "0", STR_PAD_LEFT); ?></strong></td>
                                <td>
                                    <div class="db-user-cell">
                                        <div class="db-avatar"><?php echo $buyer_initials; ?></div>
                                        <div>
                                            <div style="font-weight:700; color:#0f172a;"><?php echo htmlspecialchars($order['buyer_name']); ?></div>
                                        </div>
                                    </div>
                                </td>
                                <td style="color: #475569;"><?php echo htmlspecialchars($order['farm_name']); ?></td>
                                <td style="font-weight: 700;"><?php echo moneyFormat($order['total_amount']); ?></td>
                                <td><?php echo orderStatusBadge($order_status); ?></td>
                                <td><?php echo paymentStatusBadge($payment_status); ?></td>
                            </tr>
                        <?php } ?>
                    <?php } else { ?>
                        <tr>
                            <td colspan="6" class="text-center py-5" style="color: #64748b;">No recent orders found.</td>
                        </tr>
                    <?php } ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- CHART SECTION -->
    <div class="db-chart-card">
        <div class="db-chart-header">
            <div>
                <h3 class="db-chart-title">Revenue Overview</h3>
                <p style="margin:4px 0 0; font-size:13px; color:#64748b;">Completed sales for the last 6 months</p>
            </div>
            <span class="db-badge db-green" style="font-size: 13px; padding: 8px 16px;">Total: <?php echo moneyFormat($totalSales); ?></span>
        </div>
        <div style="height: 300px; position: relative;">
            <canvas id="adminMonthlySalesChart"></canvas>
        </div>
    </div>

</div>

<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<script>
document.addEventListener('DOMContentLoaded', function () {
    const adminSalesLabels = <?php echo json_encode($chartLabels); ?>;
    const adminSalesData = <?php echo json_encode($chartSales); ?>;

    const salesCanvas = document.getElementById('adminMonthlySalesChart');
    if (salesCanvas) {
        const ctx = salesCanvas.getContext('2d');
        
        // Gradient Fill for Chart
        let gradient = ctx.createLinearGradient(0, 0, 0, 300);
        gradient.addColorStop(0, 'rgba(43, 111, 159, 0.2)');
        gradient.addColorStop(1, 'rgba(43, 111, 159, 0)');

        new Chart(ctx, {
            type: 'line',
            data: {
                labels: adminSalesLabels,
                datasets: [{
                    label: 'Completed Sales',
                    data: adminSalesData,
                    tension: 0.4,
                    fill: true,
                    backgroundColor: gradient,
                    borderWidth: 3,
                    borderColor: '#2B6F9F',
                    pointRadius: 4,
                    pointHoverRadius: 6,
                    pointBackgroundColor: '#ffffff',
                    pointBorderColor: '#2B6F9F',
                    pointBorderWidth: 2
                }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: {
                    legend: { display: false },
                    tooltip: {
                        backgroundColor: '#0f172a',
                        padding: 12,
                        titleFont: { size: 13, family: 'Inter' },
                        bodyFont: { size: 14, weight: 'bold', family: 'Inter' },
                        callbacks: {
                            label: function(context) {
                                return '₱' + Number(context.raw).toLocaleString();
                            }
                        }
                    }
                },
                scales: {
                    x: {
                        grid: { display: false, drawBorder: false },
                        ticks: { color: '#64748b', font: { family: 'Inter', size: 12 } }
                    },
                    y: {
                        beginAtZero: true,
                        grid: { color: '#f1f5f9', drawBorder: false },
                        ticks: { 
                            color: '#64748b', 
                            font: { family: 'Inter', size: 12 },
                            callback: function(value) { return '₱' + Number(value).toLocaleString(); }
                        }
                    }
                }
            }
        });
    }

    // Search functionality for recent orders
    const searchInput = document.getElementById('adminRecentOrderSearch');
    const rows = document.querySelectorAll('.admin-order-row');
    const noResults = document.getElementById('adminRecentNoResults');
    const tableWrap = document.getElementById('adminRecentTableWrap');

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