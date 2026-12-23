<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$base_url = "/saltfarm_system";

$currentRole = $_SESSION['role'] ?? '';
$name = $_SESSION['name'] ?? 'Guest';

$sellerStatus = 'none';
$sellerReason = null;

if ($currentRole == 'user' && isset($conn) && isset($_SESSION['user_id'])) {
    require_once __DIR__ . '/seller_check.php';
    $sellerInfo = getSellerStatus($conn, $_SESSION['user_id']);
    $sellerStatus = $sellerInfo['status'];
    $sellerReason = $sellerInfo['reason'];
}

if (!isset($_SESSION['current_view'])) {
    $_SESSION['current_view'] = 'buying';
}

if ($_SESSION['current_view'] === 'selling' && $sellerStatus !== 'approved') {
    $_SESSION['current_view'] = 'buying';
}

$currentView = $_SESSION['current_view'];

$uiThemeClass = 'theme-guest';
if ($currentRole === 'user') {
    $uiThemeClass = ($currentView === 'selling') ? 'theme-seller' : 'theme-buyer';
} elseif ($currentRole === 'admin') {
    $uiThemeClass = 'theme-admin';
} elseif ($currentRole === 'superadmin') {
    $uiThemeClass = 'theme-superadmin';
}

// UNREAD COUNTS
$sidebarUnreadCount = 0;
$sidebarChatUnreadCount = 0;

if (isset($conn) && isset($_SESSION['user_id']) && $currentRole === 'user') {
    $sidebarUserId = intval($_SESSION['user_id']);
    $current_view_safe = mysqli_real_escape_string($conn, $currentView);

    // Notification Count
    $sidebarNotifType = ($currentView === 'selling') ? 'seller' : 'buyer';
    $sidebarNotifType_safe = mysqli_real_escape_string($conn, $sidebarNotifType);
    $sidebarUnreadResult = mysqli_query($conn, "SELECT COUNT(*) AS total FROM notifications WHERE user_id = '$sidebarUserId' AND notification_type = '$sidebarNotifType_safe' AND is_read = 0");
    if ($sidebarUnreadResult) {
        $sidebarUnreadCount = intval(mysqli_fetch_assoc($sidebarUnreadResult)['total']);
    }

    // Chat Count (Now counts all unread messages across both views)
    $chatUnreadQuery = mysqli_query($conn, "SELECT COUNT(*) AS total FROM messages WHERE receiver_id = '$sidebarUserId' AND is_read = 0");
    if ($chatUnreadQuery) {
        $sidebarChatUnreadCount = intval(mysqli_fetch_assoc($chatUnreadQuery)['total']);
    }
}

$current_uri = $_SERVER['REQUEST_URI'] ?? '';
$current_page = basename($_SERVER['PHP_SELF']);
$is_home_page = ($current_page == 'home.php');

function isActive($path) { global $current_uri; return strpos($current_uri, $path) !== false ? "active" : ""; }
function isOpen($paths) { global $current_uri; foreach ($paths as $path) { if (strpos($current_uri, $path) !== false) return "show"; } return ""; }
function isExpanded($paths) { return isOpen($paths) == "show" ? "true" : "false"; }

$profile_link = "#";
if ($currentRole == 'user') { $profile_link = $base_url . "/user/profile.php"; } 
elseif ($currentRole == 'admin' || $currentRole == 'superadmin') { $profile_link = $base_url . "/admin/home.php"; }
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title>Salt Farm Management System</title>
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <script src="https://unpkg.com/@phosphor-icons/web"></script>
    
    <link href="<?php echo $base_url; ?>/assets/css/style.css" rel="stylesheet">
    <link href="<?php echo $base_url; ?>/assets/css/premium_theme.css" rel="stylesheet">

    <style>
        .app-wrapper { display: flex; min-height: 100vh; background-color: var(--theme-bg); }
        .sidebar { width: 260px; background-color: var(--theme-navy); color: #fff; height: 100vh; position: fixed; top: 0; left: 0; display: flex; flex-direction: column; padding: 24px 16px; overflow-y: auto; z-index: 1000; }
        .sidebar::-webkit-scrollbar { width: 4px; }
        .sidebar::-webkit-scrollbar-thumb { background: rgba(255,255,255,0.2); border-radius: 4px; }
        .sidebar-brand { display: flex; justify-content: center; align-items: center; margin-bottom: 24px; padding-bottom: 24px; border-bottom: 1px solid rgba(255,255,255,0.1); }
        .sidebar-logo { height: 70px; object-fit: contain; filter: brightness(0) invert(1); }
        .view-switcher { display: flex; background: rgba(255,255,255,0.1); border-radius: 99px; padding: 4px; margin-bottom: 24px; gap: 4px; }
        .view-switch-btn { flex: 1; display: flex; align-items: center; justify-content: center; gap: 6px; padding: 8px; border-radius: 99px; font-size: 13px; font-weight: 600; color: rgba(255,255,255,0.7); text-decoration: none; transition: all 0.2s; }
        .view-switch-btn.active { background: #fff; color: var(--theme-navy); box-shadow: 0 2px 8px rgba(0,0,0,0.2); }
        .menu-title { font-size: 11px; font-weight: 700; color: rgba(255,255,255,0.4); text-transform: uppercase; letter-spacing: 1px; margin: 20px 0 8px 12px; }
        .sidebar-link, .sidebar-dropdown-btn { display: flex; align-items: center; justify-content: space-between; padding: 10px 14px; margin-bottom: 4px; border-radius: 8px; color: rgba(255,255,255,0.8); font-size: 14px; font-weight: 500; text-decoration: none; background: transparent; border: none; transition: all 0.2s; width: 100%; text-align: left; }
        .sidebar-link span, .sidebar-dropdown-btn span { display: flex; align-items: center; gap: 12px; }
        .sidebar-link i, .sidebar-dropdown-btn i { font-size: 18px; }
        .sidebar-link:hover, .sidebar-dropdown-btn:hover { background: rgba(255,255,255,0.05); color: #fff; }
        .sidebar-link.active { background: var(--theme-gold); color: var(--theme-navy); font-weight: 700; }
        .sidebar-link.active i { color: var(--theme-navy); }
        .sidebar-dropdown-btn[aria-expanded="true"] .bi-chevron-down { transform: rotate(180deg); }
        .sidebar-submenu { padding-left: 40px; margin-bottom: 8px; }
        .sidebar-submenu a { display: block; padding: 8px 12px; color: rgba(255,255,255,0.6); font-size: 13.5px; text-decoration: none; border-radius: 6px; }
        .sidebar-submenu a:hover { color: #fff; }
        .sidebar-submenu a.active { color: var(--theme-gold); font-weight: 600; }
        .sidebar-badge { background: var(--theme-gold); color: var(--theme-navy); font-size: 11px; font-weight: 800; padding: 2px 8px; border-radius: 99px; margin-left: auto; }
        .main-content { flex: 1; margin-left: 260px; padding: 24px 32px; min-width: 0; }
        .topbar { display: flex; justify-content: space-between; align-items: center; margin-bottom: 32px; }
        .topbar-search-wrap { width: 400px; max-width: 100%; position: relative; }
        .topbar-search-wrap i { position: absolute; left: 16px; top: 12px; color: #94a3b8; font-size: 18px; }
        .topbar-search-input { width: 100%; height: 44px; border: 1px solid var(--theme-border); border-radius: 99px; padding: 0 16px 0 44px; font-size: 14px; background: #fff; outline: none; transition: 0.2s; }
        .topbar-search-input:focus { border-color: var(--theme-navy); box-shadow: 0 0 0 3px rgba(11,42,74,0.1); }
        .top-profile-link { display: flex; align-items: center; gap: 12px; text-decoration: none; padding: 6px 16px 6px 6px; border-radius: 99px; background: #fff; border: 1px solid var(--theme-border); transition: 0.2s; }
        .top-profile-link:hover { box-shadow: 0 4px 12px rgba(0,0,0,0.05); }
        .top-profile-name { font-size: 14px; font-weight: 700; color: var(--theme-navy); }
        .top-profile-avatar { width: 36px; height: 36px; border-radius: 50%; background: var(--theme-navy); color: #fff; display: flex; align-items: center; justify-content: center; font-size: 16px; }
        @media (max-width: 1024px) {
            .sidebar { transform: translateX(-100%); transition: transform 0.3s; }
            .main-content { margin-left: 0; padding: 16px; }
            .topbar-search-wrap { display: none; }
        }
    </style>
</head>

<body class="<?php echo htmlspecialchars($uiThemeClass); ?>">

<div class="app-wrapper">
    <aside class="sidebar">
        <div class="sidebar-brand">
            <img src="<?php echo $base_url; ?>/assets/css/img/logoo.png" alt="Salt Farm Logo" class="sidebar-logo">
        </div>

        <?php if ($currentRole == 'user') { ?>

            <?php if ($sellerStatus == 'approved') { ?>
                <div class="view-switcher">
                    <a class="view-switch-btn <?php echo $currentView == 'buying' ? 'active' : ''; ?>" href="<?php echo $base_url; ?>/user/switch_view.php?view=buying">
                        <i class="ph ph-shopping-cart"></i> Buyer
                    </a>
                    <a class="view-switch-btn <?php echo $currentView == 'selling' ? 'active' : ''; ?>" href="<?php echo $base_url; ?>/user/switch_view.php?view=selling">
                        <i class="ph ph-storefront"></i> Seller
                    </a>
                </div>
            <?php } ?>

            <div class="menu-title">Main</div>
            <a class="sidebar-link <?php echo isActive('/user/home.php'); ?>" href="<?php echo $base_url; ?>/user/home.php">
                <span><i class="ph ph-house"></i> Home</span>
            </a>

            <?php if ($currentView == 'selling' && $sellerStatus == 'approved') { ?>
                <div class="menu-title">Seller</div>
                <button class="sidebar-dropdown-btn" type="button" data-bs-toggle="collapse" data-bs-target="#farmMenu" aria-expanded="<?php echo isExpanded(['/user/farm/']); ?>">
                    <span><i class="ph ph-plant"></i> Farm Management</span>
                    <i class="bi bi-chevron-down"></i>
                </button>
                <div class="collapse sidebar-submenu <?php echo isOpen(['/user/farm/']); ?>" id="farmMenu">
                    <a class="<?php echo isActive('/user/farm/create_farm.php'); ?>" href="<?php echo $base_url; ?>/user/farm/create_farm.php">Create Farm</a>
                    <a class="<?php echo isActive('/user/farm/my_farm.php'); ?>" href="<?php echo $base_url; ?>/user/farm/my_farm.php">My Farm</a>
                    <a class="<?php echo isActive('/user/farm/pricing_options.php'); ?>" href="<?php echo $base_url; ?>/user/farm/pricing_options.php">Pricing & Options</a>
                    <a class="<?php echo isActive('/user/farm/manage_products.php'); ?>" href="<?php echo $base_url; ?>/user/farm/manage_products.php">My Products</a>
                </div>

                <button class="sidebar-dropdown-btn" type="button" data-bs-toggle="collapse" data-bs-target="#inventoryMenu" aria-expanded="<?php echo isExpanded(['/user/inventory/']); ?>">
                    <span><i class="ph ph-package"></i> Inventory</span>
                    <i class="bi bi-chevron-down"></i>
                </button>
                <div class="collapse sidebar-submenu <?php echo isOpen(['/user/inventory/']); ?>" id="inventoryMenu">
                    <a class="<?php echo isActive('/user/inventory/harvest.php'); ?>" href="<?php echo $base_url; ?>/user/inventory/harvest.php">Input Harvest</a>
                    <a class="<?php echo isActive('/user/inventory/inventory.php'); ?>" href="<?php echo $base_url; ?>/user/inventory/inventory.php">Inventory Records</a>
                    <a class="<?php echo isActive('/user/inventory/product_stock.php'); ?>" href="<?php echo $base_url; ?>/user/inventory/product_stock.php">Product Stock</a>
                </div>

                <a class="sidebar-link <?php echo isActive('/user/orders/farm_orders.php'); ?>" href="<?php echo $base_url; ?>/user/orders/farm_orders.php">
                    <span><i class="ph ph-receipt"></i> Farm Orders</span>
                </a>

            <?php } else { ?>
                <div class="menu-title">Buyer</div>
                <a class="sidebar-link <?php echo isActive('/user/browse/browse_products.php'); ?>" href="<?php echo $base_url; ?>/user/browse/browse_products.php">
                    <span><i class="ph ph-shopping-bag"></i> Browse Products</span>
                </a>

                <a class="sidebar-link <?php echo isActive('/user/orders/my_orders.php'); ?>" href="<?php echo $base_url; ?>/user/orders/my_orders.php">
                    <span><i class="ph ph-tote"></i> My Orders</span>
                </a>
                <?php if ($sellerStatus == 'none' || $sellerStatus == 'rejected') { ?>
                    <a class="sidebar-link" href="<?php echo $base_url; ?>/user/profile.php#seller-application"><span><i class="ph ph-storefront"></i> Become a Seller</span></a>
                <?php } elseif ($sellerStatus == 'pending') { ?>
                    <a class="sidebar-link" href="<?php echo $base_url; ?>/user/profile.php#seller-application"><span><i class="ph ph-hourglass"></i> Seller Application</span></a>
                <?php } ?>
            <?php } ?>

            <a class="sidebar-link <?php echo isActive('/user/schedule/schedule.php'); ?>" href="<?php echo $base_url; ?>/user/schedule/schedule.php">
                <span><i class="ph ph-calendar-blank"></i> Schedule</span>
            </a>

            <!-- NOTIFICATIONS & MESSAGES (Fixed to always show) -->
            <a class="sidebar-link <?php echo isActive('/user/notifications.php'); ?>" href="<?php echo $base_url; ?>/user/notifications.php">                
                <span style="width: 100%;"> <i class="ph ph-bell"></i> Notifications <?php if ($sidebarUnreadCount > 0) { ?> <span class="sidebar-badge" style="background: #dc2626; color: white; min-width: 22px; justify-content: center;">
                    <?php echo $sidebarUnreadCount > 99 ? '99+' : $sidebarUnreadCount; ?>
                </span>
            <?php } ?>
        </span>

            </a>

            <a class="sidebar-link <?php echo isActive('/user/messages.php'); ?>" href="<?php echo $base_url; ?>/user/messages.php">
                <span><i class="ph ph-chat-circle-text"></i> Messages
                <?php if ($sidebarChatUnreadCount > 0) { ?><span class="sidebar-badge"><?php echo $sidebarChatUnreadCount > 99 ? '99+' : $sidebarChatUnreadCount; ?></span><?php } ?>
                </span>
            </a>

            <div class="menu-title">Account</div>
            <a class="sidebar-link <?php echo isActive('/user/profile.php'); ?>" href="<?php echo $base_url; ?>/user/profile.php">
                <span><i class="ph ph-user-circle"></i> Profile Settings</span>
            </a>
            <a class="sidebar-link" href="<?php echo $base_url; ?>/auth/logout.php">
                <span><i class="ph ph-sign-out"></i> Logout</span>
            </a>

        <?php } elseif ($currentRole == 'admin' || $currentRole == 'superadmin') { ?>
            <div class="menu-title"><?php echo $currentRole === 'superadmin' ? 'Super Admin' : 'Admin'; ?></div>
            <a class="sidebar-link <?php echo isActive('/admin/home.php'); ?>" href="<?php echo $base_url; ?>/admin/home.php">
                <span><i class="ph ph-squares-four"></i> Dashboard</span>
            </a>
            <button class="sidebar-dropdown-btn" type="button" data-bs-toggle="collapse" data-bs-target="#adminManageMenu" aria-expanded="<?php echo isExpanded(['/admin/manage_users.php', '/admin/view_farms.php', '/admin/view_orders.php']); ?>">
                <span><i class="ph ph-sliders-horizontal"></i> Management</span>
                <i class="bi bi-chevron-down"></i>
            </button>
            <div class="collapse sidebar-submenu <?php echo isOpen(['/admin/manage_users.php', '/admin/view_farms.php', '/admin/view_orders.php']); ?>" id="adminManageMenu">
                <a class="<?php echo isActive('/admin/manage_users.php'); ?>" href="<?php echo $base_url; ?>/admin/manage_users.php">Manage Users</a>
                <a class="<?php echo isActive('/admin/view_farms.php'); ?>" href="<?php echo $base_url; ?>/admin/view_farms.php">View Farms</a>
                <a class="<?php echo isActive('/admin/view_orders.php'); ?>" href="<?php echo $base_url; ?>/admin/view_orders.php">View Orders</a>
            </div>
            <?php if ($currentRole === 'superadmin') { ?>
                <div class="menu-title">Administration</div>
                <a class="sidebar-link <?php echo isActive('/admin/manage_users.php'); ?>" href="<?php echo $base_url; ?>/admin/manage_users.php">
                    <span><i class="ph ph-shield-check"></i> Manage Admins</span>
                </a>
            <?php } ?>
            <button class="sidebar-dropdown-btn" type="button" data-bs-toggle="collapse" data-bs-target="#adminReportsMenu" aria-expanded="<?php echo isExpanded(['/admin/reports.php']); ?>">
                <span><i class="ph ph-chart-line-up"></i> Reports</span>
                <i class="bi bi-chevron-down"></i>
            </button>
            <div class="collapse sidebar-submenu <?php echo isOpen(['/admin/reports.php']); ?>" id="adminReportsMenu">
                <a class="<?php echo isActive('/admin/reports.php'); ?>" href="<?php echo $base_url; ?>/admin/reports.php">System Reports</a>
            </div>
            <div class="menu-title">Account</div>
            <a class="sidebar-link" href="<?php echo $base_url; ?>/auth/logout.php">
                <span><i class="ph ph-sign-out"></i> Logout</span>
            </a>
        <?php } ?>
    </aside>

    <main class="main-content">
        <?php if ($is_home_page) { ?>
            <div class="topbar">
                <div class="topbar-search-wrap">
                    <form class="topbar-search-form" id="homeSearchForm" autocomplete="off">
                        <i class="ph ph-magnifying-glass"></i>
                        <input type="text" id="homeSearchInput" class="topbar-search-input" placeholder="<?php echo ($currentRole === 'user' && $currentView === 'buying') ? 'Search farms or products...' : 'Search...'; ?>">
                    </form>
                </div>

                <div style="display:flex; align-items:center; gap:20px;">
                    <!-- NOTIFICATION BELL -->
                    <?php if ($currentRole == 'user') { ?>
                        <a href="<?php echo $base_url; ?>/user/notifications.php" style="color:var(--theme-muted); position:relative; text-decoration: none;">
                            <i class="ph ph-bell" style="font-size:24px;"></i>                           
                    <?php if ($sidebarUnreadCount > 0) { ?>
                       <span style=" position: absolute; top: -10px; right: -12px; background: #dc2626; color: white; min-width: 20px; height: 20px; padding: 0 5px; border-radius: 20px; font-size: 11px; font-weight: 700; display: flex; align-items: center; justify-content: center; border: 2px solid white; "> <?php echo $sidebarUnreadCount > 99 ? '99+' : $sidebarUnreadCount; ?> </span>
                    <?php } ?>

                        </a>

                        <!-- CHAT ICON -->
                        <a href="<?php echo $base_url; ?>/user/messages.php" style="color:var(--theme-muted); position:relative; text-decoration: none;">
                            <i class="ph ph-chat-circle" style="font-size:24px;"></i>
                            <?php if ($sidebarChatUnreadCount > 0) { ?>
                                <span style="position:absolute; top:-2px; right:-2px; background:#EF4444; width:10px; height:10px; border-radius:50%; border: 1.5px solid #fff;"></span>
                            <?php } ?>
                        </a>
                    <?php } ?>

                    <a href="<?php echo htmlspecialchars($profile_link); ?>" class="top-profile-link">
                        <div class="top-profile-avatar">
                            <i class="ph ph-user"></i>
                        </div>
                        <div class="top-profile-name"><?php echo htmlspecialchars($name); ?></div>
                        <i class="ph ph-caret-down" style="color:var(--theme-muted); font-size:12px;"></i>
                    </a>
                </div>
            </div>
        <?php } ?>

        <div class="content-area">
            <?php if ($is_home_page) { ?>
                <div class="search-no-results" id="homeSearchNoResults" style="display:none; padding:18px; background:#fff; border:1px solid #ddeaf2; border-radius:16px; text-align:center; margin-bottom:14px;">No matching results found.</div>
                <script>
                    document.addEventListener('DOMContentLoaded', function () {
                        const searchForm = document.getElementById('homeSearchForm');
                        const searchInput = document.getElementById('homeSearchInput');
                        const noResults = document.getElementById('homeSearchNoResults');
                        if (!searchInput) return;
                        function runHomeSearch() {
                            const keyword = searchInput.value.toLowerCase().trim();
                            const searchableItems = document.querySelectorAll('.farm-card, .sf-panel, .table tbody tr');
                            let visibleCount = 0;
                            searchableItems.forEach(function (item) {
                                const text = item.innerText.toLowerCase();
                                if (keyword === '' || text.includes(keyword)) {
                                    item.classList.remove('search-hidden');
                                    visibleCount++;
                                } else {
                                    item.classList.add('search-hidden');
                                }
                            });
                            if (noResults) {
                                if (keyword !== '' && visibleCount === 0) noResults.style.display = 'block';
                                else noResults.style.display = 'none';
                            }
                        }
                        searchInput.addEventListener('input', runHomeSearch);
                        if (searchForm) searchForm.addEventListener('submit', function (event) { event.preventDefault(); runHomeSearch(); });
                    });
                </script>
            <?php } ?>