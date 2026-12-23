<?php

if (!function_exists('sf_orderDisplayQty')) {
    function sf_orderDisplayQty($order)
    {
        $unit = $order['order_unit'] ?? 'sack';

        if ($unit === 'kg') {
            return round(floatval($order['quantity_kg'] ?? 0), 2);
        }

        $qty = floatval($order['quantity'] ?? 0);

        if ($qty <= 0 && floatval($order['quantity_kg'] ?? 0) > 0) {
    $qty = floatval($order['quantity_kg']) / 50;
}

        return round($qty, 2);
    }
}

if (!function_exists('sf_orderDisplayUnitLabel')) {
    function sf_orderDisplayUnitLabel($order)
    {
        return (($order['order_unit'] ?? 'sack') === 'kg') ? 'kg' : 'sack(s)';
    }
}

if (!function_exists('sf_orderDisplayUnitLabelShort')) {
    function sf_orderDisplayUnitLabelShort($order)
    {
        return (($order['order_unit'] ?? 'sack') === 'kg') ? 'kg' : 'sack';
    }
}

if (!function_exists('sf_orderDisplayUnitPrice')) {
    function sf_orderDisplayUnitPrice($order)
    {
        $unit = $order['order_unit'] ?? 'sack';
        $price_per_sack = floatval($order['price_per_unit'] ?? 0);

        if ($unit === 'kg') {
            return round($price_per_sack / 50, 2);
        }

        return round($price_per_sack, 2);
    }
}
?>
