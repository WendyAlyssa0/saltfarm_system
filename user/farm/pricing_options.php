<?php
include("../../includes/auth_check.php");
include("../../config/database.php");
include("../../includes/seller_check.php");

if ($_SESSION['role'] != 'user') {
    header("Location: ../../auth/login.php");
    exit();
}

$base_url = "/saltfarm_system";
requireApprovedSeller($conn, $base_url);

$user_id = intval($_SESSION['user_id']);
$error = null;

// SECURITY FIX: Ensure CSRF token exists
if (empty($_SESSION['pricing_csrf'])) {
    $_SESSION['pricing_csrf'] = bin2hex(random_bytes(32));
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


function moneyFormat($number)
{
    return "₱" . number_format((float)$number, 2);
}

$farmQuery = mysqli_query($conn, "
    SELECT * 
    FROM farms 
    WHERE farmer_id = '$user_id' 
    LIMIT 1
");

if (!$farmQuery || mysqli_num_rows($farmQuery) == 0) {
    showAlertAndRedirect(
        "info",
        "No Farm Profile",
        "Please create your farm profile first.",
        "create_farm.php"
    );
}

$farm = mysqli_fetch_assoc($farmQuery);
$farm_id = intval($farm['farm_id']);

$priceQuery = mysqli_query($conn, "
    SELECT * 
    FROM pricing 
    WHERE farm_id = '$farm_id' 
    LIMIT 1
");

$price = null;
if ($priceQuery && mysqli_num_rows($priceQuery) > 0) {
    $price = mysqli_fetch_assoc($priceQuery);
}

$selectedFulfillment = [];
$fulfillmentQuery = mysqli_query($conn, "
    SELECT fulfillment_type 
    FROM farm_fulfillment_options 
    WHERE farm_id = '$farm_id'
");
if ($fulfillmentQuery) {
    while ($row = mysqli_fetch_assoc($fulfillmentQuery)) {
        $selectedFulfillment[] = $row['fulfillment_type'];
    }
}

$selectedPayments = [];
$paymentQuery = mysqli_query($conn, "
    SELECT payment_method 
    FROM farm_payment_options 
    WHERE farm_id = '$farm_id'
");
if ($paymentQuery) {
    while ($row = mysqli_fetch_assoc($paymentQuery)) {
        $selectedPayments[] = $row['payment_method'];
    }
}

if (isset($_POST['save'])) {
    // SECURITY FIX: Validate CSRF Token
    if (!isset($_POST['pricing_csrf']) || !hash_equals($_SESSION['pricing_csrf'] ?? '', $_POST['pricing_csrf'])) {
        $error = "Your session expired. Please refresh the page and try again.";
    } else {
        $price_per_sack = floatval($_POST['price_per_unit'] ?? 0);
        $unit = 'sack';
        $kg_per_sack = floatval($_POST['kg_per_sack'] ?? 0);

        $pickup = isset($_POST['pickup']) ? 'pickup' : null;
        $delivery = isset($_POST['delivery']) ? 'delivery' : null;
        $cash = isset($_POST['cash']) ? 'cash' : null;
        $bank_deposit = isset($_POST['bank_deposit']) ? 'bank_deposit' : null;

        if ($price_per_sack <= 0) {
            $error = "Price per sack must be greater than zero.";
        } elseif ($kg_per_sack <= 0) {
            $error = "Kilograms per sack must be greater than zero.";
        } elseif (!$pickup && !$delivery) {
            $error = "Please select at least one fulfillment option.";
        } elseif (!$cash && !$bank_deposit) {
            $error = "Please select at least one payment option.";
        } else {
            mysqli_begin_transaction($conn);
            try {
                if ($price) {
                    $savePricing = mysqli_query($conn, "
                        UPDATE pricing 
                        SET price_per_unit = '$price_per_sack',
                            unit = '$unit',
                            kg_per_sack = '$kg_per_sack'
                        WHERE farm_id = '$farm_id'
                    ");
                } else {
                    $savePricing = mysqli_query($conn, "
                        INSERT INTO pricing (
                            farm_id, price_per_unit, unit, kg_per_sack
                        ) VALUES (
                            '$farm_id', '$price_per_sack', '$unit', '$kg_per_sack'
                        )
                    ");
                }

                if (!$savePricing) throw new Exception(mysqli_error($conn));

                mysqli_query($conn, "DELETE FROM farm_fulfillment_options WHERE farm_id = '$farm_id'");
                if ($pickup) {
                    mysqli_query($conn, "INSERT INTO farm_fulfillment_options (farm_id, fulfillment_type) VALUES ('$farm_id', 'pickup')");
                }
                if ($delivery) {
                    mysqli_query($conn, "INSERT INTO farm_fulfillment_options (farm_id, fulfillment_type) VALUES ('$farm_id', 'delivery')");
                }

                mysqli_query($conn, "DELETE FROM farm_payment_options WHERE farm_id = '$farm_id'");
                if ($cash) {
                    mysqli_query($conn, "INSERT INTO farm_payment_options (farm_id, payment_method) VALUES ('$farm_id', 'cash')");
                }
                if ($bank_deposit) {
                    mysqli_query($conn, "INSERT INTO farm_payment_options (farm_id, payment_method) VALUES ('$farm_id', 'bank_deposit')");
                }

                mysqli_commit($conn);
                showAlertAndRedirect("success", "Saved", "Pricing and options were saved successfully.", "pricing_options.php");
            } catch (Exception $e) {
                mysqli_rollback($conn);
                $error = "Failed to save pricing options. Please try again.";
            }
        }
    }
}

$currentPrice = $price['price_per_unit'] ?? '';
$currentKgPerSack = (!empty($price['kg_per_sack']) && floatval($price['kg_per_sack']) > 0) ? $price['kg_per_sack'] : 50;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save']) && $error !== null) {
    $currentPrice = htmlspecialchars((string)($_POST['price_per_unit'] ?? ''), ENT_QUOTES, 'UTF-8');
    $currentKgPerSack = htmlspecialchars((string)($_POST['kg_per_sack'] ?? '50'), ENT_QUOTES, 'UTF-8');
    $selectedFulfillment = array_filter([
        isset($_POST['pickup']) ? 'pickup' : null,
        isset($_POST['delivery']) ? 'delivery' : null
    ]);
    $selectedPayments = array_filter([
        isset($_POST['cash']) ? 'cash' : null,
        isset($_POST['bank_deposit']) ? 'bank_deposit' : null
    ]);
}

include("../../includes/header.php");
?>

<style>
/* =====================================================
   MODERN SELLER DASHBOARD (PREMIUM BLUE)
   ===================================================== */
body {
    background-color: #f8fafc !important; 
}

.sf-pricing-wrapper {
    max-width: 880px;
    margin: 30px auto 60px;
    padding: 0 16px;
    font-family: 'Inter', -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
    color: #1e293b;
}


/* Required field indicator */
.sf-required {
    color: #dc2626;
    font-weight: 700;
    margin-left: 4px;
}


/* Modern Header */
.sf-pricing-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 24px;
    padding-bottom: 16px;
    border-bottom: 1px solid #e2e8f0;
}

.sf-pricing-header h1 {
    font-size: 26px;
    font-weight: 800;
    margin: 0 0 4px;
    color: #2B6F9F; /* Changed to match Home welcome color */
    letter-spacing: -0.5px;
}

.sf-pricing-header p {
    font-size: 14px;
    color: #64748b;
    margin: 0;
    font-weight: 500;
}

.sf-back-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    height: 38px;
    padding: 0 16px;
    background: #ffffff;
    border: 1px solid #cbd5e1;
    border-radius: 8px;
    color: #475569;
    font-size: 13px;
    font-weight: 600;
    text-decoration: none;
    box-shadow: 0 1px 2px rgba(0,0,0,0.05);
    transition: all 0.2s;
}

.sf-back-btn:hover {
    background: #f8fafc;
    border-color: #94a3b8;
    color: #0f172a;
}

.sf-back-btn svg {
    margin-right: 6px;
}

/* Main Form Card */
.sf-form-card {
    background: #ffffff;
    border: 1px solid #e2e8f0;
    border-radius: 16px;
    box-shadow: 0 4px 15px -3px rgba(0,0,0,0.03);
    padding: 32px;
}

/* Section Styles */
.sf-section {
    padding-bottom: 24px;
    margin-bottom: 24px;
    border-bottom: 1px solid #f1f5f9;
}

.sf-section:last-of-type {
    border-bottom: none;
    margin-bottom: 0;
    padding-bottom: 0;
}

.sf-section-title {
    font-size: 16px;
    font-weight: 800;
    color: #0f172a;
    margin: 0 0 20px;
    display: flex;
    align-items: center;
    gap: 8px;
}

.sf-section-title::before {
    content: '';
    display: block;
    width: 4px;
    height: 18px;
    background: #2B6F9F; /* Changed to match Home welcome color */
    border-radius: 2px;
}

/* Force Equal Box Sizes */
.sf-grid-pricing {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 24px;
    width: 100%;
}

.sf-grid-options {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 16px;
    width: 100%;
}

/* Form Fields */
.sf-field label {
    display: block;
    font-size: 13px;
    font-weight: 600;
    color: #475569;
    margin-bottom: 8px;
}

.sf-input-group {
    display: flex;
    align-items: center;
    background: #fff;
    border: 1px solid #e2e8f0;
    border-radius: 8px;
    overflow: hidden;
    transition: border-color 0.2s, box-shadow 0.2s;
}

.sf-input-group:focus-within {
    border-color: #2B6F9F; /* Changed to match Home welcome color */
    box-shadow: 0 0 0 3px rgba(43, 111, 159, 0.1);
}

/* Aesthetic SVG Input Icons */
.sf-input-icon {
    display: flex;
    align-items: center;
    justify-content: center;
    width: 44px;
    height: 46px;
    background: #f8fafc;
    border-right: 1px solid #e2e8f0;
    color: #94a3b8;
}

.sf-input-icon svg {
    width: 18px;
    height: 18px;
    stroke-width: 2;
    stroke: currentColor;
    fill: none;
}

.sf-input-group input {
    flex: 1;
    height: 46px;
    border: none;
    outline: none;
    padding: 0 16px;
    font-size: 15px;
    color: #0f172a;
    background: transparent;
    font-weight: 600;
}

.sf-input-group .sf-suffix {
    display: flex;
    align-items: center;
    height: 46px;
    padding: 0 16px;
    background: #f8fafc;
    border-left: 1px solid #e2e8f0;
    color: #64748b;
    font-size: 13px;
    font-weight: 700;
}

/* Real-time Calculator Summary */
.sf-calculator-box {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-top: 20px;
    padding: 16px 20px;
    background: #f0f9ff;
    border: 1px dashed #bae6fd;
    border-radius: 8px;
    width: 100%;
}

.sf-calculator-label {
    display: flex;
    align-items: center;
    gap: 10px;
    font-size: 14px;
    color: #0284c7;
    font-weight: 600;
}

.sf-calculator-label svg {
    width: 18px;
    height: 18px;
    stroke-width: 2;
    stroke: currentColor;
    fill: none;
}

.sf-calculator-value {
    font-size: 22px;
    font-weight: 800;
    color: #2B6F9F; /* Changed to match Home welcome color */
}

/* Modern Selectable Tiles */
.sf-choice {
    position: relative;
    cursor: pointer;
    width: 100%;
}

.sf-choice input[type="checkbox"] {
    position: absolute;
    opacity: 0;
    cursor: pointer;
    height: 0;
    width: 0;
}

.sf-choice-box {
    display: flex;
    align-items: center;
    gap: 12px;
    padding: 14px 16px;
    border: 1px solid #e2e8f0;
    border-radius: 8px;
    background: #fff;
    transition: all 0.2s ease;
    width: 100%;
}

.sf-choice-box:hover {
    border-color: #cbd5e1;
}

/* Custom Checkbox square */
.sf-choice-box::before {
    content: '';
    display: block;
    width: 18px;
    height: 18px;
    border: 1.5px solid #cbd5e1;
    border-radius: 4px;
    background: #fff;
    transition: all 0.2s ease;
    flex-shrink: 0;
}

.sf-choice-text {
    display: flex;
    align-items: center;
    gap: 10px;
    font-size: 14px;
    color: #475569;
    font-weight: 600;
}

.sf-choice-text svg {
    width: 18px;
    height: 18px;
    stroke-width: 2;
    stroke: currentColor;
    fill: none;
    transition: stroke 0.2s ease;
}

/* Checked State */
.sf-choice input:checked + .sf-choice-box {
    border-color: #2B6F9F; /* Changed to match Home welcome color */
    background: #f0f9ff;
}

.sf-choice input:checked + .sf-choice-box::before {
    border-color: #2B6F9F; /* Changed to match Home welcome color */
    background: #2B6F9F; /* Changed to match Home welcome color */
    background-image: url("data:image/svg+xml,%3Csvg viewBox='0 0 14 14' fill='none' xmlns='http://www.w3.org/2000/svg'%3E%3Cpath d='M3 7L6 10L11 4' stroke='white' stroke-width='2' stroke-linecap='round' stroke-linejoin='round'/%3E%3C/svg%3E");
    background-size: 12px;
    background-position: center;
    background-repeat: no-repeat;
}

.sf-choice input:checked + .sf-choice-box .sf-choice-text {
    color: #2B6F9F; /* Changed to match Home welcome color */
}

.sf-choice input:checked + .sf-choice-box .sf-choice-text svg {
    stroke: #2B6F9F; /* Changed to match Home welcome color */
}

/* Action Footer */
.sf-footer-actions {
    display: flex;
    justify-content: flex-end;
    gap: 12px;
    margin-top: 32px;
    padding-top: 24px;
    border-top: 1px solid #f1f5f9;
}

.sf-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    height: 42px;
    padding: 0 24px;
    border-radius: 8px;
    font-size: 14px;
    font-weight: 600;
    cursor: pointer;
    transition: all 0.2s ease;
    text-decoration: none;
}

.sf-btn-outline {
    background: #fff;
    border: 1px solid #cbd5e1;
    color: #475569;
}

.sf-btn-outline:hover {
    background: #f8fafc;
    color: #0f172a;
}

.sf-btn-primary {
    background: #2B6F9F; /* Changed to match Home welcome color */
    border: 1px solid #2B6F9F;
    color: #fff;
    box-shadow: 0 4px 10px rgba(43, 111, 159, 0.2);
}

.sf-btn-primary:hover {
    background: #1e567d;
    border-color: #1e567d;
    transform: translateY(-1px);
}

.sf-btn-primary:disabled {
    opacity: 0.6;
    cursor: not-allowed;
}

/* Error Alert */
.sf-error {
    background: #fef2f2;
    border: 1px solid #fecaca;
    color: #b91c1c;
    padding: 14px 16px;
    border-radius: 8px;
    margin-bottom: 24px;
    font-size: 13px;
    font-weight: 500;
    display: flex;
    align-items: center;
    gap: 8px;
}

/* Mobile */
@media (max-width: 600px) {
    .sf-form-card { padding: 20px; }
    .sf-grid-pricing, .sf-grid-options { grid-template-columns: 1fr; gap: 16px; }
    .sf-footer-actions { flex-direction: column-reverse; }
    .sf-btn { width: 100%; }
}
</style>

<div class="sf-pricing-wrapper">

    <!-- Modern Header -->
    <div class="sf-pricing-header">
        <div>
            <h1>Pricing & Options</h1>
            <p>Manage your selling price and order options</p>
        </div>
        <a href="my_farm.php" class="sf-back-btn">
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><line x1="19" y1="12" x2="5" y2="12"></line><polyline points="12 19 5 12 12 5"></polyline></svg>
            Back
        </a>
    </div>

    <?php if (!empty($error)): ?>
        <div class="sf-error">
            <i class="bi bi-exclamation-circle"></i>
            <?php echo htmlspecialchars($error); ?>
        </div>
    <?php endif; ?>

    <!-- Main Form Card -->
    <div class="sf-form-card">
        <form method="POST" id="pricingForm">
            <input type="hidden" name="pricing_csrf" value="<?php echo $_SESSION['pricing_csrf']; ?>">
            <input type="hidden" name="save" value="1">

            <!-- SECTION 1: PRICING -->
            <div class="sf-section">
                <h2 class="sf-section-title">Product Pricing</h2>
                
                <div class="sf-grid-pricing">
                    <div class="sf-field">                        
                    <label for="priceInput">Price per Sack <span class="sf-required">*</span></label>

                        <div class="sf-input-group">
                            <div class="sf-input-icon">
                                <svg viewBox="0 0 24 24"><path d="M20.59 13.41l-7.17 7.17a2 2 0 0 1-2.83 0L2 12V2h10l8.59 8.59a2 2 0 0 1 0 2.82z"></path><line x1="7" y1="7" x2="7.01" y2="7"></line></svg>
                            </div>
                            <input type="number" name="price_per_unit" id="priceInput" min="0.01" step="0.01" placeholder="0.00" value="<?php echo htmlspecialchars((string)$currentPrice, ENT_QUOTES, 'UTF-8'); ?>" required>
                            <span class="sf-suffix">PHP</span>
                        </div>
                    </div>

                    <div class="sf-field">                        
                    <label for="kgPerSackInput">Kilograms per Sack <span class="sf-required">*</span></label>

                        <div class="sf-input-group">
                            <div class="sf-input-icon">
                                <svg viewBox="0 0 24 24"><path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"></path><polyline points="3.27 6.96 12 12.01 20.73 6.96"></polyline><line x1="12" y1="22.08" x2="12" y2="12"></line></svg>
                            </div>
                            <input type="number" name="kg_per_sack" id="kgPerSackInput" min="0.01" step="0.01" placeholder="50" value="<?php echo htmlspecialchars((string)$currentKgPerSack, ENT_QUOTES, 'UTF-8'); ?>" required>
                            <span class="sf-suffix">KG</span>
                        </div>
                    </div>
                </div>

                <!-- Calculator Box -->
                <div class="sf-calculator-box">
                    <span class="sf-calculator-label">
                        <svg viewBox="0 0 24 24"><rect x="4" y="2" width="16" height="20" rx="2" ry="2"></rect><line x1="8" y1="6" x2="16" y2="6"></line><line x1="16" y1="14" x2="16.01" y2="14"></line><line x1="12" y1="14" x2="12.01" y2="14"></line><line x1="8" y1="14" x2="8.01" y2="14"></line><line x1="16" y1="18" x2="16.01" y2="18"></line><line x1="12" y1="18" x2="12.01" y2="18"></line><line x1="8" y1="18" x2="8.01" y2="18"></line></svg>
                        Calculated Price per Kilogram
                    </span>
                    <span class="sf-calculator-value" id="pricePerKgPreview">₱0.00 / kg</span>
                </div>
            </div>

            <!-- SECTION 2: FULFILLMENT -->
            <div class="sf-section">               
                <h2 class="sf-section-title">Mode of Delivery <span class="sf-required">*</span></h2><p>Please select at least one fulfillment option.</p>

                
                <div class="sf-grid-options">
                    <label class="sf-choice">
                        <input type="checkbox" name="pickup" value="1" <?php echo in_array('pickup', $selectedFulfillment, true) ? 'checked' : ''; ?>>
                        <div class="sf-choice-box">
                            <span class="sf-choice-text">
                                <svg viewBox="0 0 24 24"><path d="M3 9l9-7 9 7v11a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2z"></path><polyline points="9 22 9 12 15 12 15 22"></polyline></svg>
                                Pickup
                            </span>
                        </div>
                    </label>

                    <label class="sf-choice">
                        <input type="checkbox" name="delivery" value="1" <?php echo in_array('delivery', $selectedFulfillment, true) ? 'checked' : ''; ?>>
                        <div class="sf-choice-box">
                            <span class="sf-choice-text">
                                <svg viewBox="0 0 24 24"><rect x="1" y="3" width="15" height="13"></rect><polygon points="16 8 20 8 23 11 23 16 16 16 16 8"></polygon><circle cx="5.5" cy="18.5" r="2.5"></circle><circle cx="18.5" cy="18.5" r="2.5"></circle></svg>
                                Delivery
                            </span>
                        </div>
                    </label>
                </div>
            </div>

            <!-- SECTION 3: PAYMENT -->
            <div class="sf-section">                
                <h2 class="sf-section-title">Payment Method <span class="sf-required">*</span></h2><p>Please select at least one payment method.</p>

                
                <div class="sf-grid-options">
                    <label class="sf-choice">
                        <input type="checkbox" name="cash" value="1" <?php echo in_array('cash', $selectedPayments, true) ? 'checked' : ''; ?>>
                        <div class="sf-choice-box">
                            <span class="sf-choice-text">
                                <svg viewBox="0 0 24 24"><rect x="2" y="6" width="20" height="12" rx="2"></rect><circle cx="12" cy="12" r="2"></circle><path d="M6 12h.01M18 12h.01"></path></svg>
                                Cash
                            </span>
                        </div>
                    </label>

                    <label class="sf-choice">
                        <input type="checkbox" name="bank_deposit" value="1" <?php echo in_array('bank_deposit', $selectedPayments, true) ? 'checked' : ''; ?>>
                        <div class="sf-choice-box">
                            <span class="sf-choice-text">
                                <svg viewBox="0 0 24 24"><path d="M3 21h18"></path><path d="M3 10h18"></path><path d="M5 6l7-3 7 3"></path><path d="M4 10v11"></path><path d="M20 10v11"></path><path d="M8 14v3"></path><path d="M12 14v3"></path><path d="M16 14v3"></path></svg>
                                Bank Transfer
                            </span>
                        </div>
                    </label>
                </div>
            </div>

            <!-- Footer Actions -->
            <div class="sf-footer-actions">
                <a href="my_farm.php" class="sf-btn sf-btn-outline">Cancel</a>
                <button type="submit" id="saveBtn" class="sf-btn sf-btn-primary">Save Changes</button>
            </div>
        </form>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const priceInput = document.getElementById('priceInput');
    const kgInput = document.getElementById('kgPerSackInput');
    const preview = document.getElementById('pricePerKgPreview');
    const form = document.getElementById('pricingForm');
    const saveBtn = document.getElementById('saveBtn');

    function updatePreview() {
        const price = Number.parseFloat(priceInput.value) || 0;
        const kg = Number.parseFloat(kgInput.value) || 0;
        const perKg = kg > 0 ? price / kg : 0;
        
        preview.textContent = '₱' + perKg.toLocaleString('en-PH', {
            minimumFractionDigits: 2,
            maximumFractionDigits: 2
        }) + ' / kg';
    }

    priceInput.addEventListener('input', updatePreview);
    kgInput.addEventListener('input', updatePreview);
    updatePreview();

    form.addEventListener('submit', function (event) {
        const fulfillment = document.querySelector('input[name="pickup"]:checked') || document.querySelector('input[name="delivery"]:checked');
        const payment = document.querySelector('input[name="cash"]:checked') || document.querySelector('input[name="bank_deposit"]:checked');
        
        if (!fulfillment || !payment) {
            event.preventDefault();           
        saltAlert(!fulfillment? 'Please select at least one Mode of Delivery option.': 'Please select at least one Payment Method.','Required Information','warning');
            return;
        }
        
        saveBtn.disabled = true;
        saveBtn.textContent = 'Saving...';
    });
});
</script>

<?php include("../../includes/footer.php"); ?>