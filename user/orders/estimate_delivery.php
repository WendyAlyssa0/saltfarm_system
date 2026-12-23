<?php

include("../../includes/auth_check.php");
include("../../config/database.php");
include("../../includes/geocode_helper.php");
include("../../includes/delivery_estimate.php");

header('Content-Type: application/json');

$buyer_id = intval($_SESSION['user_id']);
$farm_id = intval($_POST['farm_id'] ?? $_GET['farm_id'] ?? 0);
$fulfillment_type = ($_POST['fulfillment_type'] ?? $_GET['fulfillment_type'] ?? 'delivery') === 'pickup' ? 'pickup' : 'delivery';

function estimateJsonError($message)
{
    echo json_encode(['success' => false, 'message' => $message]);
    exit();
}

if ($fulfillment_type === 'pickup') {
    $estimate = estimateDelivery(null, 'pickup');
    echo json_encode([
        'success' => true,
        'fulfillment_type' => 'pickup',
        'distance_km' => null,
        'fee' => 0,
        'range_label' => $estimate['range_label'],
        'arrival_window' => estimateArrivalWindow($estimate['eta_min_minutes'], $estimate['eta_max_minutes']),
    ]);
    exit();
}

if ($farm_id <= 0) {
    estimateJsonError('Missing farm.');
}

$addressResult = mysqli_query($conn, "SELECT * FROM user_addresses WHERE user_id = '$buyer_id' AND is_default = 1 LIMIT 1");
$default_address = $addressResult ? mysqli_fetch_assoc($addressResult) : null;

if (!$default_address) {
    estimateJsonError('Please add a delivery address before placing an order.');
}

$farmResult = mysqli_query($conn, "SELECT farm_lat, farm_lng, location FROM farms WHERE farm_id = '$farm_id' LIMIT 1");
$farm = $farmResult ? mysqli_fetch_assoc($farmResult) : null;

if (!$farm) {
    estimateJsonError('Farm not found.');
}

$farmLat = $farm['farm_lat'];
$farmLng = $farm['farm_lng'];

if ($farmLat === null || $farmLng === null) {
    $farmCoords = geocodeAddress($farm['location']);
    if (!$farmCoords) {
        estimateJsonError('Unable to determine this farm\'s location for delivery estimation.');
    }
    $farmLat = $farmCoords['lat'];
    $farmLng = $farmCoords['lng'];
}

$addrLat = $default_address['address_lat'];
$addrLng = $default_address['address_lng'];

if ($addrLat === null || $addrLng === null) {
    $addrCoords = geocodeAddress($default_address['full_address']);
    if (!$addrCoords) {
        estimateJsonError('Unable to locate your saved address. Please update it in My Addresses.');
    }
    $addrLat = $addrCoords['lat'];
    $addrLng = $addrCoords['lng'];
}

$driving = drivingDistanceMatrix($farmLat, $farmLng, $addrLat, $addrLng);
$distanceKm = $driving ? $driving['distance_km'] : haversineDistanceKm($farmLat, $farmLng, $addrLat, $addrLng);

$estimate = estimateDelivery($distanceKm, 'delivery');

echo json_encode([
    'success' => true,
    'fulfillment_type' => 'delivery',
    'distance_km' => $estimate['distance_km'],
    'fee' => $estimate['fee'],
    'range_label' => $estimate['range_label'],
    'arrival_window' => estimateArrivalWindow($estimate['eta_min_minutes'], $estimate['eta_max_minutes']),
    'address' => $default_address['full_address'],
]);
?>
