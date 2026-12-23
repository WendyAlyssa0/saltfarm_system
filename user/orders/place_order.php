<?php
include("../../includes/auth_check.php");
include("../../config/database.php");
include("../../includes/geocode_helper.php");
include("../../includes/delivery_estimate.php");

$base_url = "/saltfarm_system";

if ($_SESSION['role'] != 'user') {
    header("Location: " . $base_url . "/auth/login.php");
    exit();
}

$buyer_id = intval($_SESSION['user_id']);
$error = null;

function formatNumber($number)
{
    return rtrim(rtrim(number_format((float)$number, 2), '0'), '.');
}

function moneyFormat($number)
{
    return "₱" . number_format((float)$number, 2);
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


function optionLabel($value)
{
    $value = strtolower(trim((string)$value));

    if ($value == 'bank_deposit') {
        return 'Bank';
    }

    if ($value == 'cash') {
        return 'Cash';
    }

    if ($value == 'pickup') {
        return 'Pickup';
    }

    if ($value == 'delivery') {
        return 'Delivery';
    }

    return ucfirst(str_replace('_', ' ', $value));
}

if (!isset($_GET['farm_id'])) {
    showAlertAndRedirect(
        "error",
        "Invalid Request",
        "No farm was selected.",
        "../browse/browse_farms.php"
    );
}

$farm_id = intval($_GET['farm_id']);

include("../../includes/checkout_context.php");

$prefill_quantity = isset($_GET['quantity']) ? max(1, (int)$_GET['quantity']) : '';
$prefill_unit = strtolower(trim((string)($_GET['unit'] ?? 'sack')));
if (!in_array($prefill_unit, ['sack', 'kg'], true)) {
    $prefill_unit = 'sack';
}

include("../../includes/header.php");
?>

<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@500;600;700;800&family=Inter:wght@400;500;600&display=swap" rel="stylesheet">
<script src="https://unpkg.com/@phosphor-icons/web"></script>

<style>
/* Required field asterisk */
.place-order-wrap .required-mark {
    color: #dc2626;
    font-size: 14px;
    font-weight: 700;
    margin-left: 3px;
}

/* Invalid checkout fields */
.place-order-wrap input:focus:invalid,
.place-order-wrap select:focus:invalid {
    outline: 2px solid #dc2626;
    outline-offset: 2px;
}

/* =====================================================
   CHECKOUT | PREMIUM CLEAN DESIGN
   ===================================================== */
.place-order-wrap {
    width: 100%;
    max-width: 900px;
    margin: 8px auto 40px;
    display: grid;
    gap: 20px;
    font-family: 'Inter', -apple-system, BlinkMacSystemFont, sans-serif;
    color: #1e293b;
}
.place-order-wrap, .place-order-wrap * { box-sizing: border-box; }

/* Header */
.place-order-wrap .checkout-header {
    display: flex;
    align-items: center;
    justify-content: space-between;
    flex-wrap: wrap;
    gap: 16px;
    margin-bottom: 8px;
}
.place-order-wrap .order-title {
    margin: 0;
    font-family: 'Plus Jakarta Sans', sans-serif;
    font-size: 28px;
    font-weight: 800;
    color: #2B6F9F; /* Premium Blue */
    letter-spacing: -0.5px;
}
.place-order-wrap .checkout-subtitle {
    margin: 6px 0 0;
    font-size: 14px;
    font-weight: 500;
    color: #64748b;
}
.place-order-wrap .btn-short {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    height: 38px;
    padding: 0 16px;
    border: 1px solid #e2e8f0;
    border-radius: 8px;
    background: #fff;
    color: #475569;
    font-size: 13px;
    font-weight: 600;
    text-decoration: none;
    transition: all 0.2s;
}
.place-order-wrap .btn-short:hover { background: #f8fafc; color: #0f172a; border-color: #cbd5e1; }
.place-order-wrap .btn-short i { font-size: 16px; }

/* Cards */
.place-order-wrap .order-box {
    background: #ffffff;
    border: 1px solid #e2e8f0;
    border-radius: 16px;
    box-shadow: 0 4px 15px -3px rgba(0,0,0,0.03);
    overflow: hidden;
}

/* Product Row */
.place-order-wrap .cart-table-row {
    display: grid;
    grid-template-columns: minmax(0, 1fr) 110px 130px 100px;
    gap: 20px;
    padding: 24px;
    align-items: center;
}
.place-order-wrap .cart-product-cell {
    display: flex;
    align-items: center;
    gap: 16px;
    min-width: 0;
}
.place-order-wrap .cart-product-photo,
.place-order-wrap .cart-product-photo-empty {
    width: 80px;
    height: 80px;
    border-radius: 12px;
    object-fit: cover;
    background: #f8fafc;
    border: 1px solid #e2e8f0;
    flex-shrink: 0;
    display: grid;
    place-items: center;
    color: #94a3b8;
    font-size: 24px;
}
.place-order-wrap .cart-product-name {
    margin: 0 0 8px;
    font-family: 'Plus Jakarta Sans', sans-serif;
    font-size: 16px;
    font-weight: 800;
    color: #0f172a;
    line-height: 1.3;
}
.place-order-wrap .cart-variations {
    display: flex;
    gap: 8px;
    flex-wrap: wrap;
}

/* Fixed Unit Toggle */
.place-order-wrap .unit-toggle-label {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 6px;
    padding: 8px 14px;
    border: 1px solid #e2e8f0;
    border-radius: 8px;
    background: #f8fafc;
    cursor: pointer;
    font-size: 12px;
    font-weight: 600;
    color: #475569;
    transition: all 0.2s;
}
.place-order-wrap .unit-toggle-label i { font-size: 16px; }
.place-order-wrap input:checked + .unit-toggle-label {
    background: #f0f9ff;
    border-color: #2B6F9F;
    color: #2B6F9F;
}
.place-order-wrap .mini-chip {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 6px 12px;
    border-radius: 8px;
    border: 1px solid #e2e8f0;
    background: #f8fafc;
    color: #475569;
    font-size: 12px;
    font-weight: 600;
}

.place-order-wrap .cart-price-cell {
    font-size: 15px;
    font-weight: 700;
    color: #0f172a;
}
.place-order-wrap .cart-total-cell {
    font-family: 'Plus Jakarta Sans', sans-serif;
    font-size: 20px;
    font-weight: 800;
    color: #2B6F9F;
    text-align: right;
}

/* Quantity Stepper */
.place-order-wrap .cart-qty-cell {
    display: flex;
    align-items: center;
    border: 1px solid #e2e8f0;
    border-radius: 8px;
    overflow: hidden;
    width: fit-content;
    background: #fff;
}
.place-order-wrap .qty-step-btn {
    width: 32px;
    height: 36px;
    border: none;
    background: #f8fafc;
    color: #475569;
    font-weight: 700;
    cursor: pointer;
    transition: background 0.2s;
    font-size: 16px;
}
.place-order-wrap .qty-step-btn:hover { background: #e2e8f0; color: #0f172a; }
.place-order-wrap .cart-qty-cell input {
    width: 50px;
    height: 36px;
    border: none;
    border-left: 1px solid #e2e8f0;
    border-right: 1px solid #e2e8f0;
    text-align: center;
    font-size: 14px;
    font-weight: 600;
    color: #0f172a;
    outline: none;
}

/* Form Inputs */
.place-order-wrap .order-body { padding: 24px; }
.place-order-wrap .form-grid {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 20px;
}
.place-order-wrap .form-group-wrapper {
    display: flex;
    flex-direction: column;
}
.place-order-wrap .form-label {
    display: flex;
    align-items: center;
    gap: 8px;
    font-size: 13px;
    font-weight: 600;
    color: #475569;
    margin-bottom: 8px;
}
.place-order-wrap .form-label i { font-size: 16px; color: #94a3b8; }
.place-order-wrap .form-select {
    width: 100%;
    height: 46px;
    padding: 0 16px;
    border: 1px solid #e2e8f0;
    border-radius: 8px;
    background: #f8fafc;
    color: #0f172a;
    font-size: 14px;
    font-weight: 500;
    outline: none;
    transition: all 0.2s;
    cursor: pointer;
}
.place-order-wrap .form-select:focus {
    background: #fff;
    border-color: #2B6F9F;
    box-shadow: 0 0 0 3px rgba(43, 111, 159, 0.1);
}

/* =====================================================
   SMOOTH HOVER/FOCUS INFO NOTES
   ===================================================== */
.place-order-wrap .info-note {
    display: flex;
    align-items: flex-start;
    gap: 8px;
    background: #f0f9ff;
    border: 0 solid transparent; /* Initial state for smooth transition */
    border-radius: 8px;
    color: #0284c7;
    font-size: 12px;
    font-weight: 500;
    line-height: 1.4;
    opacity: 0;
    visibility: hidden;
    max-height: 0;
    margin-top: 0;
    padding: 0 12px;
    overflow: hidden;
    transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
}

/* Trigger the reveal on hover or focus of the wrapper */
.place-order-wrap .form-group-wrapper:hover .info-note,
.place-order-wrap .form-group-wrapper:focus-within .info-note {
    opacity: 1;
    visibility: visible;
    max-height: 100px;
    margin-top: 8px;
    padding: 10px 12px;
    border: 1px solid #e0f2fe;
}

.place-order-wrap .info-note i {
    font-size: 16px;
    flex-shrink: 0;
    margin-top: 1px;
}

/* Address Box */
.place-order-wrap #deliveryAddressGroup {
    margin-top: 20px;
    padding-top: 20px;
    border-top: 1px solid #f1f5f9;
}
.place-order-wrap .address-card {
    border: 1px solid #e2e8f0;
    border-radius: 8px;
    padding: 16px;
    background: #f8fafc;
}
.place-order-wrap .address-card strong { font-size: 14px; color: #0f172a; display: block; margin-bottom: 4px; }
.place-order-wrap .address-card span { font-size: 13px; color: #64748b; }
.place-order-wrap .address-card p { margin: 8px 0; font-size: 13px; color: #475569; line-height: 1.5; }
.place-order-wrap .address-card a { font-size: 13px; font-weight: 600; color: #2B6F9F; text-decoration: none; }
.place-order-wrap .address-card a:hover { text-decoration: underline; }

/* Delivery Estimate Box */
.place-order-wrap #deliveryEstimateBox {
    background: #f8fafc;
    border-color: #e2e8f0;
}
.place-order-wrap #deliveryEstimateBox .order-body { padding: 20px 24px; }
.place-order-wrap .estimate-title {
    margin: 0 0 16px;
    font-family: 'Plus Jakarta Sans', sans-serif;
    font-size: 16px;
    font-weight: 800;
    color: #0f172a;
    display: flex;
    align-items: center;
    gap: 8px;
}
.place-order-wrap .estimate-title i { color: #2B6F9F; font-size: 20px; }
.place-order-wrap .estimate-grid {
    display: flex;
    flex-wrap: wrap;
    gap: 32px;
    margin-bottom: 20px;
}
.place-order-wrap .estimate-label {
    font-size: 11px;
    font-weight: 700;
    color: #94a3b8;
    text-transform: uppercase;
    letter-spacing: 0.5px;
    margin-bottom: 4px;
}
.place-order-wrap .estimate-value {
    font-size: 16px;
    font-weight: 800;
    color: #0f172a;
}
.place-order-wrap .cost-breakdown {
    background: #fff;
    border: 1px solid #e2e8f0;
    border-radius: 8px;
    padding: 16px;
}
.place-order-wrap .cost-row {
    display: flex;
    justify-content: space-between;
    font-size: 14px;
    color: #64748b;
    margin-bottom: 8px;
    font-weight: 500;
}
.place-order-wrap .cost-row:last-child {
    margin-bottom: 0;
    margin-top: 12px;
    padding-top: 12px;
    border-top: 1px solid #f1f5f9;
    font-family: 'Plus Jakarta Sans', sans-serif;
    font-size: 18px;
    font-weight: 800;
    color: #0f172a;
}

/* Footer Bar */
.place-order-wrap .checkout-footer-bar {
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
.place-order-wrap .checkout-footer-total {
    font-size: 14px;
    font-weight: 600;
    color: #64748b;
}
.place-order-wrap .checkout-footer-total strong {
    font-family: 'Plus Jakarta Sans', sans-serif;
    font-size: 28px;
    font-weight: 800;
    color: #2B6F9F;
    margin-left: 8px;
}
.place-order-wrap .checkout-btn {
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
.place-order-wrap .checkout-btn:hover:not(:disabled) {
    background: #1e567d;
    transform: translateY(-1px);
    box-shadow: 0 6px 16px rgba(43, 111, 159, 0.3);
}
.place-order-wrap .checkout-btn:disabled {
    background: #cbd5e1;
    cursor: not-allowed;
    box-shadow: none;
}

/* Alerts */
.place-order-wrap .alert {
    border-radius: 8px;
    font-size: 13px;
    font-weight: 600;
    padding: 14px 16px;
    margin-bottom: 16px;
    border: 1px solid transparent;
}
.place-order-wrap .alert-danger { background: #fef2f2; color: #b91c1c; border-color: #fecaca; }
.place-order-wrap .alert-warning { background: #fefce8; color: #854d0e; border-color: #fef08a; }

/* Responsive */
@media (max-width: 750px) {
    .place-order-wrap .cart-table-row {
        grid-template-columns: 1fr;
        gap: 16px;
        text-align: center;
    }
    .place-order-wrap .cart-product-cell {
        flex-direction: column;
        text-align: center;
    }
    .place-order-wrap .cart-qty-cell { margin: 0 auto; }
    .place-order-wrap .cart-total-cell { text-align: center; }
    .place-order-wrap .form-grid { grid-template-columns: 1fr; }
    .place-order-wrap .checkout-footer-bar {
        flex-direction: column;
        gap: 16px;
        padding: 20px;
    }
    .place-order-wrap .checkout-btn { width: 100%; }
}
</style>

<div class="place-order-wrap">

    <!-- HEADER -->
    <div class="checkout-header">
        <div>
            <h1 class="order-title">Checkout</h1>
            <p class="checkout-subtitle">Review your order details, choose your options, and proceed to checkout.</p>
        </div>
        <a href="../browse/farm_view.php?farm_id=<?php echo intval($farm_id); ?>" class="btn-short">
            <i class="ph ph-arrow-left"></i> Back
        </a>
    </div>

    <?php if (!empty($error)) { ?>
        <div class="alert alert-danger"><?php echo htmlspecialchars($error); ?></div>
    <?php } ?>

    <?php if (!$formReady) { ?>
        <div class="alert alert-warning">This farm has incomplete order options.</div>
    <?php } ?>

    <form method="POST" action="order_review.php" id="orderForm">
        <input type="hidden" name="checkout_csrf" value="<?php echo htmlspecialchars($checkout_csrf); ?>">
        <input type="hidden" name="farm_id" value="<?php echo intval($farm_id); ?>">

        <!-- PRODUCT ROW -->
        <div class="order-box">
            <div class="cart-table-row">
                <div class="cart-product-cell">
                    <?php if (!empty($photo_path)) { ?>
                        <img src="<?php echo htmlspecialchars($photo_path); ?>" alt="Farm Photo" class="cart-product-photo">
                    <?php } else { ?>
                        <div class="cart-product-photo-empty"><i class="ph ph-image"></i></div>
                    <?php } ?>

                    <div style="min-width: 0;">
                        <p class="cart-product-name"><?php echo htmlspecialchars($farm['farm_name']); ?></p>

                        <?php if ($kg_ordering_available) { ?>
                            <div class="cart-variations">
                                <div style="position: relative;">
                                    <input type="radio" name="order_unit" value="sack" id="unitSack" <?php echo $prefill_unit === 'sack' ? 'checked' : ''; ?> style="position: absolute; opacity: 0; width: 0; height: 0;">
                                    <label for="unitSack" class="unit-toggle-label">
                                        <i class="ph ph-cube"></i> Sack
                                    </label>
                                </div>
                                <div style="position: relative;">
                                    <input type="radio" name="order_unit" value="kg" id="unitKg" <?php echo $prefill_unit === 'kg' ? 'checked' : ''; ?> style="position: absolute; opacity: 0; width: 0; height: 0;">
                                    <label for="unitKg" class="unit-toggle-label">
                                        <i class="ph ph-scales"></i> Kilogram
                                    </label>
                                </div>
                            </div>
                        <?php } else { ?>
                            <input type="hidden" name="order_unit" value="sack">
                            <span class="mini-chip"><i class="ph ph-cube"></i> Per sack</span>
                        <?php } ?>
                    </div>
                </div>

                <div class="cart-price-cell" id="unitPriceCell">
                    <?php echo moneyFormat($price_per_sack); ?>
                </div>

                <div>
                     <label for="quantityInput" class="form-label">Order Quantity<span class="required-mark">*</span></label>
                    <div class="cart-qty-cell">
                        <button type="button" class="qty-step-btn" id="qtyMinusBtn">−</button>
                        <input
                            type="number"
                            step="0.01"
                            min="0.01"
                            name="quantity"
                            id="quantityInput"
                            placeholder="0"
                            value="<?php echo $prefill_quantity !== '' ? htmlspecialchars((string)$prefill_quantity) : ''; ?>"
                            required>
                        <button type="button" class="qty-step-btn" id="qtyPlusBtn">+</button>
                    </div>
                    <div style="font-size: 12px; color: #64748b; margin-top: 6px; font-weight: 500;" id="quantityLabel">sack(s)</div>
                    <p class="stock-warning" id="stockWarning" style="margin-top: 6px; color: #dc2626; font-size: 12px; font-weight: 600; display: none;">
                        Exceeds available stock.
                    </p>
                </div>

                <div class="cart-total-cell" id="totalText">₱0.00</div>
            </div>
        </div>


        <!-- PRICE COMPUTATION -->
        <div class="order-box" style="margin-top: 12px;">
             <div class="order-body">
               <strong>Price Computation</strong>

              <div id="priceComputationText"
                  style="margin-top: 8px;">
                     Enter quantity to see calculation.
                </div>
             </div>
        </div>


        <!-- OPTIONS -->
        <div class="order-box" style="margin-top: 20px;">
            <div class="order-body">
                <div class="form-grid">
                    <div class="form-group-wrapper">                        
                      <label class="form-label" for="fulfillmentSelect"><i class="ph ph-truck"></i>Mode of Delivery<span class="required-mark">*</span></label>

                        <select name="fulfillment_type" id="fulfillmentSelect" class="form-select" required <?php if (!$formReady) echo 'disabled'; ?>>
                            <?php foreach ($fulfillmentOptions as $option) { ?>
                                <option value="<?php echo htmlspecialchars($option); ?>">
                                    <?php echo htmlspecialchars(optionLabel($option)); ?>
                                </option>
                            <?php } ?>
                        </select>
                        
                        <?php if (!in_array('delivery', $fulfillmentOptions, true)): ?>
                            <div class="info-note">
                                <i class="ph-fill ph-info"></i>
                                <span>This seller does not offer delivery at the moment. Only pickup is available.</span>
                            </div>
                        <?php endif; ?>
                    </div>

                    <div class="form-group-wrapper">                        
                      <label class="form-label" for="paymentSelect"><i class="ph ph-credit-card"></i>Payment Method<span class="required-mark">*</span></label>

                        <select name="payment_method" id="paymentSelect" class="form-select" required <?php if (!$formReady) echo 'disabled'; ?>>
                            <?php foreach ($paymentOptions as $option) { ?>
                                <option value="<?php echo htmlspecialchars($option); ?>">
                                    <?php echo htmlspecialchars(optionLabel($option)); ?>
                                </option>
                            <?php } ?>
                        </select>

                        <?php if (!in_array('bank_deposit', $paymentOptions, true) && in_array('cash', $paymentOptions, true)): ?>
                            <div class="info-note">
                                <i class="ph-fill ph-info"></i>
                                <span>This seller only accepts Cash payment at the moment.</span>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- DELIVERY ADDRESS -->
                <div id="deliveryAddressGroup" style="display: none;">                    
                    <label class="form-label"><i class="ph ph-map-pin"></i>Delivery Address<span class="required-mark">*</span></label>

                    <?php if ($default_address) { ?>
                        <div class="address-card">
                            <strong><?php echo htmlspecialchars($default_address['recipient_name']); ?></strong>
                            <span><?php echo htmlspecialchars($default_address['mobile_number']); ?></span>
                            <p><?php echo htmlspecialchars($default_address['full_address']); ?></p>
                            <a href="../addresses.php">Change address</a>
                        </div>
                    <?php } else { ?>
                        <div class="alert alert-warning" style="margin-bottom: 0;">
                            Please add a delivery address before placing an order.
                            <br>
                            <a href="../addresses.php" class="btn-short" style="margin-top: 10px; background: #fff;">
                                <i class="ph ph-map-pin"></i> Add Delivery Address
                            </a>
                        </div>
                    <?php } ?>
                </div>
            </div>
        </div>

        <!-- DELIVERY ESTIMATE -->
        <div class="order-box" id="deliveryEstimateBox" style="display: none; margin-top: 20px;">
            <div class="order-body">
                <p class="estimate-title"><i class="ph ph-calendar-check"></i> Delivery Estimate</p>

                <div class="estimate-grid">
                    <div>
                        <div class="estimate-label">Estimated Delivery</div>
                        <div class="estimate-value" id="etaRangeText">—</div>
                    </div>
                </div>

                <div class="cost-breakdown">
                    <div class="cost-row">
                        <span>Subtotal</span>
                        <span id="subtotalText">₱0.00</span>
                    </div>
                    <div class="cost-row">
                        <span>Delivery Fee<span id="distanceKmText"></span></span>
                        <span id="deliveryFeeText">₱0.00</span>
                    </div>
                    <div class="cost-row">
                        <span>Total</span>
                        <span id="summaryTotalText">₱0.00</span>
                    </div>
                </div>
            </div>
        </div>

        <input type="hidden" id="deliveryFeeHidden" value="0">

        <!-- FOOTER BAR -->
        <div class="checkout-footer-bar">
            <span class="checkout-footer-total">Total: <strong id="totalTextBottom">₱0.00</strong></span>

            <button
                type="submit"
                name="proceed_to_review"
                id="submitOrderButton"
                class="checkout-btn"
                <?php if (!$formReady) echo 'disabled'; ?>>
                <i class="ph ph-shopping-bag-open"></i> Check Out
            </button>
        </div>
    </form>

</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const quantityInput = document.getElementById('quantityInput');
    const quantityLabel = document.getElementById('quantityLabel');
    const totalText = document.getElementById('totalText');
    const totalTextBottom = document.getElementById('totalTextBottom');
    const unitPriceCell = document.getElementById('unitPriceCell');
    const stockWarning = document.getElementById('stockWarning');
    const submitOrderButton = document.getElementById('submitOrderButton');
    const unitRadios = document.querySelectorAll('input[name="order_unit"]');
    const qtyMinusBtn = document.getElementById('qtyMinusBtn');
    const qtyPlusBtn = document.getElementById('qtyPlusBtn');

    const fulfillmentSelect = document.getElementById('fulfillmentSelect');
    const deliveryAddressGroup = document.getElementById('deliveryAddressGroup');
    const deliveryEstimateBox = document.getElementById('deliveryEstimateBox');
    const etaRangeText = document.getElementById('etaRangeText');
    const subtotalText = document.getElementById('subtotalText');
    const deliveryFeeText = document.getElementById('deliveryFeeText');
    const distanceKmText = document.getElementById('distanceKmText');
    const summaryTotalText = document.getElementById('summaryTotalText');
    const deliveryFeeHidden = document.getElementById('deliveryFeeHidden');

    const availableStockSacks = <?php echo json_encode($available_stock_sacks); ?>;
    const pricePerSack = <?php echo json_encode(round($price_per_sack, 2)); ?>;
    const kgPerSack = <?php echo json_encode($kg_per_sack > 0 ? $kg_per_sack : 1); ?>;
    const pricePerKg = <?php echo json_encode($price_per_kg); ?>;
    const formReady = <?php echo json_encode($formReady); ?>;
    const deliveryBlocked = <?php echo json_encode($delivery_blocked); ?>;
    
    const distanceKm = <?php echo json_encode($delivery_est ? $delivery_est['distance_km'] : 0); ?>;
    const deliveryDateLabel = <?php echo json_encode($delivery_est ? $delivery_date_label : ''); ?>;

    let currentSubtotal = 0;

    function money(value) {
        return '₱' + Number(value).toLocaleString(undefined, {
            minimumFractionDigits: 2,
            maximumFractionDigits: 2
        });
    }

    function getSelectedUnit() {
        const checked = document.querySelector('input[name="order_unit"]:checked');
        return checked ? checked.value : 'sack';
    }

    function isDeliverySelected() {
        return fulfillmentSelect && fulfillmentSelect.value === 'delivery';
    }

    function calculateDeliveryFee(weightKg) {
        if (distanceKm < 0) return 0;
        const distanceFee = distanceKm * 10;
        let weightFee = 0;
        if (weightKg > 0) {
            if (weightKg <= 200) {
                weightFee = 300;
            } else if (weightKg < 1000) {
                weightFee = 300 + ((weightKg - 200) * 1);
            } else {
                weightFee = 1000 + ((weightKg - 1000) * 1);
            }
        }
        return distanceFee + weightFee;
    }

    function refreshGrandTotal() {
        const fee = parseFloat(deliveryFeeHidden.value) || 0;
        const grandTotal = currentSubtotal + fee;

        totalText.textContent = money(currentSubtotal);
        if (totalTextBottom) { totalTextBottom.textContent = money(grandTotal); }
        if (subtotalText) { subtotalText.textContent = money(currentSubtotal); }
        if (summaryTotalText) { summaryTotalText.textContent = money(grandTotal); }
    }

    function calculateTotal() {
        const unit = getSelectedUnit();
        const quantity = parseFloat(quantityInput.value) || 0;

        let quantityInSacks, unitPrice, weightKg;

        if (unit === 'kg') {
            unitPrice = pricePerKg;
            currentSubtotal = quantity * pricePerKg;
            quantityInSacks = quantity / kgPerSack;
            weightKg = quantity;
            if (quantityLabel) { quantityLabel.textContent = 'kg'; }
        } else {
            unitPrice = pricePerSack;
            currentSubtotal = quantity * pricePerSack;
            quantityInSacks = quantity;
            weightKg = quantity * kgPerSack;
            if (quantityLabel) { quantityLabel.textContent = 'sack(s)'; }
        }

const priceComputationText = document.getElementById('priceComputationText');

if (priceComputationText) {
    if (quantity > 0) {
        const unitLabel = unit === 'kg' ? 'kg' : 'sack(s)';

        priceComputationText.textContent =
            quantity + ' ' + unitLabel +
            ' × ' + money(unitPrice) +
            ' = ' + money(currentSubtotal);
    } else {
        priceComputationText.textContent = 'Enter quantity to see calculation.';
    }
}


        const exceedsStock = quantityInSacks > availableStockSacks && quantity > 0;

        if (unitPriceCell) { unitPriceCell.textContent = money(unitPrice); }
        stockWarning.style.display = exceedsStock ? 'block' : 'none';

        if (quantity <= 0) {
            if (deliveryEstimateBox) { deliveryEstimateBox.style.display = 'none'; }
            deliveryFeeHidden.value = '0';
        } else {
            if (deliveryEstimateBox) { deliveryEstimateBox.style.display = 'block'; }
            
            if (isDeliverySelected()) {
                const calcFee = calculateDeliveryFee(weightKg);
                deliveryFeeHidden.value = calcFee.toFixed(2);
                if (deliveryFeeText) { deliveryFeeText.textContent = money(calcFee); }
                if (distanceKmText) { distanceKmText.textContent = distanceKm > 0 ? ' (' + distanceKm + ' km)' : ''; }
                if (etaRangeText) { etaRangeText.textContent = deliveryDateLabel || '—'; }
            } else {
                deliveryFeeHidden.value = '0';
                if (deliveryFeeText) { deliveryFeeText.textContent = money(0); }
                if (distanceKmText) { distanceKmText.textContent = ''; }
                if (etaRangeText) { etaRangeText.textContent = '2–3 days'; }
            }
        }

        refreshGrandTotal();

        if (submitOrderButton) {
            const blockedForDelivery = isDeliverySelected() && deliveryBlocked;
            submitOrderButton.disabled = !formReady || exceedsStock || blockedForDelivery || quantity <= 0;
        }
    }

    quantityInput.addEventListener('input', calculateTotal);
    unitRadios.forEach(function (radio) {
        radio.addEventListener('change', calculateTotal);
    });

    function stepQuantity(delta) {
        const current = parseFloat(quantityInput.value) || 0;
        const next = Math.max(0, Math.round((current + delta) * 100) / 100);
        quantityInput.value = next === 0 ? '' : next;
        calculateTotal();
    }

    if (qtyMinusBtn) { qtyMinusBtn.addEventListener('click', function () { stepQuantity(-1); }); }
    if (qtyPlusBtn) { qtyPlusBtn.addEventListener('click', function () { stepQuantity(1); }); }

    function onFulfillmentChange() {
        const delivery = isDeliverySelected();
        if (deliveryAddressGroup) { deliveryAddressGroup.style.display = delivery ? 'block' : 'none'; }
        calculateTotal();
    }

    if (fulfillmentSelect) { fulfillmentSelect.addEventListener('change', onFulfillmentChange); }

    // Set default quantity to 1 if empty so the button enables automatically
    if (!quantityInput.value || parseFloat(quantityInput.value) <= 0) {
        if (availableStockSacks > 0) {
            quantityInput.value = 1;
        }
    }

    onFulfillmentChange();
});
</script>

<?php include("../../includes/footer.php"); ?>