<?php

include('../../includes/auth_check.php');

include('../../config/database.php');

include('../../includes/seller_check.php');

include('../../includes/geocode_helper.php');

if (($_SESSION['role'] ?? '') !== 'user') {

    header('Location: ../../auth/login.php');

    exit;

}

$base_url = '/saltfarm_system';

requireApprovedSeller($conn, $base_url);

$user_id = (int)($_SESSION['user_id'] ?? 0);

if (empty($_SESSION['farm_create_csrf'])) {

    $_SESSION['farm_create_csrf'] = bin2hex(random_bytes(32));

}

$csrf = $_SESSION['farm_create_csrf'];

function fc_h($value) { return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8'); }

function fc_json($data, $status = 200) {

    http_response_code($status);

    header('Content-Type: application/json; charset=utf-8');

    echo json_encode($data);

    exit;

}

function fc_http_lookup($url) {

    if (!function_exists('curl_init')) return null;

    $handle = curl_init($url);

    curl_setopt_array($handle, [

        CURLOPT_RETURNTRANSFER => true,

        CURLOPT_CONNECTTIMEOUT => 5,

        CURLOPT_TIMEOUT => 12,

        CURLOPT_FOLLOWLOCATION => false,

        CURLOPT_HTTPHEADER => ['Accept: application/json'],

        CURLOPT_USERAGENT => 'SaltFarmMarketplace/1.0 (farm location lookup)'

    ]);

    $response = curl_exec($handle);

    $status = curl_getinfo($handle, CURLINFO_HTTP_CODE);

    curl_close($handle);

    return ($status === 200 && $response) ? json_decode($response, true) : null;

}

function fc_address_parts($item) {

    $a = $item['address'] ?? [];

    return [

        'province' => (string)($a['province'] ?? $a['state'] ?? ''),

        'city' => (string)($a['city'] ?? $a['municipality'] ?? $a['town'] ?? $a['county'] ?? ''),

        'barangay' => (string)($a['village'] ?? $a['suburb'] ?? $a['neighbourhood'] ?? $a['quarter'] ?? $a['hamlet'] ?? ''),

        'zip' => (string)($a['postcode'] ?? ''),

        'street' => trim((string)($a['house_number'] ?? '') . ' ' . (string)($a['road'] ?? $a['pedestrian'] ?? '')),

        'display' => (string)($item['display_name'] ?? '')

    ];

}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && in_array(($_POST['action'] ?? ''), ['farm_search', 'farm_reverse'], true)) {

    if (!hash_equals($csrf, (string)($_POST['csrf'] ?? ''))) fc_json(['success' => false, 'message' => 'Reload the page and try again.'], 403);

    $wait = 1.2 - (microtime(true) - (float)($_SESSION['fc_geo_last'] ?? 0));

    if ($wait > 0) usleep((int)($wait * 1000000));

    $_SESSION['fc_geo_last'] = microtime(true);

    if ($_POST['action'] === 'farm_search') {

        $query = trim((string)($_POST['query'] ?? ''));

        if (strlen($query) < 4 || strlen($query) > 180) fc_json(['success' => false, 'message' => 'Enter a specific location.']);

        $url = 'https://nominatim.openstreetmap.org/search?format=jsonv2&addressdetails=1&countrycodes=ph&limit=5&q=' . rawurlencode($query . ', Philippines');

        $data = fc_http_lookup($url);

        if (!is_array($data)) fc_json(['success' => false, 'message' => 'Search unavailable. Place a pin on the map or fill in the address.']);

        $results = [];

        foreach ($data as $item) {

            $lat = filter_var($item['lat'] ?? null, FILTER_VALIDATE_FLOAT);

            $lng = filter_var($item['lon'] ?? null, FILTER_VALIDATE_FLOAT);

            if ($lat === false || $lng === false) continue;

            $results[] = array_merge(fc_address_parts($item), ['lat' => $lat, 'lng' => $lng]);

        }

        fc_json(['success' => true, 'results' => $results]);

    }

    $lat = filter_var($_POST['lat'] ?? null, FILTER_VALIDATE_FLOAT);

    $lng = filter_var($_POST['lng'] ?? null, FILTER_VALIDATE_FLOAT);

    if ($lat === false || $lng === false || abs($lat) > 90 || abs($lng) > 180) fc_json(['success' => false, 'message' => 'Invalid coordinates.']);

    $url = 'https://nominatim.openstreetmap.org/reverse?format=jsonv2&addressdetails=1&zoom=18&accept-language=en&lat=' . rawurlencode((string)$lat) . '&lon=' . rawurlencode((string)$lng);

    $data = fc_http_lookup($url);

    if (!is_array($data) || empty($data['address'])) fc_json(['success' => false, 'message' => 'Pin selected; enter the address manually.']);

    fc_json(array_merge(['success' => true], fc_address_parts($data)));

}


function fc_alert_redirect($icon, $title, $message, $destination)
{
    $_SESSION['flash_modal'] = [
        'icon' => $icon,
        'title' => $title,
        'text' => $message
    ];

    header("Location: " . $destination, true, 303);
    exit();
}


$check = mysqli_prepare($conn, 'SELECT farm_id FROM farms WHERE farmer_id=? LIMIT 1');

mysqli_stmt_bind_param($check, 'i', $user_id);

mysqli_stmt_execute($check);

$existing = mysqli_stmt_get_result($check);

if ($existing && mysqli_num_rows($existing) > 0) fc_alert_redirect('info', 'Farm Already Exists', 'You already have a farm profile.', 'my_farm.php');

$error = '';

$failed_submit = false;

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['create'])) {

    $name = trim((string)($_POST['farm_name'] ?? ''));

    $contact = trim((string)($_POST['contact'] ?? ''));

    $description = trim((string)($_POST['description'] ?? ''));

    $saltType = trim((string)($_POST['salt_type'] ?? ''));

    $province = trim((string)($_POST['province'] ?? ''));

    $city = trim((string)($_POST['city'] ?? ''));

    $barangay = trim((string)($_POST['barangay'] ?? ''));

    $zip = trim((string)($_POST['zip'] ?? ''));

    $street = trim((string)($_POST['street'] ?? ''));

    $landmark = trim((string)($_POST['landmark'] ?? ''));

    $location = implode(', ', array_filter([$street, $barangay, $city, $province, $zip], 'strlen'));

    if ($landmark !== '') $location .= ' (Landmark: ' . $landmark . ')';

    if (!hash_equals($csrf, (string)($_POST['csrf'] ?? ''))) {

        $error = 'Your session expired. Reload and try again.';

    
} elseif (
    $name === '' ||
    $saltType === '' ||
    $contact === '' ||
    $province === '' ||
    $city === '' ||
    $barangay === '' ||
    $street === ''
) {
    $error = 'Please complete all required farm information.';

} elseif (!preg_match('/^(09[0-9]{9}|\+639[0-9]{9})$/D', $contact)) {
    $error = 'Enter a valid Philippine mobile number.';

} elseif ($zip !== '' && !preg_match('/^[0-9]{4}$/D', $zip)) {
    $error = 'ZIP Code must contain exactly 4 digits.';

} elseif (
    strlen($name) > 150 ||
    strlen($saltType) > 100 ||
    strlen($contact) > 13 ||
    strlen($location) > 255 ||
    strlen($description) > 2000
) {
    $error = 'One or more fields exceed the allowed length.';

}


    $latRaw = (string)($_POST['pin_lat'] ?? '');

    $lngRaw = (string)($_POST['pin_lng'] ?? '');

    $hasPin = $latRaw !== '' && $lngRaw !== '' && is_numeric($latRaw) && is_numeric($lngRaw)

        && abs((float)$latRaw) <= 90 && abs((float)$lngRaw) <= 180;

    $filePath = '';

    $savedFile = '';

    if ($error === '' && isset($_FILES['farm_photo']) && $_FILES['farm_photo']['error'] !== UPLOAD_ERR_NO_FILE) {

        $upload = $_FILES['farm_photo'];

        if ($upload['error'] !== UPLOAD_ERR_OK) {

            $error = 'Could not upload the photo. PHP upload error code: ' . (int)$upload['error'];

        } elseif ($upload['size'] > 5000000) {

            $error = 'The farm photo must be 5 MB or smaller.';

        } elseif (!is_uploaded_file($upload['tmp_name'])) {

            $error = 'Photo upload was not received correctly.';

        } else {

            $ext = strtolower(pathinfo($upload['name'], PATHINFO_EXTENSION));

            $types = ['jpg'=>'image/jpeg', 'jpeg'=>'image/jpeg', 'png'=>'image/png', 'gif'=>'image/gif', 'webp'=>'image/webp'];

            $mime = (new finfo(FILEINFO_MIME_TYPE))->file($upload['tmp_name']);

            if (!isset($types[$ext]) || $mime !== $types[$ext] || @getimagesize($upload['tmp_name']) === false) {

                $error = 'Upload a valid JPG, PNG, GIF or WEBP image.';

            } else {

                $dir = __DIR__ . '/../../uploads/farms/';

                if (!is_dir($dir) && !mkdir($dir, 0755, true) && !is_dir($dir)) {

                    $error = 'Cannot create the upload folder.';

                } else {

                    $savedFile = 'farm_' . $user_id . '_' . bin2hex(random_bytes(7)) . '.' . $ext;

                    $filePath = $dir . $savedFile;

                    if (!move_uploaded_file($upload['tmp_name'], $filePath)) {

                        $error = 'Could not save the farm photo.';

                    }

                }

            }

        }

    }

    if ($error === '') {

        $photoDb = $savedFile ? 'uploads/farms/' . $savedFile : '';

        $lat = $hasPin ? (float)$latRaw : null;

        $lng = $hasPin ? (float)$lngRaw : null;

        if (!$hasPin) {

            try {

                $geo = geocodeAddress($location);

                if (is_array($geo) && isset($geo['lat'], $geo['lng'])) {

                    $lat = (float)$geo['lat'];

                    $lng = (float)$geo['lng'];

                }

            } catch (Throwable $geoError) {

                error_log('Farm geocode: ' . $geoError->getMessage());

            }

        }

        $stage = 'starting the database transaction';

        try {

            if (!mysqli_begin_transaction($conn)) throw new RuntimeException('Could not start a database transaction.');

            $stage = 'saving the farm';

           $insert = mysqli_prepare($conn, "
            INSERT INTO farms
            (farmer_id, farm_name, salt_type, location,
            farm_lat, farm_lng, contact_info, description,
            farm_photo, availability_status)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, 'available')
        ");

        if (!$insert) {
            throw new RuntimeException(mysqli_error($conn));
        }

        mysqli_stmt_bind_param( $insert, 'isssddsss', $user_id, $name, $saltType, $location, $lat, $lng, $contact, $description, $photoDb);


            if (!mysqli_stmt_execute($insert)) throw new RuntimeException(mysqli_stmt_error($insert));

            $farmId = (int)mysqli_insert_id($conn);

            if ($farmId <= 0) throw new RuntimeException('Farm ID was not generated.');

            mysqli_stmt_close($insert);

            $stage = 'finding or creating the default warehouse';
            // Some installations have an AFTER INSERT trigger which creates Warehouse 1.
            // Check first; INSERT IGNORE also handles a concurrent/trigger-created row.
            $getWh = mysqli_prepare($conn, 'SELECT warehouse_id FROM farm_warehouses WHERE farm_id=? AND warehouse_number=1 LIMIT 1');
            if (!$getWh) throw new RuntimeException(mysqli_error($conn));
            mysqli_stmt_bind_param($getWh, 'i', $farmId);
            if (!mysqli_stmt_execute($getWh)) throw new RuntimeException(mysqli_stmt_error($getWh));
            $whResult = mysqli_stmt_get_result($getWh);
            $whRow = $whResult ? mysqli_fetch_assoc($whResult) : null;
            mysqli_stmt_close($getWh);

            if (!$whRow) {
                $wh = mysqli_prepare($conn, "INSERT IGNORE INTO farm_warehouses
                    (farm_id,warehouse_number,warehouse_name,status,is_default)
                    VALUES (?,1,'Warehouse 1','active',1)");
                if (!$wh) throw new RuntimeException(mysqli_error($conn));
                mysqli_stmt_bind_param($wh, 'i', $farmId);
                if (!mysqli_stmt_execute($wh)) throw new RuntimeException(mysqli_stmt_error($wh));
                mysqli_stmt_close($wh);

                $getWh = mysqli_prepare($conn, 'SELECT warehouse_id FROM farm_warehouses WHERE farm_id=? AND warehouse_number=1 LIMIT 1');
                if (!$getWh) throw new RuntimeException(mysqli_error($conn));
                mysqli_stmt_bind_param($getWh, 'i', $farmId);
                if (!mysqli_stmt_execute($getWh)) throw new RuntimeException(mysqli_stmt_error($getWh));
                $whResult = mysqli_stmt_get_result($getWh);
                $whRow = $whResult ? mysqli_fetch_assoc($whResult) : null;
                mysqli_stmt_close($getWh);
            }
            $warehouseId = (int)($whRow['warehouse_id'] ?? 0);
            if ($warehouseId <= 0) throw new RuntimeException('Warehouse 1 was not found after initialization.');

            $stage = 'initializing inventory';

            $inv = mysqli_prepare($conn, 'INSERT IGNORE INTO inventory (farm_id,warehouse_id,current_stock) VALUES (?,?,0.00)');

            if (!$inv) throw new RuntimeException(mysqli_error($conn));

            mysqli_stmt_bind_param($inv, 'ii', $farmId, $warehouseId);

            if (!mysqli_stmt_execute($inv)) throw new RuntimeException(mysqli_stmt_error($inv));

            mysqli_stmt_close($inv);

            $stage = 'committing the transaction';

            if (!mysqli_commit($conn)) throw new RuntimeException(mysqli_error($conn));

            unset($_SESSION['farm_create_csrf']);

            fc_alert_redirect('success', 'Farm Created', 'Your farm profile was created successfully.', 'my_farm.php');

        } catch (Throwable $e) {

            try { mysqli_rollback($conn); } catch (Throwable $rollbackError) {

                error_log('Farm rollback error: ' . $rollbackError->getMessage());

            }

            if ($filePath && is_file($filePath)) @unlink($filePath);

            error_log('Farm creation failed at ' . $stage . ': ' . $e->getMessage());

            $failed_submit = true;

            $localHost = strtolower((string)($_SERVER['HTTP_HOST'] ?? ''));

            $localInstall = (bool)preg_match('/^(localhost|127\.0\.0\.1)(:\d+)?$/', $localHost);

            $error = $localInstall

                ? 'Farm was not saved (' . $stage . '): ' . $e->getMessage()

                : 'Farm registration could not be completed. Please try again.';

        }

    }

}

include('../../includes/header.php');

?>

<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css">

<style>

.fc-page{max-width:1260px;margin:0 auto;color:#173b55;font-family:Inter,Manrope,'Segoe UI',sans-serif}.fc-page *, .fc-page *::before,.fc-page *::after{box-sizing:border-box}.fc-page-head{margin:0 0 20px}.fc-page-head h1{font-size:clamp(25px,2.4vw,34px);letter-spacing:-.045em;font-weight:800;margin:0;color:#153753}.fc-page-head p{color:#7190a7;font-size:13px;margin:5px 0 0}.fc-wizard{display:grid;grid-template-columns:260px minmax(0,1fr);background:#fff;border:1px solid #d7e8f3;border-radius:18px;box-shadow:0 10px 30px rgba(35,98,141,.06);overflow:hidden;min-height:510px}.fc-steps{padding:28px 16px 28px 18px;background:linear-gradient(180deg,#fbfdff,#f5faff);border-right:1px solid #e3eef5}.fc-step{width:100%;display:flex;align-items:center;gap:13px;text-align:left;border:0;border-radius:12px;background:transparent;color:#58758c;padding:13px 12px;cursor:pointer;font-weight:700;font-size:13px;margin-bottom:9px}.fc-step:hover{background:#edf6fc}.fc-step.active{background:#eaf5fd;color:#145d8e}.fc-step-num{width:33px;height:33px;flex:0 0 33px;border-radius:50%;display:grid;place-items:center;background:#e4edf5;color:#59758c;font-size:12px}.fc-step.active .fc-step-num{background:#207bad;color:#fff}.fc-step.complete .fc-step-num{background:#dbf1e7;color:#218763}.fc-panel-wrap{padding:32px 35px 24px;min-width:0;display:flex;flex-direction:column}.fc-counter{text-transform:uppercase;color:#7b9ab1;font-size:10px;font-weight:800;letter-spacing:.12em}.fc-panel h2{font-size:27px;font-weight:800;letter-spacing:-.04em;margin:5px 0 8px;color:#143752}.fc-panel-intro{font-size:13px;color:#718ba0;margin:0 0 24px}.fc-divider{border:0;border-top:1px solid #e6eef5;margin:0 0 24px}.fc-panel[hidden]{display:none!important}.fc-field{margin-bottom:19px}.fc-label{display:block;font-size:12px;font-weight:750;color:#35566f;margin-bottom:8px}.fc-label .fc-required{color:#d45255}.fc-control{display:block;width:100%;border:1px solid #d1e1ed;border-radius:10px;background:#fbfdff;padding:12px 14px;color:#183d59;font-size:13px;min-height:44px;outline:0;transition:border .2s,box-shadow .2s}.fc-control:focus{border-color:#71b3da;box-shadow:0 0 0 3px rgba(88,166,209,.13)}textarea.fc-control{min-height:120px;resize:vertical}.fc-row{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:14px}.fc-actions{border-top:1px solid #e7eff5;display:flex;justify-content:flex-end;gap:10px;margin-top:auto;padding-top:20px}.fc-btn{appearance:none;border:1px solid #cbdfea;border-radius:10px;background:#fff;color:#255675;font-size:12px;font-weight:750;padding:11px 17px;cursor:pointer}.fc-btn:hover{background:#eef8fd}.fc-btn-primary{background:linear-gradient(115deg,#1c6d9d,#3096b6);border-color:transparent;color:#fff}.fc-btn-primary:hover{background:linear-gradient(115deg,#195e88,#2589a9)}.fc-error{border:1px solid #f0c4c4;background:#fff3f3;color:#ac3f3f;padding:13px 16px;border-radius:12px;margin-bottom:16px;font-size:13px}.fc-location-toolbar{display:flex;gap:8px;flex-wrap:wrap;margin-bottom:13px}.fc-map-controls{display:flex;gap:8px;margin-bottom:12px}.fc-map-controls input{flex:1;min-width:0}.fc-location-results{border:1px solid #d5e5ef;border-radius:9px;max-height:152px;overflow:auto;margin-bottom:12px}.fc-location-results[hidden]{display:none}.fc-location-results button{width:100%;display:block;text-align:left;padding:10px;border:0;background:#fff;border-bottom:1px solid #e7eef4;color:#245878;font-size:12px}.fc-location-results button:hover{background:#edf7fe}.fc-map{height:250px;border-radius:11px;border:1px solid #d5e3ed;margin-bottom:10px;z-index:0}.fc-map[hidden]{display:none}.fc-note{color:#748ea1;font-size:11px;margin:7px 0 15px}.fc-suggestion{border:1px solid #c6dfee;background:#f0f9ff;color:#416b85;padding:12px;border-radius:10px;font-size:12px;margin-bottom:16px}.fc-suggestion[hidden]{display:none}.fc-verify{display:flex;gap:8px;flex-wrap:wrap;margin-top:10px}.fc-upload{height:188px;width:188px;max-width:100%;border:1px dashed #9dcbeb;border-radius:15px;background:#f7fbff;margin:12px auto 16px;display:flex;flex-direction:column;align-items:center;justify-content:center;gap:10px;cursor:pointer;color:#367ea8;text-align:center;overflow:hidden}.fc-upload img{width:100%;height:100%;object-fit:contain}.fc-upload img[hidden]{display:none}.fc-upload-label{font-size:13px;font-weight:750}.fc-upload i{font-size:28px}.fc-file{position:absolute;left:-9999px}.fc-review{display:grid;gap:12px}.fc-review-item{padding:13px 15px;border:1px solid #e0eaf2;background:#fbfdff;border-radius:10px}.fc-review-item dt{font-size:11px;color:#7891a5;font-weight:650}.fc-review-item dd{font-size:13px;color:#254d69;margin:5px 0 0;white-space:pre-wrap;overflow-wrap:anywhere}.fc-photo-status{text-align:center;font-size:12px;color:#698ba1}.fc-map-toggle{color:#287eaa}.fc-heading-row{display:flex;justify-content:space-between;gap:12px;align-items:center}.fc-loading{opacity:.6;pointer-events:none}@media(max-width:850px){.fc-wizard{grid-template-columns:1fr}.fc-steps{display:flex;gap:5px;padding:12px;overflow:auto;border-right:0;border-bottom:1px solid #e2ecf4}.fc-step{min-width:max-content;margin:0;padding:8px;gap:7px;font-size:11px}.fc-step-num{width:25px;height:25px;flex-basis:25px}.fc-panel-wrap{padding:23px}}@media(max-width:570px){.fc-row{grid-template-columns:1fr;gap:0}.fc-panel h2{font-size:23px}.fc-actions{flex-wrap:wrap}.fc-btn{flex:1}.fc-map-controls{flex-wrap:wrap}.fc-map-controls .fc-btn{flex:0 0 auto}}

</style>

<main class="fc-page">

    <header class="fc-page-head"><h1>Create Farm Profile</h1><p>Set up your farm to start managing inventory and receiving orders.</p></header>

    <?php if ($error): ?><div class="fc-error" role="alert"><?= fc_h($error) ?></div><?php endif; ?>

    <form method="post" enctype="multipart/form-data" id="fcForm" novalidate>

        <input type="hidden" name="csrf" value="<?= fc_h($csrf) ?>">

        <input type="hidden" name="pin_lat" id="fcLat" value="<?= fc_h($_POST['pin_lat'] ?? '') ?>">

        <input type="hidden" name="pin_lng" id="fcLng" value="<?= fc_h($_POST['pin_lng'] ?? '') ?>">

        <input type="hidden" name="create" value="1">

        <div class="fc-wizard">

            <nav class="fc-steps" aria-label="Farm profile steps">

                <button class="fc-step active" type="button" data-step="0" aria-current="step"><span class="fc-step-num">1</span>Farm Info</button>

                <button class="fc-step" type="button" data-step="1"><span class="fc-step-num">2</span>Location</button>

                <button class="fc-step" type="button" data-step="2"><span class="fc-step-num">3</span>Photo</button>

                <button class="fc-step" type="button" data-step="3"><span class="fc-step-num">4</span>Review</button>

            </nav>

            <div class="fc-panel-wrap">

                <section class="fc-panel" data-panel="0" aria-label="Farm info">

                    <div class="fc-counter">Step 1 of 4</div><h2>Farm Info</h2><p class="fc-panel-intro">Basic details about your salt farm.</p><hr class="fc-divider">

                    <div class="fc-field"><label class="fc-label" for="fcName">Farm Name <span class="fc-required">*</span></label><input id="fcName" name="farm_name" class="fc-control" maxlength="150" placeholder="Enter your farm name" required value="<?= fc_h($_POST['farm_name'] ?? '') ?>"></div>

                    <div class="fc-field"><label class="fc-label" for="fcContact">Contact Number<span class="fc-required">*</span></label><input type="tel"id="fcContact" name="contact" class="fc-control" maxlength="13" inputmode="tel" pattern="(?:09[0-9]{9}|\+639[0-9]{9})" title="Enter 09XXXXXXXXX or +639XXXXXXXXX" placeholder="09XXXXXXXXX" required value="<?= fc_h($_POST['contact'] ?? '') ?>">
                    
                    <div class="fc-field"><label class="fc-label" for="fcSaltType">Salt Type <span class="fc-required">*</span></label><input type="text" id="fcSaltType" name="salt_type" class="fc-control" maxlength="100" placeholder="Enter the type of salt you sell" value="<?= fc_h($_POST['salt_type'] ?? '') ?>" required></div>

                    <div class="fc-field"><label class="fc-label" for="fcDesc">Salt Product Description & Quality</label><textarea id="fcDesc" name="description" class="fc-control" rows="5" maxlength="2000" placeholder="Salt Type: Coarse Salt&#10;Quality: Clean, naturally sun-dried salt crystals&#10;Description: Suitable for cooking and food processing."><?= fc_h($_POST['description'] ?? '') ?></textarea><small> Describe the type of salt you sell, its quality, appearance, and common uses.</small></div>

                </section>

                <section class="fc-panel" data-panel="1" aria-label="Farm location" hidden>

                    <div class="fc-counter">Step 2 of 4</div><h2>Farm Location</h2><p class="fc-panel-intro">Choose the actual location of your farm.</p><hr class="fc-divider">

                    <div class="fc-location-toolbar"><button type="button" class="fc-btn" id="fcGPS">Use Current Location</button><button type="button" class="fc-btn fc-map-toggle" id="fcMapToggle">Pick on Map</button></div>

                    <div id="fcMapArea" hidden>

                        <div class="fc-map-controls"><input id="fcSearch" class="fc-control" type="search" placeholder="Search town, barangay or landmark"><button type="button" class="fc-btn" id="fcSearchBtn">Search</button></div>

                        <div class="fc-location-results" id="fcResults" hidden></div><div id="fcMap" class="fc-map"></div>

                        <div class="fc-note" id="fcMapStatus" role="status">Select a location using search, GPS or the map pin.</div>

                        <div id="fcSuggestion" class="fc-suggestion" hidden><div id="fcSuggestionLabel"></div><div class="fc-verify"><button type="button" class="fc-btn fc-btn-primary" id="fcApply">Use These Details</button><button type="button" class="fc-btn" id="fcIgnore">Keep Entered Address</button></div></div>

                    </div>

                    <div class="fc-row">                       
                        <div class="fc-field"> <label class="fc-label" for="fcProvince"> Province <span class="fc-required">*</span> </label><select class="fc-control" name="province" id="fcProvince" required data-initial="<?= fc_h($_POST['province'] ?? '') ?>" > <option value="">Loading provinces...</option> </select></div>                    
                        <div class="fc-field"><label class="fc-label" for="fcCity">City / Municipality<span class="fc-required">*</span></label><select class="fc-control" name="city" id="fcCity" required disabled data-initial="<?= fc_h($_POST['city'] ?? '') ?>"><option value="">Select Province first</option></select></div>               
                        <div class="fc-field"><label class="fc-label" for="fcBarangay">Barangay <span class="fc-required">*</span></label><input type="text" class="fc-control" name="barangay" id="fcBarangay" list="fcBarangayOptions" placeholder="Select City first" maxlength="80" autocomplete="off" required disabled><datalist id="fcBarangayOptions"></datalist><small id="fcBarangayStatus">Select a City / Municipality first.</small></div>
                        <div class="fc-field"><label class="fc-label" for="fcZip">ZIP Code</label><input type="text" class="fc-control" name="zip" id="fcZip" maxlength="4" inputmode="numeric" pattern="[0-9]{4}" title="Enter a valid 4-digit Philippine ZIP code" placeholder="e.g. 2423" value="<?= fc_h($_POST['zip'] ?? '') ?>"></div>

                    <div class="fc-field"><label class="fc-label" for="fcStreet">Street / Farm Address <span class="fc-required">*</span></label><input class="fc-control" name="street" id="fcStreet" required value="<?= fc_h($_POST['street'] ?? '') ?>"></div>

                    <div class="fc-field"><label class="fc-label" for="fcLandmark">Landmark (optional)</label><input class="fc-control" name="landmark" id="fcLandmark" value="<?= fc_h($_POST['landmark'] ?? '') ?>"></div>

                    <p class="fc-note">GPS and map results can be approximate. Check the province, municipality and pin before saving.</p>

                </section>

                <section class="fc-panel" data-panel="2" aria-label="Farm photo" hidden>

                    <div class="fc-counter">Step 3 of 4</div><h2>Farm Photo</h2><p class="fc-panel-intro">Upload one clear photograph of your farm.</p><hr class="fc-divider">

                    <label for="fcPhoto" class="fc-upload" id="fcUpload"><span id="fcUploadPlaceholder"><i class="bi bi-image" aria-hidden="true"></i><br><span class="fc-upload-label">Choose Photo</span><br><small>JPG, PNG, GIF, WEBP</small></span><img id="fcPreview" alt="Selected farm photo preview" hidden></label>

                    <input id="fcPhoto" type="file" name="farm_photo" class="fc-file" accept="image/jpeg,image/png,image/gif,image/webp">

                    <div class="fc-photo-status" id="fcPhotoStatus">Maximum 5 MB. Photo is optional.</div>

                </section>

                <section class="fc-panel" data-panel="3" aria-label="Review farm details" hidden>

                    <div class="fc-counter">Step 4 of 4</div><h2>Review</h2><p class="fc-panel-intro">Check your details before creating the farm.</p><hr class="fc-divider">

                    <dl class="fc-review"><div class="fc-review-item"><dt>Farm Name</dt><dd id="fcReviewName"></dd></div><div class="fc-review-item"><dt>Contact</dt><dd id="fcReviewContact"></dd></div><div class="fc-review-item"><dt>Location</dt><dd id="fcReviewLocation"></dd></div><div class="fc-review-item"><dt>Description</dt><dd id="fcReviewDesc"></dd></div><div class="fc-review-item"><dt>Photo</dt><dd id="fcReviewPhoto"></dd></div></dl>

                </section>

                <div class="fc-actions"><button type="button" class="fc-btn" id="fcBack">Cancel</button><button type="button" class="fc-btn fc-btn-primary" id="fcNext">Continue to Location →</button><button type="submit" class="fc-btn fc-btn-primary" id="fcSubmit" hidden>Create Farm</button></div>

            </div>

        </div>

    </form>

</main>

<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>

<script>

(() => {

'use strict';

const el=id=>document.getElementById(id), form=el('fcForm'), panels=[...document.querySelectorAll('.fc-panel')], nav=[...document.querySelectorAll('.fc-step')];

const csrf=<?= json_encode($csrf) ?>;

const failedSubmit=<?= json_encode($failed_submit) ?>;

let step=0,map=null,marker=null,lookupSeq=0,pending=null,photoUrl=null;

function showStep(n){step=n;panels.forEach((p,i)=>p.hidden=i!==n);nav.forEach((b,i)=>{b.classList.toggle('active',i===n);b.classList.toggle('complete',i<n);if(i===n)b.setAttribute('aria-current','step');else b.removeAttribute('aria-current');});el('fcBack').textContent=n===0?'Cancel':'Back';el('fcNext').hidden=n===3;el('fcSubmit').hidden=n!==3;el('fcNext').textContent=['Continue to Location →','Continue to Photo →','Continue to Review →',''][n];if(n===3)fillReview();if(n===1&&map)setTimeout(()=>map.invalidateSize(),0);}


function checkStep(n) {const fields = n === 0? [el('fcName'), el('fcContact')]: n === 1? [el('fcProvince'),el('fcCity'),el('fcBarangay'),el('fcStreet'),el('fcZip')]: [];for (const field of fields) {if (field.required && !field.value.trim()) {field.setCustomValidity('This field is required.');field.reportValidity();field.setCustomValidity('');field.focus();return false;}if (!field.checkValidity()) {field.reportValidity();field.focus();return false;}}return true;}


el('fcNext').addEventListener('click',()=>{if(checkStep(step))showStep(Math.min(3,step+1));});el('fcBack').addEventListener('click',()=>{if(step)showStep(step-1);else location.href='../home.php';});nav.forEach(b=>b.addEventListener('click',()=>{const n=Number(b.dataset.step);if(n>step){for(let i=step;i<n;i++)if(!checkStep(i)){showStep(i);return;}}showStep(n);}));

function fillReview(){el('fcReviewName').textContent=el('fcName').value||'—';el('fcReviewContact').textContent=el('fcContact').value||'—';el('fcReviewLocation').textContent=[el('fcStreet').value,el('fcBarangay').value,el('fcCity').value,el('fcProvince').value,el('fcZip').value].filter(Boolean).join(', ');el('fcReviewDesc').textContent=el('fcDesc').value||'Not provided';el('fcReviewPhoto').textContent=el('fcPhoto').files[0]?.name||'No photo selected';}

form.addEventListener('submit',e=>{for(const n of [0,1]){if(!checkStep(n)){e.preventDefault();showStep(n);return;}}if(pending){e.preventDefault();showStep(1);el('fcMapStatus').textContent='Confirm or dismiss the map suggestion before saving.';return;}if(step!==3){e.preventDefault();showStep(3);return;}el('fcSubmit').disabled=true;el('fcSubmit').textContent='Creating Farm...';});

el('fcPhoto').addEventListener('change',()=>{const file=el('fcPhoto').files[0];if(photoUrl){URL.revokeObjectURL(photoUrl);photoUrl=null;}if(!file){el('fcPreview').hidden=true;el('fcUploadPlaceholder').hidden=false;el('fcPhotoStatus').textContent='Maximum 5 MB. Photo is optional.';return;}if(file.size>5000000||!['image/jpeg','image/png','image/gif','image/webp'].includes(file.type)){
saltAlert('Choose a JPG, PNG, GIF or WEBP photo under 5 MB.', 'Invalid Photo', 'warning');el('fcPhoto').value='';return;}photoUrl=URL.createObjectURL(file);el('fcPreview').src=photoUrl;el('fcPreview').hidden=false;el('fcUploadPlaceholder').hidden=true;el('fcPhotoStatus').textContent=file.name;});

function status(s){el('fcMapStatus').textContent=s;}

function initMap(){if(map)return;if(typeof L==='undefined'){status('Map unavailable; enter the location manually.');return;}map=L.map('fcMap').setView([15.9,120.35],11);L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png',{maxZoom:19,attribution:'&copy; OpenStreetMap contributors'}).addTo(map);marker=L.marker([15.9,120.35],{draggable:true}).addTo(map);map.on('click',e=>choosePin(e.latlng.lat,e.latlng.lng));marker.on('dragend',()=>{const p=marker.getLatLng();choosePin(p.lat,p.lng);});}

function openMap(){el('fcMapArea').hidden=false;initMap();el('fcMapToggle').textContent='Hide Map';if(map)setTimeout(()=>map.invalidateSize(),0);}

el('fcMapToggle').addEventListener('click',()=>{if(el('fcMapArea').hidden){openMap();}else{el('fcMapArea').hidden=true;el('fcMapToggle').textContent='Pick on Map';}});

async function post(body){const r=await fetch('create_farm.php',{method:'POST',headers:{'Content-Type':'application/x-www-form-urlencoded'},body:new URLSearchParams({...body,csrf})});return r.json();}

function suggestion(a){pending=a;el('fcSuggestionLabel').textContent=[a.street,a.barangay,a.city,a.province,a.zip].filter(Boolean).join(', ')||a.display||'Location found';el('fcSuggestion').hidden=false;status('Verify the selected address before applying it.');}

function selectPin(lat,lng){el('fcLat').value=lat;el('fcLng').value=lng;if(map){map.setView([lat,lng],16);marker.setLatLng([lat,lng]);}}

async function choosePin(lat,lng){const n=++lookupSeq;pending=null;el('fcSuggestion').hidden=true;selectPin(lat,lng);status('Looking up location...');try{const a=await post({action:'farm_reverse',lat:String(lat),lng:String(lng)});if(n!==lookupSeq)return;if(a.success)suggestion(a);else status(a.message||'Pin selected. Fill the address manually.');}catch(e){if(n===lookupSeq)status('Pin selected. Enter address manually.');}}

el('fcGPS').addEventListener('click',()=>{if(!navigator.geolocation){status('GPS is unavailable.');return;}openMap();status('Detecting location...');navigator.geolocation.getCurrentPosition(p=>{choosePin(p.coords.latitude,p.coords.longitude);if(p.coords.accuracy>1000)status('Approximate location ('+Math.round(p.coords.accuracy)+' m). Verify the map pin.');},()=>status('Location unavailable or permission denied. Search or choose a pin.'),{enableHighAccuracy:true,timeout:12000,maximumAge:0});});

el('fcSearchBtn').addEventListener('click',async()=>{const q=el('fcSearch').value.trim();if(q.length<4){status('Enter a more specific location.');return;}openMap();const n=++lookupSeq;status('Searching...');el('fcResults').hidden=true;try{const a=await post({action:'farm_search',query:q});if(n!==lookupSeq)return;if(!a.success||!a.results?.length){status(a.message||'No matching places.');return;}const list=el('fcResults');list.replaceChildren();a.results.forEach(item=>{const b=document.createElement('button');b.type='button';b.textContent=item.display||[item.city,item.province].filter(Boolean).join(', ');b.addEventListener('click',()=>{++lookupSeq;selectPin(Number(item.lat),Number(item.lng));suggestion(item);list.hidden=true;});list.appendChild(b);});list.hidden=false;status('Choose the correct matching location.');}catch(e){if(n===lookupSeq)status('Search unavailable. Use the map pin or enter the address manually.');}});

el('fcSearch').addEventListener('keydown',e=>{if(e.key==='Enter'){e.preventDefault();el('fcSearchBtn').click();}});

el('fcApply').addEventListener('click', async () => {if (!pending) return;const a = pending; function findOption(select, name) {const target = String(name || '').trim().toLowerCase();const option = [...select.options].find( opt => opt.value.trim().toLowerCase() === target); return option ? option.value : '';} const province = el('fcProvince');  const provinceName = findOption(province, a.province);
    if (provinceName) {province.value = provinceName; await fcLoadCities(); } const city = el('fcCity'); const cityName = findOption(city, a.city); if (provinceName && cityName) { city.value = cityName; await fcLoadBarangays(); if (a.barangay) { el('fcBarangay').value = a.barangay; }}
    if (a.zip) {el('fcZip').value = a.zip;} if (a.street && !el('fcStreet').value.trim()) { el('fcStreet').value = a.street;} pending = null; el('fcSuggestion').hidden = true; status('Map details applied where matched. Please verify all location fields.');});

el('fcIgnore').addEventListener('click',()=>{pending=null;el('fcSuggestion').hidden=true;status('Manual address retained. Make sure the pin matches.');});

if (failedSubmit) { el('fcPhotoStatus').textContent = 'If you selected a photo, choose it again before retrying.'; }


async function fcLoadProvinces() {
    const select = el('fcProvince');
    const savedName = select.dataset.initial || '';

    try {
        const response = await fetch(
            'https://psgc.gitlab.io/api/provinces/'
        );

        if (!response.ok) {
            throw new Error('Province loading failed');
        }

        const provinces = await response.json();

        provinces.sort((a, b) =>
            a.name.localeCompare(b.name)
        );

        select.innerHTML =
            '<option value="">Select Province</option>';

        provinces.forEach(province => {
            const option = new Option(
                province.name,
                province.name
            );

            option.dataset.code = province.code;
            select.add(option);
        });

        if (savedName) {
            const match = [...select.options].find(
                option =>
                    option.value.toLowerCase() ===
                    savedName.toLowerCase()
            );

            if (match) {
                select.value = match.value;
            }
        }

    } catch (error) {
        console.error(error);

        select.innerHTML =
            '<option value="">Failed to load provinces</option>';
    }
}


let fcCityRequestId = 0;
async function fcLoadCities(savedCity = '') {
    const citySelect = el('fcCity');
    const provinceSelect = el('fcProvince');

    const provinceCode =
        provinceSelect.selectedOptions[0]?.dataset.code || '';

    const requestId = ++fcCityRequestId;

    citySelect.disabled = true;
    citySelect.innerHTML =
        '<option value="">Select Province first</option>';

    if (!provinceCode) return;

    citySelect.innerHTML =
        '<option value="">Loading cities...</option>';

    try {
        const response = await fetch(
            'https://psgc.gitlab.io/api/provinces/' +
            provinceCode +
            '/cities-municipalities/'
        );

        if (!response.ok) {
            throw new Error('Failed to load cities');
        }

        const cities = await response.json();

        if (requestId !== fcCityRequestId) return;

        cities.sort((a, b) =>
            a.name.localeCompare(b.name)
        );

        citySelect.innerHTML =
            '<option value="">Select City / Municipality</option>';

        cities.forEach(city => {
            const option = new Option(city.name, city.name);
            option.dataset.code = city.code;
            citySelect.add(option);
        });

        citySelect.disabled = false;

        if (savedCity) {
            citySelect.value = savedCity;
        }

    } catch (error) {
        console.error(error);

        if (requestId === fcCityRequestId) {
            citySelect.innerHTML =
                '<option value="">Failed to load cities</option>';
        }
    }
}

el('fcProvince').addEventListener('change', function () {
    el('fcBarangay').value = '';
    fcLoadCities();
});


let fcBarangayRequestId = 0;

async function fcLoadBarangays() {
    const barangayInput = el('fcBarangay');
    const barangayList = el('fcBarangayOptions');
    const status = el('fcBarangayStatus');
    const citySelect = el('fcCity');

    const cityCode =
        citySelect.selectedOptions[0]?.dataset.code || '';

    const requestId = ++fcBarangayRequestId;

    barangayInput.value = '';
    barangayInput.disabled = true;
    barangayList.replaceChildren();

    if (!cityCode) {
        barangayInput.placeholder = 'Select City first';
        status.textContent = 'Select a City / Municipality first.';
        return;
    }

    barangayInput.placeholder = 'Loading barangays...';
    status.textContent = 'Loading barangays...';

    try {
        const response = await fetch(
            'https://psgc.gitlab.io/api/cities-municipalities/'
            + cityCode + '/barangays/'
        );

        if (!response.ok) {
            throw new Error('Failed to load barangays');
        }

        const barangays = await response.json();

        if (requestId !== fcBarangayRequestId) return;

        barangays.sort((a, b) =>
            a.name.localeCompare(b.name)
        );

        barangays.forEach(barangay => {           
            barangayList.appendChild(
            new Option(barangay.name, barangay.name)
        );
        });

        barangayInput.disabled = false;
        barangayInput.placeholder = 'Type or select Barangay';

        status.textContent =
            barangays.length + ' barangays loaded.';

    } catch (error) {
        console.error(error);

        if (requestId !== fcBarangayRequestId) return;

        barangayInput.disabled = false;
        barangayInput.placeholder = 'Enter Barangay manually';
        status.textContent =
            'Could not load barangays. Please enter manually.';
    }
}

// Reload barangays when City changes
el('fcCity').addEventListener('change', fcLoadBarangays);

// Clear old barangays when Province changes
el('fcProvince').addEventListener('change', fcLoadBarangays);


fcLoadProvinces().then(function () {
    if (el('fcProvince').value) {
        fcLoadCities(el('fcCity').dataset.initial || '');
    }
});


showStep(failedSubmit ? 3 : 0);

})();

</script>

<?php include('../../includes/footer.php'); ?>
