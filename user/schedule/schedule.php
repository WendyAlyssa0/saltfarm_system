<?php
include("../../includes/auth_check.php");
include("../../config/database.php");
include("../../includes/order_unit_helper.php");

$base_url = "/saltfarm_system";

if (($_SESSION['role'] ?? '') !== 'user') {
    header("Location: " . $base_url . "/auth/login.php");
    exit();
}

$user_id = (int) ($_SESSION['user_id'] ?? 0);
$today = date('Y-m-d');

/* =========================================================
   HELPERS
========================================================= */
if (!function_exists('sfScheduleNumber')) {
    function sfScheduleNumber($number) {
        return rtrim(rtrim(number_format((float)$number, 2), '0'), '.');
    }

    function sfScheduleMoney($number) {
        return '&#8369;' . number_format((float)$number, 2);
    }

    function sfScheduleLabel($value) {
        $value = strtolower(trim((string)$value));
        if ($value === 'bank_deposit') return 'Bank';
        if ($value === 'pending_verification') return 'For Review';
        if ($value === '') return 'Not set';
        return ucwords(str_replace('_', ' ', $value));
    }

    function sfScheduleViewStatus($date, $orderStatus, $today) {
        $orderStatus = strtolower((string)$orderStatus);
        if ($orderStatus === 'completed') return 'completed';
        if ($date === $today) return 'today';
        if ($date > $today) return 'upcoming';
        return 'past';
    }

    function sfScheduleBadge($value, $kind = 'order') {
        $value = strtolower(trim((string)$value));
        $label = sfScheduleLabel($value);
        $tone = 'gray';

        if ($kind === 'schedule') {
            if ($value === 'today') $tone = 'orange';
            elseif ($value === 'upcoming') $tone = 'blue';
            elseif ($value === 'completed') $tone = 'green';
        } elseif ($kind === 'payment') {
            if ($value === 'paid') $tone = 'green';
            elseif ($value === 'pending_verification') $tone = 'orange';
            elseif ($value === 'rejected') $tone = 'red';
            elseif ($value === 'unpaid' || $value === '') $label = 'Unpaid';
        } else {
            if (in_array($value, ['completed', 'delivered'], true)) $tone = 'green';
            elseif (in_array($value, ['confirmed', 'out_for_delivery'], true)) $tone = 'blue';
            elseif (in_array($value, ['scheduled', 'preparing', 'ready_for_pickup'], true)) $tone = 'cyan';
            elseif ($value === 'pending') $tone = 'orange';
            elseif ($value === 'on_hold') $tone = 'yellow';
            elseif (in_array($value, ['cancelled', 'rejected'], true)) $label = 'Cancelled';
        }

        return '<span class="sch-badge sch-' . $tone . '">' . htmlspecialchars($label, ENT_QUOTES, 'UTF-8') . '</span>';
    }
}

/* =========================================================
   FETCH SCHEDULES
========================================================= */
$schedulesQuery = mysqli_query($conn, "
    SELECT
        schedules.schedule_id, schedules.schedule_date, schedules.schedule_time, schedules.schedule_type,
        orders.*,
        farms.farm_name, farms.location, farms.farmer_id,
        buyer.name AS buyer_name, buyer.contact_number AS buyer_contact,
        farmer.name AS farmer_name, farmer.contact_number AS farmer_contact,
        payments.payment_method, payments.payment_status
    FROM schedules
    INNER JOIN orders ON schedules.order_id = orders.order_id
    INNER JOIN farms ON orders.farm_id = farms.farm_id
    INNER JOIN users AS buyer ON orders.buyer_id = buyer.user_id
    INNER JOIN users AS farmer ON farms.farmer_id = farmer.user_id
    LEFT JOIN payments ON orders.order_id = payments.order_id
    WHERE orders.buyer_id = '$user_id' OR farms.farmer_id = '$user_id'
    ORDER BY 
        CASE WHEN schedules.schedule_date >= CURDATE() THEN 0 ELSE 1 END ASC,
        schedules.schedule_date ASC, schedules.schedule_time ASC, schedules.schedule_id DESC
");

$scheduleRows = [];
$totalSchedules = 0;
$todaySchedules = 0;
$upcomingSchedules = 0;
$completedSchedules = 0;

if ($schedulesQuery) {
    while ($row = mysqli_fetch_assoc($schedulesQuery)) {
        $status = sfScheduleViewStatus($row['schedule_date'], $row['order_status'], $today);
        $row['schedule_view_status'] = $status;
        $scheduleRows[] = $row;
        $totalSchedules++;
        if ($status === 'today') $todaySchedules++;
        if ($status === 'upcoming') $upcomingSchedules++;
        if ($status === 'completed') $completedSchedules++;
    }
}

include("../../includes/header.php");
?>

<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@500;600;700;800&family=Inter:wght@400;500;600&display=swap" rel="stylesheet">
<script src="https://unpkg.com/@phosphor-icons/web"></script>

<style>
/* =====================================================
   SCHEDULE PAGE | CLEAN MINIMALIST DESIGN
   ===================================================== */
.sch-page {
    width: 100%;
    max-width: 1000px;
    margin: 8px auto 40px;
    display: grid;
    gap: 24px;
    font-family: 'Inter', sans-serif;
    color: #1e293b;
}

/* Header */
.sch-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 16px;
    padding-bottom: 16px;
    border-bottom: 1px solid #e2e8f0;
}
.sch-header h1 {
    margin: 0;
    font-family: 'Plus Jakarta Sans', sans-serif;
    font-size: 26px;
    font-weight: 800;
    color: #2B6F9F;
    letter-spacing: -0.5px;
}
.sch-header-actions {
    display: flex;
    gap: 10px;
}
.sch-btn {
    display: inline-flex; align-items: center; justify-content: center; gap: 6px;
    height: 38px; padding: 0 16px; border-radius: 8px;
    font-size: 13px; font-weight: 600; text-decoration: none; transition: all .2s;
}
.sch-btn-back { background: #fff; border: 1px solid #cbd5e1; color: #475569; }
.sch-btn-back:hover { background: #f8fafc; color: #0f172a; }
.sch-btn-primary { background: #2B6F9F; border: 1px solid #2B6F9F; color: #fff; box-shadow: 0 4px 10px rgba(43,111,159,0.2); }
.sch-btn-primary:hover { background: #1e567d; border-color: #1e567d; transform: translateY(-1px); }

/* Stats */
.sch-stats { display: grid; grid-template-columns: repeat(4, 1fr); gap: 16px; }
.sch-stat {
    background: #fff; border: 1px solid #e2e8f0; border-radius: 16px;
    padding: 20px; display: flex; align-items: center; gap: 16px;
    box-shadow: 0 4px 15px -3px rgba(0,0,0,0.03);
}
.sch-stat-icon {
    display: grid; place-items: center; width: 44px; height: 44px; flex: none;
    border-radius: 10px; font-size: 22px;
}
.sch-stat.total .sch-stat-icon { background: #f0f9ff; color: #2B6F9F; }
.sch-stat.today .sch-stat-icon { background: #fff7ed; color: #ea580c; }
.sch-stat.upcoming .sch-stat-icon { background: #eff6ff; color: #2563eb; }
.sch-stat.completed .sch-stat-icon { background: #ecfdf5; color: #059669; }
.sch-stat-label { color: #64748b; font-size: 12px; font-weight: 700; margin: 0 0 4px; text-transform: uppercase; letter-spacing: 0.5px; }
.sch-stat-value { color: #0f172a; font-family: 'Plus Jakarta Sans', sans-serif; font-size: 24px; font-weight: 800; line-height: 1; }

/* Toolbar */
.sch-toolbar {
    background: #fff; border: 1px solid #e2e8f0; border-radius: 16px;
    padding: 20px 24px; box-shadow: 0 4px 15px -3px rgba(0,0,0,0.03);
    display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 16px;
}
.sch-search { position: relative; width: 280px; max-width: 100%; }
.sch-search i { position: absolute; left: 14px; top: 50%; transform: translateY(-50%); color: #94a3b8; font-size: 16px; }
.sch-search input {
    width: 100%; height: 40px; padding: 0 14px 0 40px; border: 1px solid #e2e8f0; border-radius: 99px;
    background: #f8fafc; color: #0f172a; font-size: 13px; outline: none; transition: all .2s;
}
.sch-search input:focus { border-color: #2B6F9F; background: #fff; box-shadow: 0 0 0 3px rgba(43,111,159,.1); }

.sch-filters { display: flex; align-items: center; flex-wrap: wrap; gap: 8px; }
.sch-filter {
    padding: 8px 16px; border: 1px solid #e2e8f0; border-radius: 8px; background: #fff;
    color: #475569; font-size: 13px; font-weight: 600; cursor: pointer; transition: all .2s;
}
.sch-filter:hover { background: #f8fafc; border-color: #cbd5e1; }
.sch-filter.active { background: #2B6F9F; border-color: #2B6F9F; color: #fff; box-shadow: 0 2px 8px rgba(43,111,159,.25); }

/* List & Cards */
.sch-list { display: grid; gap: 16px; }
.sch-card {
    background: #fff; border: 1px solid #e2e8f0; border-radius: 16px;
    padding: 24px; box-shadow: 0 4px 15px -3px rgba(0,0,0,0.03);
    transition: all .2s;
}
.sch-card:hover { border-color: #cbd5e1; box-shadow: 0 8px 25px -5px rgba(0,0,0,.05); }
.sch-card[hidden] { display: none !important; }

.sch-card-top { display: flex; justify-content: space-between; align-items: flex-start; flex-wrap: wrap; gap: 16px; margin-bottom: 20px; }
.sch-date { margin: 0; color: #0f172a; font-family: 'Plus Jakarta Sans', sans-serif; font-size: 18px; font-weight: 800; }
.sch-time { margin-top: 4px; color: #64748b; font-size: 13px; font-weight: 500; display: flex; align-items: center; gap: 6px; }
.sch-time i { font-size: 16px; }

.sch-badges { display: flex; align-items: center; flex-wrap: wrap; gap: 8px; }
.sch-badge {
    display: inline-flex; padding: 6px 10px; border-radius: 6px; font-size: 11px; font-weight: 700;
}
.sch-green { background: #ecfdf5; color: #059669; }
.sch-blue { background: #eff6ff; color: #2563eb; }
.sch-cyan { background: #ecfeff; color: #0891b2; }
.sch-orange { background: #fff7ed; color: #ea580c; }
.sch-yellow { background: #fefce8; color: #ca8a04; }
.sch-red { background: #fef2f2; color: #dc2626; }
.sch-gray { background: #f1f5f9; color: #475569; }

/* Clean Data Grid */
.sch-details {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 24px;
    padding-top: 20px;
    border-top: 1px solid #f1f5f9;
}
.sch-detail-item { display: flex; flex-direction: column; gap: 4px; }
.sch-detail-label { font-size: 11px; font-weight: 700; color: #94a3b8; text-transform: uppercase; letter-spacing: .5px; }
.sch-detail-value { font-size: 14px; font-weight: 600; color: #1e293b; overflow-wrap: anywhere; }
.sch-detail-sub { display: block; font-size: 12px; color: #64748b; font-weight: 500; margin-top: 2px; }

/* Footer Actions */
.sch-card-footer {
    display: flex; justify-content: flex-end; margin-top: 20px; padding-top: 16px; border-top: 1px solid #f1f5f9;
}

/* Empty State */
.sch-empty { padding: 60px 20px; text-align: center; color: #64748b; background: #fff; border: 1px dashed #cbd5e1; border-radius: 16px; }
.sch-empty-icon { font-size: 48px; color: #cbd5e1; margin-bottom: 16px; }
.sch-empty h2 { font-size: 18px; color: #0f172a; font-weight: 800; margin: 0 0 8px; }

/* Responsive */
@media (max-width: 900px) {
    .sch-stats { grid-template-columns: repeat(2, 1fr); }
    .sch-details { grid-template-columns: repeat(2, 1fr); gap: 16px; }
}
@media (max-width: 600px) {
    .sch-page { margin: 0 auto 24px; }
    .sch-header { flex-direction: column; align-items: flex-start; gap: 12px; }
    .sch-header-actions { width: 100%; }
    .sch-btn { flex: 1; }
    .sch-stats { grid-template-columns: 1fr; }
    .sch-toolbar { flex-direction: column; align-items: flex-start; }
    .sch-search { width: 100%; }
    .sch-details { grid-template-columns: 1fr; }
}
</style>

<div class="sch-page">

    <!-- HEADER -->
    <header class="sch-header">
        <h1>Schedule</h1>
        <div class="sch-header-actions">
            <a href="../home.php" class="sch-btn sch-btn-back">
                <i class="ph ph-arrow-left"></i> Back
            </a>
            <a href="../orders/my_orders.php" class="sch-btn sch-btn-primary">
                <i class="ph ph-receipt"></i> My Orders
            </a>
        </div>
    </header>

    <!-- STATS -->
    <section class="sch-stats">
        <div class="sch-stat total">
            <div class="sch-stat-icon"><i class="ph ph-stack"></i></div>
            <div>
                <div class="sch-stat-label">Total</div>
                <div class="sch-stat-value"><?php echo $totalSchedules; ?></div>
            </div>
        </div>
        <div class="sch-stat today">
            <div class="sch-stat-icon"><i class="ph ph-calendar-blank"></i></div>
            <div>
                <div class="sch-stat-label">Today</div>
                <div class="sch-stat-value"><?php echo $todaySchedules; ?></div>
            </div>
        </div>
        <div class="sch-stat upcoming">
            <div class="sch-stat-icon"><i class="ph ph-clock-counter-clockwise"></i></div>
            <div>
                <div class="sch-stat-label">Upcoming</div>
                <div class="sch-stat-value"><?php echo $upcomingSchedules; ?></div>
            </div>
        </div>
        <div class="sch-stat completed">
            <div class="sch-stat-icon"><i class="ph ph-check-circle"></i></div>
            <div>
                <div class="sch-stat-label">Completed</div>
                <div class="sch-stat-value"><?php echo $completedSchedules; ?></div>
            </div>
        </div>
    </section>

    <!-- TOOLBAR -->
    <section class="sch-toolbar">
        <div class="sch-search">
            <i class="ph ph-magnifying-glass"></i>
            <input type="search" id="scheduleSearchInput" placeholder="Search schedules...">
        </div>
        <div class="sch-filters">
            <button type="button" class="sch-filter active" data-filter="all">All</button>
            <button type="button" class="sch-filter" data-filter="today">Today</button>
            <button type="button" class="sch-filter" data-filter="upcoming">Upcoming</button>
            <button type="button" class="sch-filter" data-filter="completed">Completed</button>
            <button type="button" class="sch-filter" data-filter="past">Past</button>
        </div>
    </section>

    <!-- LIST -->
    <?php if (!$scheduleRows): ?>
        <div class="sch-empty">
            <div class="sch-empty-icon"><i class="ph ph-calendar-x"></i></div>
            <h2>No schedules found</h2>
            <p>Your pickup and delivery schedules will appear here.</p>
            <a href="../browse/browse_farms.php" class="sch-btn sch-btn-primary" style="margin-top: 16px;">
                <i class="ph ph-storefront"></i> Browse Farms
            </a>
        </div>
    <?php else: ?>
        <div id="scheduleNoResults" class="sch-empty" style="display:none;">
            <div class="sch-empty-icon"><i class="ph ph-magnifying-glass"></i></div>
            <h2>No matching schedules</h2>
            <p>Try another search or schedule filter.</p>
        </div>

        <div class="sch-list" id="scheduleList">
            <?php foreach ($scheduleRows as $row):
                $order_id = (int) $row['order_id'];
                $schedule_date = (string) $row['schedule_date'];
                $schedule_time = (string) ($row['schedule_time'] ?? '');
                $schedule_type = !empty($row['schedule_type']) ? $row['schedule_type'] : $row['fulfillment_type'];
                $schedule_status = $row['schedule_view_status'];
                
                $is_farmer_view = (int) $row['farmer_id'] === $user_id;
                $person_label = $is_farmer_view ? 'Buyer' : 'Farmer';
                $person_name = $is_farmer_view ? $row['buyer_name'] : $row['farmer_name'];
                $person_contact = $is_farmer_view ? ($row['buyer_contact'] ?? '') : ($row['farmer_contact'] ?? '');
                
                $order_link = $is_farmer_view 
                    ? "../orders/farm_order_details.php?order_id=" . $order_id 
                    : "../orders/order_details.php?order_id=" . $order_id;

                $payment_method = sfScheduleLabel($row['payment_method'] ?? '');
                $payment_status = $row['payment_status'] ?? 'unpaid';
                $order_status = $row['order_status'] ?? 'pending';
                
                $time_text = (!empty($schedule_time) && $schedule_time !== '00:00:00') ? date('h:i A', strtotime($schedule_time)) : 'No specific time';

                $search_text = strtolower(
                    implode(' ', [
                        $order_id, $row['farm_name'] ?? '', $row['location'] ?? '', $row['buyer_name'] ?? '', 
                        $row['farmer_name'] ?? '', $schedule_date, $schedule_type, $schedule_status, 
                        $order_status, $payment_status, $payment_method
                    ])
                );
            ?>
                <article class="sch-card" data-status="<?php echo htmlspecialchars($schedule_status); ?>" data-search="<?php echo htmlspecialchars($search_text, ENT_QUOTES, 'UTF-8'); ?>">
                    
                    <!-- Card Top -->
                    <div class="sch-card-top">
                        <div>
                            <h3 class="sch-date"><?php echo date('M d, Y', strtotime($schedule_date)); ?></h3>
                            <div class="sch-time"><i class="ph ph-clock"></i> <?php echo htmlspecialchars($time_text); ?></div>
                        </div>
                        <div class="sch-badges">
                            <!-- Only show schedule status if order is NOT completed to avoid double badges -->
                            <?php if (strtolower($order_status) !== 'completed'): ?>
                                <?php echo sfScheduleBadge($schedule_status, 'schedule'); ?>
                            <?php endif; ?>
                            
                            <?php echo sfScheduleBadge($order_status, 'order'); ?>
                            <span class="sch-badge sch-blue"><?php echo htmlspecialchars(sfScheduleLabel($schedule_type)); ?></span>
                        </div>
                    </div>

                    <!-- Clean Data Grid -->
                    <div class="sch-details">
                        <div class="sch-detail-item">
                            <span class="sch-detail-label">Order ID</span>
                            <span class="sch-detail-value">ORD-<?php echo str_pad((string)$order_id, 5, '0', STR_PAD_LEFT); ?></span>
                        </div>

                        <div class="sch-detail-item">
                            <span class="sch-detail-label">Farm</span>
                            <span class="sch-detail-value"><?php echo htmlspecialchars($row['farm_name'] ?? ''); ?></span>
                            <span class="sch-detail-sub"><?php echo htmlspecialchars($row['location'] ?? ''); ?></span>
                        </div>

                        <div class="sch-detail-item">
                            <span class="sch-detail-label"><?php echo $person_label; ?></span>
                            <span class="sch-detail-value"><?php echo htmlspecialchars($person_name ?? ''); ?></span>
                            <?php if (!empty($person_contact)): ?>
                                <span class="sch-detail-sub"><?php echo htmlspecialchars($person_contact); ?></span>
                            <?php endif; ?>
                        </div>

                        <div class="sch-detail-item">
                            <span class="sch-detail-label">Quantity</span>
                            <span class="sch-detail-value">
                                <?php echo sfScheduleNumber(sf_orderDisplayQty($row)); ?> <?php echo htmlspecialchars(sf_orderDisplayUnitLabel($row)); ?>
                            </span>
                        </div>
                    </div>

                    <!-- Footer Actions -->
                    <div class="sch-card-footer">
                        <div style="display: flex; align-items: center; gap: 16px; width: 100%; justify-content: space-between;">
                            <div style="display: flex; gap: 12px; font-size: 13px; color: #64748b; font-weight: 500;">
                                <span><i class="ph ph-currency-circle-dollar"></i> <?php echo sfScheduleMoney($row['total_amount'] ?? 0); ?></span>
                                <span><i class="ph ph-credit-card"></i> <?php echo htmlspecialchars($payment_method); ?></span>
                                <?php echo sfScheduleBadge($payment_status, 'payment'); ?>
                            </div>
                            <a href="<?php echo htmlspecialchars($order_link); ?>" class="sch-btn sch-btn-back" style="padding: 0 12px; height: 32px; font-size: 12px;">
                                View Order <i class="ph ph-arrow-right"></i>
                            </a>
                        </div>
                    </div>

                </article>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const search = document.getElementById('scheduleSearchInput');
    const buttons = Array.from(document.querySelectorAll('.sch-filter'));
    const cards = Array.from(document.querySelectorAll('.sch-card'));
    const list = document.getElementById('scheduleList');
    const noResults = document.getElementById('scheduleNoResults');
    let activeFilter = 'all';

    function applyFilters() {
        const keyword = (search ? search.value : '').toLowerCase().trim();
        let visibleCount = 0;

        cards.forEach(function (card) {
            const status = card.dataset.status || '';
            const searchable = (card.dataset.search || '').toLowerCase();
            const matches = (activeFilter === 'all' || status === activeFilter) && searchable.includes(keyword);

            card.hidden = !matches;
            if (matches) visibleCount++;
        });

        if (noResults) noResults.hidden = visibleCount !== 0;
        if (list) list.style.display = visibleCount === 0 ? 'none' : 'grid';
    }

    if (search) search.addEventListener('input', applyFilters);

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
});
</script>

<?php include("../../includes/footer.php"); ?>