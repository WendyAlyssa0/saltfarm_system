<?php
include("../includes/auth_check.php");
include("../config/database.php");
require_once("../includes/seller_check.php");

if (($_SESSION['role'] ?? '') !== 'user') {
    header("Location: ../auth/login.php");
    exit();
}

$user_id = (int) ($_SESSION['user_id'] ?? 0);
$base_url = "/saltfarm_system";

$sellerInfoHome = getSellerStatus($conn, $user_id);
$sellerStatusHome = $sellerInfoHome['status'] ?? 'none';
$sellerReasonHome = $sellerInfoHome['reason'] ?? '';
$currentViewHome = $_SESSION['current_view'] ?? 'buying';

if ($currentViewHome === 'selling' && $sellerStatusHome !== 'approved') {
    $currentViewHome = 'buying';
    $_SESSION['current_view'] = 'buying';
}

$isSellerHome = $currentViewHome === 'selling';

/* =====================================================
   HELPERS
===================================================== */
if (!function_exists('homeEscape')) {
    function homeEscape($value) {
        return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES, 'UTF-8');
    }
}

if (!function_exists('formatNumber')) {
    function formatNumber($number) {
        return rtrim(rtrim(number_format((float) $number, 2), '0'), '.');
    }
}

if (!function_exists('moneyFormat')) {
    function moneyFormat($number) {
        return '&#8369;' . number_format((float) $number, 2);
    }
}

if (!function_exists('cleanLabel')) {
    function cleanLabel($value) {
        $value = strtolower(trim((string) $value));
        if ($value === 'bank_deposit') return 'Bank';
        if ($value === 'pending_verification') return 'For Review';
        if ($value === '') return 'Not set';
        return ucfirst(str_replace('_', ' ', $value));
    }
}

if (!function_exists('statusBadge')) {
    function statusBadge($status) {
        $status = strtolower(trim((string) $status));
        $labels = [
            'pending' => 'Pending', 'confirmed' => 'Confirmed', 'scheduled' => 'Scheduled',
            'preparing' => 'Preparing', 'ready_for_pickup' => 'Ready for Pickup',
            'out_for_delivery' => 'Out for Delivery', 'delivered' => 'Delivered',
            'completed' => 'Completed', 'cancelled' => 'Cancelled', 'rejected' => 'Rejected'
        ];
        $label = $labels[$status] ?? 'Pending';
        if (in_array($status, ['completed', 'delivered'], true)) $class = 'sd-badge-success';
        elseif (in_array($status, ['cancelled', 'rejected'], true)) $class = 'sd-badge-danger';
        elseif ($status === 'pending') $class = 'sd-badge-warning';
        else $class = 'sd-badge-info';
        return '<span class="sd-badge ' . $class . '">' . homeEscape($label) . '</span>';
    }
}

if (!function_exists('getDisplayPaymentStatus')) {
    function getDisplayPaymentStatus($order_status, $payment_status, $payment_method) {
        $order_status = strtolower(trim((string) $order_status));
        $payment_status = strtolower(trim((string) $payment_status));
        $payment_method = strtolower(trim((string) $payment_method));
        if ($payment_method === 'cash') return $order_status === 'completed' ? 'paid' : 'unpaid';
        if ($payment_method === 'bank_deposit') {
            if ($payment_status === 'paid') return 'paid';
            if ($payment_status === 'pending_verification') return 'pending_verification';
            if ($payment_status === 'rejected') return 'rejected';
            return 'unpaid';
        }
        return $order_status === 'completed' ? 'paid' : 'unpaid';
    }
}

if (!function_exists('paymentBadge')) {
    function paymentBadge($status) {
        $status = strtolower(trim((string) $status));
        if ($status === 'paid') return '<span class="sd-badge sd-badge-success">Paid</span>';
        if ($status === 'pending_verification') return '<span class="sd-badge sd-badge-warning">For Review</span>';
        if ($status === 'rejected') return '<span class="sd-badge sd-badge-danger">Rejected</span>';
        return '<span class="sd-badge sd-badge-neutral">Unpaid</span>';
    }
}

if (!function_exists('safeCountQuery')) {
    function safeCountQuery($conn, $sql) {
        $result = mysqli_query($conn, $sql);
        if (!$result) return 0;
        $row = mysqli_fetch_assoc($result);
        return (int) ($row['total'] ?? 0);
    }
}

if (!function_exists('safeSumQuery')) {
    function safeSumQuery($conn, $sql) {
        $result = mysqli_query($conn, $sql);
        if (!$result) return 0;
        $row = mysqli_fetch_assoc($result);
        return (float) ($row['total'] ?? 0);
    }
}

/* =====================================================
   INITIAL VALUES
===================================================== */
$farm = null; $farmPhoto = ''; $farmCount = 0; $stock_sacks = 0; $pendingOrders = 0;
$totalSales = 0; $recentOrderRows = []; $schedules = 0; $buyerPendingOrders = 0;
$storefrontProducts = []; $buyerProductLoadError = false; $isProductPreviewHome = false; $salesLabels = []; $salesData = [];

for ($i = 5; $i >= 0; $i--) {
    $timestamp = strtotime("-{$i} months");
    $key = date('Y-m', $timestamp);
    $salesLabels[$key] = date('M', $timestamp);
    $salesData[$key] = 0;
}
$startMonth = date('Y-m-01', strtotime('-5 months'));

/* =====================================================
   SELLER DASHBOARD DATA
===================================================== */
if ($isSellerHome) {
    $farmQuery = mysqli_query($conn, "SELECT farm_id, farm_name, location, contact_info, farm_photo, availability_status FROM farms WHERE farmer_id = '$user_id' LIMIT 1");
    if ($farmQuery) $farm = mysqli_fetch_assoc($farmQuery);
    if ($farm && !empty($farm['farm_photo'])) $farmPhoto = $base_url . '/' . ltrim($farm['farm_photo'], '/');
    
    $farmCount = safeCountQuery($conn, "SELECT COUNT(*) AS total FROM farms WHERE farmer_id = '$user_id'");
    $stock_sacks = safeSumQuery($conn, "SELECT COALESCE(SUM(inventory.current_stock), 0) AS total FROM inventory INNER JOIN farms ON inventory.farm_id = farms.farm_id WHERE farms.farmer_id = '$user_id'");
    $pendingOrders = safeCountQuery($conn, "SELECT COUNT(*) AS total FROM orders INNER JOIN farms ON orders.farm_id = farms.farm_id WHERE farms.farmer_id = '$user_id' AND orders.order_status = 'pending'");
    $totalSales = safeSumQuery($conn, "SELECT COALESCE(SUM(orders.total_amount), 0) AS total FROM orders INNER JOIN farms ON orders.farm_id = farms.farm_id WHERE farms.farmer_id = '$user_id' AND orders.order_status = 'completed'");
    $schedules = safeCountQuery($conn, "SELECT COUNT(*) AS total FROM schedules INNER JOIN orders ON schedules.order_id = orders.order_id INNER JOIN farms ON orders.farm_id = farms.farm_id WHERE farms.farmer_id = '$user_id'");
    
    $recentOrdersQuery = mysqli_query($conn, "SELECT orders.*, farms.farm_name, buyer.name AS buyer_name, payments.payment_status, payments.payment_method FROM orders INNER JOIN farms ON orders.farm_id = farms.farm_id INNER JOIN users AS buyer ON orders.buyer_id = buyer.user_id LEFT JOIN payments ON orders.order_id = payments.order_id WHERE farms.farmer_id = '$user_id' ORDER BY orders.order_date DESC, orders.order_id DESC LIMIT 8");
    if ($recentOrdersQuery) while ($row = mysqli_fetch_assoc($recentOrdersQuery)) $recentOrderRows[] = $row;
    
    $monthlySalesQuery = mysqli_query($conn, "SELECT DATE_FORMAT(orders.order_date, '%Y-%m') AS sales_month, COALESCE(SUM(orders.total_amount), 0) AS total_sales FROM orders INNER JOIN farms ON orders.farm_id = farms.farm_id WHERE farms.farmer_id = '$user_id' AND orders.order_status = 'completed' AND orders.order_date >= '$startMonth' GROUP BY DATE_FORMAT(orders.order_date, '%Y-%m') ORDER BY sales_month ASC");
    if ($monthlySalesQuery) while ($row = mysqli_fetch_assoc($monthlySalesQuery)) if (isset($salesData[$row['sales_month']])) $salesData[$row['sales_month']] = (float) $row['total_sales'];
} else {
    $buyerPendingOrders = safeCountQuery($conn, "SELECT COUNT(*) AS total FROM orders WHERE buyer_id = '$user_id' AND order_status = 'pending'");
    // Featured Products use the same visibility rules as Browse Products.
    // A seller's own drafts can be previewed using home.php?preview=1.
    $isProductPreviewHome = ($_GET['preview'] ?? '') === '1' && $sellerStatusHome === 'approved';
    $productSql = "SELECT p.product_id, p.product_name, p.product_photo,
                          p.price_per_sack, p.kg_per_sack, p.status,
                          f.farm_name
                   FROM products AS p
                   INNER JOIN farms AS f ON f.farm_id = p.farm_id";

    if ($isProductPreviewHome) {
        // Private preview: only products belonging to this account's farm(s).
        $stmtHome = mysqli_prepare($conn, $productSql . " WHERE f.farmer_id = ?
                            ORDER BY p.created_at DESC, p.product_id DESC LIMIT 8");
        if ($stmtHome) {
            mysqli_stmt_bind_param($stmtHome, 'i', $user_id);
            if (mysqli_stmt_execute($stmtHome)) {
                $productsResultHome = mysqli_stmt_get_result($stmtHome);
                if ($productsResultHome) {
                    while ($product = mysqli_fetch_assoc($productsResultHome)) {
                        $storefrontProducts[] = $product;
                    }
                } else {
                    $buyerProductLoadError = true;
                }
            } else {
                $buyerProductLoadError = true;
            }
            mysqli_stmt_close($stmtHome);
        } else {
            $buyerProductLoadError = true;
        }
    } else {
        // Buyers see published products from approved, available and active sellers only.
        $productsQueryHome = mysqli_query($conn, $productSql . "
             INNER JOIN users AS u ON u.user_id = f.farmer_id
             WHERE p.status = 'active'
               AND f.availability_status = 'available'
               AND u.seller_status = 'approved'
               AND u.status = 'active'
             ORDER BY p.created_at DESC, p.product_id DESC LIMIT 8");
        if ($productsQueryHome) {
            while ($product = mysqli_fetch_assoc($productsQueryHome)) {
                $storefrontProducts[] = $product;
            }
        } else {
            $buyerProductLoadError = true;
        }
    }
}
$chartLabels = array_values($salesLabels);
$chartSales = array_values($salesData);
$lastSixMonthsSales = array_sum($chartSales);
include("../includes/header.php");
?>

<!-- Add Phosphor Icons -->
<script src="https://unpkg.com/@phosphor-icons/web"></script>

<style>
    /* Import clean, modern fonts */
    @import url('https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@500;600;700;800&family=Inter:wght@400;500;600&display=swap');

/* =====================================================
   SELLER DASHBOARD REDESIGN
===================================================== */
.seller-home, .seller-home * { box-sizing: border-box; }
.seller-home { width: 100%; min-width: 0; color: #19354c; font-family: 'Inter', sans-serif; }
.seller-home .sd-panel { background: #fff; border: 1px solid #dce9f3; border-radius: 16px; box-shadow: 0 6px 22px rgba(38, 90, 132, .055); }

/* SELLER HERO */
.seller-home .sd-hero { position: relative; isolation: isolate; display: flex; align-items: center; width: 100%; min-height: 200px; padding: 32px 40px; margin-bottom: 16px; overflow: hidden; border: 1px solid #cfe3f0; border-radius: 16px; background: #eaf7ff; box-shadow: 0 5px 18px rgba(32, 89, 134, 0.06); }
.seller-home .sd-hero-media { position: absolute; inset: 0 0 0 28%; z-index: 0; overflow: hidden; pointer-events: none; }
.seller-home .sd-hero-media img { display: block; width: 100%; height: 100%; object-fit: cover; object-position: center 48%; }
.seller-home .sd-hero-media::after { content: ""; position: absolute; inset: 0; z-index: 1; pointer-events: none; background: linear-gradient(90deg, #eaf7ff 0%, rgba(234,247,255,0.99) 10%, rgba(234,247,255,0.83) 23%, rgba(234,247,255,0.20) 44%, transparent 58%, transparent 80%, rgba(234,247,255,0.60) 93%, #eaf7ff 100%); }
.seller-home .sd-hero-content { position: relative; z-index: 2; flex: 0 1 60%; min-width: 0; max-width: 550px; }
.seller-home .sd-hero-kicker { 
    display: inline-flex; align-items: center; margin-bottom: 12px; padding: 0; border: none; border-radius: 0; background: transparent; 
    font-family: 'Inter', sans-serif; font-size: 11px; font-weight: 800; letter-spacing: 1.5px; text-transform: uppercase; color: #2B6F9F; 
}
.seller-home .sd-hero h1 { 
    margin: 0 0 12px; font-family: 'Plus Jakarta Sans', sans-serif; font-size: clamp(29px, 2.8vw, 38px); font-weight: 800; line-height: 1.17; letter-spacing: -1px; color: #2B6F9F; text-wrap: balance; 
}
.seller-home .sd-hero p { max-width: 480px; margin: 0; font-family: 'Inter', sans-serif; font-size: 14px; font-weight: 400; line-height: 1.6; color: #55748D; }

/* METRIC CARDS */
.seller-home .sd-metrics { display: grid; grid-template-columns: repeat(5, minmax(0, 1fr)); gap: 16px; margin-bottom: 24px; }
.seller-home .sd-metric { min-width: 0; padding: 24px 16px; display: flex; flex-direction: column; align-items: center; text-align: center; justify-content: center; }
.seller-home .sd-metric-icon { width: 52px; height: 52px; margin-bottom: 16px; display: flex; align-items: center; justify-content: center; border-radius: 50%; background: #f1f5f9; color: #64748b; }
.seller-home .sd-metric-icon svg { width: 24px; height: 24px; stroke-width: 2; stroke: currentColor; fill: none; }
.seller-home .sd-metric-icon.green { background: #ecfdf5; color: #10b981; }
.seller-home .sd-metric-icon.orange { background: #fff7ed; color: #f59e0b; }
.seller-home .sd-metric-icon.purple { background: #f5f3ff; color: #8b5cf6; }
.seller-home .sd-metric-icon.blue { background: #eff6ff; color: #3b82f6; }
.seller-home .sd-metric-label { margin-bottom: 6px; color: #64748b; font-size: 11px; font-weight: 700; letter-spacing: .05em; text-transform: uppercase; }
.seller-home .sd-metric-value { color: #2B6F9F; font-size: 24px; font-weight: 800; line-height: 1.2; }

/* PERFECTLY ALIGNED FARM PROFILE CARD */
.seller-home .sd-farm-panel { margin-bottom: 24px; padding: 24px; background: #ffffff; border: 1px solid #e2e8f0; border-radius: 12px; box-shadow: 0 4px 15px rgba(15, 23, 42, 0.03); }
.seller-home .sd-farm-content { display: flex; flex-wrap: wrap; gap: 24px; align-items: stretch; }
.seller-home .sd-farm-img-wrap { position: relative; width: 180px; height: 180px; border-radius: 10px; overflow: hidden; flex-shrink: 0; background: #f8fafc; border: 1px solid #e2e8f0; }
.seller-home .sd-farm-photo { width: 100%; height: 100%; object-fit: cover; display: block; }
.seller-home .sd-farm-placeholder { display: flex; flex-direction: column; align-items: center; justify-content: center; height: 100%; color: #94a3b8; font-size: 13px; }
.seller-home .sd-store-badge { position: absolute; bottom: 10px; left: 10px; background: rgba(255, 255, 255, 0.95); backdrop-filter: blur(4px); color: #0f172a; padding: 4px 10px; border-radius: 6px; font-size: 11px; font-weight: 700; display: flex; align-items: center; gap: 6px; box-shadow: 0 2px 8px rgba(0,0,0,0.15); }
.seller-home .sd-store-badge .dot { width: 8px; height: 8px; background: #10b981; border-radius: 50%; }
.seller-home .sd-store-badge.inactive .dot { background: #94a3b8; }
.seller-home .sd-farm-details { flex: 1; min-width: 0; display: flex; flex-direction: column; justify-content: center; }
.seller-home .sd-farm-header { display: flex; align-items: flex-start; justify-content: space-between; gap: 16px; margin-bottom: 16px; }
.seller-home .sd-farm-title { margin: 0; color: #2B6F9F; font-family: 'Plus Jakarta Sans', sans-serif; font-size: 24px; font-weight: 800; letter-spacing: -0.5px; line-height: 1.2; }
.seller-home .sd-farm-subtitle { margin: 4px 0 0; color: #64748b; font-size: 13px; display: flex; align-items: center; gap: 6px; }
.seller-home .sd-farm-stats-list { display: flex; flex-wrap: wrap; gap: 16px 40px; }
.seller-home .sd-stat-item { display: flex; flex-direction: column; gap: 2px; }
.seller-home .sd-stat-label { font-size: 10px; text-transform: uppercase; letter-spacing: 0.5px; color: #94a3b8; font-weight: 700; }
.seller-home .sd-stat-value { font-size: 13px; font-weight: 600; color: #1e293b; display: flex; align-items: center; gap: 6px; }
.seller-home .sd-stat-value i { color: #64748b; font-size: 14px; }

/* BUTTONS */
.seller-home .sd-btn-premium { 
    display: inline-flex; align-items: center; justify-content: center; 
    height: 38px; padding: 0 18px; border-radius: 8px; 
    font-size: 13px; font-weight: 600; text-decoration: none; cursor: pointer; 
    transition: all 0.2s ease; white-space: nowrap; 
    gap: 6px;
}
.seller-home .sd-btn-premium i { font-size: 16px; }

/* Fixed Blue Button */
.seller-home .sd-btn-premium-blue { 
    background: #2B6F9F; 
    color: #ffffff; 
    border: 1px solid #2B6F9F; 
    box-shadow: 0 4px 10px rgba(43, 111, 159, 0.2);
}
.seller-home .sd-btn-premium-blue:hover { 
    background: #1e567d; 
    border-color: #1e567d; 
    color: #fff; 
    transform: translateY(-1px);
    box-shadow: 0 6px 14px rgba(43, 111, 159, 0.3);
}

/* SELLER SALES AND ORDERS */
.seller-home .sd-section { margin-bottom: 24px; padding: 24px; }
.seller-home .sd-section-head { display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 14px; margin-bottom: 20px; }
.seller-home .sd-section-title { display: flex; align-items: center; gap: 12px; }
.seller-home .sd-section-icon { display: grid; place-items: center; width: 40px; height: 40px; flex-shrink: 0; background: #f1f5f9; color: #475569; border-radius: 10px; font-size: 18px; }
.seller-home .sd-section h2 { margin: 0; color: #183750; font-size: 18px; font-weight: 800; }
.seller-home .sd-section-head p { margin: 4px 0 0; color: #8194a6; font-size: 12px; }
.seller-home .sd-total-pill { padding: 8px 14px; border-radius: 999px; background: #f8fafc; border: 1px solid #e2e8f0; color: #334155; font-size: 12px; font-weight: 700; }
.seller-home .sd-chart { height: 240px; min-height: 240px; padding: 9px; border-radius: 8px; background: #fff; position: relative; }
.seller-home .sd-table-wrap { width: 100%; overflow-x: auto; }
.seller-home .sd-table { width: 100%; margin: 0; border-collapse: collapse; }
.seller-home .sd-table th { padding: 14px 12px; color: #64748b; background: #f8fafc; border-bottom: 1px solid #e2e8f0; font-size: 11px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.5px; white-space: nowrap; }
.seller-home .sd-table td { padding: 16px 12px; color: #334155; border-bottom: 1px solid #f1f5f9; font-size: 13px; vertical-align: middle; }
.seller-home .sd-table tbody tr:last-child td { border-bottom: 0; }
.seller-home .sd-table .sd-strong { color: #0f172a; font-weight: 700; }
.seller-home .sd-table .sd-muted { display: block; margin-top: 4px; color: #94a3b8; font-size: 11px; }
.seller-home .sd-badge { display: inline-flex; align-items: center; justify-content: center; padding: 5px 10px; border-radius: 6px; white-space: nowrap; font-size: 11px; font-weight: 700; }
.seller-home .sd-badge-success { color: #166534; background: #f0fdf4; border: 1px solid #bbf7d0; }
.seller-home .sd-badge-warning { color: #854d0e; background: #fefce8; border: 1px solid #fef08a; }
.seller-home .sd-badge-danger { color: #991b1b; background: #fef2f2; border: 1px solid #fecaca; }
.seller-home .sd-badge-info { color: #1e3a8a; background: #eff6ff; border: 1px solid #bfdbfe; }
.seller-home .sd-badge-neutral { color: #475569; background: #f8fafc; border: 1px solid #e2e8f0; }
.seller-home .sd-orders-empty { padding: 32px; text-align: center; color: #94a3b8; font-size: 14px; }
@media (max-width: 1150px) { .seller-home .sd-metrics { grid-template-columns: repeat(3, minmax(0, 1fr)); } }
@media (max-width: 850px) { .seller-home .sd-farm-content { flex-direction: column; } .seller-home .sd-farm-img-wrap { width: 100%; height: 220px; } .seller-home .sd-farm-header { flex-direction: column; gap: 12px; } .seller-home .sd-btn-premium { width: 100%; } }
@media (max-width: 620px) { .seller-home .sd-metrics { grid-template-columns: repeat(2, minmax(0, 1fr)); } }
@media (max-width: 420px) { .seller-home .sd-metrics { grid-template-columns: 1fr; } }

/* =====================================================
   PREMIUM BUYER HOMEPAGE (SYSTEM MATCH)
   ===================================================== */
.buyer-home {
    max-width: 1280px;
    margin: 0 auto;
    padding: 12px 24px 48px;
    font-family: 'Inter', sans-serif;
}

/* Premium Welcome Header */
.buyer-welcome {
    margin-bottom: 24px;
}

.buyer-welcome h1 {
    margin: 0;
    color: #2B6F9F; /* EXACT SIDEBAR BLUE */
    font-family: 'Plus Jakarta Sans', sans-serif;
    font-size: 28px; 
    font-weight: 800;
    letter-spacing: -0.5px;
    line-height: 1.3;
}

.buyer-welcome h1 span {
    color: #000000; /* BLACK NAME */
}

/* Hero Banner */
.buyer-home .buyer-market-hero.sf-feature-banner { position: relative; isolation: isolate; display: flex; align-items: center; min-height: 200px; width: 100%; padding: 24px 32px; margin-bottom: 32px; overflow: hidden; background: #eaf7ff; border: 1px solid #cfe3f0; border-radius: 16px; box-shadow: 0 5px 18px rgba(32, 89, 134, .06); }
.buyer-home .sf-feature-banner .sf-feature-image { position: absolute; inset: 0 0 0 28%; z-index: 0; overflow: hidden; background: #eaf7ff; }
.buyer-home .sf-feature-banner .sf-feature-image img { display: block; width: 100%; height: 100%; object-fit: cover; object-position: center 24%; }
.buyer-home .sf-feature-banner .sf-feature-image::after { content: ""; position: absolute; inset: 0; z-index: 1; pointer-events: none; background: linear-gradient(90deg, #eaf7ff 0%, rgba(234,247,255,.99) 10%, rgba(234,247,255,.83) 23%, rgba(234,247,255,.20) 44%, transparent 58%, transparent 80%, rgba(234,247,255,.60) 93%, #eaf7ff 100%); }
.buyer-home .sf-feature-banner .buyer-hero-content { position: relative; z-index: 2; flex: 0 1 48%; min-width: 0; max-width: 480px; padding: 0; }
.buyer-home .sf-feature-banner .buyer-hero-content h2 { 
    max-width: 430px; 
    margin: 0; 
    color: #2B6F9F; /* EXACT SIDEBAR BLUE */
    font-family: 'Plus Jakarta Sans', sans-serif; 
    font-size: clamp(24px, 2.5vw, 32px); 
    font-weight: 800; 
    line-height: 1.2; 
    letter-spacing: -0.5px; 
}

/* Featured Farms Toolbar */
.buyer-home .storefront-toolbar {
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 16px;
    margin-bottom: 20px;
    padding-bottom: 16px;
    border-bottom: 1px solid #e2e8f0;
}

.buyer-home .storefront-toolbar-left {
    display: flex;
    flex-direction: column;
    gap: 4px;
}

.buyer-home .storefront-section-title {
    margin: 0;
    color: #2B6F9F; 
    font-family: 'Plus Jakarta Sans', sans-serif;
    font-size: 22px;
    font-weight: 800;
    letter-spacing: -0.5px;
}

.buyer-home .storefront-toolbar-right {
    display: flex;
    align-items: center;
    gap: 16px;
}

/* PENDING ORDERS PILL */
.buyer-home .pending-orders-pill {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 8px 14px;
    background: #fff7ed; 
    border: 1px solid #fed7aa;
    color: #c2410c;
    border-radius: 8px; 
    font-size: 12px;
    font-weight: 700;
    text-decoration: none;
    transition: all 0.2s ease;
    box-shadow: 0 1px 2px rgba(194, 65, 12, 0.05);
}
.buyer-home .pending-orders-pill:hover {
    background: #ffedd5;
    border-color: #fdba74;
    transform: translateY(-1px);
    box-shadow: 0 4px 6px rgba(194, 65, 12, 0.1);
}

/* BROWSE ALL BUTTON */
.buyer-home .btn-browse-all {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    height: 38px;
    padding: 0 16px;
    background: #ffffff;
    border: 1px solid #cbd5e1;
    border-radius: 8px;
    color: #334155;
    font-size: 13px;
    font-weight: 600;
    text-decoration: none;
    transition: all 0.2s ease;
    box-shadow: 0 1px 2px rgba(0,0,0,0.02);
}
.buyer-home .btn-browse-all:hover {
    background: #f8fafc;
    border-color: #94a3b8;
    color: #2B6F9F; 
    transform: translateY(-1px);
    box-shadow: 0 4px 6px rgba(0,0,0,0.05);
}
.buyer-home .btn-browse-all i {
    transition: transform 0.2s ease;
}
.buyer-home .btn-browse-all:hover i {
    transform: translateX(3px); 
}

/* Farm Cards Grid */
.buyer-home .storefront-grid {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 20px;
}

.buyer-home .storefront-card {
    min-width: 0;
    display: flex;
    flex-direction: column;
    background: #ffffff;
    border: 1px solid #e2e8f0;
    border-radius: 12px;
    box-shadow: 0 2px 10px rgba(0,0,0,0.03);
    transition: transform 0.2s ease, box-shadow 0.2s ease;
    overflow: hidden;
}

.buyer-home .storefront-card:hover {
    transform: translateY(-4px);
    box-shadow: 0 12px 24px -5px rgba(0,0,0,0.08);
    border-color: #cbd5e1;
}

.buyer-home .storefront-card-link {
    display: flex;
    flex-direction: column;
    flex: 1;
    text-decoration: none;
    color: inherit;
}

.buyer-home .storefront-photo {
    width: 100%;
    height: 160px;
    object-fit: cover;
    background: #f1f5f9;
    border-bottom: 1px solid #f1f5f9;
}

.buyer-home .storefront-photo-placeholder {
    display: grid;
    place-items: center;
    color: #94a3b8;
    font-size: 24px;
}

.buyer-home .storefront-card-content {
    flex: 1;
    padding: 16px;
    display: flex;
    flex-direction: column;
}

/* Clean typography for farm name */
.buyer-home .storefront-name {
    margin: 0 0 8px;
    color: #0f172a;
    font-family: 'Plus Jakarta Sans', sans-serif;
    font-size: 15px;
    font-weight: 800;
    line-height: 1.3;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}

/* Clean location with proper icon alignment */
.buyer-home .storefront-location {
    margin: 0 0 12px;
    color: #64748b;
    font-size: 12px;
    line-height: 1.4;
    display: flex;
    align-items: center;
    gap: 5px;
    white-space: nowrap;
    overflow: hidden;
}

.buyer-home .storefront-location i {
    font-size: 12px;
    color: #94a3b8;
    flex-shrink: 0;
}

.buyer-home .storefront-location span {
    overflow: hidden;
    text-overflow: ellipsis;
}

/* Rating and Sales */
.buyer-home .storefront-rating-sales {
    display: flex;
    align-items: center;
    flex-wrap: wrap;
    gap: 8px;
    margin-bottom: 14px;
    color: #64748b;
    font-size: 11.5px;
    font-weight: 500;
    min-height: 18px;
}

.buyer-home .storefront-rating-stars {
    display: inline-flex;
    align-items: center;
    gap: 4px;
    color: #f59e0b;
    font-weight: 700;
}

.buyer-home .storefront-sales {
    color: #475569;
    font-weight: 600;
}

/* Price Row - pushed to bottom with a subtle separator */
.buyer-home .storefront-price-row {
    margin-top: auto;
    display: flex;
    align-items: baseline;
    gap: 4px;
    padding-top: 12px;
    border-top: 1px dashed #e2e8f0;
}

.buyer-home .storefront-price {
    color: #2B6F9F; 
    font-size: 20px;
    font-weight: 800;
    letter-spacing: -0.5px;
}

.buyer-home .storefront-unit {
    color: #94a3b8;
    font-size: 11px;
    font-weight: 600;
}

/* Stock indicator */
.buyer-home .storefront-stock {
    margin: 8px 0 0;
    color: #10b981;
    font-size: 12px;
    font-weight: 600;
}

.buyer-home .storefront-stock.out {
    color: #ef4444;
}

/* Action button area */
.buyer-home .storefront-card-action {
    padding: 0 16px 16px;
}

.buyer-home .storefront-card-action .btn {
    width: 100%;
    height: 38px;
    border-radius: 8px; 
    background: #2B6F9F; 
    color: #ffffff;
    font-size: 13px;
    font-weight: 700;
    display: flex;
    align-items: center;
    justify-content: center;
    text-decoration: none;
    transition: background 0.15s;
    border: none;
    cursor: pointer;
}

.buyer-home .storefront-card-action .btn:hover {
    background: #1e567d;
}

.buyer-home .storefront-card-action .btn:disabled {
    background: #f1f5f9;
    color: #94a3b8;
    cursor: not-allowed;
}

/* Empty State for No Farms */
.buyer-home .empty-farms {
    grid-column: 1 / -1;
    text-align: center;
    padding: 60px 20px;
    background: #ffffff;
    border: 1px dashed #cbd5e1;
    border-radius: 12px;
    color: #64748b;
}
.buyer-home .empty-farms i {
    font-size: 40px;
    color: #cbd5e1;
    margin-bottom: 12px;
}
.buyer-home .empty-farms h3 {
    margin: 0 0 8px;
    font-size: 18px;
    color: #0f172a;
}

/* Responsive */
@media (max-width: 1200px) { .buyer-home .storefront-grid { grid-template-columns: repeat(3, minmax(0, 1fr)); } }
@media (max-width: 900px) { 
    .buyer-home .storefront-grid { grid-template-columns: repeat(2, minmax(0, 1fr)); } 
    .buyer-home .buyer-market-hero.sf-feature-banner { min-height: 280px; align-items: flex-start; padding: 24px; } 
    .buyer-home .sf-feature-banner .buyer-hero-content { flex-basis: 100%; max-width: 100%; } 
    .buyer-home .sf-feature-banner .sf-feature-image { inset: 80px 0 0; } 
}
@media (max-width: 600px) { 
    .buyer-home { padding: 12px 16px 32px; }
    .buyer-home .storefront-grid { grid-template-columns: 1fr; } 
    .buyer-home .storefront-toolbar { flex-direction: column; align-items: flex-start; }
    .buyer-home .storefront-toolbar-right { width: 100%; justify-content: space-between; }
    .buyer-welcome h1 { font-size: 24px; }
}
</style>

<?php if ($isSellerHome): ?>
<!-- =====================================================
     SELLER DASHBOARD
===================================================== -->
<div class="seller-home">
    <!-- HERO SECTION -->
    <section class="sd-hero">
        <div class="sd-hero-media">
            <img src="<?php echo homeEscape($base_url . '/assets/css/img/banifarm.png'); ?>" alt="Salt farm landscape" loading="eager">
        </div>
        <div class="sd-hero-content">
            <div class="sd-hero-kicker">Seller Dashboard</div>
            <h1>Manage Your Salt Farm</h1>
            <p>Track inventory, monitor farm orders, and manage your operations from one clean dashboard.</p>
        </div>
    </section>

    <!-- METRIC CARDS -->
    <div class="sd-metrics">
        <div class="sd-panel sd-metric">
            <div class="sd-metric-icon blue">
                <svg viewBox="0 0 24 24"><path d="M3 9l9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"></path><polyline points="9 22 9 12 15 12 15 22"></polyline></svg>
            </div>
            <div class="sd-metric-label">Total Farms</div>
            <div class="sd-metric-value"><?php echo $farmCount; ?></div>
        </div>
        <div class="sd-panel sd-metric">
            <div class="sd-metric-icon green">
                <svg viewBox="0 0 24 24"><path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"></path><polyline points="3.27 6.96 12 12.01 20.73 6.96"></polyline><line x1="12" y1="22.08" x2="12" y2="12"></line></svg>
            </div>
            <div class="sd-metric-label">Inventory</div>
            <div class="sd-metric-value"><?php echo formatNumber($stock_sacks); ?> <span style="font-size:14px;font-weight:600;color:#64748b;">sacks</span></div>
        </div>
        <div class="sd-panel sd-metric">
            <div class="sd-metric-icon orange">
                <svg viewBox="0 0 24 24"><circle cx="12" cy="12" r="10"></circle><polyline points="12 6 12 12 16 14"></polyline></svg>
            </div>
            <div class="sd-metric-label">Pending Orders</div>
            <div class="sd-metric-value"><?php echo $pendingOrders; ?></div>
        </div>
        <div class="sd-panel sd-metric">
            <div class="sd-metric-icon purple">
                <svg viewBox="0 0 24 24"><polyline points="23 6 13.5 15.5 8.5 10.5 1 18"></polyline><polyline points="17 6 23 6 23 12"></polyline></svg>
            </div>
            <div class="sd-metric-label">Total Sales</div>
            <div class="sd-metric-value"><?php echo moneyFormat($totalSales); ?></div>
        </div>
        <div class="sd-panel sd-metric">
            <div class="sd-metric-icon blue">
                <svg viewBox="0 0 24 24"><rect x="3" y="4" width="18" height="18" rx="2" ry="2"></rect><line x1="16" y1="2" x2="16" y2="6"></line><line x1="8" y1="2" x2="8" y2="6"></line><line x1="3" y1="10" x2="21" y2="10"></line></svg>
            </div>
            <div class="sd-metric-label">Schedules</div>
            <div class="sd-metric-value"><?php echo $schedules; ?></div>
        </div>
    </div>

    <!-- PERFECTLY ALIGNED FARM PROFILE -->
    <section class="sd-farm-panel">
        <?php if ($farm): ?>
            <div class="sd-farm-content">
                <div class="sd-farm-img-wrap">
                    <?php if ($farmPhoto !== ''): ?>
                        <img src="<?php echo homeEscape($farmPhoto); ?>" alt="<?php echo homeEscape($farm['farm_name']); ?>" class="sd-farm-photo">
                    <?php else: ?>
                        <div class="sd-farm-placeholder">
                            <i class="ph ph-image" style="font-size:24px; margin-bottom:6px;"></i>
                            <span>No photo</span>
                        </div>
                    <?php endif; ?>
                    
                    <?php if (($farm['availability_status'] ?? '') === 'available'): ?>
                        <div class="sd-store-badge">
                            <span class="dot"></span> Available
                        </div>
                    <?php else: ?>
                        <div class="sd-store-badge inactive">
                            <span class="dot"></span> Unavailable
                        </div>
                    <?php endif; ?>
                </div>

                <div class="sd-farm-details">
                    <div class="sd-farm-header">
                        <div>
                            <h2 class="sd-farm-title"><?php echo homeEscape($farm['farm_name']); ?></h2>
                            <p class="sd-farm-subtitle">
                                <i class="ph-fill ph-seal-check" style="color: #3b82f6;"></i> Verified Seller
                            </p>
                        </div>
                        <div>
                            <!-- UPDATED BUTTON -->
                            <a href="<?php echo $base_url; ?>/user/farm/edit_farm.php" class="sd-btn-premium sd-btn-premium-blue">
                                <i class="ph ph-pencil-simple"></i> Edit Store
                            </a>
                        </div>
                    </div>
                    
                    <div class="sd-farm-stats-list">
                        <div class="sd-stat-item">
                            <span class="sd-stat-label">Location</span>
                            <span class="sd-stat-value"><i class="ph ph-map-pin"></i> <?php echo homeEscape($farm['location']); ?></span>
                        </div>
                        <div class="sd-stat-item">
                            <span class="sd-stat-label">Contact</span>
                            <span class="sd-stat-value"><i class="ph ph-phone"></i> <?php echo homeEscape($farm['contact_info']); ?></span>
                        </div>
                        <div class="sd-stat-item">
                            <span class="sd-stat-label">Inventory</span>
                            <span class="sd-stat-value"><i class="ph ph-package"></i> <?php echo formatNumber($stock_sacks); ?> Sacks</span>
                        </div>
                    </div>
                </div>
            </div>
        <?php else: ?>
            <div style="text-align:center; padding: 40px 20px; width: 100%;">
                <i class="ph ph-storefront" style="font-size:40px; color:#cbd5e1; margin-bottom:16px;"></i>
                <h2 style="margin:0 0 8px; font-size:20px; color:#0f172a;">No farm profile yet</h2>
                <p style="color:#64748b; margin-bottom:20px;">Create your farm first to start managing its inventory and orders.</p>
                <a href="<?php echo $base_url; ?>/user/farm/create_farm.php" class="sd-btn-premium sd-btn-premium-blue">
                    <i class="ph ph-plus-circle"></i> Create Farm
                </a>
            </div>
        <?php endif; ?>
    </section>

    <!-- SALES CHART -->
    <section class="sd-panel sd-section">
        <div class="sd-section-head">
            <div class="sd-section-title">
                <div class="sd-section-icon"><i class="ph ph-chart-line-up"></i></div>
                <div>
                    <h2>Monthly Sales</h2>
                    <p>Completed sales from your farm for the last 6 months</p>
                </div>
            </div>
            <span class="sd-total-pill"><?php echo moneyFormat($lastSixMonthsSales); ?> total</span>
        </div>
        <div class="sd-chart">
            <canvas id="monthlySalesChart"></canvas>
        </div>
    </section>

    <!-- RECENT ORDERS -->
    <section class="sd-panel sd-section">
        <div class="sd-section-head">
            <div class="sd-section-title">
                <div class="sd-section-icon"><i class="ph ph-receipt"></i></div>
                <div>
                    <h2>Recent Orders</h2>
                    <p>Latest orders placed with your farm</p>
                </div>
            </div>
        </div>
        <div class="sd-table-wrap">
            <table class="sd-table">
                <thead>
                    <tr>
                        <th>Order ID</th>
                        <th>Farm</th>
                        <th>Buyer</th>
                        <th>Sacks</th>
                        <th>Amount</th>
                        <th>Payment</th>
                        <th>Status</th>
                        <th>Date</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (!empty($recentOrderRows)): ?>
                        <?php foreach ($recentOrderRows as $order): ?>
                            <?php
                            $quantitySacks = round((float) ($order['quantity'] ?? 0), 2);
                            $orderStatus = $order['order_status'] ?? 'pending';
                            $paymentStatus = $order['payment_status'] ?? 'unpaid';
                            $paymentMethod = $order['payment_method'] ?? '';
                            $displayPayment = getDisplayPaymentStatus($orderStatus, $paymentStatus, $paymentMethod);
                            $dateText = !empty($order['order_date']) ? date('M d, Y', strtotime($order['order_date'])) : '—';
                            ?>
                            <tr>
                                <td class="sd-strong">#<?php echo (int) $order['order_id']; ?></td>
                                <td><?php echo homeEscape($order['farm_name']); ?></td>
                                <td><?php echo homeEscape($order['buyer_name']); ?></td>
                                <td class="sd-strong"><?php echo formatNumber($quantitySacks); ?></td>
                                <td class="sd-strong"><?php echo moneyFormat($order['total_amount']); ?></td>
                                <td>
                                    <?php echo paymentBadge($displayPayment); ?>
                                    <span class="sd-muted"><?php echo homeEscape(cleanLabel($paymentMethod)); ?></span>
                                </td>
                                <td><?php echo statusBadge($orderStatus); ?></td>
                                <td><?php echo homeEscape($dateText); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="8"><div class="sd-orders-empty">No recent orders found.</div></td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </section>
</div>

<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<script>
(function () {
    const canvas = document.getElementById('monthlySalesChart');
    if (!canvas || typeof Chart === 'undefined') return;
    const labels = <?php echo json_encode($chartLabels); ?>;
    const sales = <?php echo json_encode($chartSales, JSON_NUMERIC_CHECK); ?>;
    new Chart(canvas, {
        type: 'line',
        data: {
            labels: labels,
            datasets: [{
                label: 'Sales',
                data: sales,
                borderColor: '#2788c9',
                backgroundColor: 'rgba(65,157,211,0.10)',
                pointBackgroundColor: '#2788c9',
                pointBorderColor: '#ffffff',
                pointBorderWidth: 2,
                pointRadius: 4,
                pointHoverRadius: 6,
                borderWidth: 2.5,
                tension: 0.35,
                fill: true
            }]
        },
        options: {
            responsive: true, maintainAspectRatio: false, interaction: { intersect: false, mode: 'index' },
            plugins: { legend: { display: false }, tooltip: { callbacks: { label: function (context) { return '₱' + Number(context.raw).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 }); } } } },
            scales: { x: { grid: { display: false }, ticks: { color: '#8499aa' } }, y: { beginAtZero: true, ticks: { color: '#8499aa', callback: function (value) { return '₱' + Number(value).toLocaleString(); } }, grid: { color: '#eaf0f5' } } }
        }
    });
})();
</script>

<?php else: ?>
<!-- =====================================================
     PREMIUM BUYER HOMEPAGE (SYSTEM MATCH)
===================================================== -->
<div class="buyer-home">
    
    <!-- PREMIUM WELCOME HEADER -->
    <div class="buyer-welcome">
        <h1>Welcome back, <span><?php echo homeEscape($_SESSION['name'] ?? 'Buyer'); ?></span></h1>
    </div>

    <!-- SELLER APPLICATION ALERT (If Applicable) -->
    <?php if ($sellerStatusHome !== 'approved'): ?>
        <div class="card-modern mb-4">
            <?php if ($sellerStatusHome === 'pending'): ?>
                <strong>Seller application under review.</strong>
                <span class="text-muted small">An admin is reviewing your application.</span>
            <?php elseif ($sellerStatusHome === 'rejected'): ?>
                <div class="d-flex justify-content-between gap-3 flex-wrap">
                    <div>
                        <strong>Your seller application was rejected.</strong>
                        <?php if ($sellerReasonHome !== ''): ?>
                            <div class="text-muted small">Reason: <?php echo homeEscape($sellerReasonHome); ?></div>
                        <?php endif; ?>
                    </div>
                    <a href="<?php echo $base_url; ?>/user/profile.php#seller-application" class="btn btn-primary btn-sm">Review & Re-apply</a>
                </div>
            <?php else: ?>
                <div class="d-flex justify-content-between gap-3 flex-wrap">
                    <div>
                        <strong>Want to sell on the marketplace?</strong>
                        <div class="text-muted small">Apply to become an approved seller.</div>
                    </div>
                    <a href="<?php echo $base_url; ?>/user/profile.php#seller-application" class="btn btn-primary btn-sm">Become a Seller</a>
                </div>
            <?php endif; ?>
        </div>
    <?php endif; ?>

    <!-- HERO BANNER -->
    <section class="buyer-market-hero sf-feature-banner">
        <div class="buyer-hero-content">
            <h2>Discover salt directly from local farms</h2>
        </div>
        <div class="sf-feature-image">
            <img src="<?php echo homeEscape($base_url . '/assets/css/img/farmbani.png'); ?>" alt="Salt farm landscape" loading="eager">
        </div>
    </section>

    <!-- FEATURED PRODUCTS TOOLBAR -->
    <div class="storefront-toolbar">
        <div class="storefront-toolbar-left">
            <h2 class="storefront-section-title">Featured Products</h2>
        </div>
        <div class="storefront-toolbar-right">
            <?php if ($buyerPendingOrders > 0): ?>
                <a href="<?php echo $base_url; ?>/user/orders/my_orders.php" class="pending-orders-pill">
                    <i class="ph ph-clock-history" style="margin-right: 2px;"></i>
                    <?php echo $buyerPendingOrders; ?> pending order<?php echo $buyerPendingOrders !== 1 ? 's' : ''; ?>
                </a>
            <?php endif; ?>
            <a href="<?php echo $base_url; ?>/user/browse/browse_products.php" class="btn-browse-all">
                Browse All Products <i class="ph ph-arrow-right"></i>
            </a>
        </div>
    </div>

    <?php if ($isProductPreviewHome): ?>
        <div class="alert alert-info mb-3">
            <strong>Seller Preview:</strong> Only your products appear below. Drafts are not visible to buyers and cannot be ordered.
            <a href="<?php echo $base_url; ?>/user/home.php" class="ms-2">Exit Preview</a>
        </div>
    <?php elseif ($sellerStatusHome === 'approved'): ?>
        <div class="mb-3" style="font-size:13px;">
            <a href="<?php echo $base_url; ?>/user/home.php?preview=1">Preview my own product listings</a>
        </div>
    <?php endif; ?>

    <!-- Product cards link only to read-only product details (not legacy farm checkout). -->
    <?php if ($buyerProductLoadError): ?>
        <div class="empty-farms">
            <i class="ph ph-warning-circle"></i>
            <h3>Product listings could not be loaded</h3>
            <p>Please check the products table and database connection.</p>
        </div>
    <?php elseif (!empty($storefrontProducts)): ?>
        <div class="storefront-grid">
            <?php foreach ($storefrontProducts as $item): ?>
                <?php
                $photo = (string) ($item['product_photo'] ?? '');
                $safePhotoHome = preg_match('~^uploads/products/[a-zA-Z0-9_.-]+$~', $photo) === 1;
                ?>
                <article class="storefront-card">
                    <a class="storefront-card-link" href="<?php echo homeEscape($base_url . '/user/browse/product_details.php?product_id=' . (int) $item['product_id'] . ($isProductPreviewHome ? '&preview=1' : '')); ?>" aria-label="View details for <?php echo homeEscape($item['product_name']); ?>">
                    <?php if ($safePhotoHome): ?>
                        <img src="<?php echo homeEscape($base_url . '/' . $photo); ?>"
                             alt="<?php echo homeEscape($item['product_name']); ?>"
                             class="storefront-photo" loading="lazy">
                    <?php else: ?>
                        <div class="storefront-photo storefront-photo-placeholder"><i class="ph ph-image"></i></div>
                    <?php endif; ?>
                    <div class="storefront-card-content">
                        <h3 class="storefront-name" title="<?php echo homeEscape($item['product_name']); ?>">
                            <?php echo homeEscape($item['product_name']); ?>
                        </h3>
                        <p class="storefront-location">
                            <i class="ph ph-storefront"></i>
                            <span>Sold by <?php echo homeEscape($item['farm_name']); ?></span>
                        </p>
                        <?php if ($isProductPreviewHome): ?>
                            <p style="margin:0 0 8px;font-size:12px;color:#64748b;">
                                Status: <strong><?php echo homeEscape(ucfirst($item['status'])); ?></strong>
                            </p>
                        <?php endif; ?>
                        <div class="storefront-price-row">
                            <?php if ((float) $item['price_per_sack'] > 0): ?>
                                <span class="storefront-price"><?php echo moneyFormat($item['price_per_sack']); ?></span>
                                <span class="storefront-unit">/ sack</span>
                            <?php else: ?>
                                <span class="text-muted">Price unavailable</span>
                            <?php endif; ?>
                        </div>
                        <p style="color:#64748b;font-size:12px;margin:8px 0 0;">
                            <?php echo formatNumber($item['kg_per_sack']); ?> kg per sack
                        </p>
                    </div>
                    </a>
                    <div class="storefront-card-action">
                        <button type="button" class="btn" disabled title="Product-specific stock and checkout are not connected yet">
                            Ordering Coming Soon
                        </button>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>
    <?php else: ?>
        <div class="empty-farms">
            <i class="ph ph-shopping-bag"></i>
            <h3><?php echo $isProductPreviewHome ? 'No products in your farm yet' : 'No published products yet'; ?></h3>
            <p><?php echo $isProductPreviewHome
                ? 'Add products in My Salt Products to preview them here.'
                : 'Sellers can create products, but draft listings are not shown to buyers.'; ?></p>
        </div>
    <?php endif; ?>
</div>
<?php endif; ?>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const searchInput = document.getElementById('homeSearchInput');
    const noResults = document.getElementById('homeSearchNoResults');
    
    if (!searchInput) return;

    searchInput.addEventListener('input', function() {
        const keyword = this.value.toLowerCase().trim();
        let visibleCount = 0;

        const items = document.querySelectorAll('.storefront-card, .sd-metric');
        
        items.forEach(function(item) {
            const text = item.innerText.toLowerCase();
            if (keyword === '' || text.includes(keyword)) {
                item.style.display = ''; 
                visibleCount++;
            } else {
                item.style.display = 'none';
            }
        });

        if (noResults) {
            if (keyword !== '' && visibleCount === 0) {
                noResults.style.display = 'block';
            } else {
                noResults.style.display = 'none';
            }
        }
    });
});
</script>

<?php include("../includes/footer.php"); ?>