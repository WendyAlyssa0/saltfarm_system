<?php
include("../includes/auth_check.php");
include("../config/database.php");

if ($_SESSION['role'] != 'admin' && $_SESSION['role'] != 'superadmin') {
    header("Location: ../auth/login.php");
    exit();
}

function formatNumber($number)
{
    return rtrim(rtrim(number_format((float)$number, 2), '0'), '.');
}

function moneyFormat($number)
{
    return "₱" . number_format((float)$number, 2);
}

function availabilityBadge($status)
{
    if ($status == 'available') {
        return "<span class='vf-badge vf-available'><span class='dot'></span> Available</span>";
    }
    return "<span class='vf-badge vf-unavailable'><span class='dot'></span> Not Available</span>";
}

function farmPhotoPath($photo)
{
    if (empty($photo)) return "";
    if (strpos($photo, "uploads/") === 0) return "../" . $photo;
    return "../uploads/farms/" . $photo;
}

$totalFarmsResult = mysqli_query($conn, "SELECT COUNT(*) AS total FROM farms");
$totalFarms = $totalFarmsResult ? intval(mysqli_fetch_assoc($totalFarmsResult)['total']) : 0;

$availableFarmsResult = mysqli_query($conn, "SELECT COUNT(*) AS total FROM farms WHERE availability_status = 'available'");
$availableFarms = $availableFarmsResult ? intval(mysqli_fetch_assoc($availableFarmsResult)['total']) : 0;

$totalStockResult = mysqli_query($conn, "SELECT COALESCE(SUM(current_stock), 0) AS total FROM inventory");
$totalStockSacks = $totalStockResult ? floatval(mysqli_fetch_assoc($totalStockResult)['total']) : 0;

$farmsQuery = mysqli_query($conn, "
    SELECT 
        farms.*,
        users.name AS owner_name,
        users.email AS owner_email,
        users.contact_number AS owner_contact,
        COALESCE(farm_stock.total_stock, 0) AS current_stock,
        pricing.price_per_unit
    FROM farms
    INNER JOIN users ON farms.farmer_id = users.user_id
    LEFT JOIN (
        SELECT farm_id, SUM(current_stock) AS total_stock
        FROM inventory
        GROUP BY farm_id
    ) AS farm_stock ON farms.farm_id = farm_stock.farm_id
    LEFT JOIN pricing ON farms.farm_id = pricing.farm_id
    ORDER BY farms.created_at DESC, farms.farm_id DESC
");

$farmRows = [];
if ($farmsQuery) {
    while ($row = mysqli_fetch_assoc($farmsQuery)) {
        $farmRows[] = $row;
    }
}

include("../includes/header.php");
?>

<!-- Phosphor Icons for Aesthetic Look -->
<script src="https://unpkg.com/@phosphor-icons/web"></script>
<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@500;600;700;800&family=Inter:wght@400;500;600&display=swap" rel="stylesheet">

<style>
/* =====================================================
   VIEW FARMS | PREMIUM CLEAN DESIGN
   ===================================================== */
.vf-page {
    max-width: 1150px;
    margin: 8px auto 40px;
    font-family: 'Inter', -apple-system, BlinkMacSystemFont, sans-serif;
    color: #1e293b;
    display: grid;
    gap: 20px;
}

/* Page Header */
.vf-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 16px;
    padding-bottom: 16px;
    border-bottom: 1px solid #e2e8f0;
}
.vf-header-left h1 {
    margin: 0;
    font-family: 'Plus Jakarta Sans', sans-serif;
    font-size: 26px;
    font-weight: 800;
    color: #2B6F9F;
    letter-spacing: -0.5px;
}
.vf-header-left p {
    margin: 6px 0 0;
    font-size: 14px;
    color: #64748b;
    font-weight: 500;
}
.vf-header-actions {
    display: flex;
    align-items: center;
    gap: 10px;
}

/* Buttons */
.vf-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 6px;
    height: 38px;
    padding: 0 16px;
    border-radius: 8px;
    border: 1px solid #cbd5e1;
    background: #fff;
    color: #475569;
    font-size: 13px;
    font-weight: 600;
    text-decoration: none;
    transition: all 0.2s;
    cursor: pointer;
}
.vf-btn:hover { background: #f8fafc; color: #0f172a; }
.vf-btn-primary {
    background: #2B6F9F;
    border-color: #2B6F9F;
    color: #fff;
    box-shadow: 0 4px 10px rgba(43, 111, 159, 0.2);
}
.vf-btn-primary:hover { background: #1e567d; border-color: #1e567d; color: #fff; transform: translateY(-1px); }
.vf-btn i { font-size: 16px; }

/* Summary Grid */
.vf-summary-grid {
    display: grid;
    grid-template-columns: repeat(3, 1fr);
    gap: 16px;
}
.vf-stat {
    background: #fff;
    border: 1px solid #e2e8f0;
    border-radius: 16px;
    padding: 20px;
    box-shadow: 0 4px 15px -3px rgba(0,0,0,0.03);
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    text-align: center;
}
.vf-stat-icon {
    width: 40px;
    height: 40px;
    border-radius: 10px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 20px;
    margin-bottom: 12px;
}
.vf-stat-label {
    font-size: 11px;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.5px;
    color: #64748b;
    margin-bottom: 6px;
}
.vf-stat-value {
    font-family: 'Plus Jakarta Sans', sans-serif;
    font-size: 24px;
    font-weight: 800;
    color: #0f172a;
    line-height: 1.2;
}

/* Toolbar & Filters */
.vf-toolbar {
    background: #fff;
    border: 1px solid #e2e8f0;
    border-radius: 16px;
    padding: 20px 24px;
    box-shadow: 0 4px 15px -3px rgba(0,0,0,0.03);
}
.vf-toolbar-top {
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 16px;
    margin-bottom: 20px;
}
.vf-toolbar-title {
    margin: 0;
    font-family: 'Plus Jakarta Sans', sans-serif;
    font-size: 18px;
    font-weight: 800;
    color: #0f172a;
}
.vf-search {
    position: relative;
    width: 280px;
}
.vf-search i {
    position: absolute;
    left: 14px;
    top: 50%;
    transform: translateY(-50%);
    color: #94a3b8;
    font-size: 16px;
}
.vf-search input {
    width: 100%;
    height: 42px;
    padding: 0 14px 0 40px;
    border: 1px solid #e2e8f0;
    border-radius: 99px;
    background: #f8fafc;
    color: #0f172a;
    font-size: 13px;
    outline: none;
    transition: all 0.2s;
}
.vf-search input:focus { border-color: #2B6F9F; background: #fff; box-shadow: 0 0 0 3px rgba(43, 111, 159, 0.1); }

.vf-filters {
    display: flex;
    flex-wrap: wrap;
    gap: 8px;
}
.vf-filter-btn {
    padding: 8px 16px;
    border: 1px solid #e2e8f0;
    border-radius: 99px;
    background: #fff;
    color: #475569;
    font-size: 13px;
    font-weight: 600;
    cursor: pointer;
    transition: all 0.2s;
}
.vf-filter-btn:hover { background: #f8fafc; border-color: #cbd5e1; }
.vf-filter-btn.active { background: #2B6F9F; border-color: #2B6F9F; color: #fff; box-shadow: 0 2px 8px rgba(43, 111, 159, 0.25); }

/* Farm List */
.vf-list {
    display: grid;
    gap: 16px;
}

/* Farm Card */
.vf-card {
    background: #fff;
    border: 1px solid #e2e8f0;
    border-radius: 16px;
    box-shadow: 0 4px 15px -3px rgba(0,0,0,0.03);
    display: flex;
    align-items: stretch;
    overflow: hidden;
    transition: all 0.2s;
    min-height: 140px;
}
.vf-card:hover {
    border-color: #cbd5e1;
    box-shadow: 0 10px 25px -5px rgba(0,0,0,0.05);
    transform: translateY(-2px);
}
.vf-card.hidden {
    display: none !important;
}

/* Image Setup */
.vf-img-wrap {
    width: 160px;
    flex-shrink: 0;
    background: #f8fafc;
    position: relative;
    overflow: hidden;
    border-right: 1px solid #f1f5f9;
}
.vf-img {
    width: 100%;
    height: 100%;
    object-fit: cover;
    display: block;
    transition: transform 0.3s ease;
}
.vf-card:hover .vf-img {
    transform: scale(1.05);
}
/* Beautiful fallback for missing images */
.vf-img-empty {
    width: 100%;
    height: 100%;
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    gap: 6px;
    color: #94a3b8;
    background: linear-gradient(135deg, #f8fafc 0%, #f1f5f9 100%);
}
.vf-img-empty i {
    font-size: 28px;
    opacity: 0.7;
}
.vf-img-empty span {
    font-size: 11px;
    font-weight: 600;
    text-transform: uppercase;
    letter-spacing: 0.5px;
}

/* Content Middle */
.vf-content {
    padding: 20px 24px;
    flex: 1;
    min-width: 0;
    display: flex;
    flex-direction: column;
    justify-content: center;
}
.vf-name {
    margin: 0 0 6px;
    font-family: 'Plus Jakarta Sans', sans-serif;
    font-size: 17px;
    font-weight: 800;
    color: #0f172a;
}
.vf-meta {
    display: flex;
    flex-wrap: wrap;
    gap: 16px;
    font-size: 13px;
    color: #64748b;
    margin-bottom: 12px;
    font-weight: 500;
}
.vf-meta span {
    display: flex;
    align-items: center;
    gap: 6px;
}
.vf-meta i {
    color: #94a3b8;
    font-size: 15px;
}

/* Stats Chips */
.vf-chips {
    display: flex;
    flex-wrap: wrap;
    gap: 8px;
    margin-top: auto;
}
.vf-chip {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    background: #f8fafc;
    border: 1px solid #e2e8f0;
    padding: 5px 10px;
    border-radius: 6px;
    font-size: 12px;
    color: #64748b;
    font-weight: 500;
}
.vf-chip i {
    font-size: 14px;
    color: #94a3b8;
}
.vf-chip strong {
    font-weight: 700;
    color: #0f172a;
}
.vf-chip.no-price {
    color: #dc2626;
    background: #fef2f2;
    border-color: #fecaca;
}
.vf-chip.no-price i,
.vf-chip.no-price strong {
    color: #dc2626;
}

/* Right Side Status */
.vf-side {
    padding: 20px;
    background: #fcfdff;
    display: flex;
    align-items: center;
    justify-content: center;
    flex-shrink: 0;
    min-width: 140px;
}

/* Badges */
.vf-badge {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 6px 12px;
    border-radius: 99px;
    font-size: 12px;
    font-weight: 700;
    line-height: 1;
    white-space: nowrap;
}
.vf-badge .dot {
    width: 6px;
    height: 6px;
    border-radius: 50%;
}
.vf-available { background: #ecfdf5; color: #059669; }
.vf-available .dot { background: #059669; }
.vf-unavailable { background: #f1f5f9; color: #475569; }
.vf-unavailable .dot { background: #475569; }

/* Empty State */
.vf-empty {
    padding: 60px 20px;
    text-align: center;
    background: #fff;
    border: 1px dashed #cbd5e1;
    border-radius: 16px;
    color: #64748b;
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
}
.vf-empty i {
    font-size: 40px;
    color: #cbd5e1;
    margin-bottom: 12px;
}
.vf-empty h3 {
    margin: 0 0 8px;
    font-size: 18px;
    color: #0f172a;
    font-weight: 800;
}

/* Responsive */
@media (max-width: 900px) {
    .vf-card { flex-direction: column; }
    .vf-img-wrap { width: 100%; height: 180px; border-right: none; border-bottom: 1px solid #f1f5f9; }
    .vf-side {
        border-top: 1px solid #f1f5f9;
        padding: 16px 24px;
        justify-content: flex-start;
    }
}
@media (max-width: 768px) {
    .vf-page { padding: 0 16px; }
    .vf-header { flex-direction: column; align-items: flex-start; }
    .vf-summary-grid { grid-template-columns: 1fr; }
    .vf-toolbar-top { flex-direction: column; align-items: flex-start; }
    .vf-search { width: 100%; }
}
</style>

<div class="vf-page">
    
    <!-- HEADER -->
    <header class="vf-header">
        <div class="vf-header-left">
            <h1>View Farms</h1>
            <p>Monitor and manage all registered farms on the platform.</p>
        </div>
        <div class="vf-header-actions">
            <a href="home.php" class="vf-btn">
                <i class="ph ph-arrow-left"></i> Home
            </a>
            <a href="view_orders.php" class="vf-btn vf-btn-primary">
                <i class="ph ph-receipt"></i> Orders
            </a>
        </div>
    </header>

    <!-- SUMMARY STATS -->
    <div class="vf-summary-grid">
        <div class="vf-stat">
            <div class="vf-stat-icon" style="background:#eff6ff; color:#2563eb;"><i class="ph ph-plant"></i></div>
            <div class="vf-stat-label">Total Farms</div>
            <div class="vf-stat-value"><?php echo htmlspecialchars($totalFarms); ?></div>
        </div>
        <div class="vf-stat">
            <div class="vf-stat-icon" style="background:#ecfdf5; color:#059669;"><i class="ph ph-check-circle"></i></div>
            <div class="vf-stat-label">Available</div>
            <div class="vf-stat-value"><?php echo htmlspecialchars($availableFarms); ?></div>
        </div>
        <div class="vf-stat">
            <div class="vf-stat-icon" style="background:#f8fafc; color:#475569;"><i class="ph ph-package"></i></div>
            <div class="vf-stat-label">Total Stock</div>
            <div class="vf-stat-value"><?php echo formatNumber($totalStockSacks); ?> <span style="font-size:14px;color:#64748b;font-weight:600;">sacks</span></div>
        </div>
    </div>

    <!-- TOOLBAR -->
    <div class="vf-toolbar">
        <div class="vf-toolbar-top">
            <h2 class="vf-toolbar-title">Farm Directory</h2>
            <div class="vf-search">
                <i class="ph ph-magnifying-glass"></i>
                <input type="text" id="adminFarmSearch" placeholder="Search farm, owner, location...">
            </div>
        </div>

        <div class="vf-filters">
            <button type="button" class="vf-filter-btn active" data-filter="all">All</button>
            <button type="button" class="vf-filter-btn" data-filter="available">Available</button>
            <button type="button" class="vf-filter-btn" data-filter="not_available">Not Available</button>
            <button type="button" class="vf-filter-btn" data-filter="with_stock">With Stock</button>
            <button type="button" class="vf-filter-btn" data-filter="no_stock">No Stock</button>
        </div>
    </div>

    <div id="adminFarmNoResults" class="vf-empty" style="display:none;">
        <i class="ph ph-magnifying-glass"></i>
        <h3>No matching farms found</h3>
        <p>Try a different search term or filter.</p>
    </div>

    <?php if (!empty($farmRows)) { ?>
        <div class="vf-list" id="adminFarmList">
            <?php foreach ($farmRows as $farm) { ?>
                <?php
                $farm_id = intval($farm['farm_id']);
                $farm_name = $farm['farm_name'] ?? 'Unnamed Farm';
                $owner_name = $farm['owner_name'] ?? 'Unknown Owner';
                $owner_email = $farm['owner_email'] ?? 'No email';
                $owner_contact = $farm['owner_contact'] ?? '';
                $location = $farm['location'] ?? 'No location';
                $availability = $farm['availability_status'] ?? 'not_available';
                $current_stock_sacks = floatval($farm['current_stock'] ?? 0);
                $price_per_unit = $farm['price_per_unit'];
                $photo_path = farmPhotoPath($farm['farm_photo'] ?? '');
                
                $stock_filter = $current_stock_sacks > 0 ? 'with_stock' : 'no_stock';
                
                $price_display = "No pricing";
                if ($price_per_unit !== null && $price_per_unit !== '') {
                    $price_display = moneyFormat($price_per_unit) . " / sack";
                }

                $searchText = strtolower(
                    $farm_name . ' ' . $owner_name . ' ' . $owner_email . ' ' . $owner_contact . ' ' . $location . ' ' . $availability . ' sack ' . $price_display
                );
                ?>

                <div class="vf-card" data-status="<?php echo htmlspecialchars($availability); ?>" data-stock="<?php echo htmlspecialchars($stock_filter); ?>" data-search="<?php echo htmlspecialchars($searchText); ?>">
                    
                    <!-- Image Left -->
                    <div class="vf-img-wrap">
                        <?php if (!empty($photo_path)) { ?>
                            <a href="<?php echo htmlspecialchars($photo_path); ?>" target="_blank" style="display:block; width:100%; height:100%;">
                                <img src="<?php echo htmlspecialchars($photo_path); ?>" class="vf-img" alt="<?php echo htmlspecialchars($farm_name); ?>" onerror="this.style.display='none'; this.nextElementSibling.style.display='flex';">
                                <div class="vf-img-empty" style="display:none;">
                                    <i class="ph ph-image"></i>
                                    <span>No Image</span>
                                </div>
                            </a>
                        <?php } else { ?>
                            <div class="vf-img-empty">
                                <i class="ph ph-image"></i>
                                <span>No Image</span>
                            </div>
                        <?php } ?>
                    </div>

                    <!-- Content Middle -->
                    <div class="vf-content">
                        <h3 class="vf-name"><?php echo htmlspecialchars($farm_name); ?></h3>
                        
                        <div class="vf-meta">
                            <span><i class="ph ph-map-pin"></i> <?php echo htmlspecialchars($location); ?></span>
                            <span><i class="ph ph-user"></i> <?php echo htmlspecialchars($owner_name); ?> (<?php echo htmlspecialchars($owner_email); ?>)</span>
                        </div>

                        <div class="vf-chips">
                            <div class="vf-chip">
                                <i class="ph ph-package"></i> Stock: <strong><?php echo formatNumber($current_stock_sacks); ?> sack(s)</strong>
                            </div>
                            <div class="vf-chip <?php echo $price_display === 'No pricing' ? 'no-price' : ''; ?>">
                                <i class="ph ph-tag"></i> Pricing: <strong><?php echo htmlspecialchars($price_display); ?></strong>
                            </div>
                            <?php if (!empty($owner_contact)) { ?>
                                <div class="vf-chip">
                                    <i class="ph ph-phone"></i> Contact: <strong><?php echo htmlspecialchars($owner_contact); ?></strong>
                                </div>
                            <?php } ?>
                        </div>
                    </div>

                    <!-- Status Right -->
                    <div class="vf-side">
                        <?php echo availabilityBadge($availability); ?>
                    </div>
                </div>
            <?php } ?>
        </div>
    <?php } else { ?>
        <div class="vf-empty">
            <i class="ph ph-plant"></i>
            <h3>No farms found</h3>
            <p>When users create farm profiles, they will appear here.</p>
        </div>
    <?php } ?>

</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const searchInput = document.getElementById('adminFarmSearch');
    const farmCards = document.querySelectorAll('.vf-card');
    const filterButtons = document.querySelectorAll('.vf-filter-btn');
    const noResults = document.getElementById('adminFarmNoResults');
    const farmList = document.getElementById('adminFarmList');
    let activeFilter = 'all';

    function applyFilters() {
        const keyword = searchInput ? searchInput.value.toLowerCase().trim() : '';
        let visibleCount = 0;

        farmCards.forEach(function (card) {
            const text = (card.getAttribute('data-search') || '').toLowerCase();
            const status = card.getAttribute('data-status') || '';
            const stock = card.getAttribute('data-stock') || '';
            const matchesSearch = keyword === '' || text.includes(keyword);
            let matchesFilter = true;

            if (activeFilter === 'available') {
                matchesFilter = status === 'available';
            } else if (activeFilter === 'not_available') {
                matchesFilter = status !== 'available';
            } else if (activeFilter === 'with_stock') {
                matchesFilter = stock === 'with_stock';
            } else if (activeFilter === 'no_stock') {
                matchesFilter = stock === 'no_stock';
            }

            if (matchesSearch && matchesFilter) {
                card.classList.remove('hidden');
                visibleCount++;
            } else {
                card.classList.add('hidden');
            }
        });

        if ((keyword !== '' || activeFilter !== 'all') && visibleCount === 0) {
            if (noResults) noResults.style.display = 'flex';
            if (farmList) farmList.style.display = 'none';
        } else {
            if (noResults) noResults.style.display = 'none';
            if (farmList) farmList.style.display = 'grid';
        }
    }

    if (searchInput) searchInput.addEventListener('input', applyFilters);

    filterButtons.forEach(function (button) {
        button.addEventListener('click', function () {
            filterButtons.forEach(function (btn) { btn.classList.remove('active'); });
            this.classList.add('active');
            activeFilter = this.getAttribute('data-filter') || 'all';
            applyFilters();
        });
    });
});
</script>

<?php include("../includes/footer.php"); ?>