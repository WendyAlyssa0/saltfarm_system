<?php
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
if (empty($_SESSION['checkout_csrf'])) {
    $_SESSION['checkout_csrf'] = bin2hex(random_bytes(32));
}
$checkout_csrf = $_SESSION['checkout_csrf'];

$farmQuery = mysqli_query($conn, "
    SELECT 
        farms.*,
        users.user_id AS farmer_user_id,
        users.name AS farmer_name,
        users.contact_number AS farmer_contact,
        COALESCE(farm_stock.total_stock, 0) AS current_stock,
        pricing.price_per_unit,
        pricing.unit,
        pricing.kg_per_sack
    FROM farms
    INNER JOIN users ON farms.farmer_id = users.user_id
    LEFT JOIN (
        SELECT 
            farm_id,
            SUM(current_stock) AS total_stock
        FROM inventory
        GROUP BY farm_id
    ) AS farm_stock ON farms.farm_id = farm_stock.farm_id
    LEFT JOIN pricing ON farms.farm_id = pricing.farm_id
    WHERE farms.farm_id = '$farm_id'
    LIMIT 1
");

if (!$farmQuery || mysqli_num_rows($farmQuery) == 0) {
    showAlertAndRedirect(
        "error",
        "Farm Not Found",
        "The selected farm could not be found.",
        "../browse/browse_farms.php"
    );
}

$farm = mysqli_fetch_assoc($farmQuery);
$farmer_id = intval($farm['farmer_user_id']);

if ($farmer_id == $buyer_id) {
    showAlertAndRedirect(
        "warning",
        "Not Allowed",
        "You cannot place an order from your own farm.",
        "../browse/browse_farms.php"
    );
}

if (($farm['availability_status'] ?? '') != 'available') {
    showAlertAndRedirect(
        "warning",
        "Farm Unavailable",
        "This farm is currently not available for orders.",
        "../browse/browse_farms.php"
    );
}

$available_stock_sacks = floatval($farm['current_stock'] ?? 0);
$price_per_sack = floatval($farm['price_per_unit'] ?? 0);
$kg_per_sack = floatval($farm['kg_per_sack'] ?? 50);

$kg_ordering_available = $kg_per_sack > 1;
$price_per_kg = $kg_ordering_available ? round($price_per_sack / $kg_per_sack, 2) : 0;

if ($available_stock_sacks <= 0 || $price_per_sack <= 0) {
    showAlertAndRedirect(
        "warning",
        "Not Available",
        "This farm has no available stock or pricing setup.",
        "../browse/browse_farms.php"
    );
}

$photo_path = "";

if (!empty($farm['farm_photo'])) {
    $photo_path = "../../" . $farm['farm_photo'];
}

$fulfillmentOptions = [];
$fulfillmentQuery = mysqli_query($conn, "
    SELECT fulfillment_type
    FROM farm_fulfillment_options
    WHERE farm_id = '$farm_id'
    ORDER BY FIELD(fulfillment_type, 'pickup', 'delivery'), fulfillment_type
");

if ($fulfillmentQuery) {
    while ($row = mysqli_fetch_assoc($fulfillmentQuery)) {
        $option = trim($row['fulfillment_type'] ?? '');

        if ($option != '' && !in_array($option, $fulfillmentOptions, true)) {
            $fulfillmentOptions[] = $option;
        }
    }
}

$paymentOptions = [];
$paymentQuery = mysqli_query($conn, "
    SELECT payment_method
    FROM farm_payment_options
    WHERE farm_id = '$farm_id'
    ORDER BY FIELD(payment_method, 'cash', 'bank_deposit'), payment_method
");

if ($paymentQuery) {
    while ($row = mysqli_fetch_assoc($paymentQuery)) {
        $option = trim($row['payment_method'] ?? '');

        if ($option != '' && !in_array($option, $paymentOptions, true)) {
            $paymentOptions[] = $option;
        }
    }
}

$formReady = !empty($fulfillmentOptions) && !empty($paymentOptions);
$delivery_available = in_array('delivery', $fulfillmentOptions, true);

$default_address = null;
$addressResult = mysqli_query($conn, "SELECT * FROM user_addresses WHERE user_id = '$buyer_id' AND is_default = 1 LIMIT 1");
if ($addressResult) {
    $default_address = mysqli_fetch_assoc($addressResult);
}

$delivery_blocked = $delivery_available && !$default_address;
$delivery_location_unresolved = false;
$delivery_is_approximate = false;

// Calculate initial weight for the checkout preview
$prefill_quantity = isset($_POST['quantity']) ? max(0, (float)$_POST['quantity']) : (isset($_GET['quantity']) ? max(1, (float)$_GET['quantity']) : 1); 
$prefill_unit = strtolower(trim((string)($_POST['order_unit'] ?? $_GET['unit'] ?? 'sack')));
$initial_weight_kg = 0;

if ($prefill_unit === 'kg') {
    $initial_weight_kg = $prefill_quantity;
} else {
    $initial_weight_kg = $prefill_quantity * $kg_per_sack;
}

// 1. PICKUP DATE ESTIMATE
$pickup_estimate = estimateDelivery(null, 'pickup', 0);
$pickup_date_label = formatEstimatedDateRange(1, 2); 

// 2. DELIVERY DATE ESTIMATE
$delivery_est = null;
$delivery_date_label = null;

if ($delivery_available && $default_address) {
    $farm_lat_est = $farm['farm_lat'] ?? null;
    $farm_lng_est = $farm['farm_lng'] ?? null;

    if ($farm_lat_est === null || $farm_lng_est === null) {
        $farm_coords_est = geocodeAddress($farm['location']);
        if ($farm_coords_est) {
            $farm_lat_est = $farm_coords_est['lat'];
            $farm_lng_est = $farm_coords_est['lng'];
        }
    }

    $addr_lat_est = $default_address['address_lat'] ?? null;
    $addr_lng_est = $default_address['address_lng'] ?? null;

    if (($addr_lat_est === null || $addr_lng_est === null) && !empty($default_address['full_address'])) {
        $addr_coords_est = geocodeAddressStructured(
            $default_address['house_street'] ?? '',
            $default_address['barangay'] ?? '',
            $default_address['city_municipality'] ?? '',
            $default_address['province'] ?? '',
            $default_address['zip_code'] ?? ''
        );
        if ($addr_coords_est) {
            $addr_lat_est = $addr_coords_est['lat'];
            $addr_lng_est = $addr_coords_est['lng'];
        }
    }

    if ($farm_lat_est !== null && $farm_lng_est !== null && $addr_lat_est !== null && $addr_lng_est !== null) {
        $driving_est = drivingDistanceMatrix($farm_lat_est, $farm_lng_est, $addr_lat_est, $addr_lng_est);
        $distance_km_est = $driving_est ? $driving_est['distance_km'] : haversineDistanceKm($farm_lat_est, $farm_lng_est, $addr_lat_est, $addr_lng_est);

        // PASS THE WEIGHT HERE
        $delivery_est = estimateDelivery($distance_km_est, 'delivery', $initial_weight_kg);
        
        $extraDays = ceil($distance_km_est / 40);
        $leadDays = 1 + $extraDays;
        $delivery_date_label = formatEstimatedDateRange($leadDays, $leadDays + 1);
    } else {
        // No verified route: show a clearly labeled provisional estimate.
        // A buyer must explicitly accept it before continuing to order review.
        $delivery_location_unresolved = true;
        $delivery_is_approximate = true;
        $delivery_blocked = false;

        $delivery_est = estimateDelivery(DELIVERY_FALLBACK_DISTANCE_KM, 'delivery', $initial_weight_kg); 
        $delivery_date_label = formatEstimatedDateRange(1, 2);
    }
}
?>