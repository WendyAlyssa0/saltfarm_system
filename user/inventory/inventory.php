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
$baskets_per_sack = 5;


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
            farm_id, warehouse_number, warehouse_name, status, is_default
        ) VALUES (
            '$farm_id', 1, 'Warehouse 1', 'active', 1
        )
    ");
    $newWarehouseId = intval(mysqli_insert_id($conn));

    if ($newWarehouseId > 0) {
        mysqli_query($conn, "
            INSERT INTO inventory (
                farm_id, warehouse_id, current_stock
            ) VALUES (
                '$farm_id', '$newWarehouseId', 0.00
            )
        ");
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
            SELECT inventory_id FROM inventory WHERE farm_id = '$farm_id' AND warehouse_id = '$warehouse_id_check' LIMIT 1
        ");
        if (!$inventoryCheck || mysqli_num_rows($inventoryCheck) == 0) {
            mysqli_query($conn, "
                INSERT INTO inventory (farm_id, warehouse_id, current_stock) VALUES ('$farm_id', '$warehouse_id_check', 0.00)
            ");
            $warehouse['current_stock'] = 0;
        }
        $warehouses[] = $warehouse;
    }
}

if (empty($warehouses)) {
    showAlertAndRedirect("error", "No Warehouse Found", "Warehouse 1 was not created properly.", "../home.php");
}

$selected_warehouse_id = isset($_GET['warehouse_id']) ? intval($_GET['warehouse_id']) : 0;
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

$totalStockQuery = mysqli_query($conn, "
    SELECT COALESCE(SUM(current_stock), 0) AS total_stock FROM inventory WHERE farm_id = '$farm_id'
");
$total_farm_stock_sacks = 0;
if ($totalStockQuery) {
    $totalStockRow = mysqli_fetch_assoc($totalStockQuery);
    $total_farm_stock_sacks = floatval($totalStockRow['total_stock'] ?? 0);
}

$harvestsQuery = mysqli_query($conn, "
    SELECT harvests.*, farm_warehouses.warehouse_name
    FROM harvests
    LEFT JOIN farm_warehouses ON harvests.warehouse_id = farm_warehouses.warehouse_id
    WHERE harvests.farm_id = '$farm_id'
    AND harvests.warehouse_id = '$selected_warehouse_id'
    ORDER BY harvests.created_at DESC, harvests.harvest_id DESC
");

$harvestRows = [];
$totalHarvestRecords = 0;

if ($harvestsQuery) {
    while ($row = mysqli_fetch_assoc($harvestsQuery)) {
        $harvestRows[] = $row;
        $totalHarvestRecords++;
    }
}

include("../../includes/header.php");
?>

<script src="https://unpkg.com/@phosphor-icons/web"></script>
<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@500;600;700;800&family=Inter:wght@400;500;600&display=swap" rel="stylesheet">

<style>
/* =====================================================
   INVENTORY | PREMIUM CLEAN DESIGN
   ===================================================== */
.inv-page {
    max-width: 1000px;
    margin: 8px auto 40px;
    font-family: 'Inter', -apple-system, BlinkMacSystemFont, sans-serif;
    color: #1e293b;
    display: grid;
    gap: 20px;
}

/* Page Header */
.inv-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 16px;
    padding-bottom: 16px;
    border-bottom: 1px solid #e2e8f0;
}
.inv-header-left h1 {
    margin: 0;
    font-family: 'Plus Jakarta Sans', sans-serif;
    font-size: 26px;
    font-weight: 800;
    color: #2B6F9F;
    letter-spacing: -0.5px;
}
.inv-header-left p {
    margin: 6px 0 0;
    font-size: 14px;
    color: #64748b;
    font-weight: 500;
}
.inv-header-actions {
    display: flex;
    align-items: center;
    gap: 10px;
}

/* Buttons */
.inv-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 6px;
    height: 38px;
    padding: 0 16px;
    border-radius: 8px;
    border: 1px solid #cbd5e1;
    background: #fff;
    color: #475569;
    font-size: 13px;
    font-weight: 600;
    text-decoration: none;
    transition: all 0.2s;
    cursor: pointer;
}
.inv-btn:hover { background: #f8fafc; color: #0f172a; }
.inv-btn-primary {
    background: #2B6F9F;
    border-color: #2B6F9F;
    color: #fff;
    box-shadow: 0 4px 10px rgba(43, 111, 159, 0.2);
}
.inv-btn-primary:hover { background: #1e567d; border-color: #1e567d; color: #fff; transform: translateY(-1px); }
.inv-btn i { font-size: 16px; }

/* Cards */
.inv-card {
    background: #fff;
    border: 1px solid #e2e8f0;
    border-radius: 16px;
    box-shadow: 0 4px 15px -3px rgba(0,0,0,0.03);
    overflow: hidden;
}

/* Warehouse Selector Bar */
.inv-selector {
    padding: 20px 24px;
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 16px;
}
.inv-selector h2 {
    margin: 0;
    font-family: 'Plus Jakarta Sans', sans-serif;
    font-size: 18px;
    font-weight: 800;
    color: #0f172a;
}
.inv-select-wrapper {
    display: flex;
    align-items: center;
    gap: 12px;
}
.inv-select-wrapper label {
    font-size: 12px;
    font-weight: 700;
    color: #64748b;
    text-transform: uppercase;
    letter-spacing: 0.5px;
}
.inv-select {
    height: 40px;
    padding: 0 36px 0 14px;
    border: 1px solid #e2e8f0;
    border-radius: 8px;
    background: #f8fafc;
    color: #0f172a;
    font-size: 13px;
    font-weight: 600;
    outline: none;
    cursor: pointer;
    appearance: none;
    background-image: url("data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' width='16' height='16' viewBox='0 0 24 24' fill='none' stroke='%2364748b' stroke-width='2' stroke-linecap='round' stroke-linejoin='round'%3E%3Cpolyline points='6 9 12 15 18 9'%3E%3C/polyline%3E%3C/svg%3E");
    background-repeat: no-repeat;
    background-position: right 12px center;
}
.inv-select:focus { border-color: #2B6F9F; box-shadow: 0 0 0 3px rgba(43, 111, 159, 0.1); }

/* Summary Grid */
.inv-summary-grid {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: 16px;
}
.inv-stat {
    background: #fff;
    border: 1px solid #e2e8f0;
    border-radius: 16px;
    padding: 24px;
    box-shadow: 0 4px 15px -3px rgba(0,0,0,0.03);
    display: flex;
    flex-direction: column;
    align-items: center; /* Horizontally centers everything */
    justify-content: center; /* Vertically centers everything */
    text-align: center; /* Ensures text inside is centered */
}
.inv-stat-header {
    display: flex;
    align-items: center;
    justify-content: center; /* Centers icon + label together */
    gap: 8px;
    margin-bottom: 12px;
}
.inv-stat-header i {
    font-size: 20px;
    color: #2B6F9F;
    background: #f0f9ff;
    padding: 6px;
    border-radius: 8px;
}
.inv-stat-label {
    font-size: 11px;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.5px;
    color: #64748b;
}
.inv-stat-value {
    font-family: 'Plus Jakarta Sans', sans-serif;
    font-size: 28px;
    font-weight: 800;
    color: #0f172a;
    line-height: 1.2;
}

/* Table Styles */
.inv-table-header {
    padding: 20px 24px;
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 16px;
    border-bottom: 1px solid #f1f5f9;
}
.inv-table-title {
    margin: 0;
    font-family: 'Plus Jakarta Sans', sans-serif;
    font-size: 16px;
    font-weight: 800;
    color: #0f172a;
}
.inv-search {
    position: relative;
    width: 240px;
}
.inv-search i {
    position: absolute;
    left: 12px;
    top: 50%;
    transform: translateY(-50%);
    color: #94a3b8;
    font-size: 14px;
}
.inv-search input {
    width: 100%;
    height: 38px;
    padding: 0 12px 0 36px;
    border: 1px solid #e2e8f0;
    border-radius: 8px;
    background: #f8fafc;
    font-size: 13px;
    outline: none;
    transition: all 0.2s;
}
.inv-search input:focus { border-color: #2B6F9F; background: #fff; box-shadow: 0 0 0 3px rgba(43, 111, 159, 0.1); }

.inv-table-wrap {
    overflow-x: auto;
}
.inv-table {
    width: 100%;
    border-collapse: collapse;
    min-width: 700px;
}
.inv-table th {
    background: #f8fafc;
    color: #64748b;
    font-size: 11px;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.5px;
    padding: 14px 24px;
    text-align: left;
    border-bottom: 1px solid #e2e8f0;
    white-space: nowrap;
}
.inv-table td {
    padding: 16px 24px;
    font-size: 13.5px;
    color: #334155;
    border-bottom: 1px solid #f1f5f9;
    vertical-align: middle;
    font-weight: 500;
}
.inv-table tbody tr:hover { background: #f8fafc; }
.inv-table tbody tr:last-child td { border-bottom: none; }

/* Badges */
.inv-badge {
    display: inline-flex;
    align-items: center;
    padding: 6px 10px;
    border-radius: 6px;
    font-size: 11px;
    font-weight: 700;
}
.inv-badge-active { background: #ecfdf5; color: #059669; }
.inv-badge-default { background: #f0f9ff; color: #2B6F9F; }
.inv-badge-gray { background: #f1f5f9; color: #475569; }

/* Empty State */
.inv-empty {
    padding: 60px 20px;
    text-align: center;
    color: #64748b;
}
.inv-empty i {
    font-size: 40px;
    color: #cbd5e1;
    margin-bottom: 12px;
}
.inv-empty h3 {
    margin: 0 0 8px;
    font-size: 18px;
    color: #0f172a;
    font-weight: 800;
}

/* Responsive */
@media (max-width: 850px) {
    .inv-summary-grid { grid-template-columns: repeat(2, 1fr); }
}
@media (max-width: 650px) {
    .inv-summary-grid { grid-template-columns: 1fr; }
    .inv-header { flex-direction: column; align-items: flex-start; }
    .inv-selector { flex-direction: column; align-items: flex-start; }
    .inv-search { width: 100%; }
    .inv-table-header { flex-direction: column; align-items: flex-start; }
}
</style>

<div class="inv-page">

    <!-- HEADER -->
    <header class="inv-header">
        <div class="inv-header-left">
            <h1>Inventory Records</h1>
            <p>Track your harvest history and monitor stock levels.</p>
        </div>
        <div class="inv-header-actions">
            <a href="harvest.php?warehouse_id=<?php echo htmlspecialchars($selected_warehouse_id); ?>" class="inv-btn inv-btn-primary">
                <i class="ph ph-plus-circle"></i> Input Harvest
            </a>
            <a href="../home.php" class="inv-btn">
                <i class="ph ph-arrow-left"></i> Back
            </a>
        </div>
    </header>

    <!-- WAREHOUSE SELECTOR -->
    <div class="inv-card inv-selector">
        <h2><?php echo htmlspecialchars($selected_warehouse_name); ?></h2>
        <form method="GET" class="inv-select-wrapper">
            <label>Switch Warehouse</label>
            <select name="warehouse_id" class="inv-select" onchange="this.form.submit()">
                <?php foreach ($warehouses as $warehouse) { ?>
                    <option value="<?php echo intval($warehouse['warehouse_id']); ?>"
                        <?php echo intval($warehouse['warehouse_id']) == $selected_warehouse_id ? 'selected' : ''; ?>>
                        <?php echo htmlspecialchars($warehouse['warehouse_name']); ?>
                    </option>
                <?php } ?>
            </select>
        </form>
    </div>

    <!-- SUMMARY CARDS -->
    <div class="inv-summary-grid">
        <div class="inv-stat">
            <div class="inv-stat-header">
                <i class="ph ph-archive-box"></i>
                <span class="inv-stat-label">Warehouse Stock</span>
            </div>
            <div class="inv-stat-value"><?php echo formatNumber($current_stock_sacks); ?> <span style="font-size:16px;color:#64748b;font-weight:600;">sacks</span></div>
        </div>

        <div class="inv-stat">
            <div class="inv-stat-header">
                <i class="ph ph-buildings"></i>
                <span class="inv-stat-label">Total Farm Stock</span>
            </div>
            <div class="inv-stat-value"><?php echo formatNumber($total_farm_stock_sacks); ?> <span style="font-size:16px;color:#64748b;font-weight:600;">sacks</span></div>
        </div>

        <div class="inv-stat">
            <div class="inv-stat-header">
                <i class="ph ph-receipt"></i>
                <span class="inv-stat-label">Harvest Records</span>
            </div>
            <div class="inv-stat-value"><?php echo intval($totalHarvestRecords); ?></div>
        </div>
    </div>

    <!-- WAREHOUSE OVERVIEW TABLE -->
    <div class="inv-card">
        <div class="inv-table-header" style="border-bottom: none; padding-bottom: 12px;">
            <h3 class="inv-table-title">Warehouse Overview</h3>
        </div>
        <div class="inv-table-wrap">
            <table class="inv-table">
                <thead>
                    <tr>
                        <th>Warehouse No.</th>
                        <th>Warehouse Name</th>
                        <th>Current Stock</th>
                        <th>Status</th>
                        <th>Default</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($warehouses as $warehouse) { ?>
                        <tr>
                            <td style="font-weight: 700; color: #0f172a;">Warehouse <?php echo intval($warehouse['warehouse_number']); ?></td>
                            <td><?php echo htmlspecialchars($warehouse['warehouse_name']); ?></td>
                            <td><strong><?php echo formatNumber($warehouse['current_stock'] ?? 0); ?></strong> sack(s)</td>
                            <td><span class="inv-badge inv-badge-active">Active</span></td>
                            <td>
                                <?php if (intval($warehouse['is_default'] ?? 0) === 1) { ?>
                                    <span class="inv-badge inv-badge-default">Default</span>
                                <?php } else { ?>
                                    <span class="inv-badge inv-badge-gray">—</span>
                                <?php } ?>
                            </td>
                        </tr>
                    <?php } ?>
                </tbody>
            </table>
        </div>
    </div>

    <!-- HARVEST HISTORY -->
    <div class="inv-card">
        <div class="inv-table-header">
            <h3 class="inv-table-title">Harvest History</h3>
            <div class="inv-search">
                <i class="ph ph-magnifying-glass"></i>
                <input type="text" id="harvestSearchInput" placeholder="Search records...">
            </div>
        </div>

        <div id="harvestNoResults" class="inv-empty" style="display: none;">
            <i class="ph ph-magnifying-glass"></i>
            <h3>No matching records</h3>
            <p>Try a different search term.</p>
        </div>

        <?php if ($totalHarvestRecords > 0) { ?>
            <div class="inv-table-wrap" id="harvestTableCard">
                <table class="inv-table">
                    <thead>
                        <tr>
                            <th>Harvest ID</th>
                            <th>Warehouse</th>
                            <th>Baskets</th>
                            <th>Sack Equivalent</th>
                            <th>Harvest Date</th>
                            <th>Recorded At</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($harvestRows as $row) { ?>
                            <?php
                            $basket_count = floatval($row['quantity'] ?? 0);
                            $sack_equivalent = 0;
                            if (isset($row['quantity_kg']) && floatval($row['quantity_kg']) > 0) {
                                $sack_equivalent = floatval($row['quantity_kg']);
                            } else {
                                $sack_equivalent = $basket_count / $baskets_per_sack;
                            }
                            $harvest_date = $row['harvest_date'] ?? '';
                            $created_at = $row['created_at'] ?? '';
                            $warehouse_name = $row['warehouse_name'] ?? $selected_warehouse_name;

                            $search_text = strtolower(
                                ($row['harvest_id'] ?? '') . ' ' . $warehouse_name . ' ' . $basket_count . ' basket ' . $sack_equivalent . ' sack ' . $harvest_date . ' ' . $created_at
                            );
                            ?>
                            <tr class="harvest-row" data-search="<?php echo htmlspecialchars($search_text); ?>">
                                <td style="font-weight: 700; color: #2B6F9F;">H-<?php echo str_pad($row['harvest_id'], 5, "0", STR_PAD_LEFT); ?></td>
                                <td><span class="inv-badge inv-badge-gray"><?php echo htmlspecialchars($warehouse_name); ?></span></td>
                                <td><strong><?php echo formatNumber($basket_count); ?></strong> basket(s)</td>
                                <td><?php echo formatNumber($sack_equivalent); ?> sack(s)</td>
                                <td><?php echo !empty($harvest_date) ? date("M d, Y", strtotime($harvest_date)) : '<span style="color:#94a3b8;">Not set</span>'; ?></td>
                                <td style="color: #64748b; font-size: 12.5px;"><?php echo !empty($created_at) ? date("M d, Y h:i A", strtotime($created_at)) : '<span>Not recorded</span>'; ?></td>
                            </tr>
                        <?php } ?>
                    </tbody>
                </table>
            </div>
        <?php } else { ?>
            <div class="inv-empty">
                <i class="ph ph-inbox"></i>
                <h3>No harvest records yet</h3>
                <p>Start by inputting your first harvest for this warehouse.</p>
                <a href="harvest.php?warehouse_id=<?php echo htmlspecialchars($selected_warehouse_id); ?>" class="inv-btn inv-btn-primary" style="margin-top: 16px;">
                    <i class="ph ph-plus-circle"></i> Input Harvest
                </a>
            </div>
        <?php } ?>
    </div>

</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const searchInput = document.getElementById('harvestSearchInput');
    const rows = document.querySelectorAll('.harvest-row');
    const noResults = document.getElementById('harvestNoResults');
    const tableCard = document.getElementById('harvestTableCard');

    if (!searchInput) return;

    searchInput.addEventListener('input', function () {
        const keyword = this.value.toLowerCase().trim();
        let visibleCount = 0;

        rows.forEach(function (row) {
            const text = (row.getAttribute('data-search') || '').toLowerCase();
            if (keyword === '' || text.includes(keyword)) {
                row.style.display = ''; // standard table row display
                visibleCount++;
            } else {
                row.style.display = 'none';
            }
        });

        if (keyword !== '' && visibleCount === 0) {
            if (noResults) noResults.style.display = 'block';
            if (tableCard) tableCard.style.display = 'none';
        } else {
            if (noResults) noResults.style.display = 'none';
            if (tableCard) tableCard.style.display = 'block';
        }
    });
});
</script>

<?php include("../../includes/footer.php"); ?>