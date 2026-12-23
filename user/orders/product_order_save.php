<?php
/** Product checkout POST. Dry-run only until SF_PRODUCT_ORDERS_ENABLED is true. */
require_once '../../includes/auth_check.php';
require_once '../../config/database.php';
require_once '../../includes/product_order_stock.php';

if (($_SESSION['role'] ?? '') !== 'user') {
    header('Location: ../../auth/login.php', true, 303);
    exit;
}

$buyerId = (int)($_SESSION['user_id'] ?? 0);
$productId = filter_input(INPUT_POST, 'product_id', FILTER_VALIDATE_INT);
$productId = $productId ? (int)$productId : 0;
$redirect = '../browse/browse_products.php';
if ($productId > 0) $redirect = 'product_checkout.php?product_id=' . $productId;
function sfCheckoutRedirect(string $kind, string $message, string $url): never
{
    $_SESSION['flash_modal'] = [
        'icon' => $kind,
        'title' => $kind === 'success' ? 'Checkout Verified' : 'Checkout Not Ready',
        'text' => $message,
    ];
    header('Location: ' . $url, true, 303);
    exit;
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST' || $productId < 1) {
    sfCheckoutRedirect('error', 'Invalid checkout request.', $redirect);
}
$token = $_POST['product_checkout_csrf'] ?? '';
if (!is_string($token) || !hash_equals((string)($_SESSION['product_checkout_csrf'] ?? ''), $token)) {
    sfCheckoutRedirect('error', 'Security token expired. Refresh checkout and try again.', $redirect);
}
$rawQty = (string)($_POST['quantity'] ?? '');
$qty = filter_var($rawQty, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 1000]]);
if ($qty === false) {
    sfCheckoutRedirect('error', 'Enter a whole number of sacks from 1 to 1000.', $redirect);
}
if (($_POST['fulfillment_type'] ?? '') !== 'pickup' || ($_POST['payment_method'] ?? '') !== 'cash') {
    sfCheckoutRedirect('error', 'This pilot checkout supports Pickup and Cash only.', $redirect);
}

$tx = false;
try {
    mysqli_begin_transaction($conn);
    $tx = true;
    $r = sfStockQuery($conn, "SELECT p.product_id, p.farm_id, p.product_name, p.kg_per_sack,
               p.price_per_sack, f.farmer_id, f.farm_name
        FROM products p
        JOIN farms f ON f.farm_id = p.farm_id
        JOIN users u ON u.user_id = f.farmer_id
        WHERE p.product_id = {$productId} AND p.status = 'active'
            AND f.availability_status = 'available'
            AND u.status = 'active' AND u.seller_status = 'approved'
        LIMIT 1 FOR UPDATE");
    $product = mysqli_fetch_assoc($r);
    if (!$product) throw new RuntimeException('This product is currently unavailable.');
    if ((int)$product['farmer_id'] === $buyerId) {
        throw new RuntimeException('You cannot buy products from your own farm.');
    }
    $farmId = (int)$product['farm_id'];
    $price = (float)$product['price_per_sack'];
    $kgPerSack = (float)$product['kg_per_sack'];
    if ($price <= 0 || $kgPerSack <= 0) throw new RuntimeException('The seller has not configured valid product pricing.');
    foreach ([
        'farm_fulfillment_options' => "fulfillment_type = 'pickup'",
        'farm_payment_options' => "payment_method = 'cash'",
    ] as $table => $condition) {
        $check = sfStockQuery($conn, "SELECT farm_id FROM {$table} WHERE farm_id = {$farmId} AND {$condition} LIMIT 1");
        if (!mysqli_fetch_assoc($check)) throw new RuntimeException('Pickup and cash must be enabled by this farm.');
    }
    $requiredKg = round($qty * $kgPerSack, 2);
    $farmKg = sfFarmKgPerSack($conn, $farmId);
    if (abs($requiredKg / $farmKg - round($requiredKg / $farmKg, 2)) > 0.000001) {
        throw new RuntimeException('The seller must reconcile product sack sizes with the farm warehouse unit.');
    }
    $availableKg = sfAvailableProductKg($conn, $productId, $farmId);
    if ($requiredKg > $availableKg + 0.000001) {
        throw new RuntimeException('Only ' . number_format($availableKg, 2) . ' kg of this product is available right now.');
    }
    $total = round($price * $qty, 2);

    if (!SF_PRODUCT_ORDERS_ENABLED) {
        mysqli_rollback($conn);
        $tx = false;
        sfCheckoutRedirect('success', "Validation passed: {$qty} sack(s) of {$product['product_name']}, ₱" . number_format($total, 2) . '. No order or reservation was created.', $redirect);
    }

    // All writes and the reservation happen in the same transaction.
    $kgSql = number_format($requiredKg, 2, '.', '');
    $priceSql = number_format($price, 2, '.', '');
    $totalSql = number_format($total, 2, '.', '');
    sfStockQuery($conn, "INSERT INTO orders
        (buyer_id, farm_id, product_id, quantity, order_unit, quantity_kg,
         price_per_unit, total_amount, fulfillment_type, delivery_fee, order_status)
        VALUES ({$buyerId}, {$farmId}, {$productId}, {$qty}, 'sack', {$kgSql},
                {$priceSql}, {$totalSql}, 'pickup', 0, 'pending')");
    $orderId = (int)mysqli_insert_id($conn);
    sfReserveProductOrder($conn, $orderId, $productId, $farmId, $requiredKg);
    sfStockQuery($conn, "INSERT INTO payments (order_id, amount, payment_method, payment_status)
        VALUES ({$orderId}, {$totalSql}, 'cash', 'unpaid')");
    $schedule = date('Y-m-d', strtotime('+2 days'));
    sfStockQuery($conn, "INSERT INTO schedules (order_id, schedule_date, schedule_type)
        VALUES ({$orderId}, '{$schedule}', 'pickup')");
    mysqli_commit($conn);
    $tx = false;
    // Notifications are best-effort; a notice failure must never report a committed order as failed.
    try {
        $farmerId = (int)$product['farmer_id'];
        $notice = mysqli_real_escape_string($conn, 'New salt product order #' . $orderId . ' for ' . $product['product_name']);
        mysqli_query($conn, "INSERT INTO notifications (user_id, notification_type, message)
            VALUES ({$farmerId}, 'seller', '{$notice}')");
    } catch (Throwable $noticeError) {
        // The order and reservation are committed regardless of notification availability.
    }
    // Prevent a normal double-click/back-button POST from placing the same order twice.
    $_SESSION['product_checkout_csrf'] = bin2hex(random_bytes(32));
    $_SESSION['flash_modal'] = [
        'icon' => 'success', 'title' => 'Product Order Placed',
        'text' => "Your order #{$orderId} was submitted and its product stock was reserved.",
    ];
    header('Location: order_confirmation.php?order_id=' . $orderId, true, 303);
    exit;
} catch (Throwable $e) {
    if ($tx) mysqli_rollback($conn);
    sfCheckoutRedirect('error', $e->getMessage(), $redirect);
}
