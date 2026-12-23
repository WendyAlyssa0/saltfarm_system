<?php
include("../../includes/auth_check.php");
include("../../config/database.php");
include("../../includes/order_unit_helper.php");
include("../../includes/delivery_estimate.php");

$base_url = "/saltfarm_system";

if ($_SESSION['role'] != 'user') {
    header("Location: " . $base_url . "/auth/login.php");
    exit();
}

$user_id = intval($_SESSION['user_id']);

function moneyFormat($number)
{
    return "₱" . number_format((float) $number, 2);
}

function formatNumber($number)
{
    return rtrim(rtrim(number_format((float) $number, 2), '0'), '.');
}

function fulfillmentLabelCf($type)
{
    return strtolower(trim((string) $type)) === 'pickup' ? 'Pickup' : 'Delivery';
}

function paymentLabelCf($method)
{
    $method = strtolower(trim((string) $method));
    if ($method === 'bank_deposit') { return "Bank Deposit"; }
    if ($method === 'cash') { return "Cash"; }
    if ($method === '') { return "Not specified"; }
    return ucfirst(str_replace('_', ' ', $method));
}

if (!isset($_GET['order_id'])) {
    header("Location: my_orders.php");
    exit();
}

$order_id = intval($_GET['order_id']);

$orderQuery = mysqli_query($conn, "
    SELECT 
        orders.*,
        farms.farm_name,
        farms.location,
        farms.farm_photo
    FROM orders
    INNER JOIN farms ON orders.farm_id = farms.farm_id
    WHERE orders.order_id = '$order_id'
    AND orders.buyer_id = '$user_id'
    LIMIT 1
");

$order = ($orderQuery && mysqli_num_rows($orderQuery) > 0) ? mysqli_fetch_assoc($orderQuery) : null;

if (!$order) {
    header("Location: my_orders.php");
    exit();
}

$photo_path = !empty($order['farm_photo']) ? "../../" . $order['farm_photo'] : '';
$delivery_fee = floatval($order['delivery_fee'] ?? 0);
$subtotal = floatval($order['total_amount']) - $delivery_fee;

$eta_range_label = null;
$eta_date_label = null;

if (($order['fulfillment_type'] ?? '') === 'delivery' && !empty($order['distance_km'])) {
    $eta = estimateDelivery(floatval($order['distance_km']), 'delivery');
    $eta_range_label = $eta['range_label'];
    $eta_date_label = formatDeliveryDateLong(estimateDeliveryDate(floatval($order['distance_km']), 'delivery', strtotime($order['order_date'] ?? 'now')));
} elseif (($order['fulfillment_type'] ?? '') === 'pickup') {
    $eta = estimateDelivery(null, 'pickup');
    $eta_range_label = $eta['range_label'];
    $eta_date_label = formatDeliveryDateLong(estimateDeliveryDate(null, 'pickup', strtotime($order['order_date'] ?? 'now')));
}

include("../../includes/header.php");
?>

<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@500;600;700;800&family=Inter:wght@400;500;600&display=swap" rel="stylesheet">
<script src="https://unpkg.com/@phosphor-icons/web"></script>

<style>
/* =====================================================
   ORDER CONFIRMATION | PREMIUM CLEAN DESIGN
   ===================================================== */
.oc-page {
    width: 100%;
    max-width: 800px;
    margin: 8px auto 60px;
    font-family: 'Inter', -apple-system, BlinkMacSystemFont, sans-serif;
    color: #1e293b;
    display: flex;
    flex-direction: column;
    gap: 24px;
}

/* Success Banner */
.oc-banner {
    background: #ecfdf5;
    border: 1px solid #a7f3d0;
    border-radius: 20px;
    padding: 40px 24px;
    text-align: center;
    position: relative;
    overflow: hidden;
}
.oc-banner i {
    font-size: 64px;
    color: #10b981;
    margin-bottom: 16px;
    display: inline-block;
}
.oc-banner h1 {
    margin: 0 0 8px;
    font-family: 'Plus Jakarta Sans', sans-serif;
    font-size: 26px;
    font-weight: 800;
    color: #065f46;
}
.oc-banner p {
    margin: 0 0 20px;
    font-size: 15px;
    color: #047857;
    font-weight: 500;
}
.oc-order-badge {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    background: #ffffff;
    border: 1px solid #a7f3d0;
    padding: 8px 16px;
    border-radius: 99px;
    font-size: 14px;
    font-weight: 700;
    color: #065f46;
    box-shadow: 0 4px 10px rgba(16, 185, 129, 0.1);
}

/* Main Content Card */
.oc-card {
    background: #ffffff;
    border: 1px solid #e2e8f0;
    border-radius: 20px;
    box-shadow: 0 4px 20px -5px rgba(0,0,0,0.03);
    overflow: hidden;
}

/* Sections */
.oc-section {
    padding: 24px;
    border-bottom: 1px dashed #e2e8f0;
}
.oc-section:last-child {
    border-bottom: none;
}

.oc-section-title {
    display: flex;
    align-items: center;
    gap: 8px;
    font-family: 'Plus Jakarta Sans', sans-serif;
    font-size: 15px;
    font-weight: 800;
    color: #0f172a;
    margin: 0 0 16px 0;
}
.oc-section-title i {
    font-size: 20px;
    color: #2B6F9F;
}

/* Split Grid for Pickup Info */
.oc-grid {
    display: grid;
    grid-template-columns: repeat(2, 1fr);
    gap: 24px;
}
.oc-info-group {
    display: flex;
    flex-direction: column;
    gap: 4px;
}
.oc-info-label {
    font-size: 11px;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.5px;
    color: #94a3b8;
}
.oc-info-value {
    font-size: 14px;
    font-weight: 600;
    color: #1e293b;
    line-height: 1.5;
}

/* Product Row */
.oc-product-row {
    display: flex;
    align-items: center;
    gap: 16px;
}
.oc-product-photo {
    width: 64px;
    height: 64px;
    border-radius: 10px;
    object-fit: cover;
    background: #f8fafc;
    border: 1px solid #e2e8f0;
    flex-shrink: 0;
}
.oc-product-photo-empty {
    width: 64px;
    height: 64px;
    border-radius: 10px;
    background: #f8fafc;
    border: 1px solid #e2e8f0;
    display: grid;
    place-items: center;
    color: #94a3b8;
    font-size: 24px;
    flex-shrink: 0;
}
.oc-product-info { flex: 1; min-width: 0; }
.oc-product-name {
    margin: 0 0 4px;
    font-family: 'Plus Jakarta Sans', sans-serif;
    font-size: 16px;
    font-weight: 800;
    color: #0f172a;
}
.oc-product-meta {
    font-size: 13px;
    color: #64748b;
    font-weight: 500;
}
.oc-product-amount {
    font-family: 'Plus Jakarta Sans', sans-serif;
    font-size: 18px;
    font-weight: 800;
    color: #0f172a;
}

/* Payment Summary */
.oc-payment-row {
    display: flex;
    justify-content: space-between;
    align-items: center;
    font-size: 14px;
    color: #475569;
    padding: 12px 0;
    font-weight: 500;
    border-bottom: 1px solid #f1f5f9;
}
.oc-payment-row:last-child {
    border-bottom: none;
}
.oc-payment-row.total {
    border-top: 2px dashed #e2e8f0;
    margin-top: 8px;
    padding-top: 16px;
    font-family: 'Plus Jakarta Sans', sans-serif;
    font-size: 20px;
    font-weight: 800;
    color: #0f172a;
    border-bottom: none;
}
.oc-payment-row.total span:last-child {
    color: #2B6F9F;
}

/* Action Buttons - ALIGNED CLEANLY */
.oc-actions {
    display: flex;
    flex-wrap: wrap;
    gap: 12px;
    justify-content: flex-end;
    margin-top: 8px;
    padding-top: 8px;
}

.oc-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    height: 46px;
    padding: 0 24px;
    border-radius: 10px;
    font-size: 14px;
    font-weight: 600;
    text-decoration: none;
    transition: all 0.2s;
    white-space: nowrap;
}
.oc-btn i {
    font-size: 18px;
}
.oc-btn-primary {
    background: #2B6F9F;
    color: #fff;
    box-shadow: 0 4px 12px rgba(43, 111, 159, 0.2);
    border: 1px solid #2B6F9F;
}
.oc-btn-primary:hover {
    background: #1e567d;
    transform: translateY(-2px);
    box-shadow: 0 6px 16px rgba(43, 111, 159, 0.3);
    color: #fff;
}
.oc-btn-outline {
    background: #ffffff;
    border: 1px solid #cbd5e1;
    color: #475569;
}
.oc-btn-outline:hover {
    background: #f8fafc;
    border-color: #94a3b8;
    color: #0f172a;
    transform: translateY(-2px);
}

/* Responsive */
@media (max-width: 650px) {
    .oc-grid { grid-template-columns: 1fr; gap: 16px; }
    .oc-actions { 
        flex-direction: column; 
        align-items: stretch; 
        justify-content: center;
    }
    .oc-btn { width: 100%; }
    .oc-product-row { flex-wrap: wrap; }
    .oc-product-amount { width: 100%; text-align: left; margin-top: 8px; padding-top: 12px; border-top: 1px dashed #e2e8f0;}
}
</style>

<div class="oc-page">

    <!-- SUCCESS BANNER -->
    <div class="oc-banner">
        <i class="ph-fill ph-check-circle"></i>
        <h1>Order Placed Successfully!</h1>
        <p>Thanks for your order — the seller has been notified and will confirm it shortly.</p>
        <div class="oc-order-badge">
            <i class="ph ph-receipt"></i>
            Order ID: #<?php echo str_pad($order_id, 6, '0', STR_PAD_LEFT); ?>
        </div>
    </div>

    <!-- MAIN DETAILS CARD -->
    <div class="oc-card">

        <!-- Fulfillment Section -->
        <div class="oc-section">
            <h3 class="oc-section-title">
                <i class="<?php echo ($order['fulfillment_type'] === 'delivery') ? 'ph ph-map-pin' : 'ph ph-storefront'; ?>"></i>
                <?php echo ($order['fulfillment_type'] === 'delivery') ? 'Delivery Address' : 'Pickup Location'; ?>
            </h3>

            <div class="oc-grid">
                <div class="oc-info-group">
                    <span class="oc-info-label">Location</span>
                    <span class="oc-info-value">
                        <?php if (($order['fulfillment_type'] ?? '') === 'delivery' && !empty($order['delivery_address'])) { ?>
                            <?php echo htmlspecialchars($order['delivery_address']); ?>
                        <?php } else { ?>
                            <?php echo htmlspecialchars($order['farm_name']); ?>, <?php echo htmlspecialchars($order['location']); ?>
                        <?php } ?>
                    </span>
                </div>
                <div class="oc-info-group">
                    <span class="oc-info-label">Estimated <?php echo fulfillmentLabelCf($order['fulfillment_type']); ?> Date</span>
                    <span class="oc-info-value" style="color: #2B6F9F; font-weight: 700;">
                        <?php echo htmlspecialchars($eta_date_label); ?>
                    </span>
                </div>
            </div>
        </div>

        <!-- Products Ordered Section -->
        <div class="oc-section">
            <h3 class="oc-section-title"><i class="ph ph-package"></i> Products Ordered</h3>

            <div class="oc-product-row">
                <?php if (!empty($photo_path)) { ?>
                    <img src="<?php echo htmlspecialchars($photo_path); ?>" alt="" class="oc-product-photo">
                <?php } else { ?>
                    <div class="oc-product-photo-empty"><i class="ph ph-image"></i></div>
                <?php } ?>

                <div class="oc-product-info">
                    <p class="oc-product-name"><?php echo htmlspecialchars($order['farm_name']); ?></p>
                    <div class="oc-product-meta">
                        <?php echo formatNumber(sf_orderDisplayQty($order)); ?> <?php echo sf_orderDisplayUnitLabel($order); ?>
                        &middot; <?php echo moneyFormat(sf_orderDisplayUnitPrice($order)); ?> / <?php echo sf_orderDisplayUnitLabelShort($order); ?>
                    </div>
                </div>

                <div class="oc-product-amount"><?php echo moneyFormat($subtotal); ?></div>
            </div>
        </div>

        <!-- Order Notes (Optional) -->
        <?php if (!empty($order['order_notes'])) { ?>
            <div class="oc-section">
                <h3 class="oc-section-title"><i class="ph ph-chat-text"></i> Order Notes</h3>
                <p style="margin: 0; font-size: 14px; color: #475569; line-height: 1.6; background: #f8fafc; padding: 12px; border-radius: 8px; border: 1px solid #e2e8f0;">
                    <?php echo nl2br(htmlspecialchars($order['order_notes'])); ?>
                </p>
            </div>
        <?php } ?>

        <!-- Payment Summary Section -->
        <div class="oc-section">
            <h3 class="oc-section-title"><i class="ph ph-credit-card"></i> Payment Summary</h3>
            
            <div class="oc-payment-row">
                <span>Payment Method</span>
                <span style="color: #0f172a; font-weight: 700;"><?php echo htmlspecialchars(paymentLabelCf($order['payment_method'] ?? '')); ?></span>
            </div>
            <div class="oc-payment-row">
                <span>Subtotal</span>
                <span><?php echo moneyFormat($subtotal); ?></span>
            </div>
            <div class="oc-payment-row">
                <span>Delivery Fee</span>
                <span><?php echo $delivery_fee > 0 ? moneyFormat($delivery_fee) : 'Free'; ?></span>
            </div>
            <div class="oc-payment-row total">
                <span>Total Amount</span>
                <span><?php echo moneyFormat($order['total_amount']); ?></span>
            </div>
        </div>

    </div>

    <!-- ACTIONS (Aligned to match the card width) -->
    <div class="oc-actions">
        <a href="../browse/browse_farms.php" class="oc-btn oc-btn-outline">
            <i class="ph ph-storefront"></i> Continue Shopping
        </a>
        <a href="my_orders.php" class="oc-btn oc-btn-outline">
            <i class="ph ph-receipt"></i> View Orders
        </a>
        <a href="order_details.php?order_id=<?php echo $order_id; ?>" class="oc-btn oc-btn-primary">
            <i class="ph ph-truck"></i> Track Order
        </a>
    </div>

</div>

<?php include("../../includes/footer.php"); ?>