<?php
include('../../includes/auth_check.php');
include('../../config/database.php');
include('../../includes/seller_check.php');

$base_url = "/saltfarm_system";

if (($_SESSION['role'] ?? '') !== 'user') {
    header('Location: ' . $base_url . '/auth/login.php');
    exit;
}

// SECURITY FIX: Enforce Seller Gate
requireApprovedSeller($conn, $base_url);

$user_id = (int)($_SESSION['user_id'] ?? 0);

function mfEscape($value) {
    return htmlspecialchars((string)($value ?? ''), ENT_QUOTES, 'UTF-8');
}

function mfNumber($number) {
    return rtrim(rtrim(number_format((float)$number, 2, '.', ','), '0'), '.');
}

function mfPhotoUrl($photo) {
    $photo = trim((string)$photo);
    if ($photo === '') return '';
    // Paths are stored either as uploads/farms/file.jpg or as a filename.
    $photo = str_replace('\\', '/', $photo);
    if (strpos($photo, 'uploads/farms/') === 0) {
        return '../../' . $photo;
    }
    if (strpos($photo, 'uploads/') === 0) {
        return '../../' . $photo;
    }
    return '../../uploads/farms/' . basename($photo);
}

$farmStmt = mysqli_prepare($conn, 'SELECT * FROM farms WHERE farmer_id = ? LIMIT 1');
if (!$farmStmt) {
    http_response_code(500);
    exit('Unable to load the farm profile.');
}
mysqli_stmt_bind_param($farmStmt, 'i', $user_id);
mysqli_stmt_execute($farmStmt);
$farmResult = mysqli_stmt_get_result($farmStmt);
$farm = $farmResult ? mysqli_fetch_assoc($farmResult) : null;
mysqli_stmt_close($farmStmt);

if (!$farm) {
    header('Location: create_farm.php');
    exit;
}

$farm_id = (int)$farm['farm_id'];
$stock = 0.0;
$stockStmt = mysqli_prepare($conn, 'SELECT COALESCE(SUM(current_stock), 0) AS total_stock FROM inventory WHERE farm_id = ?');
if ($stockStmt) {
    mysqli_stmt_bind_param($stockStmt, 'i', $farm_id);
    mysqli_stmt_execute($stockStmt);
    $stockResult = mysqli_stmt_get_result($stockStmt);
    if ($stockResult && ($stockRow = mysqli_fetch_assoc($stockResult))) {
        $stock = (float)$stockRow['total_stock'];
    }
    mysqli_stmt_close($stockStmt);
}

$price = 0.0;
$price_unit = '';
$priceStmt = mysqli_prepare($conn, 'SELECT price_per_unit, unit FROM pricing WHERE farm_id = ? ORDER BY updated_at DESC LIMIT 1');
if ($priceStmt) {
    mysqli_stmt_bind_param($priceStmt, 'i', $farm_id);
    mysqli_stmt_execute($priceStmt);
    $priceResult = mysqli_stmt_get_result($priceStmt);
    if ($priceResult && ($priceRow = mysqli_fetch_assoc($priceResult))) {
        $price = (float)($priceRow['price_per_unit'] ?? 0);
        $price_unit = (string)($priceRow['unit'] ?? '');
    }
    mysqli_stmt_close($priceStmt);
}

$is_available = strtolower(trim((string)($farm['availability_status'] ?? ''))) === 'available';
$has_price = $price > 0;
$has_stock = $stock > 0;
$can_order = $is_available && $has_price && $has_stock;
$photo_url = mfPhotoUrl($farm['farm_photo'] ?? '');
$farm_name = trim((string)($farm['farm_name'] ?? ''));
$location = trim((string)($farm['location'] ?? ''));
$contact = trim((string)($farm['contact_info'] ?? ''));
$description = trim((string)($farm['description'] ?? ''));

// Direct the seller to the first incomplete requirement.
$setup_url = !$is_available ? 'edit_farm.php' : (!$has_price ? 'pricing_options.php' : '../inventory/harvest.php');

include('../../includes/header.php');
?>

<!-- Add Phosphor Icons -->
<script src="https://unpkg.com/@phosphor-icons/web"></script>

<style>
/* =====================================================
   MY FARM | PREMIUM CLEAN DESIGN
   ===================================================== */
.mf-page {
    --mf-ink: #1e293b;
    --mf-muted: #64748b;
    --mf-border: #e2e8f0;
    --mf-blue: #2B6F9F;
    
    width: min(100%, 900px);
    max-width: 900px;
    margin: 8px auto 40px;
    display: grid;
    gap: 20px;
    font-family: 'Inter', -apple-system, BlinkMacSystemFont, sans-serif;
    color: var(--mf-ink);
}
.mf-page, .mf-page * { box-sizing: border-box; }

/* Header */
.mf-page .mf-head {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 16px;
    flex-wrap: wrap;
    padding: 0 4px;
}
.mf-page .mf-title {
    margin: 0;
    color: var(--mf-blue);
    font-family: 'Plus Jakarta Sans', sans-serif;
    font-size: 28px;
    font-weight: 800;
    letter-spacing: -.5px;
    line-height: 1.2;
}
.mf-page .mf-subtitle {
    margin: 6px 0 0;
    color: var(--mf-muted);
    font-size: 14px;
    font-weight: 500;
}
.mf-page .mf-actions { display: flex; align-items: center; flex-wrap: wrap; gap: 10px; }
.mf-page .mf-btn {
    display: inline-flex; align-items: center; justify-content: center; gap: 6px;
    height: 38px; padding: 0 16px;
    border: 1px solid var(--mf-border); border-radius: 8px;
    background: #fff; color: #475569; font-size: 13px; font-weight: 600;
    text-decoration: none; white-space: nowrap; transition: all 0.2s;
}
.mf-page .mf-btn i { font-size: 16px; }
.mf-page .mf-btn:hover { background: #f8fafc; color: #0f172a; border-color: #cbd5e1; }
.mf-page .mf-btn-primary { background: var(--mf-blue); color: #fff; border-color: var(--mf-blue); }
.mf-page .mf-btn-primary:hover { background: #1e567d; color: #fff; border-color: #1e567d; }

/* Cards */
.mf-page .mf-card {
    background: #fff;
    border: 1px solid var(--mf-border);
    border-radius: 16px;
    box-shadow: 0 4px 15px -3px rgba(0,0,0,0.03);
}

/* Alert */
.mf-page .mf-alert {
    display: flex;
    align-items: center;
    gap: 16px;
    padding: 16px 20px;
    background: #fefce8; /* Softer, pale yellow */
    border: 1px solid #fef08a; 
}
.mf-page .mf-alert-icon {
    display: flex; align-items: center; justify-content: center;
    width: 40px; height: 40px;
    border-radius: 50%; background: #fef9c3; color: #ca8a04; /* Muted amber */
    font-size: 20px; flex-shrink: 0;
}
.mf-page .mf-alert-text { flex: 1; min-width: 0; }
.mf-page .mf-alert-title { margin: 0 0 4px; font-size: 14px; font-weight: 700; color: #854d0e; }
.mf-page .mf-alert-desc { margin: 0; color: #a16207; font-size: 13px; font-weight: 500; line-height: 1.4; }
.mf-page .mf-alert .mf-btn { border-color: #fde047; color: #854d0e; background: #fff; }
.mf-page .mf-alert .mf-btn:hover { background: #fef9c3; }

/* Stat Grid */
.mf-page .mf-stats { display: grid; grid-template-columns: repeat(4, minmax(0,1fr)); gap: 16px; }
.mf-page .mf-stat { padding: 20px; display: flex; flex-direction: column; }
.mf-page .mf-stat-head { display: flex; align-items: center; gap: 8px; margin-bottom: 12px; color: var(--mf-muted); }
.mf-page .mf-stat-head i { font-size: 18px; }
.mf-page .mf-stat-label { font-size: 11px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.5px; }
.mf-page .mf-stat-value { margin: 0; font-family: 'Plus Jakarta Sans', sans-serif; font-size: 20px; font-weight: 800; color: #0f172a; line-height: 1.2; }
.mf-page .mf-stat-value.mf-blue { color: var(--mf-blue); }
.mf-page .mf-stat-value.mf-green { color: #059669; }
.mf-page .mf-stat-value.mf-orange { color: #ca8a04; } /* Muted amber instead of bright orange */
.mf-page .mf-stat-link { display: inline-flex; align-items: center; gap: 4px; margin-top: 10px; font-size: 12px; font-weight: 600; color: var(--mf-blue); text-decoration: none; }
.mf-page .mf-stat-link:hover { text-decoration: underline; }

/* Profile Section */
.mf-page .mf-profile { padding: 24px; }
.mf-page .mf-section-title { margin: 0 0 4px; font-family: 'Plus Jakarta Sans', sans-serif; font-size: 20px; font-weight: 800; color: var(--mf-blue); }
.mf-page .mf-section-caption { margin: 0 0 24px; color: var(--mf-muted); font-size: 13px; font-weight: 500; }
.mf-page .mf-profile-grid { display: grid; grid-template-columns: 320px minmax(0, 1fr); gap: 32px; align-items: start; }

/* Image */
.mf-page .mf-image { width: 100%; height: 240px; object-fit: cover; border-radius: 12px; background: #f1f5f9; display: block; }
.mf-page .mf-image-empty { width: 100%; height: 240px; display: grid; place-items: center; border-radius: 12px; background: #f8fafc; border: 2px dashed #cbd5e1; color: #94a3b8; font-size: 13px; font-weight: 500; }

/* Details */
.mf-page .mf-profile-name { margin: 0 0 8px; font-family: 'Plus Jakarta Sans', sans-serif; font-size: 24px; font-weight: 800; color: #0f172a; line-height: 1.2; }
.mf-page .mf-location { margin: 0 0 24px; color: var(--mf-muted); font-size: 14px; font-weight: 500; display: flex; align-items: flex-start; gap: 6px; line-height: 1.5; }
.mf-page .mf-location i { font-size: 16px; margin-top: 2px; flex-shrink: 0; }

.mf-page .mf-details { margin: 0; display: flex; flex-direction: column; gap: 16px; }
.mf-page .mf-detail { display: grid; grid-template-columns: 100px minmax(0,1fr); gap: 16px; }
.mf-page .mf-detail dt { color: var(--mf-muted); font-size: 11px; font-weight: 700; text-transform: uppercase; letter-spacing: 0.5px; padding-top: 2px; }
.mf-page .mf-detail dd { margin: 0; color: #1e293b; font-size: 14px; font-weight: 600; line-height: 1.5; white-space: pre-line; overflow-wrap: anywhere; }
.mf-page .mf-muted { color: #94a3b8; font-weight: 500; }

/* Responsive */
@media (max-width: 850px) {
    .mf-page .mf-stats { grid-template-columns: repeat(2, minmax(0,1fr)); }
    .mf-page .mf-profile-grid { grid-template-columns: 1fr; gap: 24px; }
    .mf-page .mf-image, .mf-page .mf-image-empty { height: 300px; }
}
@media (max-width: 550px) {
    .mf-page .mf-head { flex-direction: column; align-items: flex-start; }
    .mf-page .mf-actions { width: 100%; }
    .mf-page .mf-btn { flex: 1; }
    .mf-page .mf-stats { grid-template-columns: 1fr; }
    .mf-page .mf-alert { flex-direction: column; align-items: flex-start; }
    .mf-page .mf-alert .mf-btn { width: 100%; justify-content: center; margin-top: 8px; }
    .mf-page .mf-detail { grid-template-columns: 1fr; gap: 4px; }
}
</style>

<main class="mf-page">

    <header class="mf-head">
        <div>
            <h1 class="mf-title">My Farm</h1>
            <p class="mf-subtitle">Manage your farm details and selling status.</p>
        </div>
        <div class="mf-actions">
            <a href="../home.php" class="mf-btn"><i class="ph ph-arrow-left"></i> Back</a>
            <a href="edit_farm.php" class="mf-btn mf-btn-primary"><i class="ph ph-pencil-line"></i> Edit Farm</a>
        </div>
    </header>

    <?php if (!$can_order): ?>
    <section class="mf-card mf-alert" aria-labelledby="mfReadyTitle">
        <div class="mf-alert-icon">
            <i class="ph ph-warning"></i>
        </div>
        <div class="mf-alert-text">
            <h2 class="mf-alert-title" id="mfReadyTitle">Farm not ready for orders</h2>
            <p class="mf-alert-desc">
                <?php if (!$is_available): ?>Change your availability to Available to start receiving orders.
                <?php elseif (!$has_price && !$has_stock): ?>Set pricing and add stock before buyers can place orders.
                <?php elseif (!$has_price): ?>Set your price before buyers can place orders.
                <?php else: ?>Add stock before buyers can place orders.<?php endif; ?>
            </p>
        </div>
        <a class="mf-btn" href="<?= mfEscape($setup_url) ?>">Complete setup</a>
    </section>
    <?php endif; ?>

    <section class="mf-stats" aria-label="Farm selling status">
        <div class="mf-card mf-stat">
            <div class="mf-stat-head">
                <i class="ph ph-archive-box"></i>
                <span class="mf-stat-label">Stock</span>
            </div>
            <p class="mf-stat-value"><?= mfEscape(mfNumber($stock)) ?> <span style="font-size:14px; color:#64748b;">sacks</span></p>
            <?php if (!$has_stock): ?><a class="mf-stat-link" href="../inventory/harvest.php">Add stock &rarr;</a><?php endif; ?>
        </div>

        <div class="mf-card mf-stat">
            <div class="mf-stat-head">
                <i class="ph ph-receipt"></i>
                <span class="mf-stat-label">Price</span>
            </div>
            <p class="mf-stat-value"><?= $has_price ? '₱' . mfEscape(number_format($price, 2)) : 'Not set' ?></p>
            <?php if (!$has_price): ?><a class="mf-stat-link" href="pricing_options.php">Set pricing &rarr;</a><?php elseif ($price_unit !== ''): ?><p style="margin:4px 0 0; font-size:12px; color:#64748b;">per <?= mfEscape($price_unit) ?></p><?php endif; ?>
        </div>

        <div class="mf-card mf-stat">
            <div class="mf-stat-head">
                <i class="ph ph-storefront"></i>
                <span class="mf-stat-label">Availability</span>
            </div>
            <p class="mf-stat-value <?= $is_available ? 'mf-green' : 'mf-orange' ?>">
                <?= $is_available ? 'Available' : 'Unavailable' ?>
            </p>
            <?php if (!$is_available): ?><a class="mf-stat-link" href="edit_farm.php">Change status &rarr;</a><?php endif; ?>
        </div>

        <div class="mf-card mf-stat">
            <div class="mf-stat-head">
                <i class="ph ph-shopping-bag"></i>
                <span class="mf-stat-label">Ordering</span>
            </div>
            <p class="mf-stat-value <?= $can_order ? 'mf-blue' : 'mf-orange' ?>">
                <?= $can_order ? 'Ready' : 'Not ready' ?>
            </p>
        </div>
    </section>

    <section class="mf-card mf-profile" aria-labelledby="mfProfileHeading">
        <h2 class="mf-section-title" id="mfProfileHeading">Farm Profile</h2>
        <p class="mf-section-caption">Your public farm details visible to buyers.</p>
        
        <div class="mf-profile-grid">
            <div>
                <?php if ($photo_url): ?>
                    <img class="mf-image" src="<?= mfEscape($photo_url) ?>" alt="Photo of <?= mfEscape($farm_name) ?>">
                <?php else: ?>
                    <div class="mf-image-empty">
                        <i class="ph ph-image-square" style="font-size:32px; margin-bottom:8px;"></i>
                        No farm photo uploaded
                    </div>
                <?php endif; ?>
            </div>
            
            <div>
                <h3 class="mf-profile-name"><?= mfEscape($farm_name) ?></h3>
                <p class="mf-location">
                    <i class="ph ph-map-pin"></i>
                    <?= $location !== '' ? mfEscape($location) : 'No location provided' ?>
                </p>
                
                <dl class="mf-details">
                    <div class="mf-detail">
                        <dt>Contact</dt>
                        <dd><?= $contact !== '' ? mfEscape($contact) : '<span class="mf-muted">Not provided</span>' ?></dd>
                    </div>
                    <div class="mf-detail">
                        <dt>Description</dt>
                        <dd><?= $description !== '' ? mfEscape($description) : '<span class="mf-muted">Not provided</span>' ?></dd>
                    </div>
                </dl>
            </div>
        </div>
    </section>

</main>

<?php include('../../includes/footer.php'); ?>