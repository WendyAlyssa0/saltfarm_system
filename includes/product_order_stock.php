<?php
/**
 * Isolated stock handling for NEW product orders only.
 * All methods that write MUST be called inside a caller-owned DB transaction.
 * Preview / verify only while flag is false.
 */
if (!defined('SF_PRODUCT_ORDERS_ENABLED')) {
    define('SF_PRODUCT_ORDERS_ENABLED', false); // Keep false until end-to-end tests pass.
}

function sfStockQuery(mysqli $conn, string $sql): mysqli_result|bool
{
    $result = mysqli_query($conn, $sql);
    if ($result === false) {
        throw new RuntimeException('Product stock database error.');
    }
    return $result;
}

function sfFarmKgPerSack(mysqli $conn, int $farmId): float
{
    $result = sfStockQuery($conn, "SELECT kg_per_sack FROM pricing WHERE farm_id = {$farmId} AND unit = 'sack' ORDER BY updated_at DESC, pricing_id DESC LIMIT 1");
    $row = mysqli_fetch_assoc($result);
    $kg = (float)($row['kg_per_sack'] ?? 0);
    if ($kg <= 0) {
        throw new RuntimeException('Farm sack weight is not configured. Ask the seller to check Pricing & Options.');
    }
    return $kg;
}

/** Lock shared inventory first. All product order mutations follow the same lock order. */
function sfLockWarehouseStocks(mysqli $conn, int $farmId): array
{
    $result = sfStockQuery($conn, "SELECT i.inventory_id, i.warehouse_id, i.current_stock
        FROM inventory i
        JOIN farm_warehouses w ON w.warehouse_id = i.warehouse_id AND w.farm_id = i.farm_id
        WHERE i.farm_id = {$farmId} AND w.status = 'active'
        ORDER BY i.warehouse_id ASC FOR UPDATE");
    $rows = [];
    while ($row = mysqli_fetch_assoc($result)) {
        $rows[(int)$row['warehouse_id']] = $row;
    }
    return $rows;
}

/** Lock existing reservations so stock checks use up-to-date statuses. */
function sfReservedAtWarehouse(mysqli $conn, int $warehouseId, ?int $productInventoryId = null): array
{
    $result = sfStockQuery($conn, "SELECT r.product_inventory_id, r.reserved_kg
        FROM product_order_reservations r
        JOIN product_inventory pi ON pi.product_inventory_id = r.product_inventory_id
        WHERE pi.warehouse_id = {$warehouseId} AND r.reservation_status = 'reserved'
        ORDER BY r.reservation_id ASC FOR UPDATE");
    $all = 0.0;
    $specific = 0.0;
    while ($row = mysqli_fetch_assoc($result)) {
        $kg = (float)$row['reserved_kg'];
        $all += $kg;
        if ($productInventoryId !== null && (int)$row['product_inventory_id'] === $productInventoryId) {
            $specific += $kg;
        }
    }
    return [round($all, 2), round($specific, 2)];
}

/** Reserve an integer number of complete product sacks, distributed by warehouse. */
function sfReserveProductOrder(mysqli $conn, int $orderId, int $productId, int $farmId, float $needKg): void
{
    if ($needKg <= 0 || $orderId <= 0 || $productId <= 0 || $farmId <= 0) {
        throw new RuntimeException('Invalid product order quantity.');
    }
    $farmKg = sfFarmKgPerSack($conn, $farmId);
    $warehouses = sfLockWarehouseStocks($conn, $farmId);
    if (!$warehouses) {
        throw new RuntimeException('The farm has no active warehouse stock.');
    }
    $remaining = round($needKg, 2);
    foreach ($warehouses as $wid => $wh) {
        $result = sfStockQuery($conn, "SELECT pi.product_inventory_id, pi.allocated_kg
            FROM product_inventory pi JOIN products p ON p.product_id = pi.product_id
            WHERE pi.product_id = {$productId} AND pi.warehouse_id = {$wid} AND p.farm_id = {$farmId}
            LIMIT 1 FOR UPDATE");
        $allocation = mysqli_fetch_assoc($result);
        if (!$allocation) continue;
        $piId = (int)$allocation['product_inventory_id'];
        [$allReserved, $thisReserved] = sfReservedAtWarehouse($conn, $wid, $piId);
        $physicalKg = (float)$wh['current_stock'] * $farmKg;
        $freePhysical = max(0.0, $physicalKg - $allReserved);
        $freeProduct = max(0.0, (float)$allocation['allocated_kg'] - $thisReserved);
        $available = max(0.0, round(min($freePhysical, $freeProduct), 2));
        $take = min($remaining, $available);
        if ($take <= 0.00001) continue;

        // Existing shared inventory uses 0.01-sack precision. Prevent loss by rounding.
        $farmSackUnits = $take / $farmKg;
        // Always round DOWN to available 0.01 farm-sack units; never round stock up.
        $farmSackRounded = floor($farmSackUnits * 100 + 0.0000001) / 100;
        $take = round($farmSackRounded * $farmKg, 2);
        if ($take <= 0.0 || $take > $remaining + 0.00001 || $take > $available + 0.00001) continue;
        $kgSql = number_format($take, 2, '.', '');
        sfStockQuery($conn, "INSERT INTO product_order_reservations
            (order_id, product_inventory_id, reserved_kg, reservation_status)
            VALUES ({$orderId}, {$piId}, {$kgSql}, 'reserved')");
        $remaining = round($remaining - $take, 2);
        if ($remaining <= 0.00001) break;
    }
    if ($remaining > 0.00001) {
        throw new RuntimeException('Insufficient unreserved product stock. Refresh checkout and try a smaller quantity.');
    }
}

/** Fulfill each warehouse reservation and reduce SHARED + PRODUCT stock exactly once. */
function sfConfirmReservedProductOrder(mysqli $conn, int $orderId, int $farmId): string
{
    $farmKg = sfFarmKgPerSack($conn, $farmId);
    $warehouses = sfLockWarehouseStocks($conn, $farmId);
    $result = sfStockQuery($conn, "SELECT r.reservation_id, r.product_inventory_id, r.reserved_kg,
           pi.warehouse_id, pi.allocated_kg, pi.product_id
        FROM product_order_reservations r
        JOIN product_inventory pi ON pi.product_inventory_id = r.product_inventory_id
        JOIN products p ON p.product_id = pi.product_id
        WHERE r.order_id = {$orderId} AND r.reservation_status = 'reserved' AND p.farm_id = {$farmId}
        ORDER BY pi.warehouse_id ASC, r.reservation_id ASC FOR UPDATE");
    $reservations = mysqli_fetch_all($result, MYSQLI_ASSOC);
    if (!$reservations) {
        throw new RuntimeException('This product order has no active stock reservation.');
    }
    $expected = sfStockQuery($conn, "SELECT quantity_kg, product_id FROM orders WHERE order_id = {$orderId} AND farm_id = {$farmId} LIMIT 1");
    $order = mysqli_fetch_assoc($expected);
    $reservedTotal = array_sum(array_map(static fn($r) => (float)$r['reserved_kg'], $reservations));
    if (!$order || empty($order['product_id']) || abs($reservedTotal - (float)$order['quantity_kg']) > 0.001) {
        throw new RuntimeException('Order and product reservations do not match.');
    }
    foreach ($reservations as $r) {
        if ((int)$r['product_id'] !== (int)$order['product_id']) {
            throw new RuntimeException('A stock reservation belongs to a different product.');
        }
    }
    $details = [];
    foreach ($reservations as $r) {
        $whId = (int)$r['warehouse_id'];
        $resId = (int)$r['reservation_id'];
        $piId = (int)$r['product_inventory_id'];
        $kg = (float)$r['reserved_kg'];
        if (!isset($warehouses[$whId]) || $kg <= 0) {
            throw new RuntimeException('A reserved warehouse is unavailable.');
        }
        $sacks = $kg / $farmKg;
        if (abs($sacks - round($sacks, 2)) > 0.000001) {
            throw new RuntimeException('Product sack weight is incompatible with the warehouse unit precision.');
        }
        $sacksSql = number_format(round($sacks, 2), 2, '.', '');
        $kgSql = number_format(round($kg, 2), 2, '.', '');
        $inventoryId = (int)$warehouses[$whId]['inventory_id'];
        [$totalReservedAtWarehouse] = sfReservedAtWarehouse($conn, $whId);
        if ((float)$warehouses[$whId]['current_stock'] * $farmKg + 0.000001 < $totalReservedAtWarehouse) {
            throw new RuntimeException('The warehouse no longer covers all pending product reservations.');
        }
        $stockCheck = sfStockQuery($conn, "UPDATE inventory SET current_stock = current_stock - {$sacksSql}, last_updated = NOW()
            WHERE inventory_id = {$inventoryId} AND current_stock >= {$sacksSql}");
        if (mysqli_affected_rows($conn) !== 1) {
            throw new RuntimeException('Warehouse stock changed and can no longer cover this reservation.');
        }
        sfStockQuery($conn, "UPDATE product_inventory SET allocated_kg = allocated_kg - {$kgSql}
            WHERE product_inventory_id = {$piId} AND allocated_kg >= {$kgSql}");
        if (mysqli_affected_rows($conn) !== 1) {
            throw new RuntimeException('Allocated stock changed and can no longer cover the order.');
        }
        sfStockQuery($conn, "UPDATE product_order_reservations SET reservation_status = 'fulfilled'
            WHERE reservation_id = {$resId} AND reservation_status = 'reserved'");
        if (mysqli_affected_rows($conn) !== 1) {
            throw new RuntimeException('Stock reservation was already processed.');
        }
        $details[] = number_format($kg, 2) . ' kg from Warehouse ID ' . $whId;
    }
    return implode('; ', $details);
}

function sfReleaseProductOrder(mysqli $conn, int $orderId): void
{
    sfStockQuery($conn, "UPDATE product_order_reservations SET reservation_status = 'released'
        WHERE order_id = {$orderId} AND reservation_status = 'reserved'");
    if (mysqli_affected_rows($conn) < 1) {
        throw new RuntimeException('The pending product order has no stock reservation to release.');
    }
}

/** Legacy farm confirmations must not consume kilograms reserved or assigned to products. */
function sfLegacyUnallocatedSacks(mysqli $conn, int $warehouseId, float $farmKg, float $currentSacks): float
{
    $res = sfStockQuery($conn, "SELECT COALESCE(SUM(allocated_kg), 0) AS allocated_kg
        FROM product_inventory WHERE warehouse_id = {$warehouseId}");
    $allocated = (float)(mysqli_fetch_assoc($res)['allocated_kg'] ?? 0);
    return max(0.0, floor(max(0.0, ($currentSacks * $farmKg - $allocated) / $farmKg) * 100 + 0.0000001) / 100);
}

/** Accurate purchasable kg, counting both existing reservations and live shared inventory. */
function sfAvailableProductKg(mysqli $conn, int $productId, int $farmId): float
{
    $farmKg = sfFarmKgPerSack($conn, $farmId);
    $warehouses = sfLockWarehouseStocks($conn, $farmId);
    $available = 0.0;
    foreach ($warehouses as $wid => $wh) {
        $result = sfStockQuery($conn, "SELECT product_inventory_id, allocated_kg
            FROM product_inventory WHERE warehouse_id = {$wid} AND product_id = {$productId}
            LIMIT 1 FOR UPDATE");
        $pi = mysqli_fetch_assoc($result);
        if (!$pi) continue;
        [$allReserved, $thisReserved] = sfReservedAtWarehouse($conn, $wid, (int)$pi['product_inventory_id']);
        $available += max(0.0, min(
            (float)$pi['allocated_kg'] - $thisReserved,
            (float)$wh['current_stock'] * $farmKg - $allReserved
        ));
    }
    return round($available, 2);
}
