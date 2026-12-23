<?php
/**
 * Product Checkout Preview (READ-ONLY)
 * Preview the selected product and estimated merchandise subtotal.
 * This file deliberately contains no INSERT/UPDATE/DELETE or order submission.
 */
require_once '../../includes/auth_check.php';
require_once '../../config/database.php';
require_once '../../includes/product_order_stock.php';

$base_url = '/saltfarm_system';
if (($_SESSION['role'] ?? '') !== 'user') {
    header('Location: ../../auth/login.php', true, 303);
    exit;
}

function pcEscape($value): string {
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

$product_id = filter_input(INPUT_GET, 'product_id', FILTER_VALIDATE_INT);
$product_id = ($product_id && $product_id > 0) ? (int)$product_id : 0;
$viewer_id = (int)($_SESSION['user_id'] ?? 0);
if (empty($_SESSION['product_checkout_csrf'])) {
    $_SESSION['product_checkout_csrf'] = bin2hex(random_bytes(32));
}
$product = null;
$allocated_kg = 0.0;
$reserved_kg = 0.0;
$available_to_reserve_kg = 0.0;
$fulfillment_options = [];
$payment_options = [];

if ($product_id > 0) {
    // Active, approved, available products only. Draft/inactive listings are not checkout-ready.
    $stmt = mysqli_prepare($conn, "
        SELECT p.product_id, p.product_name, p.product_photo, p.price_per_sack,
               p.kg_per_sack, f.farm_id, f.farm_name, f.farmer_id, f.location
          FROM products p
          JOIN farms f ON f.farm_id = p.farm_id
          JOIN users u ON u.user_id = f.farmer_id
         WHERE p.product_id = ?
           AND p.status = 'active'
           AND f.availability_status = 'available'
           AND u.seller_status = 'approved'
           AND u.status = 'active'
         LIMIT 1
    ");
    if ($stmt) {
        mysqli_stmt_bind_param($stmt, 'i', $product_id);
        if (mysqli_stmt_execute($stmt)) {
            $result = mysqli_stmt_get_result($stmt);
            $product = $result ? (mysqli_fetch_assoc($result) ?: null) : null;
        }
        mysqli_stmt_close($stmt);
    }

    if ($product) {
        // Reservations are separate from allocations. Only the unreserved part can
        // be shown as available in this preview. Seller confirmation will later
        // consume the reserved quantity and update physical warehouse stock.
        $stmt = mysqli_prepare($conn, "
            SELECT COALESCE(SUM(pi.allocated_kg), 0) AS total_allocated_kg,
                   COALESCE(SUM(r.reserved_kg), 0) AS total_reserved_kg
            FROM product_inventory pi
            LEFT JOIN (
                SELECT product_inventory_id, SUM(reserved_kg) AS reserved_kg
                FROM product_order_reservations
                WHERE reservation_status = 'reserved'
                GROUP BY product_inventory_id
            ) r ON r.product_inventory_id = pi.product_inventory_id
            WHERE pi.product_id = ?
        ");
        if ($stmt) {
            mysqli_stmt_bind_param($stmt, 'i', $product_id);
            if (mysqli_stmt_execute($stmt)) {
                $row = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
                $allocated_kg = max(0, (float)($row['total_allocated_kg'] ?? 0));
                $reserved_kg = max(0, (float)($row['total_reserved_kg'] ?? 0));
                $available_to_reserve_kg = max(0, round($allocated_kg - $reserved_kg, 2));
            }
            mysqli_stmt_close($stmt);
        }
        $farm_id = (int)$product['farm_id'];
        $stmt = mysqli_prepare($conn, 'SELECT fulfillment_type FROM farm_fulfillment_options WHERE farm_id = ?');
        if ($stmt) {
            mysqli_stmt_bind_param($stmt, 'i', $farm_id);
            if (mysqli_stmt_execute($stmt)) {
                $res = mysqli_stmt_get_result($stmt);
                while ($res && ($row = mysqli_fetch_assoc($res))) {
                    $fulfillment_options[] = (string)$row['fulfillment_type'];
                }
            }
            mysqli_stmt_close($stmt);
        }
        $stmt = mysqli_prepare($conn, 'SELECT payment_method FROM farm_payment_options WHERE farm_id = ?');
        if ($stmt) {
            mysqli_stmt_bind_param($stmt, 'i', $farm_id);
            if (mysqli_stmt_execute($stmt)) {
                $res = mysqli_stmt_get_result($stmt);
                while ($res && ($row = mysqli_fetch_assoc($res))) {
                    $payment_options[] = (string)$row['payment_method'];
                }
            }
            mysqli_stmt_close($stmt);
        }
    }
}

if (!$product) {
    http_response_code(404);
}

$kg_per_sack = max(0.0, (float)($product['kg_per_sack'] ?? 0));
$price_per_sack = max(0.0, (float)($product['price_per_sack'] ?? 0));
$estimated_sacks = $kg_per_sack > 0 ? (int)floor(($available_to_reserve_kg + 0.000001) / $kg_per_sack) : 0;
$is_own_product = $product && (int)$product['farmer_id'] === $viewer_id;
$pilot_ready = !$is_own_product && $estimated_sacks > 0 && in_array('pickup', $fulfillment_options, true) && in_array('cash', $payment_options, true);
$photo = (string)($product['product_photo'] ?? '');
$has_photo = preg_match('~^uploads/products/[a-zA-Z0-9_.-]+$~', $photo) === 1;

include '../../includes/header.php';
?>
<style>
.pc-wrap{max-width:960px;margin:0 auto;padding:28px 14px 65px;color:#173c56}
.pc-back{display:inline-block;margin-bottom:18px;text-decoration:none;color:#226994;font-weight:700}
.pc-grid{display:grid;grid-template-columns:1fr 1fr;gap:22px}
.pc-card{background:#fff;border:1px solid #dce8f0;border-radius:14px;padding:23px;box-shadow:0 4px 16px rgba(22,75,108,.045)}
.pc-image{width:100%;max-height:290px;object-fit:contain;border-radius:10px;background:#f1f6fa}
.pc-muted{color:#668094;font-size:14px}
.pc-price{font-weight:800;font-size:28px;color:#16628d;margin:9px 0}
.pc-note{background:#eaf6fb;border:1px solid #b4e4f5;border-radius:10px;padding:14px 16px;margin-bottom:20px;font-size:14px}
.pc-line{display:flex;justify-content:space-between;gap:12px;margin:12px 0}
.pc-quantity{width:100%;padding:11px;border:1px solid #cadce7;border-radius:8px}
.pc-disabled{background:#e8edf2;border:1px solid #d8e1e9;border-radius:8px;color:#718395;font-weight:700;padding:12px;width:100%;cursor:not-allowed}
@media(max-width:700px){.pc-grid{grid-template-columns:1fr}.pc-card{padding:18px}}
</style>
<main class="pc-wrap">
    <a class="pc-back" href="../browse/browse_products.php">&larr; Browse Products</a>
    <h1 style="font-size:27px;font-weight:800;margin-bottom:8px">Product Checkout — Pickup/Cash Pilot</h1>
    <p class="pc-muted">Review the product and estimated item subtotal. This page does not place orders yet.</p>

    <?php if (!$product): ?>
        <section class="pc-card"><h2 style="font-size:20px">Product unavailable</h2>
            <p class="pc-muted">Only active products from available, approved farms can be viewed here.</p>
        </section>
    <?php else: ?>
        <div class="pc-note">
            <strong><?= SF_PRODUCT_ORDERS_ENABLED ? 'Pilot ordering enabled:' : 'Validation mode:' ?></strong>
            <?= SF_PRODUCT_ORDERS_ENABLED ? 'Pickup and cash orders are available for testing. Orders reserve stock until the seller confirms or cancels.' : 'You can verify the checkout details without creating an order or reserving stock.' ?>
            Delivery and bank-deposit checkout are not enabled in this pilot.
            <?php if ($is_own_product): ?>
                <div style="margin-top:6px">This is your own farm's product. Sellers cannot purchase their own products.</div>
            <?php endif; ?>
        </div>
        <div class="pc-grid">
            <section class="pc-card">
                <?php if ($has_photo): ?>
                    <img class="pc-image" src="<?= pcEscape('../../' . $photo) ?>" alt="<?= pcEscape($product['product_name']) ?>">
                <?php endif; ?>
                <h2 style="font-size:23px;font-weight:800;margin-top:14px"><?= pcEscape($product['product_name']) ?></h2>
                <div class="pc-price">₱<?= number_format($price_per_sack, 2) ?> <span class="pc-muted">/ sack</span></div>
                <p class="pc-muted"><?= number_format($kg_per_sack, 2) ?> kg per sack</p>
                <p class="pc-muted">Sold by <strong><?= pcEscape($product['farm_name']) ?></strong></p>
                <p class="pc-muted">Assigned product stock: <strong><?= number_format($allocated_kg, 2) ?> kg</strong></p>
                <p class="pc-muted">Reserved for pending product orders: <strong><?= number_format($reserved_kg, 2) ?> kg</strong></p>
                <p class="pc-muted">Unreserved allocation: <strong><?= number_format($available_to_reserve_kg, 2) ?> kg</strong>
                    (approximately <?= number_format($estimated_sacks) ?> full sack(s)).</p>
                <p class="pc-muted" style="font-size:12px">Preview only. Actual stock must be rechecked in a transaction before placing or confirming an order. Existing farm orders may change physical warehouse stock.</p>
            </section>
            <section class="pc-card">
                <h2 style="font-size:21px;font-weight:800">Order Summary</h2>
                <form method="post" action="product_order_save.php">
                    <input type="hidden" name="product_id" value="<?= (int)$product_id ?>">
                    <input type="hidden" name="product_checkout_csrf" value="<?= pcEscape($_SESSION['product_checkout_csrf']) ?>">
                    <input type="hidden" name="fulfillment_type" value="pickup">
                    <input type="hidden" name="payment_method" value="cash">
                <label for="pcSacks" style="font-weight:700;display:block;margin:20px 0 8px">Quantity (sacks)</label>
                <input id="pcSacks" name="quantity" class="pc-quantity" type="number" min="1" max="<?= max(1, $estimated_sacks) ?>" step="1" value="1"
                       <?= $estimated_sacks < 1 ? 'disabled' : '' ?>>
                <p class="pc-muted" id="pcQuantityNote" style="margin-top:7px">
                    <?= $estimated_sacks < 1 ? 'No full sack currently unreserved.' : 'Preview limit: ' . number_format($estimated_sacks) . ' unreserved full sack(s).' ?>
                </p>
                <div class="pc-line"><span>Price per sack</span><strong>₱<?= number_format($price_per_sack, 2) ?></strong></div>
                <div class="pc-line"><span>Merchandise subtotal</span><strong id="pcSubtotal">₱<?= number_format($price_per_sack, 2) ?></strong></div>
                <div class="pc-line"><span>Delivery fee</span><span class="pc-muted">Calculated later</span></div>
                <hr>
                <p class="pc-muted">Delivery options: <?= pcEscape($fulfillment_options ? implode(', ', $fulfillment_options) : 'Not configured') ?></p>
                <p class="pc-muted">Payment options: <?= pcEscape($payment_options ? implode(', ', $payment_options) : 'Not configured') ?></p>
                <p class="pc-muted"><strong>Pilot delivery mode:</strong> Pickup only<br><strong>Pilot payment:</strong> Cash only</p>
                <?php if ($pilot_ready): ?>
                    <button type="submit" class="btn btn-primary" style="width:100%;padding:12px">
                        <?= SF_PRODUCT_ORDERS_ENABLED ? 'Place Pickup Order' : 'Verify Checkout — No Order Created' ?>
                    </button>
                <?php else: ?>
                    <button class="pc-disabled" type="button" disabled>Checkout Not Available</button>
                    <p class="pc-muted">Check product stock, farm pickup/cash settings, or make sure this is not your own farm.</p>
                <?php endif; ?>
                <p class="pc-muted" style="font-size:12px;margin-top:10px">Stock and pricing will be verified on the server. <?= SF_PRODUCT_ORDERS_ENABLED ? 'Do not place a test order without a database backup.' : 'Live checkout remains switched off.' ?></p>
                </form>
            </section>
        </div>
        <script>
        (function(){
            const input = document.getElementById('pcSacks');
            const subtotal = document.getElementById('pcSubtotal');
            const note = document.getElementById('pcQuantityNote');
            const price = <?= json_encode($price_per_sack, JSON_HEX_TAG) ?>;
            const limit = <?= json_encode($estimated_sacks) ?>;
            if (!input || !subtotal || !note || limit < 1) return;
            input.addEventListener('input', function(){
                const n = Number(input.value);
                const valid = Number.isInteger(n) && n >= 1 && n <= limit;
                subtotal.textContent = valid
                    ? '₱' + (n * price).toLocaleString('en-PH', {minimumFractionDigits:2,maximumFractionDigits:2})
                    : '—';
                note.textContent = valid ? 'Estimated subtotal; server will verify price and stock.'
                    : 'Enter a whole number of sacks from 1 to ' + limit + '.';
            });
        })();
        </script>
    <?php endif; ?>
</main>
<?php include '../../includes/footer.php'; ?>
