<?php
include('../../includes/auth_check.php');
include('../../config/database.php');
include('../../includes/order_unit_helper.php');
include('../../includes/order_timeline.php');
include('../../includes/delivery_estimate.php');

$base_url = '/saltfarm_system';

if (($_SESSION['role'] ?? '') !== 'user') {
    header('Location: ' . $base_url . '/auth/login.php');
    exit;
}

$user_id = (int) ($_SESSION['user_id'] ?? 0);

// SECURITY FIX: Ensure CSRF token exists for the cancel forms
if (empty($_SESSION['checkout_csrf'])) {
    $_SESSION['checkout_csrf'] = bin2hex(random_bytes(32));
}

/* HELPERS */
if (!function_exists('sfMyOrderMoney')) {
    function sfMyOrderMoney($amount) {
        return '₱' . number_format((float) $amount, 2);
    }

    function sfMyOrderNumber($amount) {
        return rtrim(
            rtrim(number_format((float) $amount, 2), '0'),
            '.'
        );
    }

    function sfMyOrderLabel($value) {
        $value = strtolower(trim((string) $value));

        if ($value === 'bank_deposit') {
            return 'Bank';
        }

        return $value === ''
            ? 'Not set'
            : ucwords(str_replace('_', ' ', $value));
    }

    function sfMyOrderBadge($value, $payment = false) {
        $status = strtolower(trim((string) $value));

        $labels = [
            'out_for_delivery' => 'Out for Delivery',
            'ready_for_pickup' => 'Ready for Pickup',
            'pending_verification' => 'For Review',
            'rejected' => $payment ? 'Rejected' : 'Cancelled',
            'on_hold' => 'On Hold',
            'unpaid' => 'Unpaid'
        ];

        $label = $labels[$status] ?? sfMyOrderLabel($status);

        if ($status === '') {
            $label = $payment ? 'No Payment' : 'Pending';
        }

        $tone = 'gray';

        if (in_array($status, ['completed', 'delivered', 'paid'], true)) {
            $tone = 'green';
        } elseif (in_array($status, ['confirmed', 'out_for_delivery'], true)) {
            $tone = 'blue';
        } elseif (in_array($status, ['scheduled', 'preparing', 'ready_for_pickup'], true)) {
            $tone = 'cyan';
        } elseif (in_array($status, ['pending', 'pending_verification'], true)) {
            $tone = 'orange';
        } elseif ($status === 'on_hold') {
            $tone = 'yellow';
        } elseif ($payment && $status === 'rejected') {
            $tone = 'red';
        }

        return '<span class="mo-badge mo-' . $tone . '">'
            . htmlspecialchars($label, ENT_QUOTES, 'UTF-8')
            . '</span>';
    }
}

/* FETCH BUYER ORDERS */
$ordersQuery = mysqli_query($conn, "
    SELECT
        orders.*,
        farms.farm_name,
        farms.location,
        users.name AS farmer_name,
        users.email AS farmer_email,
        users.contact_number AS farmer_contact,
        payments.payment_method,
        payments.payment_status,
        payments.proof_of_payment,
        payments.payment_date,
        schedules.schedule_date,
        schedules.schedule_time,
        schedules.schedule_type
    FROM orders
    INNER JOIN farms
        ON orders.farm_id = farms.farm_id
    INNER JOIN users
        ON farms.farmer_id = users.user_id
    LEFT JOIN payments
        ON orders.order_id = payments.order_id
    LEFT JOIN schedules
        ON orders.order_id = schedules.order_id
    WHERE orders.buyer_id = '$user_id'
    ORDER BY
        orders.order_date DESC,
        orders.order_id DESC
");

$orderRows = [];

if ($ordersQuery) {
    while ($row = mysqli_fetch_assoc($ordersQuery)) {
        $orderRows[] = $row;
    }
}

include('../../includes/header.php');
?>

<!-- Add Phosphor Icons -->
<script src="https://unpkg.com/@phosphor-icons/web"></script>

<style>
/* =====================================================
   MY ORDERS | PREMIUM CLEAN DESIGN
   ===================================================== */
.mo-page {
    width: 100%;
    max-width: 1040px;
    margin: 0 auto;
    color: #1e293b;
    font-family: 'Inter', -apple-system, BlinkMacSystemFont, sans-serif;
}

/* Heading */
.mo-heading { margin: 0 0 24px; }
.mo-heading h1 { 
    margin: 0; 
    font-family: 'Plus Jakarta Sans', sans-serif;
    font-size: 28px; 
    font-weight: 800; 
    color: #2B6F9F; 
    letter-spacing: -0.5px;
    display: flex;
    align-items: center;
    gap: 10px;
}
.mo-heading h1 i { font-size: 28px; }
.mo-heading p { 
    margin: 6px 0 0; 
    color: #64748b; 
    font-size: 14px; 
    font-weight: 500;
}

/* Toolbar */
.mo-panel { 
    background: #ffffff; 
    border: 1px solid #e2e8f0; 
    border-radius: 16px; 
    box-shadow: 0 4px 6px -1px rgba(0,0,0,0.02), 0 2px 4px -2px rgba(0,0,0,0.02); 
}
.mo-toolbar { padding: 20px; margin-bottom: 24px; }
.mo-toolbar-top { display: flex; align-items: center; justify-content: space-between; gap: 16px; flex-wrap: wrap; margin-bottom: 20px; }
.mo-toolbar h2 { margin: 0; color: #0f172a; font-size: 18px; font-weight: 800; display: flex; align-items: center; gap: 8px; }
.mo-toolbar h2 i { color: #64748b; }

/* Search */
.mo-search { position: relative; width: 280px; max-width: 100%; }
.mo-search i { position: absolute; top: 50%; left: 14px; transform: translateY(-50%); color: #94a3b8; font-size: 16px; }
.mo-search input { 
    width: 100%; height: 42px; padding: 0 14px 0 40px; 
    border: 1px solid #e2e8f0; border-radius: 10px; 
    background: #f8fafc; color: #1e293b; font-size: 13px; outline: 0; 
    transition: all 0.2s;
}
.mo-search input:focus { border-color: #2B6F9F; background: #fff; box-shadow: 0 0 0 3px rgba(43, 111, 159, 0.1); }

/* Filters */
.mo-filters { display: flex; flex-wrap: wrap; align-items: center; gap: 8px; }
.mo-filter { 
    border: 1px solid #e2e8f0; background: #fff; border-radius: 8px; 
    color: #475569; padding: 8px 16px; font-size: 13px; font-weight: 600; 
    cursor: pointer; transition: all 0.2s; 
}
.mo-filter:hover { background: #f8fafc; border-color: #cbd5e1; }
.mo-filter.active { background: #2B6F9F; color: white; border-color: #2B6F9F; box-shadow: 0 2px 8px rgba(43, 111, 159, 0.25); }

/* Order List */
.mo-list { display: grid; gap: 20px; }
.mo-order { 
    padding: 24px; 
    background: #ffffff;
    border: 1px solid #e2e8f0;
    border-radius: 16px;
    box-shadow: 0 4px 15px -3px rgba(0,0,0,0.03);
}
.mo-order[hidden], .mo-no-results[hidden] { display: none !important; }

/* Order Header */
.mo-order-top { display: flex; justify-content: space-between; align-items: flex-start; gap: 12px; flex-wrap: wrap; margin-bottom: 20px; }
.mo-code { margin: 0; font-family: 'Plus Jakarta Sans', sans-serif; font-size: 18px; font-weight: 800; color: #0f172a; display: flex; align-items: center; gap: 8px; }
.mo-code i { color: #64748b; font-size: 20px; }
.mo-date { font-size: 13px; color: #94a3b8; font-weight: 500; margin-top: 4px; display: block; padding-left: 28px; }

/* Badges */
.mo-badges { display: flex; align-items: center; flex-wrap: wrap; gap: 8px; }
.mo-badge { display: inline-flex; align-items: center; padding: 6px 12px; border-radius: 8px; font-size: 11px; font-weight: 700; letter-spacing: 0.3px; }
.mo-green { background: #ecfdf5; color: #059669; }
.mo-blue { background: #eff6ff; color: #2563eb; }
.mo-cyan { background: #ecfeff; color: #0891b2; }
.mo-orange { background: #fff7ed; color: #ea580c; }
.mo-yellow { background: #fefce8; color: #ca8a04; }
.mo-red { background: #fef2f2; color: #dc2626; }
.mo-gray { background: #f1f5f9; color: #475569; }

/* Timeline Override (Make it cleaner) */
.mo-timeline { margin: 0 -10px 24px; padding: 10px 0; border-top: 1px dashed #e2e8f0; border-bottom: 1px dashed #e2e8f0; }
.mo-timeline .ot-track { padding: 10px 10px; }
.mo-timeline .ot-dot { width: 24px; height: 24px; font-size: 10px; border: 2px solid #fff; box-shadow: 0 0 0 1px #e2e8f0; }
.mo-timeline .ot-step.ot-done .ot-dot { background: #10b981; box-shadow: 0 0 0 1px #10b981; }
.mo-timeline .ot-step.ot-active .ot-dot { background: #0f172a; box-shadow: 0 0 0 1px #0f172a; }
.mo-timeline .ot-line { top: 12px; height: 1px; background: #e2e8f0; }
.mo-timeline .ot-line-done { background: #10b981; }
.mo-timeline .ot-label { margin-top: 8px; font-size: 11px; font-weight: 600; }

/* Info Grid */
.mo-info { display: grid; grid-template-columns: repeat(3, minmax(0, 1fr)); gap: 24px; margin-bottom: 24px; }
.mo-label { color: #64748b; text-transform: uppercase; letter-spacing: 0.5px; font-size: 10.5px; font-weight: 700; margin-bottom: 6px; display: flex; align-items: center; gap: 6px; }
.mo-label i { font-size: 14px; color: #94a3b8; }
.mo-value { font-size: 14px; font-weight: 600; color: #0f172a; line-height: 1.5; }
.mo-sub { display: block; margin-top: 4px; color: #64748b; font-size: 12.5px; font-weight: 500; }

/* Footer */
.mo-bottom { display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 16px; padding-top: 20px; border-top: 1px solid #f1f5f9; }
.mo-payment { display: flex; flex-wrap: wrap; align-items: center; gap: 16px; color: #64748b; font-size: 12.5px; font-weight: 500; }
.mo-payment span { display: flex; align-items: center; gap: 6px; }
.mo-payment i { font-size: 16px; color: #94a3b8; }

/* =====================================================
   FIXED ACTION BUTTONS ALIGNMENT
   ===================================================== */
.mo-actions { 
    display: flex; 
    flex-wrap: wrap; 
    justify-content: flex-end; 
    align-items: center; 
    gap: 10px; 
}
.mo-actions form {
    display: flex;
    margin: 0;
}
.mo-actions .btn { 
    height: 40px;
    box-sizing: border-box;
    border-radius: 8px; 
    padding: 0 16px; 
    font-size: 13px; 
    font-weight: 600; 
    display: inline-flex; 
    align-items: center; 
    justify-content: center;
    gap: 6px; 
    transition: all 0.2s; 
    box-shadow: none;
    white-space: nowrap;
}
.mo-actions .btn i { font-size: 16px; }
.mo-actions .btn-outline-primary { color: #2B6F9F; border: 1px solid #cbd5e1; background: #fff; }
.mo-actions .btn-outline-primary:hover { background: #f0f9ff; border-color: #2B6F9F; }
.mo-actions .btn-primary { background: #2B6F9F; border: 1px solid #2B6F9F; color: #fff; }
.mo-actions .btn-primary:hover { background: #1e567d; border-color: #1e567d; }
.mo-actions .btn-outline-danger { color: #dc2626; border: 1px solid #fecaca; background: #fff; }
.mo-actions .btn-outline-danger:hover { background: #fef2f2; border-color: #dc2626; }
.mo-actions .btn-outline-secondary { color: #475569; border: 1px solid #e2e8f0; background: #fff; }
.mo-actions .btn-outline-secondary:hover { background: #f8fafc; border-color: #cbd5e1; }

/* Empty States */
.mo-empty { min-height: 300px; display: flex; flex-direction: column; align-items: center; justify-content: center; padding: 40px 20px; text-align: center; }
.mo-empty-icon { display: grid; place-items: center; width: 72px; height: 72px; border-radius: 20px; background: #f0f9ff; color: #2B6F9F; font-size: 32px; margin-bottom: 20px; }
.mo-empty h2 { color: #0f172a; margin: 0 0 8px; font-size: 20px; font-weight: 800; }
.mo-empty p { color: #64748b; margin: 0 0 24px; font-size: 14px; font-weight: 500; }
.mo-browse { display: inline-flex; justify-content: center; align-items: center; gap: 8px; background: #2B6F9F; border-radius: 8px; min-height: 42px; padding: 0 24px; color: #fff !important; text-decoration: none; font-size: 14px; font-weight: 600; transition: all 0.2s; box-shadow: 0 4px 12px rgba(43,111,159,0.2); }
.mo-browse:hover { background: #1e567d; transform: translateY(-1px); }

/* Responsive */
@media (max-width: 800px) { 
    .mo-info { grid-template-columns: repeat(2, minmax(0, 1fr)); } 
    .mo-toolbar { padding: 16px; } 
}
@media (max-width: 570px) { 
    .mo-heading h1 { font-size: 24px; }
    .mo-info { grid-template-columns: 1fr; gap: 16px; } 
    .mo-search { width: 100%; } 
    .mo-order { padding: 16px; } 
    .mo-actions { justify-content: flex-start; width: 100%; } 
    .mo-filter { padding: 8px 12px; font-size: 12px; }
    .mo-bottom { align-items: flex-start; }
}
</style>

<div class="mo-page">

    <header class="mo-heading">
        <h1><i class="ph ph-receipt"></i> My Orders</h1>
        <p>Track and manage all your farm orders in one place.</p>
    </header>

    <!-- FILTERS AND SEARCH -->
    <section class="mo-panel mo-toolbar" aria-label="Order filters">
        <div class="mo-toolbar-top">
            <h2><i class="ph ph-list-dashes"></i> Orders</h2>
            <label class="mo-search">
                <i class="ph ph-magnifying-glass"></i>
                <input type="search" id="orderSearchInput" placeholder="Search your orders..." aria-label="Search your orders">
            </label>
        </div>

        <div class="mo-filters" role="group" aria-label="Filter by order status">
            <button type="button" class="mo-filter active" data-filter="all" aria-pressed="true">All</button>
            <button type="button" class="mo-filter" data-filter="pending" aria-pressed="false">Pending</button>
            <button type="button" class="mo-filter" data-filter="confirmed" aria-pressed="false">Confirmed</button>
            <button type="button" class="mo-filter" data-filter="scheduled" aria-pressed="false">Scheduled</button>
            <button type="button" class="mo-filter" data-filter="completed" aria-pressed="false">Completed</button>
            <button type="button" class="mo-filter" data-filter="cancelled" aria-pressed="false">Cancelled</button>
        </div>
    </section>

    <!-- NO ORDERS YET -->
    <?php if (!$orderRows): ?>
        <section class="mo-panel mo-empty">
            <div class="mo-empty-icon">
                <i class="ph ph-package"></i>
            </div>
            <h2>No orders yet</h2>
            <p>Your placed farm orders will appear here.</p>
            <a class="mo-browse" href="../browse/browse_farms.php">
                Browse Farms
                <i class="ph ph-arrow-right"></i>
            </a>
        </section>
    <?php else: ?>

        <!-- NO SEARCH MATCHES -->
        <section id="orderNoResults" class="mo-panel mo-empty mo-no-results" hidden>
            <div class="mo-empty-icon">
                <i class="ph ph-magnifying-glass"></i>
            </div>
            <h2>No matching orders</h2>
            <p>Try a different search or status filter.</p>
        </section>

        <!-- ACTUAL ORDERS -->
        <div class="mo-list" id="orderList">
            <?php foreach ($orderRows as $order):
                $order_id = (int) $order['order_id'];
                $order_status = strtolower((string) ($order['order_status'] ?? 'pending'));
                $payment_status = strtolower((string) ($order['payment_status'] ?? 'unpaid'));
                $payment_method = (string) ($order['payment_method'] ?? '');
                $fulfillment_type = (string) ($order['fulfillment_type'] ?? 'pickup');

                $canUploadProof =
                    $payment_method === 'bank_deposit'
                    && in_array($payment_status, ['unpaid', 'rejected'], true)
                    && !in_array($order_status, ['cancelled', 'rejected', 'completed'], true);

                $canCancel = $order_status === 'pending';
                $canPrintReceipt = $order_status === 'completed' && $payment_status === 'paid';
                $orderDate = !empty($order['order_date']) ? date('M d, Y', strtotime($order['order_date'])) : '—';

                $search_text = strtolower(
                    implode(' ', [
                        $order_id,
                        $order['farm_name'] ?? '',
                        $order['location'] ?? '',
                        $order['farmer_name'] ?? '',
                        $order['farmer_email'] ?? '',
                        $order['farmer_contact'] ?? '',
                        $order_status,
                        $payment_status,
                        sfMyOrderLabel($payment_method),
                        sfMyOrderLabel($fulfillment_type)
                    ])
                );
            ?>

                <article
                    class="mo-order"
                    data-status="<?php echo htmlspecialchars($order_status); ?>"
                    data-search="<?php echo htmlspecialchars($search_text, ENT_QUOTES, 'UTF-8'); ?>"
                >
                    <!-- ORDER HEADING -->
                    <div class="mo-order-top">
                        <div>
                            <h3 class="mo-code">
                                <i class="ph ph-file-text"></i>
                                ORD-<?php echo str_pad((string) $order_id, 5, '0', STR_PAD_LEFT); ?>
                            </h3>
                            <div class="mo-date">
                                <?php echo htmlspecialchars($orderDate); ?>
                            </div>
                        </div>
                        <div class="mo-badges">
                            <?php echo sfMyOrderBadge($order_status); ?>
                            <?php echo sfMyOrderBadge($payment_status, true); ?>
                        </div>
                    </div>

                    <!-- EXISTING ORDER TIMELINE -->
                    <div class="mo-timeline">
                        <?php renderOrderTimeline($order_status, $fulfillment_type); ?>
                    </div>

                    <!-- ORDER DETAILS -->
                    <div class="mo-info">
                        <div>
                            <div class="mo-label"><i class="ph ph-storefront"></i> Farm</div>
                            <div class="mo-value">
                                <?php echo htmlspecialchars($order['farm_name'] ?? ''); ?>
                                <span class="mo-sub">
                                    <?php echo htmlspecialchars($order['location'] ?? ''); ?>
                                </span>
                            </div>
                        </div>

                        <div>
                            <div class="mo-label"><i class="ph ph-user"></i> Farmer</div>
                            <div class="mo-value">
                                <?php echo htmlspecialchars($order['farmer_name'] ?? ''); ?>
                                <?php if (!empty($order['farmer_contact'])): ?>
                                    <span class="mo-sub">
                                        <?php echo htmlspecialchars($order['farmer_contact']); ?>
                                    </span>
                                <?php endif; ?>
                            </div>
                        </div>

                        <div>
                            <div class="mo-label"><i class="ph ph-package"></i> Quantity</div>
                            <div class="mo-value">
                                <?php echo sfMyOrderNumber(sf_orderDisplayQty($order)); ?>
                                <?php echo htmlspecialchars(sf_orderDisplayUnitLabel($order)); ?>
                            </div>
                        </div>

                        <div>
                            <div class="mo-label"><i class="ph ph-wallet"></i> Amount</div>
                            <div class="mo-value">
                                <?php echo sfMyOrderMoney($order['total_amount'] ?? 0); ?>
                                <span class="mo-sub">
                                    <?php echo sfMyOrderMoney(sf_orderDisplayUnitPrice($order)); ?>
                                    / <?php echo htmlspecialchars(sf_orderDisplayUnitLabelShort($order)); ?>
                                </span>
                            </div>
                        </div>

                        <div>
                            <div class="mo-label"><i class="ph ph-truck"></i> Fulfillment</div>
                            <div class="mo-value">
                                <?php echo htmlspecialchars(sfMyOrderLabel($fulfillment_type)); ?>
                                <?php if ($fulfillment_type === 'delivery' && !empty($order['delivery_address'])): ?>
                                    <span class="mo-sub">
                                        <?php echo htmlspecialchars($order['delivery_address']); ?>
                                    </span>
                                <?php endif; ?>
                            </div>
                        </div>

                        <div>
                            <div class="mo-label">
                                <i class="ph ph-calendar-blank"></i>
                                Est. <?php echo $fulfillment_type === 'delivery' ? 'Delivery' : 'Pickup'; ?> Date
                            </div>
                            <div class="mo-value">
                                <?php
                                if (!in_array($order_status, ['completed', 'cancelled', 'rejected'], true)) {
                                    $orderTimestamp = strtotime($order['order_date'] ?? 'now');
                                    echo htmlspecialchars(
                                        formatDeliveryDateShort(
                                            estimateDeliveryDate(
                                                $order['distance_km'] ?? null,
                                                $fulfillment_type,
                                                $orderTimestamp
                                            )
                                        )
                                    );
                                } else {
                                    echo '—';
                                }
                                ?>
                            </div>
                        </div>
                    </div>

                    <!-- PAYMENT + ACTION BUTTONS -->
                    <div class="mo-bottom">
                        <div class="mo-payment">
                            <span>
                                <i class="ph ph-credit-card"></i>
                                <?php echo htmlspecialchars(sfMyOrderLabel($payment_method)); ?>
                            </span>
                            <?php if (!empty($order['payment_date'])): ?>
                                <span>
                                    <i class="ph ph-check-circle"></i>
                                    Paid <?php echo date('M d, Y', strtotime($order['payment_date'])); ?>
                                </span>
                            <?php endif; ?>
                        </div>

                        <div class="mo-actions">
                            <a href="order_details.php?order_id=<?php echo $order_id; ?>" class="btn btn-outline-primary">
                                <i class="ph ph-eye"></i> View
                            </a>

                            <?php if ($canUploadProof): ?>
                                <a href="../payments/upload_proof.php?order_id=<?php echo $order_id; ?>" class="btn btn-primary">
                                    <i class="ph ph-upload-simple"></i> Upload Proof
                                </a>
                            <?php endif; ?>

                            <?php if ($canCancel): ?>                                
                                <form method="POST" action="cancel_order.php" style="display:flex; margin:0;" onsubmit="return saltConfirmSubmit(event, this, 'Are you sure you want to cancel this order?')">

                                    <input type="hidden" name="checkout_csrf" value="<?php echo $_SESSION['checkout_csrf'] ?? ''; ?>">
                                    <input type="hidden" name="order_id" value="<?php echo $order_id; ?>">
                                    <button type="submit" name="cancel_order" class="btn btn-outline-danger">
                                        <i class="ph ph-x-circle"></i> Cancel
                                    </button>
                                </form>
                            <?php endif; ?>

                            <?php if ($canPrintReceipt): ?>
                                <a href="print_receipt.php?order_id=<?php echo $order_id; ?>" class="btn btn-outline-secondary">
                                    <i class="ph ph-receipt"></i> Receipt
                                </a>
                            <?php endif; ?>
                        </div>
                    </div>
                </article>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const search = document.getElementById('orderSearchInput');
    const buttons = Array.from(document.querySelectorAll('.mo-filter'));
    const cards = Array.from(document.querySelectorAll('.mo-order'));
    const list = document.getElementById('orderList');
    const noResults = document.getElementById('orderNoResults');
    let active = 'all';

    /* SEARCH AND STATUS FILTER */
    function applyFilters() {
        const keyword = (search ? search.value : '').toLowerCase().trim();
        let shown = 0;

        cards.forEach(function (card) {
            const status = card.dataset.status || 'pending';
            const matchedStatus =
                active === 'all'
                || status === active
                || (active === 'cancelled' && status === 'rejected');

            const matched =
                matchedStatus
                && (card.dataset.search || '').includes(keyword);

            card.hidden = !matched;

            if (matched) {
                shown++;
            }
        });

        if (noResults) {
            noResults.hidden = shown !== 0;
        }

        if (list) {
            list.style.display = shown === 0 ? 'none' : 'grid';
        }
    }

    /* SEARCH EVENT */
    if (search) {
        search.addEventListener('input', applyFilters);
    }

    /* STATUS FILTER EVENTS */
    buttons.forEach(function (button) {
        button.addEventListener('click', function () {
            active = button.dataset.filter || 'all';
            buttons.forEach(function (b) {
                b.classList.toggle('active', b === button);
                b.setAttribute('aria-pressed', String(b === button));
            });
            applyFilters();
        });
    });
});
</script>

<?php include('../../includes/footer.php'); ?>