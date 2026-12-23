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


if (!isset($_POST['confirm_order'])) {
    header("Location: ../browse/browse_farms.php");
    exit();
}

// SECURITY FIX: Validate CSRF Token
if (!isset($_POST['checkout_csrf']) || !hash_equals($_SESSION['checkout_csrf'] ?? '', $_POST['checkout_csrf'])) {
    die("Security token mismatch. Please refresh the page and try again.");
}

$farm_id = intval($_POST['farm_id'] ?? 0);

if ($farm_id <= 0) {
    showAlertAndRedirect(
        "error",
        "Invalid Request",
        "No farm was selected.",
        "../browse/browse_farms.php"
    );
}

include("../../includes/checkout_context.php");

$entered_quantity = floatval($_POST['quantity'] ?? 0);
$order_unit = ($_POST['order_unit'] ?? 'sack') === 'kg' ? 'kg' : 'sack';
$fulfillment_type = mysqli_real_escape_string($conn, $_POST['fulfillment_type'] ?? '');
$payment_method = mysqli_real_escape_string($conn, $_POST['payment_method'] ?? '');
$order_notes = trim($_POST['notes'] ?? '');
if (strlen($order_notes) > 500) {
    $order_notes = substr($order_notes, 0, 500);
}
$order_notes_escaped = mysqli_real_escape_string($conn, $order_notes);
$order_notes_sql = $order_notes !== '' ? "'$order_notes_escaped'" : "NULL";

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

$error = null;

if (!$formReady) {
    $error = "This farm has incomplete order options.";
} elseif ($quantity_sacks <= 0) {
    $error = ($order_unit === 'kg' ? "Kilogram quantity" : "Sack quantity") . " must be greater than zero.";
} elseif (!in_array($fulfillment_type, $fulfillmentOptions, true)) {
    $error = "Please select a valid fulfillment option.";
} elseif (!in_array($payment_method, $paymentOptions, true)) {
    $error = "Please select a valid payment option.";
} elseif ($fulfillment_type === 'delivery' && !$default_address) {
    $error = "Please add a delivery address before placing an order.";
} else {
    $quantity_sacks = round($quantity_sacks, 2);
    $quantity_kg_entered = round($quantity_kg_entered, 2);
    $price_per_sack = round($price_per_sack, 2);

    $delivery_address_escaped = null;
    $delivery_lat = null;
    $delivery_lng = null;
    $distance_km = null;
    $delivery_fee = 0.00;

    if ($fulfillment_type === 'delivery') {
        $farm_lat = $farm['farm_lat'] ?? null;
        $farm_lng = $farm['farm_lng'] ?? null;

        if ($farm_lat === null || $farm_lng === null) {
            $farm_coords_now = geocodeAddress($farm['location']);
            if ($farm_coords_now) {
                $farm_lat = $farm_coords_now['lat'];
                $farm_lng = $farm_coords_now['lng'];
            }
        }

        $addr_lat = $default_address['address_lat'] ?? null;
        $addr_lng = $default_address['address_lng'] ?? null;

        if (($addr_lat === null || $addr_lng === null) && !empty($default_address['full_address'])) {
            $addr_coords_now = geocodeAddressStructured(
                $default_address['house_street'] ?? '',
                $default_address['barangay'] ?? '',
                $default_address['city_municipality'] ?? '',
                $default_address['province'] ?? '',
                $default_address['zip_code'] ?? ''
            );
            if ($addr_coords_now) {
                $addr_lat = $addr_coords_now['lat'];
                $addr_lng = $addr_coords_now['lng'];
            }
        }

        $total_weight_kg = ($order_unit === 'kg') ? $quantity_kg_entered : ($quantity_sacks * $kg_per_sack);

        // Kung walang exact location, gagamit tayo ng fallback distance (15km)
        if (!$farm_lat || !$farm_lng || !$addr_lat || !$addr_lng) {
            $distance_km = DELIVERY_FALLBACK_DISTANCE_KM; 
            
            $delivery_estimate = estimateDelivery($distance_km, 'delivery', $total_weight_kg);
            $delivery_fee = $delivery_estimate['fee'];

            $delivery_address_escaped = mysqli_real_escape_string($conn, $default_address['full_address']);
            // $delivery_lat at $delivery_lng ay maiiwan na NULL
        } else {
            $driving = drivingDistanceMatrix($farm_lat, $farm_lng, $addr_lat, $addr_lng);
            $distance_km = $driving ? $driving['distance_km'] : haversineDistanceKm($farm_lat, $farm_lng, $addr_lat, $addr_lng);

            $delivery_estimate = estimateDelivery($distance_km, 'delivery', $total_weight_kg);
            $delivery_fee = $delivery_estimate['fee'];

            $delivery_address_escaped = mysqli_real_escape_string($conn, $default_address['full_address']);
            $delivery_lat = $addr_lat;
            $delivery_lng = $addr_lng;
        }
    }
}

if ($error !== null) {
    showAlertAndRedirect(
        "error",
        "Order Error",
        $error,
        "place_order.php?farm_id=" . $farm_id
    );
}

$total_amount = round(($quantity_sacks * $price_per_sack) + $delivery_fee, 2);

mysqli_begin_transaction($conn);

try {
    $stockQuery = mysqli_query($conn, "
        SELECT inventory_id, current_stock
        FROM inventory
        WHERE farm_id = '$farm_id'
        FOR UPDATE
    ");

    if (!$stockQuery) {
        throw new Exception(mysqli_error($conn));
    }

    $latest_stock_sacks = 0;

    while ($stockRow = mysqli_fetch_assoc($stockQuery)) {
        $latest_stock_sacks += floatval($stockRow['current_stock'] ?? 0);
    }

    if ($quantity_sacks > $latest_stock_sacks) {
        throw new Exception("Order quantity exceeds available stock.");
    }

    $delivery_address_sql = $delivery_address_escaped !== null ? "'$delivery_address_escaped'" : "NULL";
    $delivery_lat_sql = $delivery_lat !== null ? "'$delivery_lat'" : "NULL";
    $delivery_lng_sql = $delivery_lng !== null ? "'$delivery_lng'" : "NULL";
    $distance_km_sql = $distance_km !== null ? "'$distance_km'" : "NULL";

    $insertOrder = mysqli_query($conn, "
        INSERT INTO orders (
            buyer_id,
            farm_id,
            quantity,
            order_unit,
            quantity_kg,
            price_per_unit,
            total_amount,
            fulfillment_type,
            delivery_address,
            delivery_lat,
            delivery_lng,
            distance_km,
            delivery_fee,
            order_notes,
            order_status
        ) VALUES (
            '$buyer_id',
            '$farm_id',
            '$quantity_sacks',
            '$order_unit',
            '$quantity_kg_entered',
            '$price_per_sack',
            '$total_amount',
            '$fulfillment_type',
            $delivery_address_sql,
            $delivery_lat_sql,
            $delivery_lng_sql,
            $distance_km_sql,
            '$delivery_fee',
            $order_notes_sql,
            'pending'
        )
    ");

    if (!$insertOrder) {
        throw new Exception(mysqli_error($conn));
    }

    $order_id = intval(mysqli_insert_id($conn));

    $insertPayment = mysqli_query($conn, "
        INSERT INTO payments (
            order_id,
            amount,
            payment_method,
            payment_status
        ) VALUES (
            '$order_id',
            '$total_amount',
            '$payment_method',
            'unpaid'
        )
    ");

    if (!$insertPayment) {
        throw new Exception(mysqli_error($conn));
    }

        $buyer_name = mysqli_real_escape_string($conn, $_SESSION['name'] ?? 'A buyer');

    // 1. Notify the Farmer (Seller)
    $notificationMessage = mysqli_real_escape_string(
        $conn,
        "New order received from " . $buyer_name . ". Order ID: " . $order_id
    );

    mysqli_query($conn, "
        INSERT INTO notifications (user_id, notification_type, message)
        VALUES ('$farmer_id', 'seller', '$notificationMessage')
    ");

    // 2. Notify ALL Admins and Superadmins
    $adminQuery = mysqli_query($conn, "SELECT user_id FROM users WHERE role IN ('admin', 'superadmin')");
    if ($adminQuery) {
        while ($admin = mysqli_fetch_assoc($adminQuery)) {
            $admin_id = $admin['user_id'];
            $adminMessage = mysqli_real_escape_string(
                $conn, 
                "New order placed by " . $buyer_name . " on " . $farm['farm_name'] . ". Order ID: " . $order_id
            );
            mysqli_query($conn, "
                INSERT INTO notifications (user_id, notification_type, message)
                VALUES ('$admin_id', 'admin', '$adminMessage')
            ");
        }
    }

    $default_lead_days = ($fulfillment_type === 'delivery') ? 3 : 2;
    $default_schedule_date = date('Y-m-d', strtotime("+{$default_lead_days} days"));

    mysqli_query($conn, "
        INSERT INTO schedules (order_id, schedule_date, schedule_type)
        VALUES ('$order_id', '$default_schedule_date', '$fulfillment_type')
    ");

    mysqli_commit($conn);

    showAlertAndRedirect(
        "success",
        "Order Placed",
        "Your order has been submitted successfully.",
        "order_confirmation.php?order_id=" . $order_id
    );
} catch (Exception $e) {
    mysqli_rollback($conn);

    showAlertAndRedirect(
        "error",
        "Order Error",
        $e->getMessage(),
        "place_order.php?farm_id=" . $farm_id
    );
}
?>