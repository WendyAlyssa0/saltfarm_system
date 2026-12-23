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
$baskets_per_sack = 5;

// SECURITY FIX: Ensure CSRF tokens exist
if (empty($_SESSION['harvest_csrf'])) {
    $_SESSION['harvest_csrf'] = bin2hex(random_bytes(32));
}
if (empty($_SESSION['warehouse_delete_token'])) {
    $_SESSION['warehouse_delete_token'] = bin2hex(random_bytes(24));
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

function formatNumber($number)
{
    return rtrim(rtrim(number_format((float)$number, 2), '0'), '.');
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
        "../farm/create_farm.php"
    );
}

$farm = mysqli_fetch_assoc($farmQuery);
$farm_id = intval($farm['farm_id']);

// Remove an unused, non-default warehouse only.
if (isset($_POST['delete_warehouse'])) {
    $delete_id = (int)($_POST['delete_warehouse'] ?? 0);
    $token = (string)($_POST['warehouse_delete_token'] ?? '');

    if (!hash_equals($_SESSION['warehouse_delete_token'] ?? '', $token) || $token === '') {
        $error = 'Invalid request. Refresh the page and try again.';
    } else {
        try {
            mysqli_begin_transaction($conn);

            $check = mysqli_prepare($conn, "
                SELECT warehouse_number, is_default, warehouse_name
                FROM farm_warehouses
                WHERE warehouse_id = ? AND farm_id = ?
                FOR UPDATE
            ");
            mysqli_stmt_bind_param($check, 'ii', $delete_id, $farm_id);
            mysqli_stmt_execute($check);
            $warehouse_to_delete = mysqli_fetch_assoc(mysqli_stmt_get_result($check));
            mysqli_stmt_close($check);

            if (!$warehouse_to_delete) {
                throw new Exception('Warehouse not found.');
            }
            if ((int)$warehouse_to_delete['warehouse_number'] === 1 || (int)$warehouse_to_delete['is_default'] === 1) {
                throw new Exception('Warehouse 1 cannot be removed.');
            }

            $harvestCheck = mysqli_prepare($conn, '
                SELECT COUNT(*) AS records FROM harvests WHERE farm_id = ? AND warehouse_id = ?
            ');
            mysqli_stmt_bind_param($harvestCheck, 'ii', $farm_id, $delete_id);
            mysqli_stmt_execute($harvestCheck);
            $harvestCount = (int)mysqli_fetch_assoc(mysqli_stmt_get_result($harvestCheck))['records'];
            mysqli_stmt_close($harvestCheck);
            if ($harvestCount > 0) {
                throw new Exception('This warehouse has harvest history and cannot be removed.');
            }

            $inventoryCheckDelete = mysqli_prepare($conn, '
                SELECT COALESCE(SUM(current_stock), 0) AS stock
                FROM inventory WHERE farm_id = ? AND warehouse_id = ?
            ');
            mysqli_stmt_bind_param($inventoryCheckDelete, 'ii', $farm_id, $delete_id);
            mysqli_stmt_execute($inventoryCheckDelete);
            $stockToDelete = (float)mysqli_fetch_assoc(mysqli_stmt_get_result($inventoryCheckDelete))['stock'];
            mysqli_stmt_close($inventoryCheckDelete);
            if ($stockToDelete > 0) {
                throw new Exception('This warehouse still has stock and cannot be removed.');
            }

            $removeInventory = mysqli_prepare($conn, '
                DELETE FROM inventory WHERE farm_id = ? AND warehouse_id = ?
            ');
            mysqli_stmt_bind_param($removeInventory, 'ii', $farm_id, $delete_id);
            mysqli_stmt_execute($removeInventory);
            mysqli_stmt_close($removeInventory);

            $removeWarehouse = mysqli_prepare($conn, '
                DELETE FROM farm_warehouses WHERE farm_id = ? AND warehouse_id = ?
            ');
            mysqli_stmt_bind_param($removeWarehouse, 'ii', $farm_id, $delete_id);
            mysqli_stmt_execute($removeWarehouse);
            mysqli_stmt_close($removeWarehouse);

            mysqli_commit($conn);
            showAlertAndRedirect('success', 'Warehouse Removed',
                $warehouse_to_delete['warehouse_name'] . ' was removed.', 'harvest.php');
        } catch (Throwable $e) {
            mysqli_rollback($conn);
            $error = $e instanceof mysqli_sql_exception
                ? 'This warehouse is in use and cannot be removed.'
                : $e->getMessage();
        }
    }
}

$defaultWarehouseQuery = mysqli_query($conn, "
    SELECT warehouse_id
    FROM farm_warehouses
    WHERE farm_id = '$farm_id'
    AND warehouse_number = 1
    LIMIT 1
");

if (!$defaultWarehouseQuery || mysqli_num_rows($defaultWarehouseQuery) == 0) {
    mysqli_query($conn, "
        INSERT INTO farm_warehouses (
            farm_id,
            warehouse_number,
            warehouse_name,
            status,
            is_default
        ) VALUES (
            '$farm_id',
            1,
            'Warehouse 1',
            'active',
            1
        )
    ");
    $newWarehouseId = intval(mysqli_insert_id($conn));

    if ($newWarehouseId > 0) {
        mysqli_query($conn, "
            INSERT INTO inventory (
                farm_id,
                warehouse_id,
                current_stock
            ) VALUES (
                '$farm_id',
                '$newWarehouseId',
                0.00
            )
        ");
    }
}

if (isset($_POST['add_warehouse'])) {
    // SECURITY FIX: Validate CSRF Token
    if (!isset($_POST['harvest_csrf']) || !hash_equals($_SESSION['harvest_csrf'] ?? '', $_POST['harvest_csrf'])) {
        $error = "Your session expired. Please refresh the page.";
    } else {
        $existingNumbers = [];
        $numberQuery = mysqli_query($conn, "
            SELECT warehouse_number
            FROM farm_warehouses
            WHERE farm_id = '$farm_id'
            ORDER BY warehouse_number ASC
        ");
        if ($numberQuery) {
            while ($numberRow = mysqli_fetch_assoc($numberQuery)) {
                $existingNumbers[] = intval($numberRow['warehouse_number']);
            }
        }

        $nextWarehouseNumber = 0;
        for ($i = 1; $i <= 10; $i++) {
            if (!in_array($i, $existingNumbers)) {
                $nextWarehouseNumber = $i;
                break;
            }
        }

        if ($nextWarehouseNumber == 0) {
            $error = "Maximum of 10 warehouses only.";
        } else {
            $warehouseName = "Warehouse " . $nextWarehouseNumber;
            $warehouseNameEscaped = mysqli_real_escape_string($conn, $warehouseName);
            
            // TRANSACTION FIX: Wrap warehouse and inventory inserts together
            mysqli_begin_transaction($conn);
            try {
                $insertWarehouse = mysqli_query($conn, "
                    INSERT INTO farm_warehouses (
                        farm_id,
                        warehouse_number,
                        warehouse_name,
                        status,
                        is_default
                    ) VALUES (
                        '$farm_id',
                        '$nextWarehouseNumber',
                        '$warehouseNameEscaped',
                        'active',
                        0
                    )
                ");
                if (!$insertWarehouse) {
                    throw new Exception(mysqli_error($conn));
                }

                $newWarehouseId = intval(mysqli_insert_id($conn));

                $insertInventory = mysqli_query($conn, "
                    INSERT INTO inventory (
                        farm_id,
                        warehouse_id,
                        current_stock
                    ) VALUES (
                        '$farm_id',
                        '$newWarehouseId',
                        0.00
                    )
                ");
                if (!$insertInventory) {
                    throw new Exception(mysqli_error($conn));
                }

                mysqli_commit($conn);
                showAlertAndRedirect(
                    "success",
                    "Warehouse Added",
                    $warehouseName . " was added.",
                    "harvest.php?warehouse_id=" . $newWarehouseId
                );
            } catch (Exception $e) {
                mysqli_rollback($conn);
                $error = "Failed to add warehouse. Please try again.";
            }
        }
    }
}

$warehousesQuery = mysqli_query($conn, "
    SELECT 
        farm_warehouses.*,
        COALESCE(inventory.current_stock, 0) AS current_stock
    FROM farm_warehouses
    LEFT JOIN inventory ON farm_warehouses.warehouse_id = inventory.warehouse_id
        AND farm_warehouses.farm_id = inventory.farm_id
    WHERE farm_warehouses.farm_id = '$farm_id'
    AND farm_warehouses.status = 'active'
    ORDER BY farm_warehouses.warehouse_number ASC
");

$warehouses = [];
if ($warehousesQuery) {
    while ($warehouse = mysqli_fetch_assoc($warehousesQuery)) {
        $warehouse_id_check = intval($warehouse['warehouse_id']);
        $inventoryCheck = mysqli_query($conn, "
            SELECT inventory_id
            FROM inventory
            WHERE farm_id = '$farm_id'
            AND warehouse_id = '$warehouse_id_check'
            LIMIT 1
        ");
        if (!$inventoryCheck || mysqli_num_rows($inventoryCheck) == 0) {
            mysqli_query($conn, "
                INSERT INTO inventory (
                    farm_id,
                    warehouse_id,
                    current_stock
                ) VALUES (
                    '$farm_id',
                    '$warehouse_id_check',
                    0.00
                )
            ");
            $warehouse['current_stock'] = 0;
        }
        $warehouses[] = $warehouse;
    }
}

if (empty($warehouses)) {
    showAlertAndRedirect(
        "error",
        "No Warehouse Found",
        "Warehouse 1 was not created properly.",
        "../home.php"
    );
}

$selected_warehouse_id = 0;
if (isset($_POST['warehouse_id'])) {
    $selected_warehouse_id = intval($_POST['warehouse_id']);
} elseif (isset($_GET['warehouse_id'])) {
    $selected_warehouse_id = intval($_GET['warehouse_id']);
}

$selectedWarehouse = null;
foreach ($warehouses as $warehouse) {
    if ($selected_warehouse_id > 0 && intval($warehouse['warehouse_id']) == $selected_warehouse_id) {
        $selectedWarehouse = $warehouse;
        break;
    }
}

if ($selectedWarehouse === null) {
    foreach ($warehouses as $warehouse) {
        if (intval($warehouse['is_default']) == 1) {
            $selectedWarehouse = $warehouse;
            break;
        }
    }
}

if ($selectedWarehouse === null) {
    $selectedWarehouse = $warehouses[0];
}

$selected_warehouse_id = intval($selectedWarehouse['warehouse_id']);
$selected_warehouse_name = $selectedWarehouse['warehouse_name'];
$current_stock_sacks = floatval($selectedWarehouse['current_stock'] ?? 0);

if (isset($_POST['add_harvest'])) {
    // SECURITY FIX: Validate CSRF Token
    if (!isset($_POST['harvest_csrf']) || !hash_equals($_SESSION['harvest_csrf'] ?? '', $_POST['harvest_csrf'])) {
        $error = "Your session expired. Please refresh the page.";
    } else {
        $basket_count = floatval($_POST['basket_count'] ?? 0);
        $harvest_date = mysqli_real_escape_string($conn, $_POST['harvest_date'] ?? '');
        $posted_warehouse_id = intval($_POST['warehouse_id'] ?? 0);
        $warehouseValid = false;

        foreach ($warehouses as $warehouse) {
            if (intval($warehouse['warehouse_id']) == $posted_warehouse_id) {
                $warehouseValid = true;
                $selected_warehouse_id = intval($warehouse['warehouse_id']);
                $selected_warehouse_name = $warehouse['warehouse_name'];
                $current_stock_sacks = floatval($warehouse['current_stock'] ?? 0);
                break;
            }
        }

        if (!$warehouseValid) {
            $error = "Please select a valid warehouse.";
        } elseif ($basket_count <= 0) {
            $error = "Basket count must be greater than zero.";
        } elseif ($harvest_date == "") {
            $error = "Please select a harvest date.";
        } else {
            $basket_count = round($basket_count, 2);
            $sack_equivalent = round($basket_count / $baskets_per_sack, 2);
            $harvest_unit = "basket";

            // TRANSACTION FIX: Wrap harvest insert and inventory update together
            mysqli_begin_transaction($conn);
            try {
                $insertHarvest = mysqli_query($conn, "
                    INSERT INTO harvests (
                        farm_id,
                        warehouse_id,
                        quantity,
                        harvest_unit,
                        quantity_kg,
                        harvest_date
                    ) VALUES (
                        '$farm_id',
                        '$selected_warehouse_id',
                        '$basket_count',
                        '$harvest_unit',
                        '$sack_equivalent',
                        '$harvest_date'
                    )
                ");
                if (!$insertHarvest) {
                    throw new Exception(mysqli_error($conn));
                }

                $inventoryCheck = mysqli_query($conn, "
                    SELECT inventory_id
                    FROM inventory
                    WHERE farm_id = '$farm_id'
                    AND warehouse_id = '$selected_warehouse_id'
                    LIMIT 1
                ");

                if ($inventoryCheck && mysqli_num_rows($inventoryCheck) > 0) {
                    $updateStock = mysqli_query($conn, "
                        UPDATE inventory
                        SET current_stock = current_stock + '$sack_equivalent'
                        WHERE farm_id = '$farm_id'
                        AND warehouse_id = '$selected_warehouse_id'
                    ");
                    if (!$updateStock) {
                        throw new Exception(mysqli_error($conn));
                    }
                } else {
                    $insertStock = mysqli_query($conn, "
                        INSERT INTO inventory (
                            farm_id,
                            warehouse_id,
                            current_stock
                        ) VALUES (
                            '$farm_id',
                            '$selected_warehouse_id',
                            '$sack_equivalent'
                        )
                    ");
                    if (!$insertStock) {
                        throw new Exception(mysqli_error($conn));
                    }
                }

                mysqli_commit($conn);
                showAlertAndRedirect(
                    "success",
                    "Harvest Saved",
                    "Harvest was added to " . $selected_warehouse_name . ".",
                    "inventory.php?warehouse_id=" . $selected_warehouse_id
                );

            } catch (Exception $e) {
                mysqli_rollback($conn);
                $error = "Failed to save harvest. Please try again.";
            }
        }
    }
}

include("../../includes/header.php");
?>

<!-- Add Phosphor Icons -->
<script src="https://unpkg.com/@phosphor-icons/web"></script>

<style>
/* Required field indicator */
.hp-required {
    color: #dc2626;
    font-weight: 700;
    margin-left: 4px;
}

/* =====================================================
   INPUT HARVEST | PREMIUM CLEAN DESIGN
   ===================================================== */
.hp-page {
    width: min(100%, 900px);
    max-width: 900px;
    margin: 8px auto 40px;
    display: grid;
    gap: 20px;
    font-family: 'Inter', -apple-system, BlinkMacSystemFont, sans-serif;
    color: #1e293b;
}
.hp-page, .hp-page * { box-sizing: border-box; }

/* Cards */
.hp-card {
    background: #fff;
    border: 1px solid #e2e8f0;
    border-radius: 16px;
    box-shadow: 0 4px 15px -3px rgba(0,0,0,0.03);
    overflow: hidden;
}

/* Header */
.hp-header {
    padding: 20px 24px;
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 16px;
    border-bottom: 1px solid #f1f5f9;
}
.hp-title {
    margin: 0;
    font-family: 'Plus Jakarta Sans', sans-serif;
    font-size: 24px;
    font-weight: 800;
    color: #2B6F9F;
    display: flex;
    align-items: center;
    gap: 10px;
}
.hp-title i { font-size: 26px; }

/* Buttons */
.hp-btn {
    display: inline-flex; align-items: center; justify-content: center; gap: 6px;
    height: 38px; padding: 0 16px;
    border: 1px solid #e2e8f0; border-radius: 8px;
    background: #fff; color: #475569; font-size: 13px; font-weight: 600;
    text-decoration: none; white-space: nowrap; transition: all 0.2s;
}
.hp-btn i { font-size: 16px; }
.hp-btn:hover { background: #f8fafc; color: #0f172a; border-color: #cbd5e1; }
.hp-btn-primary { background: #2B6F9F; color: #fff; border-color: #2B6F9F; }
.hp-btn-primary:hover { background: #1e567d; border-color: #1e567d; color: #fff; }
.hp-btn-outline { background: #fff; color: #2B6F9F; border-color: #cbd5e1; }
.hp-btn-outline:hover { background: #f0f9ff; border-color: #2B6F9F; color: #2B6F9F; }

/* Sections */
.hp-section-head {
    padding: 20px 24px;
    border-bottom: 1px solid #f1f5f9;
    display: flex;
    justify-content: space-between;
    align-items: center;
    background: #f8fafc;
}
.hp-section-title {
    margin: 0;
    font-size: 15px;
    font-weight: 800;
    color: #0f172a;
}
.hp-section-body { padding: 24px; }

/* Alert */
.hp-alert {
    padding: 16px;
    background: #fef2f2;
    border: 1px solid #fecaca;
    border-radius: 12px;
    color: #b91c1c;
    font-size: 13px;
    font-weight: 500;
    margin-bottom: 20px;
    display: flex;
    align-items: center;
    gap: 10px;
}

/* Warehouse Grid */
.hp-wh-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(200px, 1fr));
    gap: 16px;
}
.hp-wh-card {
    position: relative;
    display: flex;
    flex-direction: column;
    padding: 16px;
    border: 1.5px solid #e2e8f0;
    border-radius: 12px;
    background: #fff;
    text-decoration: none;
    color: inherit;
    transition: all 0.2s;
}
.hp-wh-card:hover {
    border-color: #94a3b8;
    box-shadow: 0 4px 12px rgba(0,0,0,0.05);
}
.hp-wh-card.active {
    border-color: #2B6F9F;
    background: #f0f9ff;
    box-shadow: 0 0 0 1px #2B6F9F;
}
.hp-wh-name {
    font-size: 14px;
    font-weight: 700;
    color: #0f172a;
    margin-bottom: 4px;
    display: flex;
    align-items: center;
    gap: 8px;
}
.hp-wh-name i { color: #2B6F9F; font-size: 18px; }
.hp-wh-stock {
    font-size: 12.5px;
    font-weight: 500;
    color: #64748b;
}
.hp-wh-delete {
    position: absolute;
    top: 12px; right: 12px;
    width: 28px; height: 28px;
    display: flex; align-items: center; justify-content: center;
    border-radius: 6px; border: none; background: transparent;
    color: #94a3b8; cursor: pointer; transition: all 0.2s;
}
.hp-wh-delete:hover { background: #fef2f2; color: #dc2626; }

/* Form Controls */
.hp-label {
    display: flex; align-items: center; gap: 6px;
    font-size: 12px; font-weight: 700; color: #475569;
    text-transform: uppercase; letter-spacing: 0.5px;
    margin-bottom: 8px;
}
.hp-label i { font-size: 16px; color: #94a3b8; }
.hp-input {
    width: 100%;
    height: 44px;
    padding: 0 14px;
    border: 1px solid #e2e8f0;
    border-radius: 10px;
    background: #f8fafc;
    color: #0f172a;
    font-size: 14px;
    font-family: inherit;
    outline: none;
    transition: all 0.2s;
}
.hp-input:focus {
    border-color: #2B6F9F;
    background: #fff;
    box-shadow: 0 0 0 3px rgba(43, 111, 159, 0.1);
}
.hp-input::placeholder { color: #94a3b8; }

/* Form Grid */
.hp-form-grid {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 20px;
    margin-bottom: 24px;
}
.hp-form-group { margin-bottom: 0; }

/* Equivalent Text */
.hp-equiv {
    display: flex; align-items: center; gap: 6px;
    margin-top: 10px; font-size: 13px; font-weight: 500; color: #64748b;
}
.hp-equiv strong { color: #2B6F9F; font-weight: 800; font-size: 14px; }

/* Actions */
.hp-actions {
    display: flex; gap: 12px; padding-top: 24px; border-top: 1px solid #f1f5f9;
}

/* Responsive */
@media (max-width: 650px) {
    .hp-header { padding: 16px; }
    .hp-title { font-size: 20px; }
    .hp-section-body { padding: 16px; }
    .hp-form-grid { grid-template-columns: 1fr; gap: 16px; }
    .hp-actions { flex-direction: column; }
    .hp-actions .hp-btn { width: 100%; }
}
</style>

<div class="hp-page">

    <div class="hp-card hp-header">
        <h1 class="hp-title"><i class="ph ph-package"></i> Input Harvest</h1>
        <a href="inventory.php?warehouse_id=<?php echo htmlspecialchars($selected_warehouse_id); ?>" class="hp-btn">
            <i class="ph ph-arrow-left"></i> Back
        </a>
    </div>

    <?php if (!empty($error)) { ?>
        <div class="hp-alert">
            <i class="ph-fill ph-warning-circle" style="font-size:20px;"></i>
            <div><?php echo htmlspecialchars($error); ?></div>
        </div>
    <?php } ?>

    <!-- WAREHOUSES -->
    <div class="hp-card">
        <div class="hp-section-head">
            <h3 class="hp-section-title">Select Warehouse</h3>
            <form method="POST" style="margin:0;">
                <input type="hidden" name="harvest_csrf" value="<?php echo $_SESSION['harvest_csrf']; ?>">
                <button type="submit" name="add_warehouse" class="hp-btn hp-btn-outline" <?php echo count($warehouses) >= 10 ? 'disabled' : ''; ?>>
                    <i class="ph ph-plus"></i> Add Warehouse
                </button>
            </form>
        </div>
        <div class="hp-section-body">
            <p style="margin: 0 0 16px; font-size: 13px; color: #64748b; font-weight: 500;">
                <strong style="color:#0f172a;"><?php echo count($warehouses); ?> / 10</strong> warehouses in use
            </p>
            <div class="hp-wh-grid">
                <?php foreach ($warehouses as $warehouse) { 
                    $is_active = intval($warehouse['warehouse_id']) == $selected_warehouse_id;
                ?>
                    <div>
                        <a href="harvest.php?warehouse_id=<?php echo intval($warehouse['warehouse_id']); ?>"
                           class="hp-wh-card <?php echo $is_active ? 'active' : ''; ?>">
                            <div class="hp-wh-name">
                                <i class="ph-fill ph-warehouse"></i>
                                <?php echo htmlspecialchars($warehouse['warehouse_name']); ?>
                            </div>
                            <div class="hp-wh-stock">
                                <?php echo formatNumber($warehouse['current_stock']); ?> sacks in stock
                            </div>
                        </a>
                        <?php if ((int)$warehouse['warehouse_number'] !== 1 && (int)$warehouse['is_default'] !== 1) { ?>
                            <form method="POST" style="position: absolute; top: 0; right: 0; margin: 0;" onsubmit="return confirmRemoveWarehouse(event, this, <?php echo htmlspecialchars(json_encode($warehouse['warehouse_name']), ENT_QUOTES, 'UTF-8'); ?>)">
                                <input type="hidden" name="delete_warehouse" value="<?php echo (int)$warehouse['warehouse_id']; ?>">
                                <input type="hidden" name="warehouse_delete_token" value="<?php echo htmlspecialchars($_SESSION['warehouse_delete_token'], ENT_QUOTES, 'UTF-8'); ?>">
                                <button type="submit" class="hp-wh-delete" title="Remove warehouse">
                                    <i class="ph ph-trash"></i>
                                </button>
                            </form>
                        <?php } ?>
                    </div>
                <?php } ?>
            </div>
        </div>
    </div>

    <!-- ADD HARVEST FORM -->
    <div class="hp-card">
        <div class="hp-section-head">
            <h3 class="hp-section-title">Harvest Details</h3>
        </div>
        <div class="hp-section-body">
            <form method="POST">
                <input type="hidden" name="harvest_csrf" value="<?php echo $_SESSION['harvest_csrf']; ?>">

                <div class="hp-form-group" style="margin-bottom: 20px;">                    
                    <label class="hp-label"><i class="ph ph-warehouse"></i>Target Warehouse <span class="hp-required">*</span></label>

                    <select name="warehouse_id" class="hp-input" required>
                        <?php foreach ($warehouses as $warehouse) { ?>
                            <option value="<?php echo intval($warehouse['warehouse_id']); ?>" <?php echo intval($warehouse['warehouse_id']) == $selected_warehouse_id ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($warehouse['warehouse_name']); ?> (<?php echo formatNumber($warehouse['current_stock']); ?> sacks)
                            </option>
                        <?php } ?>
                    </select>
                </div>

                <div class="hp-form-grid">
                    <div class="hp-form-group">                        
                     <label class="hp-label" for="basketCount"><i class="ph ph-basket"></i>Basket Count <span class="hp-required">*</span></label>

                        <input
                            type="number"
                            step="1"
                            min="1"
                            name="basket_count"
                            id="basketCount"
                            class="hp-input"
                            placeholder="Enter number of baskets"
                            required>
                        <div class="hp-equiv" id="harvestConversion">
                            <i class="ph ph-equals"></i> Equivalent to <strong id="sackEquivalent">0</strong> sacks
                        </div>
                    </div>

                    <div class="hp-form-group">                        
                     <label class="hp-label" for="harvestDate"><i class="ph ph-calendar-blank"></i>Harvest Date <span class="hp-required">*</span></label>

                        <input
                            type="date"
                            name="harvest_date"
                            id="harvestDate"
                            class="hp-input"
                            value="<?php echo date('Y-m-d'); ?>"
                            required>
                    </div>
                </div>

                <div class="hp-actions">
                    <button type="submit" name="add_harvest" class="hp-btn hp-btn-primary">
                        <i class="ph ph-check-circle"></i> Save Harvest
                    </button>
                    <a href="inventory.php?warehouse_id=<?php echo htmlspecialchars($selected_warehouse_id); ?>" class="hp-btn">
                        Cancel
                    </a>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const basketInput = document.getElementById('basketCount');
    const sackOutput = document.getElementById('sackEquivalent');
    const basketsPerSack = <?php echo json_encode($baskets_per_sack); ?>;

    if (!basketInput || !sackOutput) {
        return;
    }

    function updateSackEquivalent() {
        const baskets = parseFloat(basketInput.value) || 0;
        const sacks = baskets / basketsPerSack;
        if (Number.isInteger(sacks)) {
            sackOutput.textContent = sacks;
        } else {
            sackOutput.textContent = sacks.toFixed(2).replace(/\.?0+$/, '');
        }
    }

    basketInput.addEventListener('input', updateSackEquivalent);
    updateSackEquivalent();
});
</script>

<script>
function confirmRemoveWarehouse(event, form, name) {
    event.preventDefault();
    if (typeof Swal !== 'undefined') {
        Swal.fire({
            title: 'Remove ' + name + '?',
            text: 'Only unused warehouses can be removed.',
            icon: 'warning',
            showCancelButton: true,
            confirmButtonText: 'Remove',
            cancelButtonText: 'Cancel',
            confirmButtonColor: '#dc2626',
            cancelButtonColor: '#64748b'
        }).then(function(result) { if (result.isConfirmed) form.submit(); });
    } else if (window.confirm('Remove ' + name + '?')) {
        form.submit();
    }
    return false;
}
</script>

<?php include("../../includes/footer.php"); ?>