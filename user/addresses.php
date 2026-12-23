<?php
include('../includes/auth_check.php');
include('../config/database.php');
include('../includes/geocode_helper.php');

if (($_SESSION['role'] ?? '') !== 'user') {
    header('Location: ../auth/login.php');
    exit;
}

$user_id = (int)($_SESSION['user_id'] ?? 0);

if (empty($_SESSION['address_csrf'])) {
    $_SESSION['address_csrf'] = bin2hex(random_bytes(32));
}
$token = $_SESSION['address_csrf'];

function ad_h($value) {
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

function ad_own($conn, $id, $user_id) {
    $q = mysqli_prepare($conn, 'SELECT * FROM user_addresses WHERE address_id=? AND user_id=? LIMIT 1');
    mysqli_stmt_bind_param($q, 'ii', $id, $user_id);
    mysqli_stmt_execute($q);
    $r = mysqli_stmt_get_result($q);
    return $r ? mysqli_fetch_assoc($r) : null;
}

function ad_extract_barangay($a, $display = '') {
    $fields = [
        'village', 'suburb', 'neighbourhood', 'quarter',
        'hamlet', 'city_district', 'borough', 'residential',
        'allotments', 'isolated_dwelling'
    ];
    foreach ($fields as $f) {
        if (!empty($a[$f]) && is_string($a[$f])) {
            return $a[$f];
        }
    }
    if ($display !== '') {
        $parts = array_map('trim', explode(',', $display));
        foreach ($parts as $p) {
            if (preg_match('/^(?:barangay|brgy\.?)\s+(.+)$/i', $p, $m)) {
                return $m[1];
            }
        }
    }
    return '';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'reverse_geocode') {
    header('Content-Type: application/json; charset=utf-8');
    $lat = filter_var($_POST['lat'] ?? null, FILTER_VALIDATE_FLOAT);
    $lng = filter_var($_POST['lng'] ?? null, FILTER_VALIDATE_FLOAT);

    if (!hash_equals($token, (string)($_POST['address_csrf'] ?? '')) ||
        $lat === false || $lng === false || abs($lat) > 90 || abs($lng) > 180) {
        http_response_code(400);
        echo json_encode(['success' => false, 'message' => 'Invalid location request.']);
        exit;
    }

    $now = microtime(true);
    $wait = 1.2 - ($now - ($_SESSION['last_address_reverse'] ?? 0));
    if ($wait > 0) usleep((int)($wait * 1000000));
    $_SESSION['last_address_reverse'] = microtime(true);

    $zooms = [18, 16];
    $bestData = null;
    $bestBarangay = '';

    foreach ($zooms as $zoom) {
        $url = 'https://nominatim.openstreetmap.org/reverse?format=jsonv2&addressdetails=1&zoom=' . $zoom
             . '&accept-language=en&lat=' . rawurlencode((string)$lat) . '&lon=' . rawurlencode((string)$lng);
        $json = false;

        if (function_exists('curl_init')) {
            $c = curl_init($url);
            curl_setopt_array($c, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_TIMEOUT => 9,
                CURLOPT_CONNECTTIMEOUT => 4,
                CURLOPT_HTTPHEADER => ['Accept: application/json'],
                CURLOPT_USERAGENT => 'SaltFarmMarketplace/1.0 (local development address lookup)',
                CURLOPT_FOLLOWLOCATION => false
            ]);
            $json = curl_exec($c);
            if (curl_getinfo($c, CURLINFO_HTTP_CODE) !== 200) $json = false;
            curl_close($c);
        }

        $data = $json ? json_decode($json, true) : null;
        if (!is_array($data) || empty($data['address'])) continue;

        $a = $data['address'];
        $brgy = ad_extract_barangay($a, (string)($data['display_name'] ?? ''));

        if ($bestData === null || ($bestBarangay === '' && $brgy !== '')) {
            $bestData = $data;
            $bestBarangay = $brgy;
        }
        if ($bestBarangay !== '') break;

        usleep(400000);
    }

    if (!$bestData) {
        echo json_encode([
            'success' => false,
            'message' => 'Address lookup is unavailable. Your selected pin is still saved; enter the address manually.'
        ]);
        exit;
    }

    $a = $bestData['address'];
    $display = (string)($bestData['display_name'] ?? '');

    if ($bestBarangay === '') {
        $bestBarangay = ad_extract_barangay($a, $display);
    }

    $city = $a['city'] ?? $a['municipality'] ?? $a['town'] ?? $a['county'] ?? $a['city_district'] ?? '';
    $province = $a['province'] ?? $a['state'] ?? $a['region'] ?? '';

    echo json_encode([
        'success' => true,
        'province' => $province,
        'city' => $city,
        'barangay' => $bestBarangay,
        'zip' => $a['postcode'] ?? '',
        'street' => trim(($a['house_number'] ?? '') . ' ' . ($a['road'] ?? $a['pedestrian'] ?? $a['residential'] ?? '')),
        'display' => $display,
        'accuracy_note' => $bestBarangay === ''
            ? 'Barangay could not be detected. Please select it manually.'
            : ''
    ]);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'search_locations') {
    header('Content-Type: application/json; charset=utf-8');
    if (!hash_equals($token, (string)($_POST['address_csrf'] ?? ''))) {
        http_response_code(403);
        echo json_encode(['success' => false, 'message' => 'Invalid request.']);
        exit;
    }

    $term = trim((string)($_POST['query'] ?? ''));
    if (mb_strlen($term) < 4 || mb_strlen($term) > 180) {
        echo json_encode(['success' => false, 'message' => 'Enter a more specific location.']);
        exit;
    }
    if (!function_exists('curl_init')) {
        echo json_encode(['success' => false, 'message' => 'PHP cURL is required for map search.']);
        exit;
    }

    $wait = 1.2 - (microtime(true) - ($_SESSION['last_address_reverse'] ?? 0));
    if ($wait > 0) usleep((int)($wait * 1000000));
    $_SESSION['last_address_reverse'] = microtime(true);

    $url = 'https://nominatim.openstreetmap.org/search?format=jsonv2&addressdetails=1&countrycodes=ph&limit=6&q=' . rawurlencode($term . ', Philippines');
    $c = curl_init($url);
    curl_setopt_array($c, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_TIMEOUT => 12,
        CURLOPT_USERAGENT => 'SaltFarmMarketplace/1.0 (local development address lookup)',
        CURLOPT_HTTPHEADER => ['Accept: application/json'],
        CURLOPT_FOLLOWLOCATION => false
    ]);
    $raw = curl_exec($c);
    $http = curl_getinfo($c, CURLINFO_HTTP_CODE);
    curl_close($c);

    $results = ($http === 200 && $raw) ? json_decode($raw, true) : null;
    if (!is_array($results)) {
        echo json_encode(['success' => false, 'message' => 'Location search unavailable. Try again or select a pin manually.']);
        exit;
    }

    $locations = [];
    foreach ($results as $item) {
        $lat = filter_var($item['lat'] ?? null, FILTER_VALIDATE_FLOAT);
        $lng = filter_var($item['lon'] ?? null, FILTER_VALIDATE_FLOAT);
        if ($lat === false || $lng === false) continue;

        $a = $item['address'] ?? [];
        $display = (string)($item['display_name'] ?? '');
        $brgy = ad_extract_barangay($a, $display);

        $locations[] = [
            'lat' => $lat, 'lng' => $lng,
            'display' => $display,
            'province' => (string)($a['province'] ?? $a['state'] ?? ''),
            'city' => (string)($a['city'] ?? $a['municipality'] ?? $a['town'] ?? $a['county'] ?? ''),
            'barangay' => (string)$brgy,
            'zip' => (string)($a['postcode'] ?? ''),
            'street' => trim(($a['house_number'] ?? '') . ' ' . ($a['road'] ?? ''))
        ];
    }
    echo json_encode(['success' => true, 'results' => $locations]);
    exit;
}

$error = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!hash_equals($token, (string)($_POST['address_csrf'] ?? ''))) {
        $error = 'Session expired. Reload the page and try again.';
    } elseif (isset($_POST['save_address'])) {
        $id = (int)($_POST['address_id'] ?? 0);
        $existing = $id ? ad_own($conn, $id, $user_id) : null;
        $name = trim($_POST['recipient_name'] ?? '');
        $phone = trim($_POST['mobile_number'] ?? '');
        $label = trim($_POST['label'] ?? 'Home');
        $street = trim($_POST['house_street'] ?? '');
        $landmark = trim($_POST['landmark'] ?? '');
        $brgy = trim($_POST['barangay'] ?? '');
        $city = trim($_POST['city_municipality'] ?? '');
        $province = trim($_POST['province'] ?? '');
        $zip = trim($_POST['zip_code'] ?? '');
        $default = isset($_POST['is_default']) ? 1 : 0;

        if (!in_array($label, ['Home', 'Work', 'Other'], true)) $label = 'Home';

        $plat = $_POST['pin_lat'] ?? '';
        $plng = $_POST['pin_lng'] ?? '';
        $validPin = $plat !== '' && $plng !== '' && is_numeric($plat) && is_numeric($plng) && abs((float)$plat) <= 90 && abs((float)$plng) <= 180;

        
        if ($id && !$existing) {
        $error = 'This address was not found.';

       } elseif (
        $name === '' ||
        $phone === '' ||
        $street === '' ||
        $city === '' ||
        $province === '' ||
        $brgy === ''
       ) {
        $error = 'Please complete all required address fields.';

       } elseif (!preg_match('/^(09[0-9]{9}|\+639[0-9]{9})$/', $phone)) {
       $error = 'Please enter a valid Philippine mobile number.';

      } elseif ($zip !== '' && !preg_match('/^[0-9]{4}$/', $zip)) {
      $error = 'ZIP Code must contain exactly 4 digits.';

} elseif (
    strlen($name) > 150 ||
    strlen($street) > 255 ||
    strlen($landmark) > 255 ||
    strlen($brgy) > 100 ||
    strlen($city) > 100 ||
    strlen($province) > 100
) {
    $error = 'One or more address fields exceed the allowed length.';

} elseif (!$validPin) {
    $error = 'Please select your exact location on the map before saving.';

} else {

            $full = implode(', ', array_filter([$street, $brgy, $city, $province, $zip], 'strlen'));
            $lat = (float)$plat;
            $lng = (float)$plng;

            try {
                mysqli_begin_transaction($conn);
                $count = mysqli_prepare($conn, 'SELECT COUNT(*) AS c FROM user_addresses WHERE user_id=?');
                mysqli_stmt_bind_param($count, 'i', $user_id);
                mysqli_stmt_execute($count);
                $c = mysqli_fetch_assoc(mysqli_stmt_get_result($count));
                if (!(int)($c['c'] ?? 0) || ($existing && (int)$existing['is_default'] === 1)) $default = 1;

                if ($default) {
                    $q = mysqli_prepare($conn, 'UPDATE user_addresses SET is_default=0 WHERE user_id=?');
                    mysqli_stmt_bind_param($q, 'i', $user_id);
                    if (!mysqli_stmt_execute($q)) throw new RuntimeException();
                }

                if ($id) {
                    $q = mysqli_prepare($conn, 'UPDATE user_addresses SET recipient_name=?, mobile_number=?, label=?, house_street=?, landmark=?, barangay=?, city_municipality=?, province=?, zip_code=?, full_address=?, address_lat=?, address_lng=?, is_default=? WHERE address_id=? AND user_id=?');
                    mysqli_stmt_bind_param($q, 'ssssssssssddiii', $name, $phone, $label, $street, $landmark, $brgy, $city, $province, $zip, $full, $lat, $lng, $default, $id, $user_id);
                } else {
                    $q = mysqli_prepare($conn, 'INSERT INTO user_addresses (user_id,recipient_name,mobile_number,label,house_street,landmark,barangay,city_municipality,province,zip_code,full_address,address_lat,address_lng,is_default) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?)');
                    mysqli_stmt_bind_param($q, 'issssssssssddi', $user_id, $name, $phone, $label, $street, $landmark, $brgy, $city, $province, $zip, $full, $lat, $lng, $default);
                }

                if (!mysqli_stmt_execute($q)) throw new RuntimeException();
                mysqli_commit($conn);
                $success = $id ? 'Address updated.' : 'Address saved.';
            } catch (Throwable $e) {
                mysqli_rollback($conn);
                $error = 'Could not save the address. Please try again.';
            }
        }
    } elseif (isset($_POST['set_default']) || isset($_POST['delete_address'])) {
        $id = (int)($_POST['address_id'] ?? 0);
        $old = ad_own($conn, $id, $user_id);
        if (!$old) {
            $error = 'Address not found.';
        } else {
            try {
                mysqli_begin_transaction($conn);
                if (isset($_POST['set_default'])) {
                    $q = mysqli_prepare($conn, 'UPDATE user_addresses SET is_default=0 WHERE user_id=?');
                    mysqli_stmt_bind_param($q, 'i', $user_id);
                    if (!mysqli_stmt_execute($q)) throw new RuntimeException();
                    $q = mysqli_prepare($conn, 'UPDATE user_addresses SET is_default=1 WHERE user_id=? AND address_id=?');
                    mysqli_stmt_bind_param($q, 'ii', $user_id, $id);
                    if (!mysqli_stmt_execute($q)) throw new RuntimeException();
                    $success = 'Default address changed.';
                } else {
                    $q = mysqli_prepare($conn, 'DELETE FROM user_addresses WHERE user_id=? AND address_id=?');
                    mysqli_stmt_bind_param($q, 'ii', $user_id, $id);
                    if (!mysqli_stmt_execute($q)) throw new RuntimeException();
                    if ((int)$old['is_default'] === 1) {
                        $q = mysqli_prepare($conn, 'SELECT address_id FROM user_addresses WHERE user_id=? ORDER BY created_at ASC,address_id ASC LIMIT 1');
                        mysqli_stmt_bind_param($q, 'i', $user_id);
                        mysqli_stmt_execute($q);
                        $next = mysqli_fetch_assoc(mysqli_stmt_get_result($q));
                        if ($next) {
                            $next_id = (int)$next['address_id'];
                            $q = mysqli_prepare($conn, 'UPDATE user_addresses SET is_default=1 WHERE user_id=? AND address_id=?');
                            mysqli_stmt_bind_param($q, 'ii', $user_id, $next_id);
                            if (!mysqli_stmt_execute($q)) throw new RuntimeException();
                        }
                    }
                    $success = 'Address deleted.';
                }
                mysqli_commit($conn);
            } catch (Throwable $e) {
                mysqli_rollback($conn);
                $error = 'Could not update the address.';
            }
        }
    }
}

$q = mysqli_prepare($conn, 'SELECT * FROM user_addresses WHERE user_id=? ORDER BY is_default DESC, created_at DESC, address_id DESC');
mysqli_stmt_bind_param($q, 'i', $user_id);
mysqli_stmt_execute($q);
$r = mysqli_stmt_get_result($q);
$addresses = [];
while ($r && ($a = mysqli_fetch_assoc($r))) $addresses[] = $a;

include('../includes/header.php');
?>

<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css">
<script src="https://unpkg.com/@phosphor-icons/web"></script>
<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@500;600;700;800&family=Inter:wght@400;500;600&display=swap" rel="stylesheet">

<style>

/* Required field indicator */
.ad-required {color: #dc2626;font-weight: 700;margin-left: 3px;}#adModal .form-control:focus:invalid {border-color: #dc2626;box-shadow: 0 0 0 3px rgba(220, 38, 38, 0.10);}
.ad-page{max-width:1000px;margin:auto;color:#1e293b;font-family:'Inter',sans-serif;}
.ad-top{display:flex;align-items:start;justify-content:space-between;gap:14px;flex-wrap:wrap;margin-bottom:18px}
.ad-top h1{font-family:'Plus Jakarta Sans',sans-serif;font-size:24px;font-weight:800;color:#2B6F9F;margin:0}
.ad-top p{font-size:13px;color:#64748b;margin:5px 0 0}
.ad-btn{border:1px solid #e2e8f0;border-radius:8px;background:white;color:#475569;padding:9px 14px;font-size:13px;font-weight:600;text-decoration:none;cursor:pointer;transition:all 0.2s}
.ad-btn:hover{background:#f8fafc;color:#0f172a}
.ad-primary{border:0;background:#2B6F9F;color:white!important;box-shadow:0 4px 10px rgba(43,111,159,0.2);}
.ad-primary:hover{background:#1e567d;transform:translateY(-1px);}
.ad-toolbar{margin:15px 0 20px;}
.ad-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:16px}
.ad-card,.ad-empty{background:#fff;border:1px solid #e2e8f0;border-radius:16px;padding:24px;box-shadow:0 4px 15px -3px rgba(0,0,0,0.03)}
.ad-card.is-default{border-color:#2B6F9F}
.ad-card-header{display:flex;align-items:center;gap:12px}
.ad-ico{width:40px;height:40px;border-radius:10px;background:#f0f9ff;color:#2B6F9F;display:grid;place-items:center;font-size:20px}
.ad-card h2{font-family:'Plus Jakarta Sans',sans-serif;font-size:16px;font-weight:800;margin:0;color:#0f172a;}
.ad-muted{color:#64748b;font-size:13px;font-weight:500;}
.ad-chip{border-radius:6px;background:#f1f5f9;color:#475569;font-size:11px;padding:4px 8px;font-weight:700}
.ad-address{margin:18px 0;color:#475569;font-size:14px;line-height:1.6;overflow-wrap:anywhere;font-weight:500;}
.ad-actions{display:flex;flex-wrap:wrap;gap:8px;justify-content:flex-end;border-top:1px solid #f1f5f9;padding-top:16px}
.ad-actions form{margin:0}
.ad-empty{text-align:center;padding:60px 20px;color:#64748b;display:flex;flex-direction:column;align-items:center;}
.ad-empty i{font-size:40px;color:#94a3b8;margin-bottom:12px;}
.ad-empty h2{font-size:18px;color:#0f172a;font-weight:800;margin:0 0 8px;}
.ad-alert{padding:14px 16px;border-radius:8px;margin-bottom:16px;font-size:13px;font-weight:600;display:flex;align-items:center;gap:8px;}
.ad-error{background:#fef2f2;color:#b91c1c;border:1px solid #fecaca;}
.ad-success{background:#ecfdf5;color:#047857;border:1px solid #a7f3d0;}

#adModal{position:fixed!important;inset:0!important;z-index:2100!important;overflow:hidden!important}
#adModal .modal-dialog{width:calc(100% - 24px);max-width:720px;height:calc(100dvh - 24px);max-height:calc(100dvh - 24px);margin:12px auto!important;display:flex}
#adModal .modal-content{display:flex;flex-direction:column;min-height:0;height:100%;border:1px solid #e2e8f0;border-radius:16px;overflow:hidden;box-shadow:0 20px 40px rgba(0,0,0,0.1);}
#adForm{display:flex;flex-direction:column;min-height:0;height:100%;overflow:hidden}
#adModal .modal-header{display:flex;align-items:center;justify-content:space-between;flex:0 0 auto;background:white;padding:20px 24px;border-bottom:1px solid #f1f5f9}
#adModal .modal-body{flex:1 1 auto;min-height:0;overflow-y:auto!important;overscroll-behavior:contain;padding:24px}
#adModal .modal-footer{flex:0 0 auto;background:#f8fafc;border-top:1px solid #f1f5f9;padding:16px 24px}
#adModal .modal-title{font-family:'Plus Jakarta Sans',sans-serif;font-size:20px;font-weight:800;color:#2B6F9F;margin:0;}
#adModal .form-label{font-size:12px;font-weight:600;color:#475569;margin-bottom:6px;display:block;}
#adModal .form-control{font-size:14px;min-height:42px;border-radius:8px;border:1px solid #e2e8f0;background:#f8fafc;transition:all 0.2s;}
#adModal .form-control:focus{background:#fff;border-color:#2B6F9F;box-shadow:0 0 0 3px rgba(43,111,159,0.1);}
#adModal .ad-row{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:16px;margin-bottom:16px}
#adModal .ad-block{margin-bottom:16px; position: relative;}
#adModal .ad-mapnote{background:#f0f9ff;border-radius:8px;border:1px solid #e0f2fe;color:#0284c7;padding:14px;font-size:13px;margin:16px 0;font-weight:500;}
#adPinMap{height:300px;min-height:300px;border:2px solid #e2e8f0;border-radius:12px;z-index:0;transition:border-color 0.3s ease;}
#adMapStatus{font-size:12px;color:#64748b;min-height:18px;margin:8px 0;font-weight:500;}
#adModal .ad-choice{display:flex;gap:8px}
#adModal .ad-choice button{flex:1;border-radius:8px;border:1px solid #e2e8f0;background:#fff;color:#475569;padding:10px;font-size:13px;font-weight:600;transition:all 0.2s;}
#adModal .ad-choice button.active{background:#f0f9ff;border-color:#2B6F9F;color:#2B6F9F}
#adModal .btn-primary{background:#2B6F9F;border:0;border-radius:8px;font-weight:600;padding:10px 20px;}
#adModal .btn-outline-secondary{border-radius:8px;font-weight:600;padding:10px 20px;}
#adModal .ad-searchrow{display:flex;gap:8px}
#adModal .ad-searchrow input{flex:1;min-width:0}
#adModal .ad-searchrow button{white-space:nowrap}

@media(max-width:800px){.ad-grid{grid-template-columns:1fr}}
@media(max-width:550px){#adModal .ad-row{grid-template-columns:1fr}#adModal .modal-body{padding:16px}#adModal .modal-header,#adModal .modal-footer{padding:16px}.ad-top h1{font-size:20px}#adModal .modal-dialog{height:calc(100dvh - 14px);max-height:calc(100dvh - 14px);margin:7px auto!important}}

#adModal .ad-results{border:1px solid #e2e8f0;border-radius:8px;overflow:hidden;margin-top:8px;background:white;max-height:175px;overflow-y:auto}
#adModal .ad-result{display:block;width:100%;text-align:left;border:0;border-bottom:1px solid #f1f5f9;background:white;padding:12px;font-size:13px;color:#475569;cursor:pointer;line-height:1.4;font-weight:500;}
#adModal .ad-result:hover,#adModal .ad-result:focus{background:#f0f9ff;color:#2B6F9F;}
#adModal .ad-result:last-child{border-bottom:0}
#adModal .ad-accuracy{font-size:12px;color:#b45309;background:#fffbeb;border:1px solid #fde68a;border-radius:8px;padding:10px;margin:8px 0;font-weight:500;}
#adModal .ad-results[hidden],#adModal .ad-accuracy[hidden]{display:none!important}
#adGPS:disabled{opacity:.65;cursor:progress}

#adModal .ad-brgy-status{font-size:11.5px;color:#64748b;margin-top:6px;display:flex;align-items:center;gap:6px;min-height:16px;font-weight:500;}
#adModal .ad-brgy-status.error{color:#b91c1c;}
#adModal .ad-brgy-status.success{color:#047857;}
#adModal .ad-brgy-status .spinner{width:12px;height:12px;border:2px solid #cbd5e1;border-top-color:#2B6F9F;border-radius:50%;animation:adspin .7s linear infinite;display:inline-block}
@keyframes adspin{to{transform:rotate(360deg)}}

/* CUSTOM AUTOCOMPLETE DROPDOWN */
.ad-autocomplete-list {
    position: absolute;
    top: 100%;
    left: 0;
    right: 0;
    background: #fff;
    border: 1px solid #e2e8f0;
    border-radius: 0 0 8px 8px;
    max-height: 200px;
    overflow-y: auto;
    z-index: 1050;
    box-shadow: 0 4px 12px rgba(0,0,0,0.1);
    margin-top: -1px;
}
.ad-autocomplete-item {
    padding: 10px 14px;
    font-size: 13px;
    color: #1e293b;
    cursor: pointer;
    border-bottom: 1px solid #f8fafc;
}
.ad-autocomplete-item:hover {
    background: #f0f9ff;
    color: #2B6F9F;
}
.ad-autocomplete-item.no-match {
    color: #ef4444;
    font-style: italic;
    cursor: default;
    background: #fef2f2;
}
input[list]::-webkit-calendar-picker-indicator { display: none !important; }
</style>

<div class="ad-page">

<header class="ad-top">
    <div>
        <h1>My Addresses</h1>
        <p>Manage your delivery locations and choose your default address.</p>
    </div>
    <a class="ad-btn" href="profile.php"><i class="ph ph-arrow-left"></i> Back to Profile</a>
</header>

<?php if ($error): ?><div class="ad-alert ad-error" role="alert"><i class="ph-fill ph-warning-circle" style="font-size:18px;"></i> <?= ad_h($error) ?></div><?php endif; ?>
<?php if ($success): ?><div class="ad-alert ad-success" role="status"><i class="ph-fill ph-check-circle" style="font-size:18px;"></i> <?= ad_h($success) ?></div><?php endif; ?>

<div class="ad-toolbar"><button class="ad-btn ad-primary" type="button" id="adAdd"><i class="ph ph-plus"></i> Add New Address</button></div>

<?php if (!$addresses): ?>

<section class="ad-empty">
    <i class="ph ph-map-pin"></i>
    <h2>No delivery addresses yet</h2>
    <p>Save a delivery address to make ordering easier.</p>
</section>

<?php else: ?><section class="ad-grid">

<?php foreach ($addresses as $a): $id=(int)$a['address_id']; $def=(int)$a['is_default']===1; ?>

<article class="ad-card <?= $def?'is-default':'' ?>">
    <div class="ad-card-header">
        <div class="ad-ico"><i class="ph-fill ph-map-pin"></i></div>
        <div style="flex:1">
            <h2><?= ad_h($a['recipient_name']) ?></h2>
            <span class="ad-muted"><?= ad_h($a['mobile_number']) ?></span>
        </div>
        <span class="ad-chip"><?= ad_h($a['label'] ?: 'Home') ?></span>
        <?php if($def): ?><span class="ad-chip" style="background:#ecfdf5;color:#059669;">Default</span><?php endif; ?>
    </div>

    <div class="ad-address">
        <?= ad_h($a['full_address']) ?>
        <?php if(!empty($a['landmark'])): ?>
            <div class="ad-muted">Landmark: <?= ad_h($a['landmark']) ?></div>
        <?php endif; ?>
        <?php if($a['address_lat']===null || $a['address_lng']===null): ?>
            <div class="ad-muted" style="color:#dc2626; font-weight:700; margin-top:8px;"><i class="ph-fill ph-warning"></i> Map pin not confirmed. Please edit and pin your location.</div>
        <?php endif; ?>
    </div>

    <div class="ad-actions">
        <button class="ad-btn ad-edit" type="button" data-address="<?= ad_h(json_encode($a, JSON_HEX_TAG|JSON_HEX_AMP|JSON_HEX_APOS|JSON_HEX_QUOT)) ?>">
            <i class="ph ph-pencil-simple"></i> Edit
        </button>

        <?php if(!$def): ?>
            <form method="post">
                <input type="hidden" name="address_csrf" value="<?= ad_h($token) ?>">
                <input type="hidden" name="address_id" value="<?= $id ?>">
                <button class="ad-btn" name="set_default" type="submit"><i class="ph ph-check"></i> Set as Default</button>
            </form>
        <?php endif; ?>        
            <form method="post" onsubmit="return saltConfirmSubmit(event, this, 'Are you sure you want to delete this address?')">
            <input type="hidden" name="address_csrf" value="<?= ad_h($token) ?>">
            <input type="hidden" name="address_id" value="<?= $id ?>">
            <button class="ad-btn" name="delete_address" type="submit" style="color:#dc2626; border-color:#fecaca;">
                <i class="ph ph-trash"></i> Delete
            </button>
        </form>
    </div>
</article>

<?php endforeach; ?></section><?php endif; ?>

</div>

<div class="modal fade" id="adModal" tabindex="-1" aria-labelledby="adModalTitle" aria-hidden="true">
<div class="modal-dialog">
<div class="modal-content">
<form method="post" id="adForm">

<input type="hidden" name="address_csrf" value="<?= ad_h($token) ?>">
<input type="hidden" name="address_id" id="adId" value="0">
<input type="hidden" name="pin_lat" id="adLat">
<input type="hidden" name="pin_lng" id="adLng">
<input type="hidden" name="label" id="adLabel" value="Home">

<div class="modal-header">
    <div>
        <h2 class="modal-title" id="adModalTitle">Add New Address</h2>
        <div class="ad-muted" style="margin-top:4px;">Select your location and complete the delivery details.</div>
    </div>
    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
</div>

<div class="modal-body" id="adScroll">

    <div class="ad-row">
        <div>
            <label for="adName" class="form-label">Recipient Name<span class="ad-required">*</span></label>
           <input type="text" id="adName" name="recipient_name" class="form-control" maxlength="150" autocomplete="name" required>
        </div>
        <div>
            <label for="adPhone" class="form-label">Phone Number<span class="ad-required">*</span></label>
            <input type="tel" id="adPhone" name="mobile_number" class="form-control" maxlength="13" inputmode="tel" autocomplete="tel" pattern="09[0-9]{9}|[+]639[0-9]{9}" title="Enter 09XXXXXXXXX or +639XXXXXXXXX" placeholder="09XXXXXXXXX" required>
        </div>
    </div>

    <div class="ad-mapnote">
        <strong><i class="ph-fill ph-crosshair"></i> Find your exact location</strong>
        <div style="margin-top:4px;">Use GPS or search on the map. If the auto-filled city is incorrect, <strong>manually change the City dropdown below</strong>.</div>
    </div>

    <div class="ad-block">
        <label for="adSearch" class="form-label">Search for an address or landmark</label>
        <div class="ad-searchrow">
            <input id="adSearch" class="form-control" placeholder="e.g. Nalsian Norte, Malasiqui, Pangasinan">
            <button class="ad-btn" type="button" id="adFind">Search</button>
        </div>
        <div id="adSearchResults" class="ad-results" hidden aria-label="Matching locations"></div>
    </div>

    <div class="ad-block">
        <button type="button" class="ad-btn" id="adGPS"><i class="ph ph-crosshair"></i> Use My Current Location</button>
    </div>

    <div id="adPinMap"></div>
    <div id="adMapStatus" role="status" aria-live="polite">Move the pin or use GPS to select an address.</div>
    
    <div id="adAccuracy" class="ad-accuracy" hidden></div>

    <div class="ad-row">
        <div>
            <label class="form-label" for="adProvince">Province<span class="ad-required">*</span></label>
            <select class="form-control" id="adProvince" name="province" required>
                <option value="">Loading provinces...</option>
            </select>
        </div>
        <div>
            <label class="form-label" for="adCity">City / Municipality<span class="ad-required">*</span></label>
            <select class="form-control" id="adCity" name="city_municipality" required disabled>
                <option value="">Select City/Municipality</option>
            </select>
        </div>
    </div>

    <div class="ad-row">
        <div class="ad-block" style="margin-bottom:0;">
            <label class="form-label" for="adBarangay">Barangay<span class="ad-required">*</span></label>          
            <input class="form-control" id="adBarangay" name="barangay" placeholder="Select City first" required autocomplete="off" disabled maxlength="100">
            <div id="brgyDropdown" class="ad-autocomplete-list" hidden></div>
            <div class="ad-brgy-status" id="adBrgyStatus">Select a city to load barangays.</div>
        </div>
        <div>
            <label class="form-label" for="adZip">ZIP Code</label>
            <input type="text" id="adZip" name="zip_code" class="form-control" maxlength="4" inputmode="numeric" pattern="[0-9]{4}" title="Enter a 4-digit Philippine ZIP code" placeholder="e.g. 2423">
        </div>
    </div>

    <div class="ad-block" style="margin-top: 16px;">
        <label class="form-label" for="adStreet">House No., Street, Building<span class="ad-required">*</span></label>       
            <input class="form-control" id="adStreet" name="house_street" placeholder="Enter exact house/building details if not found on the map" required maxlength="255">
    </div>

    <div class="ad-block">
        <label class="form-label" for="adLandmark">Landmark / Additional Directions (optional)</label>
        <input class="form-control" id="adLandmark" name="landmark" maxlength="255">
    </div>

    <div class="ad-block">
        <label class="form-label">Save As</label>
        <div class="ad-choice" id="adLabels">
            <button type="button" class="active" data-value="Home">Home</button>
            <button type="button" data-value="Work">Work</button>
            <button type="button" data-value="Other">Other</button>
        </div>
    </div>

    <div class="ad-bottom">
        <label for="adDefault" class="form-label" style="margin:0">Set as Default Address</label>
        <input type="checkbox" class="form-check-input" id="adDefault" name="is_default">
    </div>

</div>
<div class="modal-footer">
    <button class="btn btn-outline-secondary" type="button" data-bs-dismiss="modal">Cancel</button>
    <button class="btn btn-primary" type="submit" name="save_address">Save Address</button>
</div>

</form>
</div>
</div>
</div>

<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>

<script>
(() => {
'use strict';

const $ = id => document.getElementById(id);
const modal = $('adModal');
const csrf = <?= json_encode($token) ?>;

let map=null, marker=null, editing=null, seq=0, gpsAccuracy=null;
let brgyData = []; // Store loaded barangays for custom dropdown

const psgcCache = {
    get(key) {
        try {
            const raw = sessionStorage.getItem('ad_psgc_' + key);
            return raw ? JSON.parse(raw) : null;
        } catch (e) { return null; }
    },
    set(key, value) {
        try { sessionStorage.setItem('ad_psgc_' + key, JSON.stringify(value)); }
        catch (e) {}
    }
};

async function fetchWithRetry(url, {timeout=10000, retries=2} = {}) {
    let lastErr;
    for (let i = 0; i <= retries; i++) {
        const controller = new AbortController();
        const timer = setTimeout(() => controller.abort(), timeout);
        try {
            const res = await fetch(url, {signal: controller.signal});
            clearTimeout(timer);
            if (!res.ok) throw new Error('HTTP ' + res.status);
            return await res.json();
        } catch (e) {
            clearTimeout(timer);
            lastErr = e;
            if (i < retries) await new Promise(r => setTimeout(r, 500 * (i + 1)));
        }
    }
    throw lastErr;
}

function setBrgyStatus(text, tone = '', showSpinner = false) {
    const el = $('adBrgyStatus');
    if (!el) return;
    el.className = 'ad-brgy-status' + (tone ? ' ' + tone : '');
    el.innerHTML = (showSpinner ? '<span class="spinner"></span>' : '') + text;
}

async function loadProvinces(selectedName = '') {
    const provSelect = $('adProvince');
    if (provSelect.options.length > 1 && provSelect.options[0].value === '') return;

    provSelect.innerHTML = '<option value="">Loading provinces...</option>';

    try {
        let data = psgcCache.get('provinces');
        if (!data) {
            data = await fetchWithRetry('https://psgc.gitlab.io/api/provinces/');
            psgcCache.set('provinces', data);
        }
        data.sort((a, b) => a.name.localeCompare(b.name));

        provSelect.innerHTML = '<option value="">Select Province</option>';
        data.forEach(prov => {
            const opt = document.createElement('option');
            opt.value = prov.code;
            opt.textContent = prov.name;
            opt.dataset.name = prov.name;
            provSelect.appendChild(opt);
        });
    } catch (e) {
        provSelect.innerHTML = '<option value="">Failed to load. Refresh page.</option>';
        console.error("Error loading provinces:", e);
    }
}

async function loadCities(provCode, selectedName = '') {
    const citySelect = $('adCity');
    citySelect.innerHTML = '<option value="">Loading...</option>';
    citySelect.disabled = true;
    if (!provCode) { citySelect.innerHTML = '<option value="">Select City/Municipality</option>'; return; }

    try {
        const cacheKey = 'cities_' + provCode;
        let data = psgcCache.get(cacheKey);
        if (!data) {
            data = await fetchWithRetry(`https://psgc.gitlab.io/api/provinces/${provCode}/cities-municipalities/`);
            psgcCache.set(cacheKey, data);
        }
        data.sort((a, b) => a.name.localeCompare(b.name));

        citySelect.innerHTML = '<option value="">Select City/Municipality</option>';
        data.forEach(city => {
            const opt = document.createElement('option');
            opt.value = city.code;
            opt.textContent = city.name;
            opt.dataset.name = city.name;
            citySelect.appendChild(opt);
        });
        citySelect.disabled = false;
    } catch (e) {
        citySelect.innerHTML = '<option value="">Error loading. Try again.</option>';
        console.error("Error loading cities:", e);
    }
}

async function loadBarangays(cityCode, selectedName = '') {
    const brgyInput = $('adBarangay');
    const brgyDropdown = $('brgyDropdown');

    brgyInput.disabled = true;
    brgyInput.value = ''; // Clear current value
    brgyData = [];
    brgyDropdown.hidden = true;
    
    brgyInput.placeholder = 'Loading barangays...';
    setBrgyStatus('Loading barangays…', '', true);

    if (!cityCode) {
        brgyInput.placeholder = 'Select City first';
        setBrgyStatus('Select a city to load barangays.');
        return;
    }

    try {
        const cacheKey = 'brgy_' + cityCode;
        let data = psgcCache.get(cacheKey);
        if (!data) {
            data = await fetchWithRetry(`https://psgc.gitlab.io/api/cities-municipalities/${cityCode}/barangays/`, {timeout: 12000, retries: 2});
            psgcCache.set(cacheKey, data);
        }

        if (!Array.isArray(data) || data.length === 0) {
            throw new Error('Empty barangay list from API');
        }

        brgyData = data.map(b => b.name).sort();

        brgyInput.disabled = false;
        brgyInput.placeholder = `Type or select barangay`;
        setBrgyStatus(`✓ ${brgyData.length} barangays loaded. Type to search.`, 'success');

        if (selectedName) {
            const lower = selectedName.toLowerCase().trim();
            const exact = brgyData.find(b => b.toLowerCase() === lower);
            if (exact) brgyInput.value = exact;
            else {
                brgyInput.value = selectedName;
                setBrgyStatus(`Note: "${selectedName}" is a custom entry. Please verify.`, '');
            }
        }
    } catch (e) {
        console.error("Error loading barangays:", e);
        brgyInput.disabled = false;
        brgyInput.placeholder = 'Could not load list — type manually';
        setBrgyStatus('Could not load the official barangay list.', 'error');
    }
}

$('adProvince').addEventListener('change', function() {
    $('adCity').style.borderColor = '';
    $('adBarangay').style.borderColor = '';
    loadCities(this.value);
});

$('adCity').addEventListener('change', function() {
    $('adBarangay').style.borderColor = '';
    loadBarangays(this.value); // This automatically clears the barangay field
});

// CUSTOM BARANGAY AUTOCOMPLETE LOGIC
$('adBarangay').addEventListener('input', function() {
    const val = this.value.trim().toLowerCase();
    const dropdown = $('brgyDropdown');
    
    setBrgyStatus(''); 
    
    if (val.length === 0) {
        dropdown.hidden = true;
        return;
    }
    
    const matches = brgyData.filter(b => b.toLowerCase().includes(val)).slice(0, 50);
    dropdown.replaceChildren();
    
    if (matches.length === 0) {
        const noMatch = document.createElement('div');
        noMatch.className = 'ad-autocomplete-item no-match';
        noMatch.textContent = `"${this.value}" not found in this city. Please change the City above.`;
        dropdown.appendChild(noMatch);
    } else {
        matches.forEach(m => {
            const item = document.createElement('div');
            item.className = 'ad-autocomplete-item';
            item.textContent = m;
            item.addEventListener('click', () => {
                $('adBarangay').value = m;
                dropdown.hidden = true;
                setBrgyStatus(`✓ Selected: ${m}`, 'success');
            });
            dropdown.appendChild(item);
        });
    }
    
    dropdown.hidden = false;
});

document.addEventListener('click', function(e) {
    if (e.target.id !== 'adBarangay' && !$('brgyDropdown').contains(e.target)) {
        $('brgyDropdown').hidden = true;
    }
});

function getSelectedName(selectId) {
    const sel = $(selectId);
    const opt = sel.options[sel.selectedIndex];
    return opt ? (opt.dataset.name || opt.textContent) : '';
}

function status(message){$('adMapStatus').textContent=message;}
function setLabel(value){$('adLabel').value=value;document.querySelectorAll('#adLabels button').forEach(b=>{const active=b.dataset.value===value;b.classList.toggle('active',active);b.setAttribute('aria-pressed',String(active));});}

function setPin(lat,lng,zoom=16){
    if(!Number.isFinite(lat)||!Number.isFinite(lng))return;
    $('adLat').value=lat;
    $('adLng').value=lng;
    $('adPinMap').style.borderColor = '#2B6F9F';
    if(map){
        map.setView([lat,lng],zoom);
        marker.setLatLng([lat,lng]);
        marker.setOpacity(1);
    }
}

function validPlace(item){return item&&Number.isFinite(Number(item.lat))&&Number.isFinite(Number(item.lng));}
function formatDetails(item){return [item.barangay,item.city,item.province,item.zip].filter(Boolean).join(', ') || item.display || 'Unknown location';}
function normalize(text){return String(text||'').toLowerCase().normalize('NFKD').replace(/[^a-z0-9]+/g,' ').trim();}

async function request(body){
  const response=await fetch('addresses.php',{method:'POST',headers:{'Content-Type':'application/x-www-form-urlencoded'},body:new URLSearchParams({...body,address_csrf:csrf})});
  return response.json();
}

// THIS IS THE AUTOMATIC FORM FILLER
async function autoFillAddress(data) {
    if (!data) return;
    status('Auto-filling address details...');

    let missing = [];
    const selectByName = (selectId, targetName, fieldName) => {
        if (!targetName) { missing.push(fieldName); return false; }
        const sel = $(selectId);
        const target = normalize(targetName);
        const options = Array.from(sel.options);
        const norm = o => normalize(o.dataset.name || o.textContent);

        let hit = options.find(o => o.value && norm(o) === target);
        if (!hit) hit = options.find(o => o.value && norm(o) === target.replace(/\s+city$/,''));
        if (!hit) hit = options.find(o => o.value && target === norm(o));
        if (!hit) hit = options.find(o => o.value && norm(o).startsWith(target + ' '));
        if (!hit) hit = options.find(o => o.value && norm(o).includes(target));

        if (hit) { sel.value = hit.value; return true; }
        missing.push(fieldName);
        return false;
    };

    await loadProvinces();
    const provMatched = data.province && selectByName('adProvince', data.province, 'Province');

    if (provMatched) {
        await loadCities($('adProvince').value);
        const cityMatched = data.city && selectByName('adCity', data.city, 'City/Municipality');

        if (cityMatched) {
            await loadBarangays($('adCity').value);
            if (data.barangay) {
                const targetNorm = normalize(data.barangay);
                const match = brgyData.find(n => normalize(n) === targetNorm)
                           || brgyData.find(n => normalize(n).includes(targetNorm))
                           || brgyData.find(n => targetNorm.includes(normalize(n)));
                if (match) {
                    $('adBarangay').value = match;
                } else {
                    $('adBarangay').value = data.barangay;
                    setBrgyStatus(`Note: "${data.barangay}" was auto-filled. If this is incorrect, change the City above.`, '');
                }
            } else {
                missing.push('Barangay');
            }
        } else {
            missing.push('City/Municipality');
            $('adCity').innerHTML = '<option value="">Select City/Municipality</option>';
            $('adCity').disabled = true;
            brgyData = [];
            $('adBarangay').value = '';
            $('adBarangay').disabled = true;
        }
    } else {
        missing.push('Province');
        $('adProvince').innerHTML = '<option value="">Select Province</option>';
        $('adCity').innerHTML = '<option value="">Select City/Municipality</option>';
        $('adCity').disabled = true;
        brgyData = [];
        $('adBarangay').value = '';
        $('adBarangay').disabled = true;
    }

    if(data.zip) $('adZip').value = data.zip;
    if(data.street && !$('adStreet').value.trim()) $('adStreet').value = data.street;

    $('adProvince').style.borderColor = '';
    $('adCity').style.borderColor = '';
    $('adBarangay').style.borderColor = '';

    if (missing.length > 0) {
        status('⚠️ Auto-fill incomplete. Please manually check: ' + [...new Set(missing)].join(', '));
        if (missing.includes('Province')) $('adProvince').style.borderColor = '#dc2626';
        if (missing.includes('City/Municipality')) $('adCity').style.borderColor = '#dc2626';
        if (missing.includes('Barangay')) $('adBarangay').style.borderColor = '#dc2626';
    } else {
        status('✓ Address auto-filled from map. Please verify.');
    }
}

async function reverse(lat,lng){
  const call=++seq;
  status('Looking up the selected pin...');
  try{
    const data=await request({action:'reverse_geocode',lat:String(lat),lng:String(lng)});
    if(call!==seq)return;
    if(!data.success){status(data.message||'Pin selected; enter address manually.');return;}
    if (data.accuracy_note) {
        setBrgyStatus('⚠ ' + data.accuracy_note, 'error');
    }
    
    // AUTOMATICALLY FILL ON MAP CLICK
    autoFillAddress(data);

  }catch(e){if(call===seq)status('Pin saved; address lookup unavailable. Enter the details manually.');}
}

function choosePin(lat,lng,{reverseLookup=true,zoom=16}={}){
  seq++;setPin(lat,lng,zoom);
  if(reverseLookup)reverse(lat,lng);
}

function initMap(){
  if(map)return;
  if(typeof L==='undefined'){status('Map unavailable; please enter address manually.');return;}
  map=L.map('adPinMap').setView([15.85,120.45],11);
  L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png',{maxZoom:19,attribution:'&copy; OpenStreetMap contributors'}).addTo(map);
  marker=L.marker([15.85,120.45],{draggable:true, opacity:0.45}).addTo(map);
  marker.on('dragend',()=>{const p=marker.getLatLng();choosePin(p.lat,p.lng);});
  map.on('click',e=>choosePin(e.latlng.lat,e.latlng.lng));
}

async function openForm(a=null){
  editing=a;seq++;$('adForm').reset();
  $('adId').value=a?.address_id||0;
  $('adLat').value=a?.address_lat??'';$('adLng').value=a?.address_lng??'';
  $('adModalTitle').textContent=a?'Edit Address':'Add New Address';

  if (!$('adLat').value) {
      $('adPinMap').style.borderColor = '#dc2626';
  } else {
      $('adPinMap').style.borderColor = '#e2e8f0';
  }

  $('adName').value = a?.recipient_name ?? '';
  $('adPhone').value = a?.mobile_number ?? '';
  $('adZip').value = a?.zip_code ?? '';
  $('adStreet').value = a?.house_street ?? '';
  $('adLandmark').value = a?.landmark ?? '';
  $('brgyDropdown').hidden = true;

  setBrgyStatus('Select a city to load barangays.');

  await loadProvinces();

  if(a && a.province) {
      const provSelect = $('adProvince');
      let found = false;
      for (let i = 0; i < provSelect.options.length; i++) {
          if (normalize(provSelect.options[i].textContent) === normalize(a.province)) {
              provSelect.value = provSelect.options[i].value;
              found = true;
              break;
          }
      }
      if (found) {
          await loadCities(provSelect.value);
          const citySelect = $('adCity');
          for (let i = 0; i < citySelect.options.length; i++) {
              if (normalize(citySelect.options[i].textContent) === normalize(a.city_municipality)) {
                  citySelect.value = citySelect.options[i].value;
                  break;
              }
          }
          if (citySelect.value) {
              await loadBarangays(citySelect.value, a.barangay);
          }
      }
  }

  const isDefault=String(a?.is_default)==='1';$('adDefault').checked=isDefault;$('adDefault').disabled=isDefault;
  setLabel(a?.label||'Home');$('adSearch').value='';$('adSearchResults').hidden=true;$('adSearchResults').replaceChildren();
  $('adAccuracy').hidden=true;gpsAccuracy=null;
  status('Search for your municipality and barangay, choose a result, or place the pin yourself.');$('adScroll').scrollTop=0;
  bootstrap.Modal.getOrCreateInstance(modal).show();
}

$('adAdd').addEventListener('click',()=>openForm());
document.querySelectorAll('.ad-edit').forEach(button=>button.addEventListener('click',()=>{try{openForm(JSON.parse(button.dataset.address));}catch(e){saltAlert('Could not load address.', 'Error', 'error');}}));

const editAddressId = new URLSearchParams(window.location.search).get('edit_address');
if (editAddressId && /^\d+$/.test(editAddressId)) {
    const editButton = Array.from(document.querySelectorAll('.ad-edit')).find(button => {
        try { return String(JSON.parse(button.dataset.address).address_id) === editAddressId; }
        catch (e) { return false; }
    });
    if (editButton) editButton.click();
}

document.querySelectorAll('#adLabels button').forEach(button=>button.addEventListener('click',()=>setLabel(button.dataset.value)));

modal.addEventListener('shown.bs.modal',()=>{
  initMap();
  if(map){
    const lat=Number(editing?.address_lat),lng=Number(editing?.address_lng);
    if(editing&&editing.address_lat!==null&&editing.address_lng!==null&&editing.address_lat!==''&&editing.address_lng!==''&&Number.isFinite(lat)&&Number.isFinite(lng)){
        setPin(lat,lng);
    } else {
        map.setView([15.85,120.45],11);
        marker.setLatLng([15.85,120.45]);
        marker.setOpacity(0.45);
    }
    requestAnimationFrame(()=>map.invalidateSize());
  }
});

modal.addEventListener('hidden.bs.modal',()=>{seq++;});

$('adGPS').addEventListener('click',()=>{
  const gpsButton=$('adGPS');
  const accuracyBox=$('adAccuracy');
  if(!window.isSecureContext && !['localhost','127.0.0.1','[::1]'].includes(location.hostname)){
    status('Your browser requires HTTPS (or localhost) for location.');
    return;
  }
  if(!navigator.geolocation){
    status('This browser does not support device location.');
    return;
  }
  gpsButton.disabled=true;
  accuracyBox.hidden=false;
  accuracyBox.textContent='Checking your current location...';
  status('Requesting device location...');

  let finished=false;
  const finish=()=>{finished=true;gpsButton.disabled=false;};

  const onSuccess=p=>{
    if(finished)return;
    finish();
    const lat=Number(p.coords.latitude),lng=Number(p.coords.longitude),accuracy=Number(p.coords.accuracy);
    if(!Number.isFinite(lat)||!Number.isFinite(lng)||Math.abs(lat)>90||Math.abs(lng)>180){
      status('The browser returned invalid coordinates.');
      return;
    }
    gpsAccuracy=accuracy;
    const trustworthy=Number.isFinite(accuracy)&&accuracy<=2000;
    const meters=Number.isFinite(accuracy)?Math.round(accuracy).toLocaleString()+' m':'unknown';

    accuracyBox.textContent='Device-reported accuracy: approximately '+meters+'.';

    if(map){map.setView([lat,lng],trustworthy?15:12);map.invalidateSize();}

    if(!trustworthy){
      status('Location detected, but not highly precise. Please drag the map pin to your exact house.');
      accuracyBox.textContent = 'Please drag the map pin to your exact house/street to ensure delivery accuracy.';
      accuracyBox.style.color = '#b45309';
    } else {
      accuracyBox.style.color = '#b45309';
    }

    choosePin(lat,lng,{zoom:trustworthy?15:12});
    status('Device coordinates selected. Confirm the pin before saving.');
  };

  const onError=e=>{
    if(finished)return;
    if(e.code===1){
      finish();
      accuracyBox.textContent='Location permission denied.';
      status('Allow Location for this site, then try again.');
      return;
    }
    status('Precise location unavailable. Trying network location...');
    navigator.geolocation.getCurrentPosition(onSuccess,secondError,{
      enableHighAccuracy:false,timeout:15000,maximumAge:60000
    });
  };

  const secondError=e=>{
    if(finished)return;
    finish();
    const detail=e.code===1?'Location permission blocked.'
      :e.code===2?'Cannot determine location. Check Windows Location Services.'
      :'Location timed out.';
    accuracyBox.textContent=detail;
    status(detail);
  };

  try{
    navigator.geolocation.getCurrentPosition(onSuccess,onError,{
      enableHighAccuracy:true,timeout:14000,maximumAge:0
    });
  }catch(e){
    finish();
    status('Browser location request failed.');
  }
});

$('adFind').addEventListener('click',async()=>{
  const query=$('adSearch').value.trim();
  if(query.length<4){status('Enter a barangay, municipality and province.');return;}

  const call=++seq;
  $('adSearchResults').hidden=true;
  status('Searching Philippine locations...');

  try{
    const data=await request({action:'search_locations',query});
    if(call!==seq)return;
    if(!data.success||!Array.isArray(data.results)||!data.results.length){
      status(data.message||'No matching locations.');
      return;
    }

    const box=$('adSearchResults');
    box.replaceChildren();
    data.results.forEach(item=>{
      if(!validPlace(item))return;
      const button=document.createElement('button');
      button.type='button';
      button.className='ad-result';
      button.textContent=item.display||formatDetails(item);

      button.addEventListener('click',()=>{
        box.hidden=true;
        choosePin(Number(item.lat),Number(item.lng),{reverseLookup:false});
        
        // AUTOMATICALLY FILL ON SEARCH SELECT
        autoFillAddress(item);

      });

      box.appendChild(button);
    });

    box.hidden=false;
    status('Choose the correct result.');
  }catch(e){
    if(call===seq)status('Search unavailable.');
  }
});

$('adSearch').addEventListener('keydown',e=>{if(e.key==='Enter'){e.preventDefault();$('adFind').click();}});

['adProvince', 'adCity', 'adBarangay', 'adStreet'].forEach(id => {
    $(id).addEventListener('change', () => { 
        $(id).style.borderColor = ''; 
    });
    $(id).addEventListener('input', () => { 
        $(id).style.borderColor = ''; 
    });
});

$('adForm').addEventListener('submit',e=>{
  const provName = getSelectedName('adProvince');
  const cityName = getSelectedName('adCity');
  const brgyName = $('adBarangay').value.trim();

  let missing = false;

  if(!provName) { $('adProvince').style.borderColor = '#dc2626'; missing = true; }
  if(!cityName) { $('adCity').style.borderColor = '#dc2626'; missing = true; }
  if(!brgyName) { $('adBarangay').style.borderColor = '#dc2626'; missing = true; }
  if(!$('adStreet').value.trim()) { $('adStreet').style.borderColor = '#dc2626'; missing = true; }

  if(missing){
      e.preventDefault();
      status('Complete the province, municipality, barangay and house/street fields.');
      return;
  }

  if(!$('adLat').value || !$('adLng').value) {
      e.preventDefault();
      if (typeof Swal !== 'undefined') {
          Swal.fire({
              icon: 'warning',
              title: 'Map Pin Required',
              text: 'Please click anywhere on the map or search your address to drop a pin before saving. This is needed to calculate accurate delivery fees.',
              confirmButtonColor: '#2B6F9F'
          });
      } else {
          alert('Please click on the map to drop a pin before saving.');
      }
      $('adPinMap').style.borderColor = '#dc2626';
      $('adPinMap').scrollIntoView({behavior: 'smooth', block: 'center'});
      return;
  }

  const form = $('adForm');
  ['province_hidden', 'city_hidden', 'brgy_hidden'].forEach(name => {
      const old = form.querySelector(`input[name="${name}"]`);
      if (old) old.remove();
  });

  const provHidden = document.createElement('input');
  provHidden.type = 'hidden';
  provHidden.name = 'province';
  provHidden.value = provName;
  form.appendChild(provHidden);

  const cityHidden = document.createElement('input');
  cityHidden.type = 'hidden';
  cityHidden.name = 'city_municipality';
  cityHidden.value = cityName;
  form.appendChild(cityHidden);

  const brgyHidden = document.createElement('input');
  brgyHidden.type = 'hidden';
  brgyHidden.name = 'barangay';
  brgyHidden.value = brgyName;
  form.appendChild(brgyHidden);

  $('adProvince').disabled = true;
  $('adCity').disabled = true;
  $('adBarangay').disabled = true;
});

if(modal.parentElement!==document.body)document.body.appendChild(modal);

})();
</script>

<?php include('../includes/footer.php'); ?>