<?php
include("../../includes/optional_auth.php");
include("../../config/database.php");

$farm_id = intval($_GET['farm_id'] ?? 0);

/* =========================================================
   FARM
========================================================= */
$farm_query = mysqli_query($conn, "
    SELECT
        farms.*,
        users.name AS farmer_name,
        COALESCE(stock_data.total_stock, 0) AS current_stock,
        pricing.price_per_unit,
        pricing.unit,
        pricing.kg_per_sack
    FROM farms
    INNER JOIN users
        ON farms.farmer_id = users.user_id
    LEFT JOIN (
        SELECT farm_id, SUM(current_stock) AS total_stock
        FROM inventory
        GROUP BY farm_id
    ) AS stock_data
        ON farms.farm_id = stock_data.farm_id
    LEFT JOIN pricing
        ON farms.farm_id = pricing.farm_id
    WHERE farms.farm_id = '$farm_id'
      AND farms.availability_status = 'available'
    LIMIT 1
");

$farm = $farm_query ? mysqli_fetch_assoc($farm_query) : null;

if (!function_exists('fv_formatNumber')) {
    function fv_formatNumber($number)
    {
        return rtrim(rtrim(number_format((float)$number, 2), '0'), '.');
    }
}

$stock = 0;
$price = 0;
$kg_per_sack = 50;
$price_per_kg = 0;
$reviews = [];
$reviewCount = 0;
$averageRating = 0;
$sacksSold = 0;
$galleryImages = [];

if ($farm) {
    $stock = floatval($farm['current_stock'] ?? 0);
    $price = floatval($farm['price_per_unit'] ?? 0);
    $kg_per_sack = floatval($farm['kg_per_sack'] ?? 50);
    if ($kg_per_sack <= 0) {
        $kg_per_sack = 50;
    }
    if ($price > 0) {
        $price_per_kg = round($price / $kg_per_sack, 2);
    }

    $seenPaths = [];
    $candidateFields = ['farm_photo', 'farm_photo_2', 'farm_photo2', 'farm_photo_3', 'farm_photo3'];
    foreach ($candidateFields as $field) {
        $raw = trim((string)($farm[$field] ?? ''));
        if ($raw !== '') {
            $full = '../../' . ltrim($raw, '/');
            if (!in_array($full, $seenPaths, true)) {
                $galleryImages[] = $full;
                $seenPaths[] = $full;
            }
        }
    }

    $soldResult = mysqli_query($conn, "
        SELECT COALESCE(SUM(CASE
            WHEN order_unit = 'kg' THEN COALESCE(quantity_kg, quantity) / 50
            ELSE quantity
        END), 0) AS sacks_sold
        FROM orders
        WHERE farm_id = '$farm_id' AND order_status = 'completed'
    ");
    if ($soldResult) {
        $soldRow = mysqli_fetch_assoc($soldResult);
        $sacksSold = (float)($soldRow['sacks_sold'] ?? 0);
    }

    $reviewsResult = mysqli_query($conn, "
        SELECT product_reviews.*, users.name AS reviewer_name
        FROM product_reviews
        INNER JOIN users ON product_reviews.buyer_id = users.user_id
        WHERE product_reviews.farm_id = '$farm_id'
        ORDER BY product_reviews.created_at DESC
    ");
    $ratingSum = 0;
    if ($reviewsResult) {
        while ($review = mysqli_fetch_assoc($reviewsResult)) {
            $reviews[] = $review;
            $ratingSum += intval($review['rating']);
        }
    }
    $reviewCount = count($reviews);
    if ($reviewCount > 0) {
        $averageRating = round($ratingSum / $reviewCount, 1);
    }
}

$previousFarm = null;
$nextFarm = null;
if ($farm) {
    $prevQuery = mysqli_query($conn, "SELECT farm_id, farm_name FROM farms WHERE availability_status = 'available' AND farm_id < {$farm_id} ORDER BY farm_id DESC LIMIT 1");
    $nextQuery = mysqli_query($conn, "SELECT farm_id, farm_name FROM farms WHERE availability_status = 'available' AND farm_id > {$farm_id} ORDER BY farm_id ASC LIMIT 1");
    if ($prevQuery) $previousFarm = mysqli_fetch_assoc($prevQuery);
    if ($nextQuery) $nextFarm = mysqli_fetch_assoc($nextQuery);
}

$buy_href = $is_guest
    ? '../../auth/login.php?form=login'
    : '../orders/place_order.php?farm_id=' . $farm_id;

$page_title = ($farm ? htmlspecialchars($farm['farm_name']) . ' | ' : '') . 'Salt Farm Marketplace';

if ($is_guest) {
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <title><?php echo $page_title; ?></title>
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <!-- Phosphor Icons for aesthetic, premium look -->
    <script src="https://unpkg.com/@phosphor-icons/web"></script>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@500;600;700;800&family=Inter:wght@400;500;600&display=swap" rel="stylesheet">
<?php } else {
    include("../../includes/header.php");
} ?>

<!-- Add Phosphor Icons for logged-in users too -->
<script src="https://unpkg.com/@phosphor-icons/web"></script>

<style>
/* =====================================================
   PREMIUM FARM VIEW DESIGN (COMPACT)
   ===================================================== */
.fv-page-wrapper {
    font-family: 'Inter', -apple-system, BlinkMacSystemFont, "Segoe UI", sans-serif;
    color: #0f172a;
    background: #f8fafc;
    min-height: 100vh;
}
.fv-page-wrapper.embedded {
    background: transparent;
    min-height: auto;
}

/* Guest Navbar */
.fv-navbar {
    display: flex;
    align-items: center;
    min-height: 72px;
    padding: 10px 32px;
    background: #fff;
    border-bottom: 1px solid #e2e8f0;
}
.fv-logo { display: flex; align-items: center; gap: 12px; text-decoration: none; }
.fv-logo img { width: 48px; height: 48px; object-fit: contain; }
.fv-logo-text strong { display: block; color: #0f172a; font-family: 'Plus Jakarta Sans', sans-serif; font-size: 18px; font-weight: 800; line-height: 1; }
.fv-logo-text span { display: block; font-size: 10px; color: #2B6F9F; letter-spacing: .12em; text-transform: uppercase; margin-top: 3px; font-weight: 700;}
.fv-nav-actions { margin-left: auto; display: flex; gap: 12px; }
.fv-nav-btn {
    display: inline-flex; align-items: center; justify-content: center;
    height: 40px; padding: 0 20px; border: 1px solid #e2e8f0; border-radius: 8px;
    background: #fff; color: #475569; text-decoration: none;
    font-size: 13px; font-weight: 600; transition: all 0.2s;
}
.fv-nav-btn:hover { background: #f1f5f9; color: #0f172a; }
.fv-nav-btn.primary { background: #0f172a; border-color: #0f172a; color: #fff; }
.fv-nav-btn.primary:hover { background: #1e293b; }

/* Container */
.fv-container {
    width: 100%;
    max-width: 1150px; 
    margin: 0 auto;
    padding: 24px 24px 60px;
}

/* =====================================================
   TOP NAVIGATION (BREADCRUMB & BACK BUTTON)
   ===================================================== */
.fv-page-head {
    display: flex; align-items: center; justify-content: space-between;
    margin-bottom: 24px; gap: 16px; flex-wrap: wrap;
}
.fv-breadcrumb {
    display: flex; align-items: center; gap: 10px;
    color: #64748b; font-size: 13.5px; font-weight: 500;
}
.fv-breadcrumb a { 
    color: #64748b; text-decoration: none; font-weight: 600;
    transition: color 0.2s; 
}
.fv-breadcrumb a:hover { color: #0f172a; }
.fv-breadcrumb .divider { color: #cbd5e1; font-size: 16px; }

/* Force Premium Blue on Current Page */
.fv-breadcrumb .current { 
    color: #2B6F9F !important; 
    font-weight: 700; 
    letter-spacing: -0.2px;
}

/* Floating Back Button */
.fv-back-btn {
    display: inline-flex; align-items: center; gap: 8px;
    height: 40px; padding: 0 20px; border-radius: 999px;
    background: #ffffff; border: 1px solid #e2e8f0; color: #475569;
    text-decoration: none; font-size: 13px; font-weight: 600;
    transition: all 0.2s cubic-bezier(0.4, 0, 0.2, 1); 
    box-shadow: 0 4px 10px rgba(0,0,0,0.03);
}
.fv-back-btn:hover { 
    background: #f8fafc; color: #0f172a; border-color: #cbd5e1; 
    box-shadow: 0 8px 16px rgba(0,0,0,0.06); transform: translateY(-2px);
}
.fv-back-btn i { font-size: 16px; }

/* =====================================================
   MAIN PRODUCT CARD (Stretch columns to fix empty space)
   ===================================================== */
.fv-product-card {
    background: #ffffff;
    border-radius: 20px;
    box-shadow: 0 20px 40px -15px rgba(0,0,0,0.05);
    display: grid;
    grid-template-columns: 1.1fr 0.9fr;
    gap: 32px; 
    padding: 32px; 
    margin-bottom: 24px;
    position: relative;
    align-items: stretch; 
}

/* Image Gallery */
.fv-gallery { display: flex; flex-direction: column; gap: 16px; height: 100%; }
.fv-photo-stage {
    position: relative; width: 100%; height: 100%; min-height: 380px;
    background: #f1f5f9; border-radius: 12px; overflow: hidden;
}
.fv-main-media { width: 100%; height: 100%; object-fit: cover; display: block; }
.fv-empty-media { width: 100%; height: 100%; display: flex; align-items: center; justify-content: center; color: #94a3b8; font-size: 14px; font-weight: 500; }

/* Glassmorphism Navigation Arrows */
.fv-img-nav {
    position: absolute; top: 50%; transform: translateY(-50%);
    width: 42px; height: 42px;
    background: rgba(255, 255, 255, 0.85); backdrop-filter: blur(8px);
    border: 1px solid rgba(255, 255, 255, 0.4);
    border-radius: 50%; display: flex; align-items: center; justify-content: center;
    color: #0f172a; text-decoration: none; font-size: 22px;
    transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1); z-index: 10;
    box-shadow: 0 8px 24px rgba(0,0,0,0.08);
}
.fv-img-nav:hover { background: #ffffff; transform: translateY(-50%) scale(1.08); color: #2B6F9F; box-shadow: 0 12px 30px rgba(0,0,0,0.12); }
.fv-img-nav.left { left: 12px; }
.fv-img-nav.right { right: 12px; }
.fv-img-nav.disabled { opacity: 0.5; cursor: not-allowed; pointer-events: none; background: rgba(255,255,255,0.5); box-shadow: none; }

.fv-slide-index {
    position: absolute; bottom: 12px; right: 12px;
    background: rgba(15, 23, 42, 0.6); backdrop-filter: blur(4px);
    color: #fff; padding: 4px 12px; border-radius: 999px;
    font-size: 11px; font-weight: 600; letter-spacing: 0.5px; z-index: 10;
}

.fv-thumbs { display: flex; gap: 10px; flex-wrap: wrap; }
.fv-thumb {
    width: 70px; height: 70px; padding: 0; border: 2px solid transparent;
    border-radius: 10px; background: #f1f5f9; overflow: hidden; cursor: pointer;
    transition: all 0.2s; opacity: 0.7;
}
.fv-thumb img { width: 100%; height: 100%; object-fit: cover; }
.fv-thumb.active { border-color: #0f172a; opacity: 1; box-shadow: 0 4px 10px rgba(0,0,0,0.1); }
.fv-thumb:hover { opacity: 1; }

/* Info Panel */
.fv-info { display: flex; flex-direction: column; }
.fv-type {
    display: inline-flex; align-self: flex-start;
    background: #f8fafc; color: #64748b; border: 1px solid #e2e8f0;
    font-size: 10.5px; font-weight: 700; text-transform: uppercase;
    letter-spacing: 1px; padding: 6px 12px; border-radius: 999px;
    margin-bottom: 16px;
}

/* Title changed to premium blue */
.fv-title {
    font-family: 'Plus Jakarta Sans', sans-serif;
    font-size: 32px; 
    font-weight: 800; 
    color: #2B6F9F; /* Changed to Blue */
    line-height: 1.2; 
    margin: 0 0 16px 0; 
    letter-spacing: -0.8px;
}

.fv-meta {
    display: flex; align-items: flex-start; gap: 8px;
    color: #64748b; font-size: 13.5px; font-weight: 500;
    margin-bottom: 12px; line-height: 1.5;
}
.fv-meta i { color: #94a3b8; font-size: 18px; margin-top: 1px; }

.fv-stats-line {
    display: flex; align-items: center; flex-wrap: wrap; gap: 12px;
    padding: 16px 0; border-top: 1px solid #f1f5f9; border-bottom: 1px solid #f1f5f9;
    margin: 16px 0; color: #64748b; font-size: 13.5px; font-weight: 500;
}
.fv-stars { color: #f59e0b; display: flex; gap: 2px; font-size: 15px; }
.fv-stats-line strong { color: #0f172a; font-weight: 700; }
.fv-stats-divider { color: #e2e8f0; }

/* =====================================================
   PREMIUM BUY PANEL (COMPACT)
   ===================================================== */
.fv-buy-panel {
    background: linear-gradient(180deg, #ffffff 0%, #f8fafc 100%);
    border: 1px solid #e2e8f0;
    border-radius: 16px;
    padding: 20px; 
    margin-top: auto;
    box-shadow: 0 10px 25px -5px rgba(0,0,0,0.03);
    position: relative;
    display: flex;
    flex-direction: column;
}
.fv-price-label { 
    font-size: 11px; color: #64748b; font-weight: 700; 
    text-transform: uppercase; letter-spacing: 1.5px; margin-bottom: 6px; 
}
.fv-price-main {
    font-family: 'Plus Jakarta Sans', sans-serif;
    font-size: 36px; 
    font-weight: 800; color: #0f172a; line-height: 1;
    display: flex; align-items: baseline; gap: 4px; margin-bottom: 6px;
}
.fv-price-main .currency {
    font-size: 18px; color: #64748b; font-weight: 600; letter-spacing: 0;
    margin-right: 2px;
}
.fv-price-main .unit { 
    font-size: 14px; color: #94a3b8; font-weight: 600; letter-spacing: 0; margin-left: 4px;
}
.fv-price-sub { font-size: 12.5px; color: #64748b; font-weight: 500; margin-bottom: 16px; }

/* Elegant Muted Green Badge */
.fv-stock-badge {
    display: inline-flex; align-items: center; gap: 6px;
    background: #f2f8f5; color: #1b5e3d; border: 1px solid #d1e6da;
    padding: 6px 14px; border-radius: 8px; font-size: 12px; font-weight: 600;
    margin-bottom: 20px; letter-spacing: 0.3px; align-self: flex-start;
}
.fv-stock-badge i { font-size: 16px; }
.fv-stock-badge.out { 
    background: #fdf3f3; color: #9b2c2c; border-color: #f2d3d3;
}

/* Elegant Centered Button (Not full width) */
.fv-buy-btn {
    display: inline-flex; align-items: center; justify-content: center; gap: 8px;
    width: 100%; max-width: 260px; height: 44px; 
    border-radius: 10px; margin: 0 auto;
    background: #0f172a; color: #fff; text-decoration: none;
    font-size: 15px; font-weight: 600; border: none; cursor: pointer;
    transition: all 0.2s; box-shadow: 0 4px 12px rgba(15, 23, 42, 0.15);
}
.fv-buy-btn i { font-size: 18px; }
.fv-buy-btn:hover { background: #1e293b; color: #fff; transform: translateY(-2px); box-shadow: 0 8px 20px rgba(15, 23, 42, 0.25); }

/* Intentional Dashed Disabled Button */
.fv-buy-btn.disabled { 
    background: #f8fafc; 
    color: #94a3b8; 
    cursor: not-allowed; 
    transform: none; 
    box-shadow: none; 
    font-weight: 500;
    border: 1.5px dashed #cbd5e1;
}

/* Lower Grid (About & Info) */
.fv-grid-lower { display: grid; grid-template-columns: 1fr 1fr; gap: 20px; margin-bottom: 24px; }
.fv-section-card {
    background: #ffffff; border-radius: 16px;
    padding: 24px; box-shadow: 0 12px 30px -10px rgba(0,0,0,0.03);
}

/* Section Titles changed to premium blue */
.fv-section-title {
    font-family: 'Plus Jakarta Sans', sans-serif;
    font-size: 18px; 
    font-weight: 800; 
    color: #2B6F9F; /* Changed to Blue */
    margin: 0 0 20px 0; 
    display: flex; 
    align-items: center; 
    gap: 10px;
}
.fv-section-title i { color: #2B6F9F; font-size: 22px; }
.fv-section-card p { font-size: 14px; color: #475569; line-height: 1.6; margin: 0; }

.fv-info-list { display: flex; flex-direction: column; gap: 16px; }
.fv-info-item { display: flex; align-items: flex-start; gap: 14px; font-size: 13.5px; color: #334155; }
.fv-info-item > i { color: #94a3b8; font-size: 22px; margin-top: 0; width: 28px; text-align: center; }
.fv-info-item strong { display: block; font-size: 11px; color: #64748b; text-transform: uppercase; letter-spacing: 1px; margin-bottom: 2px; font-weight: 700; }
.fv-info-item span { font-weight: 500; line-height: 1.5; }

/* =====================================================
   PREMIUM REVIEWS SECTION
   ===================================================== */
.fv-reviews-card { 
    background: #ffffff; border-radius: 16px; padding: 24px; 
    box-shadow: 0 12px 30px -10px rgba(0,0,0,0.03); 
}
.fv-review { 
    padding: 20px; 
    background: #f8fafc; 
    border: 1px solid #f1f5f9; 
    border-radius: 12px; 
    margin-bottom: 12px; 
}
.fv-review:last-child { margin-bottom: 0; }

/* Fixed Date Layout */
.fv-review-head { 
    display: flex; align-items: center; gap: 8px; margin-bottom: 8px; 
}
.fv-review-name { font-size: 14.5px; font-weight: 700; color: #0f172a; }
.fv-review-date { 
    font-size: 12.5px; color: #94a3b8; font-weight: 500; 
    display: flex; align-items: center; gap: 8px;
}
.fv-review-date::before { 
    content: "•"; color: #cbd5e1; font-size: 14px; 
}

.fv-review-stars { color: #f59e0b; font-size: 14px; display: flex; gap: 2px; margin-bottom: 10px; }
.fv-review-comment { 
    font-size: 14px; color: #475569; line-height: 1.6; margin: 0; 
    background: #ffffff; padding: 12px 16px; border-radius: 8px;
    border: 1px solid #e2e8f0; box-shadow: 0 2px 4px rgba(0,0,0,0.02);
}

/* Not Found */
.fv-not-found { text-align: center; padding: 60px 20px; background: #fff; border-radius: 16px; box-shadow: 0 12px 30px -10px rgba(0,0,0,0.03); }
.fv-not-found i { font-size: 48px; color: #cbd5e1; margin-bottom: 20px; }
.fv-not-found p { font-size: 16px; color: #64748b; margin-bottom: 24px; font-weight: 500; }

/* Responsive */
@media (max-width: 960px) {
    .fv-product-card { grid-template-columns: 1fr; padding: 24px; gap: 24px; }
    .fv-grid-lower { grid-template-columns: 1fr; }
    .fv-buy-panel { margin-top: 24px; }
    .fv-photo-stage { min-height: auto; aspect-ratio: 3/2; height: auto; }
}
@media (max-width: 640px) {
    .fv-page-head { flex-direction: column; align-items: flex-start; }
    .fv-back-btn { width: 100%; justify-content: center; }
    .fv-title { font-size: 28px; }
    .fv-product-card { padding: 16px; border-radius: 16px; }
    .fv-photo-stage { aspect-ratio: 1/1; }
    .fv-buy-panel { padding: 20px; }
    .fv-price-main { font-size: 34px; }
    .fv-buy-btn { max-width: 100%; }
    .fv-review { padding: 16px; }
}
</style>

<div class="fv-page-wrapper <?php echo $is_guest ? '' : 'embedded'; ?>">

<?php if ($is_guest) { ?>
<nav class="fv-navbar">
    <a href="browse_farms.php" class="fv-logo">
        <img src="../../assets/css/img/logoo.png" alt="Salt Farm">
        <div class="fv-logo-text"><strong>Salt Farm</strong><span>Marketplace</span></div>
    </a>
    <div class="fv-nav-actions">
        <a href="../../auth/login.php?form=login" class="fv-nav-btn">Log In</a>
        <a href="../../auth/login.php?form=register" class="fv-nav-btn primary">Sign Up</a>
    </div>
</nav>
<?php } ?>

<div class="fv-container">
    <!-- Breadcrumb & Back Button -->
    <div class="fv-page-head">
        <div class="fv-breadcrumb">
            <i class="ph-fill ph-house-line" style="font-size:16px;"></i>
            <a href="browse_farms.php">Browse Farms</a>
            <span class="divider">/</span>
            <span class="current"><?php echo $farm ? htmlspecialchars($farm['farm_name']) : 'Not Found'; ?></span>
        </div>
        <a href="browse_farms.php" class="fv-back-btn">
            <i class="ph ph-arrow-left"></i> Back to Farms
        </a>
    </div>

    <?php if (!$farm) { ?>
        <div class="fv-not-found">
            <i class="ph ph-storefront"></i>
            <p>This farm isn't available right now.</p>
            <a href="browse_farms.php" class="fv-buy-btn" style="display:inline-flex; width:auto; padding:0 32px;">Back to Browse</a>
        </div>
    <?php } else {
        $galleryCount = max(1, count($galleryImages));
    ?>
        <!-- Main Product Layout -->
        <div class="fv-product-card">
            
            <!-- Left: Gallery -->
            <div class="fv-gallery">
                <div class="fv-photo-stage">
                    
                    <!-- Overlaid Previous / Next Arrows -->
                    <?php if ($previousFarm) { ?>
                        <a href="farm_view.php?farm_id=<?php echo (int)$previousFarm['farm_id']; ?>" class="fv-img-nav left" title="Previous Farm: <?php echo htmlspecialchars($previousFarm['farm_name']); ?>">
                            <i class="ph ph-caret-left"></i>
                        </a>
                    <?php } else { ?>
                        <span class="fv-img-nav left disabled" aria-hidden="true">
                            <i class="ph ph-caret-left"></i>
                        </span>
                    <?php } ?>

                    <?php if ($nextFarm) { ?>
                        <a href="farm_view.php?farm_id=<?php echo (int)$nextFarm['farm_id']; ?>" class="fv-img-nav right" title="Next Farm: <?php echo htmlspecialchars($nextFarm['farm_name']); ?>">
                            <i class="ph ph-caret-right"></i>
                        </a>
                    <?php } else { ?>
                        <span class="fv-img-nav right disabled" aria-hidden="true">
                            <i class="ph ph-caret-right"></i>
                        </span>
                    <?php } ?>

                    <?php if (!empty($galleryImages)) { ?>
                        <img src="<?php echo htmlspecialchars($galleryImages[0]); ?>" alt="<?php echo htmlspecialchars($farm['farm_name']); ?>" class="fv-main-media" id="fvMainMedia">
                    <?php } else { ?>
                        <div class="fv-empty-media" id="fvMainMedia"><i class="ph ph-image" style="font-size:32px; margin-right:12px;"></i> No farm photo</div>
                    <?php } ?>
                    
                    <div class="fv-slide-index"><span id="fvSlideIndex">1</span> / <?php echo $galleryCount; ?></div>
                </div>

                <?php if (count($galleryImages) > 1) { ?>
                    <div class="fv-thumbs" id="fvThumbs">
                        <?php foreach ($galleryImages as $index => $imgPath) { ?>
                            <button type="button" class="fv-thumb<?php echo $index === 0 ? ' active' : ''; ?>" data-image="<?php echo htmlspecialchars($imgPath, ENT_QUOTES); ?>" data-index="<?php echo $index + 1; ?>">
                                <img src="<?php echo htmlspecialchars($imgPath); ?>" alt="Thumbnail <?php echo $index + 1; ?>">
                            </button>
                        <?php } ?>
                    </div>
                <?php } ?>
            </div>

            <!-- Right: Info & Buy -->
            <div class="fv-info">
                <div class="fv-type"><?php $saltTypeDisplay = trim((string)($farm['salt_type'] ?? '')); echo $saltTypeDisplay !== ''? htmlspecialchars($saltTypeDisplay, ENT_QUOTES, 'UTF-8'): 'Salt Farm';?></div>

                <h1 class="fv-title"><?php echo htmlspecialchars($farm['farm_name']); ?></h1>
                
                <div class="fv-meta">
                    <i class="ph-fill ph-map-pin"></i>
                    <span><?php echo htmlspecialchars($farm['location'] ?? ''); ?></span>
                </div>
                
                <div class="fv-meta">
                    <i class="ph ph-storefront"></i>
                    <span>Seller: <?php echo htmlspecialchars($farm['farmer_name'] ?? ''); ?></span>
                </div>

                <div class="fv-stats-line">
                    <?php if ($reviewCount > 0) { ?>
                        <div class="fv-stars">
                            <?php for ($s = 1; $s <= 5; $s++) { ?>
                                <i class="ph-fill ph-star"></i>
                            <?php } ?>
                        </div>
                        <strong><?php echo $averageRating; ?></strong>
                        <span>(<?php echo $reviewCount; ?> review<?php echo $reviewCount === 1 ? '' : 's'; ?>)</span>
                        <span class="fv-stats-divider">|</span>
                    <?php } else { ?>
                        <span>No reviews yet</span>
                        <span class="fv-stats-divider">|</span>
                    <?php } ?>
                    <strong><?php echo fv_formatNumber($sacksSold); ?> <?php echo $sacksSold == 1.0 ? 'sack' : 'sacks'; ?> sold</strong>
                </div>

                <!-- Price & Action -->
                <div class="fv-buy-panel">
                    <?php if ($price > 0) { ?>
                        <div class="fv-price-label">PRICE PER SACK</div>
                        <div class="fv-price-main">
                            <span class="currency">₱</span><?php echo number_format($price, 2); ?><span class="unit">/ sack</span>
                        </div>
                        <?php if ($price_per_kg > 0) { ?>
                            <div class="fv-price-sub">₱<?php echo number_format($price_per_kg, 2); ?> / kg also available</div>
                        <?php } ?>
                    <?php } else { ?>
                        <div class="fv-price-label">PRICING</div>
                        <div class="fv-price-main" style="color:#94a3b8; font-size:28px;">Price not set</div>
                    <?php } ?>

                    <?php if ($stock > 0) { ?>
                        <div class="fv-stock-badge"><i class="ph-seal-check"></i> <?php echo fv_formatNumber($stock); ?> sacks in stock</div>
                    <?php } else { ?>
                        <div class="fv-stock-badge out"><i class="ph-x-circle"></i> Out of stock</div>
                    <?php } ?>

                    <div style="display: flex; gap: 10px; margin-top: 8px; width: 100%;">
                        <?php if (!$is_guest && $stock > 0 && $price > 0) { ?>
                            <a href="<?php echo htmlspecialchars($buy_href); ?>" class="fv-buy-btn" style="flex: 1;">
                                <i class="ph ph-shopping-bag"></i> Buy Now
                            </a>
                            <a href="../messages.php?user_id=<?php echo $farm['farmer_id']; ?>" class="fv-buy-btn" style="flex: 1; background: #ffffff; color: #0f172a; border: 1px solid #cbd5e1; box-shadow: none;">
                                <i class="ph ph-chat-circle-dots"></i> Message Seller
                            </a>
                        <?php } elseif ($is_guest && $stock > 0 && $price > 0) { ?>
                            <a href="<?php echo htmlspecialchars($buy_href); ?>" class="fv-buy-btn" style="flex: 1;" onclick="return saltConfirmLink(event, this);">
                                <i class="ph ph-sign-in"></i> Log in to Order
                            </a>
                            <a href="../../auth/login.php?form=login" class="fv-buy-btn" style="flex: 1; background: #ffffff; color: #0f172a; border: 1px solid #cbd5e1; box-shadow: none;">
                                <i class="ph ph-chat-circle-dots"></i> Message Seller
                            </a>
                        <?php } else { ?>
                            <button class="fv-buy-btn disabled" disabled style="flex: 1;">Not Available</button>
                        <?php } ?>
                    </div>
                </div>
            </div>
        </div>

        <!-- Lower Grid: About & Info -->
        <div class="fv-grid-lower">
            <div class="fv-section-card">
                <h2 class="fv-section-title"><i class="ph ph-info"></i> About the Farm</h2>
                <p><?php echo !empty($farm['description']) ? nl2br(htmlspecialchars($farm['description'])) : 'No description provided by the seller.'; ?></p>
            </div>
            
            <div class="fv-section-card">
                <h2 class="fv-section-title"><i class="ph ph-clipboard-text"></i> Farm Information</h2>
                <div class="fv-info-list">
                    <div class="fv-info-item">
                        <i class="ph-fill ph-map-pin"></i>
                        <div>
                            <strong>Location</strong>
                            <span><?php echo htmlspecialchars($farm['location'] ?? ''); ?></span>
                        </div>
                    </div>
                    <div class="fv-info-item">
                        <i class="ph ph-user-circle"></i>
                        <div>
                            <strong>Seller</strong>
                            <span><?php echo htmlspecialchars($farm['farmer_name'] ?? ''); ?></span>
                        </div>
                    </div>
                    <?php if (!empty($farm['contact_info'])) { ?>
                        <div class="fv-info-item">
                            <i class="ph-fill ph-phone-call"></i>
                            <div>
                                <strong>Contact</strong>
                                <span><?php echo htmlspecialchars($farm['contact_info']); ?></span>
                            </div>
                        </div>
                    <?php } ?>
                </div>
            </div>
        </div>

        <!-- Reviews -->
        <?php if ($reviewCount > 0) { ?>
            <div class="fv-reviews-card">
                <h2 class="fv-section-title" style="margin-bottom:20px;"><i class="ph ph-star-half"></i> Customer Reviews (<?php echo $reviewCount; ?>)</h2>
                <?php foreach ($reviews as $rev) { ?>
                    <div class="fv-review">
                        <div class="fv-review-head">
                            <span class="fv-review-name"><?php echo htmlspecialchars($rev['reviewer_name']); ?></span>
                            <span class="fv-review-date"><?php echo date("M d, Y", strtotime($rev['created_at'])); ?></span>
                        </div>
                        <div class="fv-review-stars">
                            <?php for ($s = 1; $s <= 5; $s++) { ?>
                                <i class="<?php echo $s <= intval($rev['rating']) ? 'ph-fill ph-star' : 'ph ph-star'; ?>"></i>
                            <?php } ?>
                        </div>
                        <?php if (!empty($rev['comment'])) { ?>
                            <p class="fv-review-comment"><?php echo nl2br(htmlspecialchars($rev['comment'])); ?></p>
                        <?php } ?>
                    </div>
                <?php } ?>
            </div>
        <?php } ?>

    <?php } ?>
</div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const thumbs = document.querySelectorAll('.fv-thumb');
    const mainMedia = document.getElementById('fvMainMedia');
    const slideIndex = document.getElementById('fvSlideIndex');

    thumbs.forEach(function (thumb) {
        thumb.addEventListener('click', function () {
            const image = this.getAttribute('data-image');
            const index = this.getAttribute('data-index') || '1';
            if (mainMedia && mainMedia.tagName === 'IMG') {
                mainMedia.src = image;
            }
            if (slideIndex) {
                slideIndex.textContent = index;
            }
            thumbs.forEach(function (item) { item.classList.remove('active'); });
            this.classList.add('active');
        });
    });
});
</script>


<?php if ($is_guest) { ?>

<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>

<script>
function saltConfirmLink(event, link) {
    event.preventDefault();

    Swal.fire({
        title: 'Login Required',
        text: 'Please log in first to place an order.',
        icon: 'question',
        showCancelButton: true,
        confirmButtonText: 'Go to Login',
        cancelButtonText: 'Cancel',
        confirmButtonColor: '#0b3c5d',
        cancelButtonColor: '#64748b',
        backdrop: 'rgba(0, 0, 0, 0.12)'
    }).then(function(result) {
        if (result.isConfirmed) {
            window.location.href = link.href;
        }
    });

    return false;
}
</script>

</body>
</html>
<?php } else { include("../../includes/footer.php"); } ?>
