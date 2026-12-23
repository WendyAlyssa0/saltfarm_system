<?php
include("../../includes/auth_check.php");
include("../../config/database.php");
include("../../includes/geocode_helper.php");
include("../../includes/delivery_estimate.php");
include("../../includes/order_unit_helper.php");

$base_url = "/saltfarm_system";

if ($_SESSION['role'] != 'user') {
    header("Location: " . $base_url . "/auth/login.php");
    exit();
}

$buyer_id = intval($_SESSION['user_id']);

function formatNumber($number)
{
    return rtrim(rtrim(number_format((float) $number, 2), '0'), '.');
}

function moneyFormat($number)
{
    return "&#8369;" . number_format((float) $number, 2);
}

function optionLabel($value)
{
    $value = strtolower(trim((string) $value));

    if ($value == 'bank_deposit') { return 'Bank Transfer'; }
    if ($value == 'cash') { return 'Cash on Delivery / Pickup'; }
    if ($value == 'pickup') { return 'Pickup'; }
    if ($value == 'delivery') { return 'Delivery'; }

    return ucfirst(str_replace('_', ' ', $value));
}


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


if (!isset($_POST['proceed_to_review'])) {
    header("Location: ../browse/browse_farms.php");
    exit();
}

// SECURITY FIX: Validate CSRF Token
if (!isset($_POST['checkout_csrf']) || !hash_equals($_SESSION['checkout_csrf'] ?? '', $_POST['checkout_csrf'])) {
    die("Security token mismatch. Please go back to checkout and try again.");
}
$farm_id = intval($_POST['farm_id'] ?? 0);

if ($farm_id <= 0) {
    showAlertAndRedirect("error", "Invalid Request", "No farm was selected.", "../browse/browse_farms.php");
}

include("../../includes/checkout_context.php");

$entered_quantity = floatval($_POST['quantity'] ?? 0);
$order_unit = ($_POST['order_unit'] ?? 'sack') === 'kg' ? 'kg' : 'sack';
$fulfillment_type = $_POST['fulfillment_type'] ?? '';
$payment_method = $_POST['payment_method'] ?? '';
$notes_prefill = trim($_POST['notes'] ?? '');

if ($order_unit === 'kg' && !$kg_ordering_available) {
    $order_unit = 'sack';
}

if ($order_unit === 'kg') {
    $quantity_kg_entered = $entered_quantity;
    $quantity_sacks = $kg_per_sack > 0 ? ($entered_quantity / $kg_per_sack) : 0;
} else {
    $quantity_sacks = $entered_quantity;
    $quantity_kg_entered = $entered_quantity * ($kg_per_sack > 0 ? $kg_per_sack : 1);
}

$review_error = null;

if (!$formReady) {
    $review_error = "This farm has incomplete order options.";
} elseif ($quantity_sacks <= 0) {
    $review_error = ($order_unit === 'kg' ? "Kilogram quantity" : "Sack quantity") . " must be greater than zero.";
} elseif ($quantity_sacks > $available_stock_sacks) {
    $review_error = "That quantity exceeds available stock.";
} elseif (!in_array($fulfillment_type, $fulfillmentOptions, true)) {
    $review_error = "Please select a valid fulfillment option.";
} elseif (!in_array($payment_method, $paymentOptions, true)) {
    $review_error = "Please select a valid payment option.";
} elseif ($fulfillment_type === 'delivery' && $delivery_blocked) {
    $review_error = "Please add a delivery address before placing an order.";
}

if ($review_error === null) {
    $quantity_sacks = round($quantity_sacks, 2);
    $quantity_kg_entered = round($quantity_kg_entered, 2);
    $subtotal = round($quantity_sacks * $price_per_sack, 2);

    if ($fulfillment_type === 'delivery' && $delivery_est) {
        $delivery_fee_preview = $delivery_est['fee'];
        $eta_date_label = $delivery_date_label; // From checkout_context
    } else {
        $delivery_fee_preview = 0.00;
        $eta_date_label = $pickup_date_label; // From checkout_context
    }

    $total_preview = round($subtotal + $delivery_fee_preview, 2);
}

$order_preview = [
    'order_unit' => $order_unit,
    'quantity' => $quantity_sacks ?? 0,
    'quantity_kg' => $quantity_kg_entered ?? 0,
    'price_per_unit' => $price_per_sack,
    'total_amount' => $subtotal ?? 0,
];

include("../../includes/header.php");
?>

<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@500;600;700;800&family=Inter:wght@400;500;600&display=swap" rel="stylesheet">
<script src="https://unpkg.com/@phosphor-icons/web"></script>

<style>
/* =====================================================
   ORDER REVIEW | PREMIUM CLEAN DESIGN
   ===================================================== */
.rv-page {
    width: 100%;
    max-width: 800px;
    margin: 8px auto 60px;
    display: grid;
    gap: 20px;
    font-family: 'Inter', -apple-system, BlinkMacSystemFont, sans-serif;
    color: #1e293b;
}

/* Breadcrumbs */
.rv-steps {
    display: flex;
    align-items: center;
    gap: 8px;
    font-size: 12.5px;
    color: #94a3b8;
    font-weight: 500;
    margin-bottom: 4px;
    flex-wrap: wrap;
}
.rv-steps .active {
    color: #2B6F9F;
    font-weight: 700;
}

/* Cards */
.rv-card {
    background: #ffffff;
    border: 1px solid #e2e8f0;
    border-radius: 16px;
    box-shadow: 0 4px 15px -3px rgba(0,0,0,0.03);
    overflow: hidden;
}

.rv-card-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    padding: 16px 24px;
    border-bottom: 1px solid #f1f5f9;
    background: #fcfdfe;
}
.rv-card-title {
    display: flex;
    align-items: center;
    gap: 8px;
    font-family: 'Plus Jakarta Sans', sans-serif;
    font-size: 15px;
    font-weight: 800;
    color: #0f172a;
    margin: 0;
}
.rv-card-title i {
    font-size: 18px;
    color: #2B6F9F;
}
.rv-change-link {
    font-size: 13px;
    font-weight: 600;
    color: #2B6F9F;
    text-decoration: none;
}
.rv-change-link:hover {
    text-decoration: underline;
}

.rv-card-body {
    padding: 24px;
}

/* Address Box */
.rv-address-name {
    font-size: 15px;
    font-weight: 700;
    color: #0f172a;
    margin-bottom: 4px;
}
.rv-address-phone {
    font-size: 13px;
    color: #64748b;
    font-weight: 500;
    margin-bottom: 8px;
}
.rv-address-text {
    font-size: 14px;
    color: #334155;
    line-height: 1.5;
    margin: 0;
}

/* Product Row */
.rv-product-row {
    display: flex;
    align-items: center;
    gap: 16px;
    padding-bottom: 20px;
    border-bottom: 1px dashed #e2e8f0;
    margin-bottom: 20px;
}
.rv-product-photo {
    width: 64px;
    height: 64px;
    border-radius: 10px;
    object-fit: cover;
    background: #f8fafc;
    border: 1px solid #e2e8f0;
    flex-shrink: 0;
}
.rv-product-photo-empty {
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
.rv-product-info {
    flex: 1;
    min-width: 0;
}
.rv-product-name {
    margin: 0 0 4px;
    font-family: 'Plus Jakarta Sans', sans-serif;
    font-size: 16px;
    font-weight: 800;
    color: #0f172a;
}
.rv-product-meta {
    font-size: 13px;
    color: #64748b;
    font-weight: 500;
}
.rv-product-price {
    font-family: 'Plus Jakarta Sans', sans-serif;
    font-size: 18px;
    font-weight: 800;
    color: #0f172a;
    text-align: right;
}

.rv-seller-row {
    display: flex;
    align-items: center;
    gap: 8px;
    font-size: 13px;
    color: #475569;
    font-weight: 500;
}
.rv-seller-row i {
    font-size: 18px;
    color: #2B6F9F;
}

/* ETA */
.rv-eta-value {
    font-size: 16px;
    font-weight: 700;
    color: #2B6F9F;
    margin: 0;
}

/* Textarea */
.rv-textarea {
    width: 100%;
    min-height: 80px;
    padding: 12px 16px;
    border: 1px solid #e2e8f0;
    border-radius: 8px;
    background: #f8fafc;
    color: #0f172a;
    font-size: 14px;
    font-family: inherit;
    resize: vertical;
    outline: none;
    transition: all 0.2s;
}
.rv-textarea:focus {
    background: #fff;
    border-color: #2B6F9F;
    box-shadow: 0 0 0 3px rgba(43, 111, 159, 0.1);
}

/* Payment Summary */
.rv-payment-row {
    display: flex;
    justify-content: space-between;
    font-size: 14px;
    color: #475569;
    padding: 12px 0;
    font-weight: 500;
}
.rv-payment-row.total {
    border-top: 1px solid #e2e8f0;
    margin-top: 8px;
    padding-top: 16px;
    font-family: 'Plus Jakarta Sans', sans-serif;
    font-size: 20px;
    font-weight: 800;
    color: #0f172a;
}
.rv-payment-row.total span:last-child {
    color: #2B6F9F;
}

/* Footer Bar */
.rv-footer {
    position: sticky;
    bottom: 20px;
    display: flex;
    align-items: center;
    justify-content: space-between;
    background: #ffffff;
    border: 1px solid #e2e8f0;
    border-radius: 16px;
    padding: 16px 24px;
    box-shadow: 0 10px 25px -5px rgba(0,0,0,0.08);
    z-index: 10;
}
.rv-footer-total {
    font-size: 14px;
    font-weight: 600;
    color: #64748b;
}
.rv-footer-total strong {
    font-family: 'Plus Jakarta Sans', sans-serif;
    font-size: 26px;
    font-weight: 800;
    color: #0f172a;
    margin-left: 8px;
}
.rv-place-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    height: 48px;
    padding: 0 32px;
    background: #2B6F9F;
    color: #fff;
    border: none;
    border-radius: 8px;
    font-size: 15px;
    font-weight: 700;
    cursor: pointer;
    transition: all 0.2s;
    box-shadow: 0 4px 12px rgba(43, 111, 159, 0.2);
}
.rv-place-btn:hover {
    background: #1e567d;
    transform: translateY(-1px);
    box-shadow: 0 6px 16px rgba(43, 111, 159, 0.3);
}

/* Alerts */
.rv-alert {
    border-radius: 8px;
    font-size: 13px;
    font-weight: 600;
    padding: 14px 16px;
    margin-bottom: 16px;
    border: 1px solid #fecaca;
    background: #fef2f2;
    color: #b91c1c;
}

/* Responsive */
@media (max-width: 600px) {
    .rv-product-row { flex-wrap: wrap; }
    .rv-product-price { margin-left: 0; width: 100%; text-align: left; margin-top: 8px; }
    .rv-footer { flex-direction: column; gap: 16px; padding: 20px; }
    .rv-place-btn { width: 100%; }
}
</style>

<div class="rv-page">

    <!-- Breadcrumbs -->
    <div class="rv-steps">
        <span>Browse Farms</span> &rsaquo;
        <span>Product Details</span> &rsaquo;
        <span>Checkout</span> &rsaquo;
        <span class="active">Order Review</span> &rsaquo;
        <span>Confirmation</span>
    </div>

    <?php if ($review_error !== null) { ?>
        <div class="rv-card" style="padding: 40px 20px; text-align: center;">
            <i class="ph-fill ph-warning-circle" style="font-size: 48px; color: #ef4444; margin-bottom: 16px;"></i>
            <h2 style="font-family: 'Plus Jakarta Sans', sans-serif; font-size: 20px; font-weight: 800; color: #0f172a; margin: 0 0 8px;">Checkout Issue</h2>
            <p style="color: #64748b; font-size: 14px; margin-bottom: 24px;"><?php echo htmlspecialchars($review_error); ?></p>
            <a href="place_order.php?farm_id=<?php echo $farm_id; ?>" class="rv-place-btn" style="display:inline-flex; width:auto;">
                <i class="ph ph-arrow-left"></i> Back to Checkout
            </a>
        </div>
    <?php } else { ?>

        <!-- Delivery Address / Pickup Location -->
        <div class="rv-card">
            <div class="rv-card-header">
                <h3 class="rv-card-title">
                    <i class="<?php echo $fulfillment_type === 'delivery' ? 'ph ph-map-pin' : 'ph ph-storefront'; ?>"></i>
                    <?php echo $fulfillment_type === 'delivery' ? 'Delivery Address' : 'Pickup Location'; ?>
                </h3>
                <?php if ($fulfillment_type === 'delivery') { ?>
                    <a href="../addresses.php" class="rv-change-link">Change</a>
                <?php } ?>
            </div>
            <div class="rv-card-body">
                <?php if ($fulfillment_type === 'delivery') { ?>
                    <div class="rv-address-name"><?php echo htmlspecialchars($default_address['recipient_name']); ?></div>
                    <div class="rv-address-phone"><?php echo htmlspecialchars($default_address['mobile_number']); ?></div>
                    <p class="rv-address-text"><?php echo htmlspecialchars($default_address['full_address']); ?></p>
                <?php } else { ?>
                    <div class="rv-address-name"><?php echo htmlspecialchars($farm['farm_name']); ?></div>
                    <p class="rv-address-text"><?php echo htmlspecialchars($farm['location']); ?></p>
                <?php } ?>
            </div>
        </div>

        <!-- Ordered Product -->
        <div class="rv-card">
            <div class="rv-card-header">
                <h3 class="rv-card-title"><i class="ph ph-package"></i> Ordered Product</h3>
                <a href="place_order.php?farm_id=<?php echo $farm_id; ?>" class="rv-change-link">Change</a>
            </div>
            <div class="rv-card-body">
                <div class="rv-product-row">
                    <?php if (!empty($photo_path)) { ?>
                        <img src="<?php echo htmlspecialchars($photo_path); ?>" alt="" class="rv-product-photo">
                    <?php } else { ?>
                        <div class="rv-product-photo-empty"><i class="ph ph-image"></i></div>
                    <?php } ?>

                    <div class="rv-product-info">
                        <p class="rv-product-name"><?php echo htmlspecialchars($farm['farm_name']); ?></p>
                        <div class="rv-product-meta">
                            <?php echo formatNumber(sf_orderDisplayQty($order_preview)); ?> <?php echo sf_orderDisplayUnitLabel($order_preview); ?>
                            &middot; <?php echo moneyFormat(sf_orderDisplayUnitPrice($order_preview)); ?> / <?php echo sf_orderDisplayUnitLabelShort($order_preview); ?>
                        </div>
                    </div>

                    <div class="rv-product-price"><?php echo moneyFormat($subtotal); ?></div>
                </div>

                <div class="rv-seller-row">
                    <i class="ph-fill ph-storefront"></i>
                    Seller: <strong><?php echo htmlspecialchars($farm['farmer_name']); ?></strong>
                    <?php if (!empty($farm['farmer_contact'])) { ?>
                        <span style="color:#94a3b8;">&middot; <?php echo htmlspecialchars($farm['farmer_contact']); ?></span>
                    <?php } ?>
                </div>
            </div>
        </div>

        <!-- Estimated Delivery Date -->
        <div class="rv-card">
            <div class="rv-card-header">
                <h3 class="rv-card-title"><i class="ph ph-calendar-check"></i> Estimated <?php echo $fulfillment_type === 'delivery' ? 'Delivery' : 'Pickup'; ?> Date</h3>
            </div>
            <div class="rv-card-body">
                <p class="rv-eta-value"><?php echo htmlspecialchars($eta_date_label); ?></p>
            </div>
        </div>

        <!-- Order Notes -->
        <div class="rv-card">
            <div class="rv-card-header">
                <h3 class="rv-card-title"><i class="ph ph-chat-text"></i> Order Notes <span style="font-size: 12px; color: #94a3b8; font-weight: 500; margin-left: 4px;">(optional)</span></h3>
            </div>
            <div class="rv-card-body">
                <textarea id="notesInput" class="rv-textarea" rows="3" maxlength="500" placeholder="Any instructions for the seller..."><?php echo htmlspecialchars($notes_prefill); ?></textarea>
            </div>
        </div>

        <!-- Payment Summary -->
        <div class="rv-card">
            <div class="rv-card-header">
                <h3 class="rv-card-title"><i class="ph ph-credit-card"></i> Payment Summary</h3>
            </div>
            <div class="rv-card-body">
                <div class="rv-payment-row">
                    <span>Payment Method</span>
                    <span style="color: #0f172a; font-weight: 700;"><?php echo htmlspecialchars(optionLabel($payment_method)); ?></span>
                </div>
                <div class="rv-payment-row">
                    <span>Subtotal</span>
                    <span><?php echo moneyFormat($subtotal); ?></span>
                </div>
                <div class="rv-payment-row">
                    <span>Delivery Fee<?php echo ($fulfillment_type === 'delivery' && $delivery_location_unresolved) ? ' (estimated)' : ''; ?></span>
                    <span><?php echo $delivery_fee_preview > 0 ? moneyFormat($delivery_fee_preview) : 'Free'; ?></span>
                </div>
                <div class="rv-payment-row total">
                    <span>Total Amount</span>
                    <span><?php echo moneyFormat($total_preview); ?></span>
                </div>
            </div>
        </div>

        <!-- Form & Sticky Footer -->
        <form method="POST" action="place_order_save.php" id="confirmOrderForm">
            <input type="hidden" name="checkout_csrf" value="<?php echo htmlspecialchars($checkout_csrf); ?>">
            
            <input type="hidden" name="farm_id" value="<?php echo $farm_id; ?>">
            <input type="hidden" name="quantity" value="<?php echo htmlspecialchars($entered_quantity); ?>">
            <input type="hidden" name="order_unit" value="<?php echo htmlspecialchars($order_unit); ?>">
            <input type="hidden" name="fulfillment_type" value="<?php echo htmlspecialchars($fulfillment_type); ?>">
            <input type="hidden" name="payment_method" value="<?php echo htmlspecialchars($payment_method); ?>">
            <input type="hidden" name="notes" id="notesHidden" value="<?php echo htmlspecialchars($notes_prefill); ?>">

            <div class="rv-footer">
                <span class="rv-footer-total">Total: <strong><?php echo moneyFormat($total_preview); ?></strong></span>
                <button type="submit" name="confirm_order" class="rv-place-btn">
                    <i class="ph ph-check-circle"></i> Place Order
                </button>
            </div>
        </form>

        <script>
            document.getElementById('confirmOrderForm').addEventListener('submit', function () {
                document.getElementById('notesHidden').value = document.getElementById('notesInput').value;
            });
        </script>

    <?php } ?>

</div>

<?php include("../../includes/footer.php"); ?>