<?php
require_once '../../includes/auth_check.php';
require_once '../../config/database.php';
require_once '../../includes/seller_check.php';

$base_url = '/saltfarm_system';
if (($_SESSION['role'] ?? '') !== 'user') {
    header('Location: ' . $base_url . '/auth/login.php');
    exit;
}
requireApprovedSeller($conn, $base_url);

if (empty($_SESSION['product_stock_csrf'])) {
    $_SESSION['product_stock_csrf'] = bin2hex(random_bytes(32));
}

function psEsc($value): string
{
    return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES, 'UTF-8');
}

function psAmount($value): string
{
    return number_format((float) $value, 2, '.', ',');
}

$userId = (int) ($_SESSION['user_id'] ?? 0);
$farm = null;
$farmKgPerSack = 0.0;
$error = '';
$selectedProduct = (int) ($_GET['product_id'] ?? 0);
$selectedWarehouse = (int) ($_GET['warehouse_id'] ?? 0);
$enteredKg = '';

$stmt = mysqli_prepare($conn, 'SELECT farm_id, farm_name FROM farms WHERE farmer_id = ? LIMIT 1');
mysqli_stmt_bind_param($stmt, 'i', $userId);
mysqli_stmt_execute($stmt);
$farm = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt)) ?: null;
mysqli_stmt_close($stmt);

if ($farm) {
    $farmId = (int) $farm['farm_id'];
    $stmt = mysqli_prepare($conn, "SELECT kg_per_sack FROM pricing WHERE farm_id = ? AND unit = 'sack' ORDER BY updated_at DESC LIMIT 1");
    mysqli_stmt_bind_param($stmt, 'i', $farmId);
    mysqli_stmt_execute($stmt);
    $pricing = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
    mysqli_stmt_close($stmt);
    $farmKgPerSack = round((float) ($pricing['kg_per_sack'] ?? 0), 2);
}

// This is allocation only. It does not deduct from existing warehouse inventory.
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $selectedProduct = (int) ($_POST['product_id'] ?? 0);
    $selectedWarehouse = (int) ($_POST['warehouse_id'] ?? 0);
    $enteredKg = is_string($_POST['allocated_kg'] ?? null) ? trim($_POST['allocated_kg']) : '';
    $transactionStarted = false;

    try {
        if (!$farm) {
            throw new InvalidArgumentException('Create a farm first.');
        }
        if ($farmKgPerSack <= 0) {
            throw new InvalidArgumentException('Set a valid kilograms-per-sack value in Pricing & Options first.');
        }
        $token = $_POST['product_stock_csrf'] ?? null;
        if (!is_string($token) || !hash_equals($_SESSION['product_stock_csrf'], $token)) {
            throw new InvalidArgumentException('Security token expired. Refresh and try again.');
        }
        if ($selectedProduct <= 0 || $selectedWarehouse <= 0) {
            throw new InvalidArgumentException('Select a product and warehouse.');
        }
        if (!preg_match('/^\d{1,10}(?:\.\d{1,2})?$/D', $enteredKg)) {
            throw new InvalidArgumentException('Enter kilograms using up to two decimal places (e.g. 100 or 125.50).');
        }
        $requestedKg = (float) $enteredKg;
        if (!is_finite($requestedKg) || $requestedKg < 0 || $requestedKg > 9999999999.99) {
            throw new InvalidArgumentException('Invalid stock quantity.');
        }

        mysqli_begin_transaction($conn);
        $transactionStarted = true;

        // Verify the product and warehouse both belong to this seller's farm.
        $stmt = mysqli_prepare($conn, 'SELECT product_name FROM products WHERE product_id = ? AND farm_id = ? LIMIT 1');
        mysqli_stmt_bind_param($stmt, 'ii', $selectedProduct, $farmId);
        mysqli_stmt_execute($stmt);
        $product = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
        mysqli_stmt_close($stmt);
        if (!$product) {
            throw new InvalidArgumentException('Product does not belong to your farm.');
        }

        $stmt = mysqli_prepare($conn, "SELECT warehouse_name FROM farm_warehouses WHERE warehouse_id = ? AND farm_id = ? AND status = 'active' LIMIT 1");
        mysqli_stmt_bind_param($stmt, 'ii', $selectedWarehouse, $farmId);
        mysqli_stmt_execute($stmt);
        $warehouse = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
        mysqli_stmt_close($stmt);
        if (!$warehouse) {
            throw new InvalidArgumentException('Select an active warehouse from your farm.');
        }

        // Lock the shared warehouse inventory row to serialize allocations from this page.
        $stmt = mysqli_prepare($conn, 'SELECT current_stock FROM inventory WHERE farm_id = ? AND warehouse_id = ? LIMIT 1 FOR UPDATE');
        mysqli_stmt_bind_param($stmt, 'ii', $farmId, $selectedWarehouse);
        mysqli_stmt_execute($stmt);
        $inventory = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
        mysqli_stmt_close($stmt);
        if (!$inventory) {
            throw new InvalidArgumentException('This warehouse has no inventory record. Open Inventory first.');
        }

        $warehouseSacks = (float) $inventory['current_stock'];
        $warehouseCapacityKg = max(0.0, $warehouseSacks * $farmKgPerSack);

        // Keep all *other* product allocations inside the warehouse limit.
        $stmt = mysqli_prepare($conn, 'SELECT COALESCE(SUM(allocated_kg), 0) AS other_allocations FROM product_inventory WHERE warehouse_id = ? AND product_id <> ?');
        mysqli_stmt_bind_param($stmt, 'ii', $selectedWarehouse, $selectedProduct);
        mysqli_stmt_execute($stmt);
        $allocations = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
        mysqli_stmt_close($stmt);
        $otherKg = (float) ($allocations['other_allocations'] ?? 0);

        // Work in hundredths to avoid comparing slightly inaccurate floating numbers.
        $maxHundredths = (int) floor($warehouseCapacityKg * 100 + 0.000001);
        $otherHundredths = (int) round($otherKg * 100);
        $requestedHundredths = (int) round($requestedKg * 100);

        // Allow reducing an existing allocation if legacy inventory activity has
        // already caused an over-allocation. Never permit an increase past capacity.
        // Lock the allocation row before reading reservations. Future order
        // creation must also lock this row before creating its reservations.
        $stmt = mysqli_prepare($conn, 'SELECT product_inventory_id, allocated_kg FROM product_inventory WHERE product_id = ? AND warehouse_id = ? LIMIT 1 FOR UPDATE');
        mysqli_stmt_bind_param($stmt, 'ii', $selectedProduct, $selectedWarehouse);
        mysqli_stmt_execute($stmt);
        $currentAllocation = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
        mysqli_stmt_close($stmt);
        $currentHundredths = (int) round((float) ($currentAllocation['allocated_kg'] ?? 0) * 100);

        // Never let a seller reduce allocation below quantity already reserved
        // for pending orders. These remain reserved until confirmation/cancellation.
        $reservedHundredths = 0;
        $productInventoryId = (int) ($currentAllocation['product_inventory_id'] ?? 0);
        if ($productInventoryId > 0) {
            $stmt = mysqli_prepare($conn, "SELECT COALESCE(SUM(reserved_kg), 0) AS reserved_kg FROM product_order_reservations WHERE product_inventory_id = ? AND reservation_status = 'reserved'");
            mysqli_stmt_bind_param($stmt, 'i', $productInventoryId);
            mysqli_stmt_execute($stmt);
            $reservedRow = mysqli_fetch_assoc(mysqli_stmt_get_result($stmt));
            mysqli_stmt_close($stmt);
            $reservedHundredths = (int) round((float) ($reservedRow['reserved_kg'] ?? 0) * 100);
        }
        if ($requestedHundredths < $reservedHundredths) {
            throw new InvalidArgumentException(
                'Cannot reduce allocation below ' . psAmount($reservedHundredths / 100) . ' kg because that stock is reserved for pending product orders.'
            );
        }

        if ($requestedHundredths + $otherHundredths > $maxHundredths && $requestedHundredths > $currentHundredths) {
            $availableForProduct = max(0, $maxHundredths - $otherHundredths) / 100;
            throw new InvalidArgumentException(
                'Allocation exceeds available warehouse stock. Maximum for this product: ' . psAmount($availableForProduct) . ' kg.'
            );
        }

        // A unique product/warehouse pair is enforced by the new database table.
        $stmt = mysqli_prepare($conn, 'INSERT INTO product_inventory (product_id, warehouse_id, allocated_kg) VALUES (?, ?, ?) ON DUPLICATE KEY UPDATE allocated_kg = VALUES(allocated_kg)');
        mysqli_stmt_bind_param($stmt, 'iid', $selectedProduct, $selectedWarehouse, $requestedKg);
        mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);

        mysqli_commit($conn);
        $transactionStarted = false;
        $_SESSION['flash_modal'] = [
            'icon' => 'success',
            'title' => 'Stock Allocation Saved',
            'text' => 'Updated ' . $product['product_name'] . ' to ' . psAmount($requestedKg) . ' kg in ' . $warehouse['warehouse_name'] . '.',
        ];
        header('Location: product_stock.php?product_id=' . $selectedProduct . '&warehouse_id=' . $selectedWarehouse, true, 303);
        exit;
    } catch (Throwable $e) {
        if ($transactionStarted) {
            mysqli_rollback($conn);
        }
        error_log('SaltFarm product stock allocation: ' . $e->getMessage());
        $error = ($e instanceof InvalidArgumentException)
            ? $e->getMessage()
            : 'Could not save allocation. Please retry or contact the administrator.';
    }
}

$products = [];
$warehouses = [];
$allocationsByPair = [];
if ($farm) {
    $stmt = mysqli_prepare($conn,
        'SELECT p.product_id, p.product_name, p.kg_per_sack, p.status, COALESCE(SUM(pi.allocated_kg), 0) AS allocated_kg
         FROM products p LEFT JOIN product_inventory pi ON pi.product_id = p.product_id
         WHERE p.farm_id = ?
         GROUP BY p.product_id, p.product_name, p.kg_per_sack, p.status
         ORDER BY p.product_name ASC');
    mysqli_stmt_bind_param($stmt, 'i', $farmId);
    mysqli_stmt_execute($stmt);
    $products = mysqli_fetch_all(mysqli_stmt_get_result($stmt), MYSQLI_ASSOC);
    mysqli_stmt_close($stmt);

    $stmt = mysqli_prepare($conn,
        "SELECT w.warehouse_id, w.warehouse_name, w.warehouse_number,
                COALESCE(i.current_stock, 0) AS warehouse_sacks,
                COALESCE(SUM(pi.allocated_kg), 0) AS allocated_kg
         FROM farm_warehouses w
         LEFT JOIN inventory i ON i.warehouse_id = w.warehouse_id AND i.farm_id = w.farm_id
         LEFT JOIN product_inventory pi ON pi.warehouse_id = w.warehouse_id
         WHERE w.farm_id = ? AND w.status = 'active'
         GROUP BY w.warehouse_id, w.warehouse_name, w.warehouse_number, i.current_stock
         ORDER BY w.warehouse_number ASC");
    mysqli_stmt_bind_param($stmt, 'i', $farmId);
    mysqli_stmt_execute($stmt);
    $warehouses = mysqli_fetch_all(mysqli_stmt_get_result($stmt), MYSQLI_ASSOC);
    mysqli_stmt_close($stmt);

    $stmt = mysqli_prepare($conn,
        'SELECT pi.product_id, pi.warehouse_id, pi.allocated_kg
         FROM product_inventory pi INNER JOIN products p ON p.product_id = pi.product_id
         WHERE p.farm_id = ?');
    mysqli_stmt_bind_param($stmt, 'i', $farmId);
    mysqli_stmt_execute($stmt);
    $rows = mysqli_fetch_all(mysqli_stmt_get_result($stmt), MYSQLI_ASSOC);
    mysqli_stmt_close($stmt);
    foreach ($rows as $row) {
        $allocationsByPair[(int) $row['product_id'] . ':' . (int) $row['warehouse_id']] = $row['allocated_kg'];
    }
    if ($_SERVER['REQUEST_METHOD'] !== 'POST' && $selectedProduct > 0 && $selectedWarehouse > 0) {
        $enteredKg = (string) ($allocationsByPair[$selectedProduct . ':' . $selectedWarehouse] ?? '');
    }
}

include '../../includes/header.php';
?>

<div class="container py-4" style="max-width: 1000px;">
    <a class="text-decoration-none small" href="../farm/manage_products.php">&larr; Back to My Salt Products</a>
    <h2 class="mt-3">Product Stock Allocation</h2>
    <p class="text-muted">Assign part of your existing warehouse stock to each salt product.</p>

    <?php if (!$farm): ?>
        <div class="alert alert-warning">Create your farm profile first.</div>
    <?php else: ?>
        <div class="alert alert-info">
            <strong>Allocation only:</strong> This page does not add or deduct warehouse stock, and products are still not orderable.
            The original warehouse inventory remains the shared stock total. Draft products stay hidden from regular buyers.
        </div>
        <div class="card p-4 mb-4">
            <h4><?= psEsc($farm['farm_name']) ?></h4>
            <?php if ($farmKgPerSack > 0): ?>
                <p class="text-muted mb-3">Farm warehouse conversion: <strong>1 sack = <?= psAmount($farmKgPerSack) ?> kg</strong> (from Pricing &amp; Options).</p>
            <?php else: ?>
                <div class="alert alert-warning">Set your farm's Kilograms per Sack in <a href="../farm/pricing_options.php">Pricing &amp; Options</a> before allocating product stock.</div>
            <?php endif; ?>

            <?php if ($error !== ''): ?>
                <div class="alert alert-danger" role="alert"><?= psEsc($error) ?></div>
            <?php endif; ?>
            <?php if (empty($products)): ?>
                <div class="alert alert-warning">No salt products yet. <a href="../farm/manage_products.php">Add a product first</a>.</div>
            <?php elseif (empty($warehouses)): ?>
                <div class="alert alert-warning">No active warehouses. Go to <a href="inventory.php">Inventory</a> first.</div>
            <?php else: ?>
                <form method="POST">
                    <input type="hidden" name="product_stock_csrf" value="<?= psEsc($_SESSION['product_stock_csrf']) ?>">
                    <div class="mb-3">
                        <label for="product_id" class="form-label fw-semibold">Salt Product <span class="text-danger">*</span></label>
                        <select id="product_id" name="product_id" class="form-select" required>
                            <option value="">Choose product</option>
                            <?php foreach ($products as $product): ?>
                                <option value="<?= (int) $product['product_id'] ?>" <?= $selectedProduct === (int) $product['product_id'] ? 'selected' : '' ?>>
                                    <?= psEsc($product['product_name']) ?> (<?= psAmount($product['kg_per_sack']) ?> kg / sack; <?= psEsc($product['status']) ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label for="warehouse_id" class="form-label fw-semibold">Warehouse <span class="text-danger">*</span></label>
                        <select id="warehouse_id" name="warehouse_id" class="form-select" required>
                            <option value="">Choose warehouse</option>
                            <?php foreach ($warehouses as $warehouse): ?>
                                <option value="<?= (int) $warehouse['warehouse_id'] ?>" <?= $selectedWarehouse === (int) $warehouse['warehouse_id'] ? 'selected' : '' ?>>
                                    <?= psEsc($warehouse['warehouse_name']) ?> (<?= psAmount($warehouse['warehouse_sacks']) ?> sacks in shared inventory)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label for="allocated_kg" class="form-label fw-semibold">Assigned Stock (kilograms) <span class="text-danger">*</span></label>
                        <input type="number" class="form-control" id="allocated_kg" name="allocated_kg" min="0" max="9999999999.99" step="0.01" value="<?= psEsc($enteredKg) ?>" placeholder="e.g. 100.00" required>
                        <div class="form-text">This sets the <strong>total</strong> quantity assigned to the selected product and warehouse; it is not an amount to add. You may set 0 only when no stock is reserved for pending product orders.</div>
                    </div>
                    <button type="submit" class="btn btn-primary" <?= $farmKgPerSack <= 0 ? 'disabled' : '' ?>>Save Stock Allocation</button>
                </form>
            <?php endif; ?>
        </div>

        <?php if ($farmKgPerSack > 0): ?>
            <div class="card p-4 mb-4">
                <h4 class="mb-3">Warehouse Stock Overview</h4>
                <div class="table-responsive">
                    <table class="table table-striped align-middle">
                        <thead><tr><th>Warehouse</th><th>Shared Stock</th><th>Capacity in kg</th><th>Assigned in kg</th><th>Unassigned in kg</th></tr></thead>
                        <tbody>
                            <?php foreach ($warehouses as $warehouse):
                                $capacity = max(0.0, (float) $warehouse['warehouse_sacks'] * $farmKgPerSack);
                                $assigned = (float) $warehouse['allocated_kg'];
                                $remaining = $capacity - $assigned;
                            ?>
                                <tr>
                                    <td><?= psEsc($warehouse['warehouse_name']) ?></td>
                                    <td><?= psAmount($warehouse['warehouse_sacks']) ?> sacks</td>
                                    <td><?= psAmount($capacity) ?> kg</td>
                                    <td><?= psAmount($assigned) ?> kg</td>
                                    <td class="<?= $remaining < 0 ? 'text-danger fw-bold' : '' ?>"><?= psAmount($remaining) ?> kg</td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        <?php endif; ?>

        <div class="card p-4">
            <h4 class="mb-3">My Product Allocations</h4>
            <?php if (empty($products)): ?>
                <p class="text-muted mb-0">Add products to see their stock here.</p>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-striped align-middle">
                        <thead><tr><th>Product</th><th>Total Assigned</th><th>Equivalent Sacks</th></tr></thead>
                        <tbody>
                            <?php foreach ($products as $product):
                                $assigned = (float) $product['allocated_kg'];
                                $kgPerProductSack = (float) $product['kg_per_sack'];
                            ?>
                                <tr>
                                    <td><?= psEsc($product['product_name']) ?> <small class="text-muted">(<?= psEsc($product['status']) ?>)</small></td>
                                    <td><?= psAmount($assigned) ?> kg</td>
                                    <td><?= $kgPerProductSack > 0 ? psAmount($assigned / $kgPerProductSack) : 'N/A' ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    <?php endif; ?>
</div>

<?php include '../../includes/footer.php'; ?>
