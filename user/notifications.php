<?php
include("../includes/auth_check.php");
include("../config/database.php");

$base_url = "/saltfarm_system";

if (($_SESSION['role'] ?? '') !== 'user') {
    header("Location: " . $base_url . "/auth/login.php");
    exit();
}

$user_id = (int) ($_SESSION['user_id'] ?? 0);

$viewer_type = (
    ($_SESSION['current_view'] ?? 'buying') === 'selling'
) ? 'seller' : 'buyer';

$viewer_type_safe = mysqli_real_escape_string(
    $conn,
    $viewer_type
);


/* =========================================================
   HELPERS
========================================================= */

if (!function_exists('nfFormatDateTime')) {

    function nfFormatDateTime($date) {
        if (empty($date)) {
            return 'No date';
        }

        $timestamp = strtotime($date);

        return $timestamp
            ? date('M d, Y h:i A', $timestamp)
            : 'No date';
    }

    function nfNotificationIcon($message) {
        $message = strtolower((string) $message);

        if (strpos($message, 'payment') !== false) {
            return 'ph-credit-card';
        }

        if (
            strpos($message, 'schedule') !== false ||
            strpos($message, 'pickup') !== false ||
            strpos($message, 'delivery') !== false
        ) {
            return 'ph-calendar-check';
        }

        if (strpos($message, 'completed') !== false) {
            return 'ph-check-circle';
        }

        if (
            strpos($message, 'rejected') !== false ||
            strpos($message, 'cancelled') !== false
        ) {
            return 'ph-x-circle';
        }

        if (strpos($message, 'confirmed') !== false) {
            return 'ph-seal-check';
        }

        if (strpos($message, 'order') !== false) {
            return 'ph-receipt';
        }

        return 'ph-bell';
    }

    function nfGetOrderLink($conn, $message, $user_id) {

        if (!preg_match('/Order ID:\s*(\d+)/i', (string) $message, $matches)) {
            return '';
        }

        $order_id = (int) $matches[1];
        $user_id = (int) $user_id;

        $result = mysqli_query($conn, "
            SELECT orders.buyer_id, farms.farmer_id
            FROM orders
            INNER JOIN farms ON orders.farm_id = farms.farm_id
            WHERE orders.order_id = '$order_id'
            LIMIT 1
        ");

        if (!$result || mysqli_num_rows($result) === 0) {
            return '';
        }

        $order = mysqli_fetch_assoc($result);

        if ((int) $order['buyer_id'] === $user_id) {
            return "orders/order_details.php?order_id=" . $order_id;
        }

        if ((int) $order['farmer_id'] === $user_id) {
            return "orders/farm_order_details.php?order_id=" . $order_id;
        }

        return '';
    }
}


/* =========================================================
   OPEN NOTIFICATION
========================================================= */
if (isset($_GET['open_notification'])) {
    $notification_id = (int) $_GET['open_notification'];

    $result = mysqli_query($conn, "
        SELECT message
        FROM notifications
        WHERE notification_id = '$notification_id'
          AND user_id = '$user_id'
          AND notification_type = '$viewer_type_safe'
        LIMIT 1
    ");

    if ($result && mysqli_num_rows($result) > 0) {
        $notification = mysqli_fetch_assoc($result);
        $order_link = nfGetOrderLink($conn, $notification['message'], $user_id);

        mysqli_query($conn, "
            UPDATE notifications
            SET is_read = 1
            WHERE notification_id = '$notification_id'
              AND user_id = '$user_id'
              AND notification_type = '$viewer_type_safe'
        ");

        if ($order_link !== '') {
            header("Location: " . $order_link);
            exit();
        }
    }

    header("Location: notifications.php");
    exit();
}


/* =========================================================
   MARK ONE AS READ
========================================================= */
if (isset($_GET['mark_read'])) {
    $notification_id = (int) $_GET['mark_read'];
    mysqli_query($conn, "
        UPDATE notifications
        SET is_read = 1
        WHERE notification_id = '$notification_id'
          AND user_id = '$user_id'
          AND notification_type = '$viewer_type_safe'
    ");
    header("Location: notifications.php");
    exit();
}


/* =========================================================
   MARK ALL AS READ
========================================================= */
if (isset($_GET['mark_all_read'])) {
    mysqli_query($conn, "
        UPDATE notifications
        SET is_read = 1
        WHERE user_id = '$user_id'
          AND notification_type = '$viewer_type_safe'
          AND is_read = 0
    ");
    header("Location: notifications.php");
    exit();
}


/* =========================================================
   FETCH NOTIFICATIONS
========================================================= */
$notificationsQuery = mysqli_query($conn, "
    SELECT notification_id, message, is_read, created_at
    FROM notifications
    WHERE user_id = '$user_id'
      AND notification_type = '$viewer_type_safe'
    ORDER BY is_read ASC, created_at DESC
");

$notificationRows = [];
$totalNotifications = 0;
$unreadCount = 0;
$readCount = 0;

if ($notificationsQuery) {
    while ($row = mysqli_fetch_assoc($notificationsQuery)) {
        $notificationRows[] = $row;
        $totalNotifications++;
        if ((int) $row['is_read'] === 0) {
            $unreadCount++;
        } else {
            $readCount++;
        }
    }
}

include("../includes/header.php");
?>

<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@500;600;700;800&family=Inter:wght@400;500;600&display=swap" rel="stylesheet">
<script src="https://unpkg.com/@phosphor-icons/web"></script>

<style>
/* =====================================================
   NOTIFICATIONS | PREMIUM CLEAN DESIGN
   ===================================================== */
.nf-page {
    width: min(100%, 900px);
    max-width: 900px;
    margin: 8px auto 40px;
    display: grid;
    gap: 20px;
    font-family: 'Inter', -apple-system, BlinkMacSystemFont, sans-serif;
    color: #1e293b;
}

/* Panels */
.nf-page .nf-panel {
    background: #ffffff;
    border: 1px solid #e2e8f0;
    border-radius: 16px;
    box-shadow: 0 4px 15px -3px rgba(0,0,0,0.03);
    overflow: hidden;
}

/* Header */
.nf-page .nf-header {
    padding: 24px;
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 16px;
    border-bottom: 1px solid #f1f5f9;
}
.nf-page .nf-title {
    margin: 0;
    font-family: 'Plus Jakarta Sans', sans-serif;
    font-size: 24px;
    font-weight: 800;
    color: #2B6F9F;
    display: flex;
    align-items: center;
    gap: 10px;
}
.nf-page .nf-title i { font-size: 26px; }
.nf-page .nf-subtitle {
    margin: 6px 0 0;
    color: #64748b;
    font-size: 14px;
    font-weight: 500;
}

/* Header Actions */
.nf-page .nf-header-actions {
    display: flex;
    align-items: center;
    flex-wrap: wrap;
    gap: 10px;
}
.nf-page .nf-header-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 6px;
    height: 38px;
    padding: 0 16px;
    background: #fff;
    border: 1px solid #e2e8f0;
    border-radius: 8px;
    color: #475569;
    font-size: 13px;
    font-weight: 600;
    text-decoration: none;
    transition: all 0.2s;
}
.nf-page .nf-header-btn i { font-size: 16px; }
.nf-page .nf-header-btn:hover { background: #f8fafc; color: #0f172a; border-color: #cbd5e1; }
.nf-page .nf-header-btn.primary {
    background: #2B6F9F;
    border-color: #2B6F9F;
    color: #fff;
    box-shadow: 0 4px 10px rgba(43, 111, 159, 0.2);
}
.nf-page .nf-header-btn.primary:hover {
    background: #1e567d;
    border-color: #1e567d;
    transform: translateY(-1px);
    box-shadow: 0 6px 14px rgba(43, 111, 159, 0.3);
}

/* Toolbar */
.nf-page .nf-list-panel { padding: 24px; }
.nf-page .nf-toolbar {
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 16px;
    margin-bottom: 16px;
}
.nf-page .nf-toolbar-title {
    margin: 0;
    font-family: 'Plus Jakarta Sans', sans-serif;
    font-size: 18px;
    font-weight: 800;
    color: #0f172a;
}
.nf-page .nf-search {
    position: relative;
    width: 280px;
    max-width: 100%;
}
.nf-page .nf-search i {
    position: absolute;
    left: 14px;
    top: 50%;
    transform: translateY(-50%);
    color: #94a3b8;
    font-size: 16px;
    pointer-events: none;
}
.nf-page .nf-search input {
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
.nf-page .nf-search input:focus {
    border-color: #2B6F9F;
    background: #ffffff;
    box-shadow: 0 0 0 3px rgba(43, 111, 159, 0.1);
}

/* Filters */
.nf-page .nf-filters {
    display: flex;
    align-items: center;
    flex-wrap: wrap;
    gap: 8px;
    margin-bottom: 20px;
}
.nf-page .nf-filter {
    padding: 8px 16px;
    border: 1px solid #e2e8f0;
    border-radius: 8px;
    background: #ffffff;
    color: #475569;
    font-size: 13px;
    font-weight: 600;
    cursor: pointer;
    transition: all 0.2s;
}
.nf-page .nf-filter:hover { background: #f8fafc; border-color: #cbd5e1; }
.nf-page .nf-filter.active {
    background: #2B6F9F;
    border-color: #2B6F9F;
    color: #ffffff;
    box-shadow: 0 2px 8px rgba(43, 111, 159, 0.25);
}

/* Notification List */
.nf-page .nf-items { display: grid; gap: 12px; }
.nf-page .nf-item {
    display: grid;
    grid-template-columns: 44px minmax(0, 1fr) auto;
    align-items: center;
    gap: 16px;
    padding: 16px;
    background: #ffffff;
    border: 1px solid #e2e8f0;
    border-radius: 12px;
    transition: all 0.2s;
}
.nf-page .nf-item:hover { border-color: #cbd5e1; box-shadow: 0 4px 12px rgba(0,0,0,0.03); }
.nf-page .nf-item.unread {
    background: #f0f9ff;
    border-left: 4px solid #2B6F9F;
}
.nf-page .nf-item[hidden],
.nf-page .nf-no-results[hidden] { display: none !important; }

/* Icon */
.nf-page .nf-icon {
    display: grid;
    place-items: center;
    width: 44px;
    height: 44px;
    background: #f8fafc;
    border: 1px solid #e2e8f0;
    border-radius: 10px;
    color: #64748b;
    font-size: 20px;
}
.nf-page .nf-item.unread .nf-icon {
    background: #ffffff;
    border-color: #bae6fd;
    color: #2B6F9F;
}

/* Message */
.nf-page .nf-message {
    margin: 0;
    color: #475569;
    font-size: 14px;
    font-weight: 500;
    line-height: 1.5;
    overflow-wrap: anywhere;
}
.nf-page .nf-item.unread .nf-message {
    color: #0f172a;
    font-weight: 600;
}

/* Time & Status */
.nf-page .nf-time {
    display: flex;
    align-items: center;
    flex-wrap: wrap;
    gap: 8px;
    margin-top: 6px;
    color: #94a3b8;
    font-size: 12px;
    font-weight: 500;
}
.nf-page .nf-time i { font-size: 14px; }
.nf-page .nf-status {
    display: inline-flex;
    align-items: center;
    padding: 4px 8px;
    border-radius: 6px;
    background: #f1f5f9;
    color: #64748b;
    font-size: 10px;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.5px;
}
.nf-page .nf-status.unread {
    background: #e0f2fe;
    color: #0284c7;
}

/* Actions */
.nf-page .nf-actions {
    display: flex;
    align-items: center;
    justify-content: flex-end;
    flex-wrap: wrap;
    gap: 8px;
}
.nf-page .nf-action {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    height: 34px;
    padding: 0 14px;
    border: 1px solid #e2e8f0;
    border-radius: 8px;
    background: #ffffff;
    color: #475569;
    font-size: 12px;
    font-weight: 600;
    text-decoration: none;
    transition: all 0.2s;
}
.nf-page .nf-action:hover { background: #f8fafc; color: #0f172a; border-color: #cbd5e1; }
.nf-page .nf-action.primary {
    background: #2B6F9F;
    border-color: #2B6F9F;
    color: #ffffff;
}
.nf-page .nf-action.primary:hover {
    background: #1e567d;
    border-color: #1e567d;
}

/* Empty State */
.nf-page .nf-empty {
    min-height: 300px;
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    padding: 40px 20px;
    text-align: center;
}
.nf-page .nf-empty-icon {
    display: grid;
    place-items: center;
    width: 72px;
    height: 72px;
    margin-bottom: 20px;
    background: #f0f9ff;
    border: 1px solid #e0f2fe;
    border-radius: 20px;
    color: #2B6F9F;
    font-size: 32px;
}
.nf-page .nf-empty h3 {
    margin: 0 0 8px;
    color: #0f172a;
    font-size: 20px;
    font-weight: 800;
}
.nf-page .nf-empty p {
    margin: 0;
    color: #64748b;
    font-size: 14px;
    font-weight: 500;
}

/* Responsive */
@media (max-width: 700px) {
    .nf-page .nf-item { grid-template-columns: 40px minmax(0, 1fr); }
    .nf-page .nf-actions { grid-column: 2; justify-content: flex-start; margin-top: 8px; }
}
@media (max-width: 550px) {
    .nf-page .nf-header { padding: 20px; }
    .nf-page .nf-list-panel { padding: 20px; }
    .nf-page .nf-search { width: 100%; }
    .nf-page .nf-title { font-size: 20px; }
}
</style>

<div class="nf-page">

    <!-- PAGE HEADER -->
    <header class="nf-panel nf-header">
        <div>
            <h1 class="nf-title">
                <i class="ph-fill ph-bell"></i> Notifications
            </h1>
            <p class="nf-subtitle">
                View order updates, payment alerts, schedules, and system messages.
            </p>
        </div>

        <div class="nf-header-actions">
            <?php if ($unreadCount > 0): ?>
                <a href="notifications.php?mark_all_read=1" class="nf-header-btn primary">
                    <i class="ph ph-checks"></i>
                    Mark All Read
                </a>
            <?php endif; ?>

            <a href="home.php" class="nf-header-btn">
                <i class="ph ph-arrow-left"></i>
                Back Home
            </a>
        </div>
    </header>

    <!-- NOTIFICATION LIST -->
    <section class="nf-panel nf-list-panel">

        <div class="nf-toolbar">
            <h2 class="nf-toolbar-title">Notification List</h2>

            <label class="nf-search">
                <i class="ph ph-magnifying-glass" aria-hidden="true"></i>
                <input type="search" id="notifSearchInput" placeholder="Search notifications..." aria-label="Search notifications">
            </label>
        </div>

        <!-- FILTERS -->
        <div class="nf-filters" role="group" aria-label="Filter notifications">
            <button type="button" class="nf-filter active" data-filter="all" aria-pressed="true">All</button>
            <button type="button" class="nf-filter" data-filter="unread" aria-pressed="false">Unread</button>
            <button type="button" class="nf-filter" data-filter="read" aria-pressed="false">Read</button>
        </div>

        <?php if ($totalNotifications === 0): ?>
            <!-- EMPTY STATE -->
            <div class="nf-empty">
                <div class="nf-empty-icon">
                    <i class="ph ph-bell-slash"></i>
                </div>
                <h3>No notifications yet</h3>
                <p>Order and payment updates will appear here.</p>
            </div>
        <?php else: ?>
            <!-- NO SEARCH RESULTS -->
            <div id="notifNoResults" class="nf-empty nf-no-results" hidden>
                <div class="nf-empty-icon">
                    <i class="ph ph-magnifying-glass"></i>
                </div>
                <h3>No matching notifications</h3>
                <p>Try another keyword or filter.</p>
            </div>

            <!-- ITEMS -->
            <div class="nf-items" id="notifList">
                <?php foreach ($notificationRows as $row):
                    $notification_id = (int) $row['notification_id'];
                    $message = (string) ($row['message'] ?? '');
                    $is_read = (int) ($row['is_read'] ?? 0);
                    $status_text = $is_read === 0 ? 'unread' : 'read';
                    $icon = nfNotificationIcon($message);
                    $order_link = nfGetOrderLink($conn, $message, $user_id);
                    $date_text = nfFormatDateTime($row['created_at'] ?? '');
                    $search_text = strtolower($message . ' ' . $status_text . ' ' . $date_text);
                ?>
                    <article class="nf-item <?php echo $status_text; ?>" data-status="<?php echo $status_text; ?>" data-search="<?php echo htmlspecialchars($search_text, ENT_QUOTES, 'UTF-8'); ?>">
                        
                        <!-- ICON -->
                        <div class="nf-icon">
                            <i class="ph <?php echo htmlspecialchars($icon); ?>" aria-hidden="true"></i>
                        </div>

                        <!-- MESSAGE -->
                        <div>
                            <p class="nf-message">
                                <?php echo nl2br(htmlspecialchars($message, ENT_QUOTES, 'UTF-8')); ?>
                            </p>
                            <div class="nf-time">
                                <i class="ph ph-clock" aria-hidden="true"></i>
                                <span><?php echo htmlspecialchars($date_text); ?></span>
                                <span class="nf-status <?php echo $status_text; ?>">
                                    <?php echo $is_read === 0 ? 'Unread' : 'Read'; ?>
                                </span>
                            </div>
                        </div>

                        <!-- ACTIONS -->
                        <div class="nf-actions">
                            <?php if ($order_link !== ''): ?>
                                <a href="notifications.php?open_notification=<?php echo $notification_id; ?>" class="nf-action">
                                    View Order
                                </a>
                            <?php endif; ?>

                            <?php if ($is_read === 0): ?>
                                <a href="notifications.php?mark_read=<?php echo $notification_id; ?>" class="nf-action primary">
                                    Mark Read
                                </a>
                            <?php endif; ?>
                        </div>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>

    </section>
</div>

<!-- SEARCH AND FILTER SCRIPT -->
<script>
document.addEventListener('DOMContentLoaded', function () {
    const search = document.getElementById('notifSearchInput');
    const buttons = Array.from(document.querySelectorAll('.nf-filter'));
    const items = Array.from(document.querySelectorAll('.nf-item'));
    const list = document.getElementById('notifList');
    const noResults = document.getElementById('notifNoResults');
    let activeFilter = 'all';

    function applyFilters() {
        const keyword = (search ? search.value : '').toLowerCase().trim();
        let visibleCount = 0;

        items.forEach(function (item) {
            const status = item.dataset.status || 'read';
            const text = (item.dataset.search || '').toLowerCase();
            const matches = (activeFilter === 'all' || status === activeFilter) && text.includes(keyword);

            item.hidden = !matches;
            if (matches) {
                visibleCount++;
            }
        });

        if (noResults) {
            noResults.hidden = visibleCount !== 0;
        }
        if (list) {
            list.style.display = visibleCount === 0 ? 'none' : 'grid';
        }
    }

    if (search) {
        search.addEventListener('input', applyFilters);
    }

    buttons.forEach(function (button) {
        button.addEventListener('click', function () {
            activeFilter = button.dataset.filter || 'all';
            buttons.forEach(function (item) {
                const selected = item === button;
                item.classList.toggle('active', selected);
                item.setAttribute('aria-pressed', String(selected));
            });
            applyFilters();
        });
    });

    applyFilters();
});
</script>

<?php include("../includes/footer.php"); ?>