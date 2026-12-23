<?php
/* =========================================================
   SALT FARM MARKETPLACE — CLEAN EDITORIAL STOREFRONT
========================================================= */

$sf_show_navbar = $sf_show_navbar ?? true;
$sf_mode = $sf_mode ?? 'guest';
$sf_prefix = $sf_prefix ?? '../../';
$sf_product_href_prefix = $sf_product_href_prefix ?? 'farm_view.php?farm_id=';

if (!function_exists('sf_formatNumber')) {
    function sf_formatNumber($number) {
        return rtrim(rtrim(number_format((float) $number, 2), '0'), '.');
    }
}

$sf_farms = mysqli_query($conn, "
    SELECT farms.*, users.name AS farmer_name,
        COALESCE(farm_stock.total_stock, 0) AS current_stock,
        pricing.price_per_unit, pricing.unit,
        COALESCE(review_stats.review_count, 0) AS review_count,
        COALESCE(review_stats.average_rating, 0) AS average_rating,
        COALESCE(sales_stats.sacks_sold, 0) AS sacks_sold
    FROM farms
    INNER JOIN users ON farms.farmer_id = users.user_id
    LEFT JOIN (SELECT farm_id, SUM(current_stock) AS total_stock FROM inventory GROUP BY farm_id) AS farm_stock ON farms.farm_id = farm_stock.farm_id
    LEFT JOIN pricing ON farms.farm_id = pricing.farm_id
    LEFT JOIN (SELECT farm_id, COUNT(*) AS review_count, ROUND(AVG(rating), 1) AS average_rating FROM product_reviews WHERE rating BETWEEN 1 AND 5 GROUP BY farm_id) AS review_stats ON review_stats.farm_id = farms.farm_id
    LEFT JOIN (SELECT farm_id, SUM(quantity) AS sacks_sold FROM orders WHERE order_status = 'completed' GROUP BY farm_id) AS sales_stats ON sales_stats.farm_id = farms.farm_id
    WHERE farms.availability_status = 'available'
    ORDER BY farms.created_at DESC
");

$sf_cards = [];
if ($sf_farms) {
    while ($sf_farm = mysqli_fetch_assoc($sf_farms)) {
        $sf_farm['current_stock_sacks'] = (float) ($sf_farm['current_stock'] ?? 0);
        $sf_farm['photo_path'] = !empty($sf_farm['farm_photo']) ? $sf_prefix . ltrim($sf_farm['farm_photo'], '/') : '';
        $sf_cards[] = $sf_farm;
    }
}

$sf_farm_count  = count($sf_cards);
$sf_total_stock = array_sum(array_column($sf_cards, 'current_stock_sacks'));

/* optional hooks (login.php passes goToAuth() / goToRegister() so the page slides instead of reloading) */
$sf_login_onclick    = $sf_login_onclick    ?? null;
$sf_register_onclick = $sf_register_onclick ?? null;
?>

<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&family=Inter:wght@400;500;600&family=Playfair+Display:ital,wght@0,400;0,600;0,700;1,400;1,600&display=swap" rel="stylesheet">
<script src="https://unpkg.com/@phosphor-icons/web"></script>

<style>
/* =========================================================
   SCROLLBARS HIDDEN
   ========================================================= */
html, body, .zst-scroll, .zst-wrap {
    scrollbar-width: none;
    -ms-overflow-style: none;
}
html::-webkit-scrollbar,
body::-webkit-scrollbar,
.zst-scroll::-webkit-scrollbar,
.zst-wrap::-webkit-scrollbar {
    display: none;
}

/* =========================================================
   SALT FARM STOREFRONT : clean, same look as the login page
   ========================================================= */
:root {
    --primary-blue: #2B6F9F;
    --primary-hover: #235E87;
    --bg-page: #F5F8FB;
    --text-dark: #12354F;
    --text-muted: #5F7F96;
    --border-light: #E3EBF2;
    --white: #ffffff;
}

.zst-wrap {
    background: var(--bg-page);
    font-family: 'Inter', sans-serif;
    color: var(--text-dark);
    overflow-x: hidden;
    min-height: 100vh;
    display: flex;
    flex-direction: column;
}
h1, h2, h3, h4, h5, h6, .brand-font {
    font-family: 'Plus Jakarta Sans', sans-serif;
}

/* ---------- NAVBAR ---------- */
.sf-navbar {
    background: rgba(255, 255, 255, 0.88);
    -webkit-backdrop-filter: blur(12px);
    backdrop-filter: blur(12px);
    padding: 14px 40px;
    display: flex;
    align-items: center;
    justify-content: space-between;
    position: sticky;
    top: 0;
    z-index: 100;
    border-bottom: 1px solid rgba(43, 111, 159, 0.10);
}
.sf-nav-logo { display: flex; align-items: center; gap: 12px; text-decoration: none; }
.sf-nav-logo img { height: 44px; }
.sf-nav-logo-text { display: flex; flex-direction: column; line-height: 1.1; }
.sf-nav-logo-text strong { font-size: 20px; font-weight: 800; color: var(--text-dark); letter-spacing: -0.02em; }
.sf-nav-logo-text span { font-size: 10.5px; font-weight: 700; color: var(--primary-blue); letter-spacing: 0.16em; text-transform: uppercase; }

.sf-nav-actions { display: flex; gap: 10px; align-items: center; }
.sf-nav-btn {
    padding: 10px 24px;
    border-radius: 99px;
    font-size: 13px;
    font-weight: 600;
    text-decoration: none;
    transition: all 0.2s ease;
}
.sf-nav-btn.outline { border: 1px solid #D5E1EB; color: var(--text-dark); background: var(--white); }
.sf-nav-btn.outline:hover { border-color: var(--primary-blue); color: var(--primary-blue); }
.sf-nav-btn.solid { background: var(--primary-blue); color: #fff; border: 1px solid var(--primary-blue); box-shadow: 0 6px 14px rgba(43, 111, 159, 0.22); }
.sf-nav-btn.solid:hover { background: var(--primary-hover); border-color: var(--primary-hover); }

/* ---------- HERO ---------- */
.sf-hero {
    position: relative;
    background: linear-gradient(180deg, #FFFFFF 0%, #F3F7FB 100%);
    min-height: 85vh;
    display: flex;
    align-items: center;
    padding: 48px clamp(24px, 7vw, 120px) 64px;
    overflow: hidden;
}

/* two very soft circles, nothing busy */
.sf-hero::before, .sf-hero::after {
    content: '';
    position: absolute;
    border-radius: 50%;
    background: rgba(43, 111, 159, 0.035);
    z-index: 0;
}
.sf-hero::before { width: 560px; height: 560px; top: -160px; left: -220px; }
.sf-hero::after  { width: 380px; height: 380px; bottom: -150px; left: 34%; }

/* dotted accent beside the wave */
.sf-hero-dots {
    position: absolute;
    z-index: 1;
    left: 42%;
    bottom: 14%;
    width: 100px;
    height: 100px;
    background-image: radial-gradient(circle, rgba(43, 111, 159, 0.30) 1.6px, transparent 1.8px);
    background-size: 16px 16px;
    -webkit-mask-image: radial-gradient(circle at 30% 70%, #000 25%, transparent 72%);
    mask-image: radial-gradient(circle at 30% 70%, #000 25%, transparent 72%);
    pointer-events: none;
}

/* photo with the same wavy edge as the login card */
.sf-hero-image-wrap {
    position: absolute;
    top: 0; right: 0; bottom: 0;
    width: 56%;
    z-index: 1;
    filter: drop-shadow(-14px 0 32px rgba(18, 53, 79, 0.12));
}
.sf-hero-image-clip {
    position: absolute;
    inset: 0;
    overflow: hidden;
    clip-path: url(#sfBlob);
}
.sf-hero-image { width: 100%; height: 100%; object-fit: cover; object-position: 60% 50%; display: block; }

.sf-hero-line {
    position: absolute;
    inset: 0;
    width: 100%;
    height: 100%;
    overflow: visible;
    z-index: 2;
    pointer-events: none;
}
.sf-hero-line path {
    fill: none;
    stroke: rgba(43, 111, 159, 0.42);
    stroke-width: 1.5;
    stroke-dasharray: 7 7;
    vector-effect: non-scaling-stroke;
}

.sf-hero-content {
    position: relative;
    z-index: 3;
    width: 100%;
    max-width: 1400px;
    margin: 0 auto;
    display: flex;
    flex-direction: column;
    justify-content: center;
}
.sf-hero-text { max-width: 540px; }

.sf-eyebrow {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    padding: 7px 14px;
    border-radius: 99px;
    background: rgba(43, 111, 159, 0.08);
    color: var(--primary-blue);
    font-size: 12px;
    font-weight: 700;
    letter-spacing: 0.04em;
    margin-bottom: 22px;
}
.sf-eyebrow::before {
    content: '';
    width: 7px;
    height: 7px;
    border-radius: 50%;
    background: var(--primary-blue);
}

.sf-hero h1 {
    font-size: clamp(44px, 5vw, 72px);
    font-weight: 800;
    line-height: 1.05;
    margin-bottom: 22px;
    color: var(--text-dark);
    letter-spacing: -0.035em;
}
.sf-hero h1 em {
    font-family: 'Playfair Display', serif;
    font-style: italic;
    font-weight: 600;
    letter-spacing: -0.01em;
    color: var(--primary-blue);
}

.sf-hero p {
    font-size: 16px;
    line-height: 1.7;
    margin-bottom: 34px;
    color: var(--text-muted);
    max-width: 440px;
    font-weight: 400;
}

.sf-hero-btns { display: flex; gap: 14px; align-items: center; }
.sf-hero-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 10px;
    padding: 16px 32px;
    border-radius: 99px;
    font-weight: 700;
    font-size: 15px;
    text-decoration: none;
    transition: all 0.25s ease;
}
.sf-hero-btn.primary {
    background: var(--primary-blue);
    color: #fff;
    box-shadow: 0 10px 24px rgba(43, 111, 159, 0.30);
}
.sf-hero-btn.primary:hover {
    background: var(--primary-hover);
    transform: translateY(-2px);
    box-shadow: 0 14px 30px rgba(43, 111, 159, 0.36);
}
.sf-hero-btn.primary i { transition: transform 0.25s ease; }
.sf-hero-btn.primary:hover i { transform: translateX(4px); }

.sf-hero-stats {
    display: flex;
    gap: 40px;
    margin-top: 40px;
    padding-top: 24px;
    border-top: 1px dashed rgba(43, 111, 159, 0.28);
    max-width: 420px;
}
.sf-hero-stat strong {
    display: block;
    font-family: 'Plus Jakarta Sans', sans-serif;
    font-size: 26px;
    font-weight: 800;
    color: var(--text-dark);
    letter-spacing: -0.02em;
    line-height: 1.1;
}
.sf-hero-stat span { font-size: 12px; font-weight: 500; color: var(--text-muted); }

/* ---------- MAIN LAYOUT & SIDEBAR ---------- */
.sf-main-container {
    width: 100%;
    max-width: 1400px;
    margin: 56px auto 80px;
    padding: 0 32px;
    display: grid;
    grid-template-columns: 260px minmax(0, 1fr);
    gap: 28px;
    align-items: start;
}

.sf-sidebar {
    background: var(--white);
    border-radius: 18px;
    border: 1px solid var(--border-light);
    overflow: hidden;
    box-shadow: 0 6px 24px rgba(18, 53, 79, 0.05);
    position: sticky;
    top: 92px;
}
.sf-sidebar-header {
    padding: 18px 20px;
    border-bottom: 1px solid var(--border-light);
    font-size: 15px;
    font-weight: 800;
    color: var(--text-dark);
    display: flex;
    align-items: center;
    gap: 8px;
}
.sf-sidebar-header i { color: var(--primary-blue); }
.sf-filter-group { padding: 18px 20px; border-bottom: 1px solid var(--border-light); }
.sf-filter-group:last-child { border-bottom: none; }
.sf-filter-title {
    font-size: 10.5px;
    font-weight: 700;
    color: var(--text-muted);
    margin-bottom: 14px;
    text-transform: uppercase;
    letter-spacing: 0.09em;
}

.sf-price-inputs { display: grid; grid-template-columns: 1fr auto 1fr; gap: 8px; align-items: center; }
.sf-price-inputs input {
    width: 100%;
    height: 40px;
    border: 1px solid var(--border-light);
    border-radius: 10px;
    padding: 0 10px;
    font-size: 13px;
    text-align: center;
    outline: none;
    background: #fff;
    color: var(--text-dark);
    transition: all 0.2s ease;
}
.sf-price-inputs input:hover { border-color: #C5D5E2; }
.sf-price-inputs input:focus { border-color: var(--primary-blue); box-shadow: 0 0 0 3px rgba(43, 111, 159, 0.12); }
.sf-price-inputs span { color: var(--text-muted); font-size: 14px; }

.sf-radio-group { display: flex; flex-direction: column; gap: 12px; }
.sf-radio-label { display: flex; align-items: center; gap: 10px; font-size: 13px; font-weight: 500; color: var(--text-dark); cursor: pointer; }
.sf-radio-label input { width: 16px; height: 16px; accent-color: var(--primary-blue); cursor: pointer; }

.sf-sidebar select {
    width: 100%;
    height: 40px;
    border: 1px solid var(--border-light);
    border-radius: 10px;
    padding: 0 12px;
    font-size: 13px;
    font-weight: 500;
    color: var(--text-dark);
    outline: none;
    background: #fff;
    cursor: pointer;
    transition: all 0.2s ease;
}
.sf-sidebar select:hover { border-color: #C5D5E2; }
.sf-sidebar select:focus { border-color: var(--primary-blue); box-shadow: 0 0 0 3px rgba(43, 111, 159, 0.12); }

.sf-reset-btn {
    width: calc(100% - 40px);
    margin: 18px 20px 20px;
    height: 40px;
    border: 1px solid var(--border-light);
    background: #fff;
    border-radius: 99px;
    font-size: 13px;
    font-weight: 600;
    color: var(--text-muted);
    cursor: pointer;
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    transition: all 0.2s ease;
}
.sf-reset-btn:hover { border-color: var(--primary-blue); color: var(--primary-blue); }

/* ---------- MAIN HEADER ---------- */
.sf-main-header { display: flex; justify-content: space-between; align-items: center; margin-bottom: 24px; flex-wrap: wrap; gap: 16px; }
.sf-main-title { font-family: 'Plus Jakarta Sans', sans-serif; font-size: 26px; font-weight: 800; color: var(--text-dark); margin: 0; letter-spacing: -0.03em; }
.sf-main-count { font-size: 13px; color: var(--text-muted); margin-left: 12px; font-weight: 500; }
.sf-main-actions { display: flex; gap: 12px; align-items: center; }
.sf-main-actions input:focus,
.sf-main-actions select:focus { border-color: var(--primary-blue) !important; box-shadow: 0 0 0 3px rgba(43, 111, 159, 0.12); }

/* ---------- PRODUCT CARDS ---------- */
.sf-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(240px, 1fr));
    gap: 22px;
}

.storefront-card {
    min-width: 0;
    display: flex;
    flex-direction: column;
    background: #ffffff;
    border: 1px solid var(--border-light);
    border-radius: 18px;
    box-shadow: 0 4px 16px rgba(18, 53, 79, 0.04);
    transition: transform 0.25s ease, box-shadow 0.25s ease, border-color 0.25s ease;
    overflow: hidden;
}
.storefront-card:hover {
    transform: translateY(-4px);
    box-shadow: 0 18px 36px -8px rgba(18, 53, 79, 0.14);
    border-color: rgba(43, 111, 159, 0.35);
}

.storefront-card-link {
    display: flex;
    flex-direction: column;
    flex: 1;
    text-decoration: none;
    color: inherit;
}

.storefront-photo {
    width: 100%;
    height: 168px;
    object-fit: cover;
    background: #EEF3F7;
    display: block;
}
.storefront-photo-placeholder {
    display: grid;
    place-items: center;
    color: #9DB3C4;
    font-size: 26px;
}

.storefront-card-content { flex: 1; padding: 18px; display: flex; flex-direction: column; }

.storefront-name {
    margin: 0 0 8px;
    color: var(--text-dark);
    font-family: 'Plus Jakarta Sans', sans-serif;
    font-size: 16px;
    font-weight: 800;
    line-height: 1.3;
    letter-spacing: -0.02em;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
}

.storefront-location {
    margin: 0 0 12px;
    color: var(--text-muted);
    font-size: 12px;
    line-height: 1.4;
    display: flex;
    align-items: center;
    gap: 5px;
    white-space: nowrap;
    overflow: hidden;
}
.storefront-location i { font-size: 13px; color: var(--primary-blue); flex-shrink: 0; }
.storefront-location span { overflow: hidden; text-overflow: ellipsis; }

.storefront-rating-sales {
    display: flex;
    align-items: center;
    flex-wrap: wrap;
    gap: 8px;
    margin-bottom: 14px;
    color: var(--text-muted);
    font-size: 11.5px;
    font-weight: 500;
    min-height: 18px;
}
.storefront-rating-stars { display: inline-flex; align-items: center; gap: 4px; color: #F59E0B; font-weight: 700; }
.storefront-sales { color: var(--text-dark); font-weight: 600; }

.storefront-price-row {
    margin-top: auto;
    display: flex;
    align-items: baseline;
    gap: 4px;
    padding-top: 12px;
    border-top: 1px dashed #D5E1EB;
}
.storefront-price { color: var(--primary-blue); font-size: 21px; font-weight: 800; letter-spacing: -0.5px; }
.storefront-unit { color: #8CA5B8; font-size: 11px; font-weight: 600; }

.storefront-stock {
    margin: 8px 0 0;
    color: #10B981;
    font-size: 12px;
    font-weight: 600;
    display: flex;
    align-items: center;
    gap: 6px;
}
.storefront-stock::before {
    content: '';
    width: 6px;
    height: 6px;
    border-radius: 50%;
    background: currentColor;
}
.storefront-stock.out { color: #EF4444; }

.storefront-card-action { padding: 0 18px 18px; }
.storefront-card-action .btn {
    width: 100%;
    height: 40px;
    border-radius: 99px;
    background: var(--primary-blue);
    color: #ffffff;
    font-size: 13px;
    font-weight: 700;
    display: flex;
    align-items: center;
    justify-content: center;
    text-decoration: none;
    transition: all 0.2s ease;
    border: none;
    cursor: pointer;
    box-shadow: 0 6px 14px rgba(43, 111, 159, 0.22);
}
.storefront-card-action .btn:hover { background: var(--primary-hover); color: #fff; }
.storefront-card-action .btn:disabled {
    background: #EEF3F7;
    color: #94A9BA;
    cursor: not-allowed;
    box-shadow: none;
}

/* ---------- RESPONSIVE ---------- */
@media (max-width: 1024px) {
    .sf-hero { padding: 40px 24px 28px; }
    .sf-hero-image-wrap { width: 100%; opacity: 0.10; filter: none; }
    .sf-hero-image-clip { clip-path: none; }
    .sf-hero-line, .sf-hero-dots { display: none; }
    .sf-hero-text { max-width: 100%; text-align: center; }
    .sf-hero p { margin-left: auto; margin-right: auto; }
    .sf-hero-btns { justify-content: center; }
    .sf-hero-stats { margin-left: auto; margin-right: auto; justify-content: center; }

    .sf-main-container { grid-template-columns: 1fr; padding: 0 24px; margin-top: 24px; }
    .sf-sidebar { display: none; }
}
@media (max-width: 768px) {
    .sf-navbar { padding: 12px 20px; }
}
</style>

<!-- NAVBAR -->
<?php if ($sf_show_navbar) { ?>
<nav class="sf-navbar">
    <a href="<?php echo htmlspecialchars($sf_prefix); ?>index.php" class="sf-nav-logo">
        <img src="<?php echo htmlspecialchars($sf_prefix); ?>assets/css/img/logoo.png" alt="Salt Farm">
        <div class="sf-nav-logo-text">
            <strong>Salt Farm</strong>
            <span>Marketplace</span>
        </div>
    </a>

    <div class="sf-nav-actions">
        <?php if ($sf_mode === 'guest') { ?>
            <a href="/saltfarm_system/auth/login.php?form=login" class="sf-nav-btn outline"<?php if ($sf_login_onclick) echo ' onclick="' . htmlspecialchars($sf_login_onclick) . '; return false;"'; ?>>Log In</a>
            <a href="/saltfarm_system/auth/login.php?form=register" class="sf-nav-btn solid"<?php if ($sf_register_onclick) echo ' onclick="' . htmlspecialchars($sf_register_onclick) . '; return false;"'; ?>>Sign Up</a>
        <?php } else { ?>
            <a href="/saltfarm_system/user/home.php" class="sf-nav-btn solid"><i class="ph ph-squares-four"></i> Dashboard</a>
        <?php } ?>
    </div>
</nav>
<?php } ?>

<div class="zst-wrap">

    <!-- HERO SECTION (ONLY FOR GUESTS) -->
    <?php if ($sf_show_navbar) { ?>

    <!-- wavy shape used to cut the hero photo -->
    <svg width="0" height="0" style="position:absolute" aria-hidden="true">
        <defs>
            <clipPath id="sfBlob" clipPathUnits="objectBoundingBox">
                <path d="M1,0 H0.40 C0.22,0 0.06,0.08 0.07,0.26 C0.08,0.40 0.32,0.40 0.30,0.56 C0.28,0.72 0.10,0.80 0.02,1 H1 Z"/>
            </clipPath>
        </defs>
    </svg>

    <section class="sf-hero">

        <div class="sf-hero-dots"></div>

        <!-- Photo with wavy edge + dashed guide line -->
        <div class="sf-hero-image-wrap">
            <div class="sf-hero-image-clip">
                <img src="<?php echo $sf_prefix; ?>assets/css/img/farmbani.png" alt="Salt Farm" class="sf-hero-image">
            </div>
            <svg class="sf-hero-line" viewBox="0 0 100 100" preserveAspectRatio="none" aria-hidden="true">
                <path d="M34,0 C16,0 0,8 1,26 C2,40 26,40 24,56 C22,72 4,80 -4,100"/>
            </svg>
        </div>

        <!-- Text Content -->
        <div class="sf-hero-content">
            <div class="sf-hero-text">
                <span class="sf-eyebrow">Verified local salt farms</span>
                <h1>Discover quality<br><em>salt locally.</em></h1>
                <p>Find the best farms to source premium, farm-direct salt from verified local salt farms across Pangasinan and beyond.</p>

                <div class="sf-hero-btns">
                    <a href="#main-content" class="sf-hero-btn primary">
                        Start Exploring <i class="ph ph-arrow-right"></i>
                    </a>
                </div>

                <?php if ($sf_farm_count > 0) { ?>
                <div class="sf-hero-stats">
                    <div class="sf-hero-stat">
                        <strong><?php echo (int) $sf_farm_count; ?></strong>
                        <span>Farms available</span>
                    </div>
                    <div class="sf-hero-stat">
                        <strong><?php echo sf_formatNumber($sf_total_stock); ?></strong>
                        <span>Sacks in stock</span>
                    </div>
                </div>
                <?php } ?>
            </div>
        </div>
    </section>
    <?php } ?>

    <!-- MAIN LAYOUT -->
    <div class="sf-main-container" id="main-content" style="<?php echo $sf_show_navbar ? '' : 'margin-top: 24px;'; ?>">
        
        <!-- SIDEBAR FILTERS -->
        <aside class="sf-sidebar">
            <div class="sf-sidebar-header">
                <i class="ph ph-funnel"></i> Filters
            </div>

            <div class="sf-filter-group">
                <div class="sf-filter-title">Price Range (per sack)</div>
                <div class="sf-price-inputs">
                    <input type="number" id="zstMinPrice" placeholder="₱ Min" min="0">
                    <span>—</span>
                    <input type="number" id="zstMaxPrice" placeholder="₱ Max" min="0">
                </div>
            </div>

            <div class="sf-filter-group">
                <div class="sf-filter-title">Availability</div>
                <div class="sf-radio-group">
                    <label class="sf-radio-label"><input type="radio" name="zstAvailability" value="all" checked> All Products</label>
                    <label class="sf-radio-label"><input type="radio" name="zstAvailability" value="in"> In Stock</label>
                    <label class="sf-radio-label"><input type="radio" name="zstAvailability" value="out"> Out of Stock</label>
                </div>
            </div>

            <div class="sf-filter-group">
                <div class="sf-filter-title">Category / Sort</div>
                <select id="zstSidebarSort">
                    <option value="newest">All Categories (Newest)</option>
                    <option value="price_asc">Price: Low to High</option>
                    <option value="price_desc">Price: High to Low</option>
                </select>
            </div>

            <button type="button" class="sf-reset-btn" id="zstResetFilters">
                <i class="ph ph-arrow-counter-clockwise"></i> Reset Filters
            </button>
        </aside>

        <!-- PRODUCT GRID -->
        <main>
            <div class="sf-main-header">
                <div>
                    <span class="sf-main-title">All Products</span>
                    <span class="sf-main-count" id="zstResultCount"><?php echo count($sf_cards); ?> products found</span>
                </div>
                <div class="sf-main-actions">
                    <div style="position:relative;">
                        <i class="ph ph-magnifying-glass" style="position:absolute; left:14px; top:12px; color:#94A3B8; font-size:16px;"></i>
                        <input type="search" id="zstMainSearch" placeholder="Search within results..." style="height:42px; border-radius:99px; border:1px solid var(--border-light); padding-left:40px; font-size:13px; width:240px; outline:none; background:#fff;">
                    </div>
                    <select id="zstSortSelect" style="height:42px; border-radius:99px; border:1px solid var(--border-light); padding:0 16px; font-size:13px; outline:none; cursor:pointer; background:#fff;">
                        <option value="newest">Sort by: Newest</option>
                        <option value="price_asc">Price: Low to High</option>
                        <option value="price_desc">Price: High to Low</option>
                    </select>
                </div>
            </div>

            <?php if (!$sf_cards) { ?>
                <div style="text-align:center; padding:60px; background:#fff; border-radius:12px; color:var(--text-muted);">No farms available right now.</div>
            <?php } else { ?>
                <div class="sf-grid" id="zstGrid">
                    <?php foreach ($sf_cards as $sf_card) {
                        $sf_stock = (float) ($sf_card['current_stock_sacks'] ?? 0);
                        $sf_price = (float) ($sf_card['price_per_unit'] ?? 0);
                        $sf_search_text = strtolower(($sf_card['farm_name'] ?? '') . ' ' . ($sf_card['farmer_name'] ?? '') . ' ' . ($sf_card['location'] ?? ''));
                        $sf_detail_href = $sf_product_href_prefix . (int) $sf_card['farm_id'];
                        
                        $review_count = (int)($sf_card['review_count'] ?? 0);
                        $average_rating = (float)($sf_card['average_rating'] ?? 0);
                        $sacks_sold = (float)($sf_card['sacks_sold'] ?? 0);
                        $canOrder = $sf_stock > 0 && $sf_price > 0;
                    ?>
                        <!-- REDESIGNED PRODUCT CARD (MATCHING HOME.PHP) -->
                        <article class="storefront-card" data-detail-href="<?php echo htmlspecialchars($sf_detail_href); ?>" data-search="<?php echo htmlspecialchars($sf_search_text); ?>" data-price="<?php echo $sf_price; ?>" data-stock="<?php echo $sf_stock; ?>" data-created="<?php echo htmlspecialchars($sf_card['created_at'] ?? ''); ?>">
                            <a href="<?php echo htmlspecialchars($sf_detail_href); ?>" class="storefront-card-link">
                                <?php if ($sf_card['photo_path']): ?>
                                    <img src="<?php echo htmlspecialchars($sf_card['photo_path']); ?>" alt="<?php echo htmlspecialchars($sf_card['farm_name']); ?>" class="storefront-photo" loading="lazy">
                                <?php else: ?>
                                    <div class="storefront-photo storefront-photo-placeholder"><i class="ph ph-image"></i></div>
                                <?php endif; ?>
                                <div class="storefront-card-content">
                                    <h3 class="storefront-name"><?php echo htmlspecialchars($sf_card['farm_name']); ?></h3>
                                    
                                    <p class="storefront-location">
                                        <i class="ph ph-map-pin"></i> 
                                        <span><?php echo htmlspecialchars($sf_card['location'] ?? ''); ?></span>
                                    </p>
                                    
                                    <div class="storefront-rating-sales">
                                        <?php if ($review_count > 0): ?>
                                            <span class="storefront-rating-stars"><i class="ph-fill ph-star" aria-hidden="true"></i> <?php echo number_format($average_rating, 1); ?></span>
                                            <span>(<?php echo $review_count; ?>)</span>
                                        <?php else: ?>
                                            <span>No reviews yet</span>
                                        <?php endif; ?>
                                        <span class="storefront-sales"><?php echo sf_formatNumber($sacks_sold); ?> sold</span>
                                    </div>
                                    
                                    <div class="storefront-price-row">
                                        <?php if ($sf_price > 0): ?>
                                            <span class="storefront-price">₱<?php echo number_format($sf_price, 2); ?></span>
                                            <span class="storefront-unit">/ sack</span>
                                        <?php else: ?>
                                            <span class="text-muted">Price unavailable</span>
                                        <?php endif; ?>
                                    </div>
                                    
                                    <p class="storefront-stock <?php echo $sf_stock <= 0 ? 'out' : ''; ?>">
                                        <?php if ($sf_stock > 0): ?>
                                            <?php echo sf_formatNumber($sf_stock); ?> sacks available
                                        <?php else: ?>
                                            Out of stock
                                        <?php endif; ?>
                                    </p>
                                </div>
                            </a>
                            <div class="storefront-card-action">
                                <?php if ($canOrder): ?>
                                    <?php if ($sf_mode === 'guest'): ?>
                                        <a href="/saltfarm_system/auth/login.php?form=login" class="btn" onclick="return saltConfirmLink(event, this);">Order Now</a>
                                    <?php else: ?>
                                        <a href="<?php echo htmlspecialchars(($sf_order_href_prefix ?? '../orders/place_order.php?farm_id=') . (int)$sf_card['farm_id']); ?>" class="btn">Order Now</a>
                                    <?php endif; ?>
                                <?php else: ?>
                                    <button type="button" class="btn" disabled>Not Available</button>
                                <?php endif; ?>
                            </div>
                        </article>
                    <?php } ?>
                    
                    <div id="zstNoMatch" style="display: none; grid-column: 1 / -1; text-align:center; padding:40px; background:#fff; border-radius:12px;">
                        <i class="ph ph-magnifying-glass" style="font-size:32px; color:#CBD5E1; margin-bottom:12px;"></i>
                        <h3 style="margin:0; font-size:18px; color:var(--text-muted);">No farms match your search.</h3>
                    </div>
                </div>
            <?php } ?>
        </main>
    </div>

</div>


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

<!-- SEARCH, FILTERS, SORTING SCRIPT -->
<script>
document.addEventListener('DOMContentLoaded', function () {
    const grid = document.getElementById('zstGrid');
    if (!grid) return;
    
    const searchInputNav = document.getElementById('zstSearchInput'); 
    const searchInputMain = document.getElementById('zstMainSearch');
    const minPrice = document.getElementById('zstMinPrice');
    const maxPrice = document.getElementById('zstMaxPrice');
    const radios = Array.from(document.querySelectorAll('input[name="zstAvailability"]'));
    const sortMain = document.getElementById('zstSortSelect');
    const sortSidebar = document.getElementById('zstSidebarSort');
    const resetBtn = document.getElementById('zstResetFilters');
    const countLabel = document.getElementById('zstResultCount');
    const emptyMsg = document.getElementById('zstNoMatch');
    const cards = Array.from(grid.querySelectorAll('.storefront-card'));

    function getNum(card, key) { return parseFloat(card.dataset[key]) || 0; }

    function filterCards() {
        const kwNav = searchInputNav ? searchInputNav.value.toLowerCase().trim() : '';
        const kwMain = searchInputMain ? searchInputMain.value.toLowerCase().trim() : '';
        const keyword = kwMain || kwNav;

        const low = minPrice && minPrice.value !== '' ? Number(minPrice.value) : null;
        const high = maxPrice && maxPrice.value !== '' ? Number(maxPrice.value) : null;
        const availability = (radios.find(r => r.checked) || {}).value || 'all';
        
        let shown = 0;
        cards.forEach(function (card) {
            const price = getNum(card, 'price');
            const stock = getNum(card, 'stock');
            
            const matchesSearch = !keyword || (card.dataset.search || '').includes(keyword) || card.innerText.toLowerCase().includes(keyword);
            const matchesPrice = (low === null || price >= low) && (high === null || price <= high);
            
            let matchesStock = true;
            if (availability === 'in') matchesStock = stock > 0;
            else if (availability === 'out') matchesStock = stock <= 0;
            
            if (matchesSearch && matchesPrice && matchesStock) {
                card.style.display = 'flex';
                shown++;
            } else {
                card.style.display = 'none';
            }
        });

        if (countLabel) countLabel.textContent = shown + ' products found';
        if (emptyMsg) emptyMsg.style.display = shown === 0 ? 'block' : 'none';
    }

    function sortCards() {
        const chosen = sortMain ? sortMain.value : (sortSidebar ? sortSidebar.value : 'newest');
        
        if (sortMain && sortSidebar) {
            sortMain.value = chosen;
            sortSidebar.value = chosen;
        }

        const ordered = cards.slice().sort(function (a, b) {
            if (chosen === 'price_asc') return getNum(a, 'price') - getNum(b, 'price');
            if (chosen === 'price_desc') return getNum(b, 'price') - getNum(a, 'price');
            return (b.dataset.created || '').localeCompare(a.dataset.created || '');
        });
        ordered.forEach(card => grid.appendChild(card));
    }

    if (searchInputNav) searchInputNav.addEventListener('input', filterCards);
    if (searchInputMain) searchInputMain.addEventListener('input', filterCards);
    if (minPrice) minPrice.addEventListener('input', filterCards);
    if (maxPrice) maxPrice.addEventListener('input', filterCards);
    radios.forEach(radio => radio.addEventListener('change', filterCards));
    
    if (sortMain) sortMain.addEventListener('change', function() { sortCards(); filterCards(); });
    if (sortSidebar) sortSidebar.addEventListener('change', function() { sortCards(); filterCards(); });
    
    if (resetBtn) {
        resetBtn.addEventListener('click', function () {
            if (searchInputNav) searchInputNav.value = '';
            if (searchInputMain) searchInputMain.value = '';
            if (minPrice) minPrice.value = '';
            if (maxPrice) maxPrice.value = '';
            radios.forEach(radio => { radio.checked = radio.value === 'all'; });
            if (sortMain) sortMain.value = 'newest';
            if (sortSidebar) sortSidebar.value = 'newest';
            sortCards();
            filterCards();
        });
    }

    sortCards();
    filterCards();
});
</script>