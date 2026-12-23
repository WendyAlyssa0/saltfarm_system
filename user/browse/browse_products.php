<?php
require_once '../../includes/optional_auth.php';
require_once '../../config/database.php';

function saltMarketEscape($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

// Preview is private: only the signed-in farmer sees their own products.
$viewerId = (int) ($_SESSION['user_id'] ?? 0);
$preview = isset($_GET['preview']) && $_GET['preview'] === '1' && $viewerId > 0;
$search = trim((string) ($_GET['q'] ?? ''));
$search = substr($search, 0, 100);
$products = [];
$loadError = false;

$sqlBase = "SELECT p.product_id, p.product_name, p.product_photo,
                   p.price_per_sack, p.kg_per_sack, p.status,
                   f.farm_id, f.farm_name
            FROM products AS p
            JOIN farms AS f ON f.farm_id = p.farm_id";

if ($preview) {
    // Do not show other sellers' drafts.
    $sql = $sqlBase . " WHERE f.farmer_id = ?
                        ORDER BY p.created_at DESC, p.product_id DESC";
    $stmt = mysqli_prepare($conn, $sql);
    if ($stmt) {
        mysqli_stmt_bind_param($stmt, 'i', $viewerId);
    }
} else {
    // Public buyers see only active products from approved, active sellers.
    $sql = $sqlBase . " JOIN users AS u ON u.user_id = f.farmer_id
                        WHERE p.status = 'active'
                          AND f.availability_status = 'available'
                          AND u.seller_status = 'approved'
                          AND u.status = 'active'
                        ORDER BY p.created_at DESC, p.product_id DESC";
    $stmt = mysqli_prepare($conn, $sql);
}

if ($stmt) {
    if (mysqli_stmt_execute($stmt)) {
        $res = mysqli_stmt_get_result($stmt);
        if ($res) {
            while ($row = mysqli_fetch_assoc($res)) {
                if ($search === '' || stripos($row['product_name'], $search) !== false ||
                    stripos($row['farm_name'], $search) !== false) {
                    $products[] = $row;
                }
            }
        } else {
            $loadError = true;
        }
    } else {
        $loadError = true;
    }
    mysqli_stmt_close($stmt);
} else {
    $loadError = true;
}

if ($is_guest):
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Salt Products | SaltFarm Marketplace</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>body{background:#f3f8fc;font-family:Inter,'Segoe UI',Arial,sans-serif;color:#143c57;}</style>
</head>
<body>
<nav class="navbar navbar-light bg-white border-bottom px-3 px-md-5 py-3 mb-4">
  <a class="navbar-brand fw-bold" href="browse_products.php" style="color:#174d70">SaltFarm Marketplace</a>
  <div class="d-flex gap-3 align-items-center">
    <a href="browse_farms.php" class="text-decoration-none">Browse Farms</a>
    <a href="../../auth/login.php?form=login" class="btn btn-outline-primary btn-sm">Log In</a>
  </div>
</nav>
<?php else: ?>
<?php include '../../includes/header.php'; ?>
<?php endif; ?>

<style>
.smp-wrap{max-width:1160px;margin:0 auto;padding:24px 12px 54px;}
.smp-title{font-weight:800;font-size:clamp(24px,3vw,32px);color:#194966;margin:0 0 6px;}
.smp-subtitle{color:#637d92;margin-bottom:22px;}
.smp-tools{display:flex;gap:10px;flex-wrap:wrap;margin-bottom:22px;}
.smp-tools input{min-width:200px;flex:1;border:1px solid #d6e5ee;border-radius:10px;padding:12px 14px;}
.smp-tools button,.smp-tools a{border:0;border-radius:10px;padding:12px 17px;background:#17638b;color:white;font-weight:700;text-decoration:none;}
.smp-tools a{background:#e7f0f7;color:#174d70;}
.smp-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(210px,1fr));gap:18px;}
.smp-card-link{display:block;height:100%;color:inherit;text-decoration:none;}
.smp-card-link:hover .smp-name{text-decoration:underline;}
.smp-card{background:white;border:1px solid #e0e9ef;border-radius:14px;overflow:hidden;box-shadow:0 4px 16px rgba(15,52,78,.04);}
.smp-photo{aspect-ratio:1/1;background:#eaf2f7;display:flex;align-items:center;justify-content:center;color:#738c9d;overflow:hidden;}
.smp-photo img{width:100%;height:100%;object-fit:cover;}
.smp-info{padding:15px;}
.smp-name{font-weight:750;font-size:17px;color:#183d56;margin:0 0 8px;line-height:1.4;}
.smp-price{font-weight:800;font-size:21px;color:#0f587d;}
.smp-farm{font-size:13px;color:#647d8d;margin:8px 0;}
.smp-note{display:block;font-size:12px;color:#6b8292;margin-top:12px;}
.smp-status{display:inline-block;background:#f0f3f6;color:#5b6770;border-radius:100px;font-size:11px;font-weight:700;padding:4px 9px;}
.smp-alert{background:#e7f4fa;border:1px solid #c7e4f1;border-radius:10px;padding:16px 18px;color:#285b75;margin-bottom:18px;}
.smp-empty{padding:50px 24px;background:white;border:1px dashed #c9dce8;border-radius:15px;text-align:center;color:#587589;}
</style>

<main class="smp-wrap">
    <h1 class="smp-title">Explore Salt Products</h1>
    <p class="smp-subtitle">Discover different types of salt sold by local farms.</p>

    <?php if ($preview): ?>
        <div class="smp-alert"><strong>Seller preview:</strong> Only you can see your draft listings here. Buyers will see active products only. Ordering is not enabled yet.</div>
    <?php elseif ($viewerId > 0): ?>
        <p><a href="browse_products.php?preview=1" class="text-decoration-none">Preview my own product listings</a> <small class="text-muted">(available if you own a farm)</small></p>
    <?php endif; ?>

    <form class="smp-tools" action="browse_products.php" method="GET">
        <?php if ($preview): ?><input type="hidden" name="preview" value="1"><?php endif; ?>
        <input type="search" name="q" maxlength="100" value="<?= saltMarketEscape($search) ?>" placeholder="Search salt products or farms" aria-label="Search salt products or farms">
        <button type="submit">Search</button>
        <a href="browse_products.php<?= $preview ? '?preview=1' : '' ?>">Clear</a>
    </form>

    <?php if ($loadError): ?>
        <div class="smp-empty">Could not load product listings. Please check the products table.</div>
    <?php elseif (!$products): ?>
        <div class="smp-empty">
            <?php if ($preview): ?>No products found in your farm yet.<?php else: ?>No published salt products yet. Sellers' draft products are not shown to buyers.<?php endif; ?>
        </div>
    <?php else: ?>
        <div class="smp-grid">
            <?php foreach ($products as $product): ?>
                <article class="smp-card">
                    <a class="smp-card-link" href="product_details.php?product_id=<?= (int) $product['product_id'] ?><?= $preview ? '&amp;preview=1' : '' ?>">
                    <div class="smp-photo">
                        <?php
                        $photo = (string) ($product['product_photo'] ?? '');
                        $safePhoto = preg_match('~^uploads/products/[a-zA-Z0-9_.-]+$~', $photo) === 1;
                        ?>
                        <?php if ($safePhoto): ?>
                            <img src="<?= saltMarketEscape('../../' . $photo) ?>" alt="<?= saltMarketEscape($product['product_name']) ?>">
                        <?php else: ?>
                            No product picture
                        <?php endif; ?>
                    </div>
                    <div class="smp-info">
                        <h2 class="smp-name"><?= saltMarketEscape($product['product_name']) ?></h2>
                        <div class="smp-price">₱<?= number_format((float) $product['price_per_sack'], 2) ?></div>
                        <small class="text-muted">per sack · <?= number_format((float) $product['kg_per_sack'], 2) ?> kg</small>
                        <div class="smp-farm">Sold by <?= saltMarketEscape($product['farm_name']) ?></div>
                        <?php if ($preview): ?><span class="smp-status"><?= saltMarketEscape(ucfirst($product['status'])) ?></span><?php endif; ?>
                        <span class="smp-note">View Product Details →</span>
                    </div>
                    </a>
                </article>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>
</main>

<?php if ($is_guest): ?>
</body>
</html>
<?php else: ?>
<?php include '../../includes/footer.php'; ?>
<?php endif; ?>
