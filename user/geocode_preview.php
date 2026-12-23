<?php
include("../includes/auth_check.php");
include("../config/database.php");
include("../includes/geocode_helper.php");

header('Content-Type: application/json');

$address = trim($_POST['address'] ?? $_GET['address'] ?? '');

if ($address === '') {
    echo json_encode(['success' => false, 'message' => 'No address provided.']);
    exit();
}

$coords = geocodeAddress($address);

if (!$coords) {
    echo json_encode(['success' => false, 'message' => 'Could not locate that address.']);
    exit();
}

echo json_encode(['success' => true, 'lat' => $coords['lat'], 'lng' => $coords['lng']]);
?>
