<?php
require_once '../../includes/optional_auth.php';
require_once '../../config/database.php';

function sfShopEscape($value): string
{
    return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES, 'UTF-8');
}

$farmId = filter_input(INPUT_GET, 'farm_id', FILTER_VALIDATE_INT);
$farmId = ($farmId !== false && $farmId !== null && $farmId > 0) ? $farmId : 0;
$viewerId = (int) ($_SESSION['user_id'] ?? 0);
$preview = (($_GET['preview'] ?? '') === '1' && $viewerId > 0);
$farm = null;
$products = [];
$loadError = false;

if ($farmId > 0) {
    $farmSql = "SELECT f.farm_id, f.farmer_id, f.farm_name, f.description,
                       f.location, f.farm_photo, f.availability_status,
                       u.seller_status, u.status AS seller_account_status
                FROM farms AS f
                INNER JOIN users AS u ON u.user_id = f.farmer_id
                WHERE f.farm_id = ?";

    if ($preview) {
        // Draft previews are PRIVATE to the account that owns this farm.
        $farmSql .= ' AND f.farmer_id = ? LIMIT 1';
        $stmt = mysqli_prepare($conn, $farmSql);
        if ($stmt) {
            mysqli_stmt_bind_param($stmt, 'ii', $farmId, $viewerId);
        }
    } else {
        // Normal shoppers see shops only if the farm and its seller are available.
        $farmSql .= " AND f.availability_status = 'available'
                      AND u.seller_status = 'approved'
                      AND u.status = 'active' LIMIT 1";
        $stmt = mysqli_prepare($conn, $farmSql);
        if ($stmt) {
            mysqli_stmt_bind_param($stmt, 'i', $farmId);
        }
    }

    if ($stmt) {
        if (mysqli_stmt_execute($stmt)) {
            $result = mysqli_stmt_get_result($stmt);
            if ($result) {
                $farm = mysqli_fetch_assoc($result) ?: null;
            }
        }
        mysqli_stmt_close($stmt);
    }
}

if ($farm) {
    if ($preview) {
        $productsSql = 'SELECT product_id, product_name, product_photo,
                               price_per_sack, kg_per_sack, status
                        FROM products WHERE farm_id = ?
                        ORDER BY created_at DESC, product_id DESC';
    } else {
        $productsSql = "SELECT product_id, product_name, product_photo,
                               price_per_sack, kg_per_sack, status
                        FROM products WHERE farm_id = ? AND status = 'active'
                        ORDER BY created_at DESC, product_id DESC";
    }
    $stmt = mysqli_prepare($conn, $productsSql);
    if (!$stmt) {
        $loadError = true;
    } else {
        mysqli_stmt_bind_param($stmt, 'i', $farmId);
        if (mysqli_stmt_execute($stmt)) {
            $result = mysqli_stmt_get_result($stmt);
            if ($result) {
                while ($row = mysqli_fetch_assoc($result)) {
                    $products[] = $row;
                }
            } else {
                $loadError = true;
            }
        } else {
            $loadError = true;
        }
        mysqli_stmt_close($stmt);
    }
} else {
    http_response_code(404);
}

$farmPhoto = trim((string) ($farm['farm_photo'] ?? ''));
// Farm photos may be stored as either uploads/farms/name.jpg or the filename.
$farmPhoto = str_replace('\\', '/', $farmPhoto);
if (preg_match('~^uploads/farms/[a-zA-Z0-9_.-]+$~', $farmPhoto) === 1) {
    $farmPhotoUrl = '../../' . $farmPhoto;
} elseif (preg_match('~^[a-zA-Z0-9_.-]+$~', $farmPhoto) === 1 && $farmPhoto !== '') {
    $farmPhotoUrl = '../../uploads/farms/' . $farmPhoto;
} else {
    $farmPhotoUrl = '';
}

if ($is_guest):
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Farm Shop | SaltFarm Marketplace</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <style>body{background:#f3f8fc;font-family:Inter,'Segoe UI',Arial,sans-serif;color:#143c57;}</style>
</head>
<body>
<nav class="navbar navbar-light bg-white border-bottom px-3 px-md-5 py-3 mb-4">
    <a class="navbar-brand fw-bold" href="browse_products.php" style="color:#174d70">SaltFarm Marketplace</a>
    <a href="../../auth/login.php?form=login" class="btn btn-outline-primary btn-sm">Log In</a>
</nav>
<?php else: ?>
<?php include '../../includes/header.php'; ?>
<?php endif; ?>

<style>
.sfs-wrap{max-width:1120px;margin:0 auto;padding:24px 12px 60px;color:#183d56;}
.sfs-back{display:inline-block;color:#236a92;font-weight:700;text-decoration:none;margin-bottom:20px;}
.sfs-back:hover{text-decoration:underline;}
.sfs-hero{display:flex;align-items:center;gap:24px;background:#fff;border:1px solid #dce8f0;border-radius:15px;padding:24px;box-shadow:0 5px 22px rgba(21,74,103,.05);}
.sfs-farm-photo{flex:none;width:140px;height:140px;overflow:hidden;display:flex;align-items:center;justify-content:center;background:#eaf2f7;color:#6f899b;border-radius:12px;}
.sfs-farm-photo img{width:100%;height:100%;object-fit:cover;}
.sfs-farm-name{font-size:clamp(24px,3.5vw,33px);font-weight:800;margin:0 0 10px;overflow-wrap:anywhere;}
.sfs-location{font-size:14px;color:#607c90;margin-bottom:10px;}
.sfs-description{margin:0;color:#37576d;white-space:pre-line;overflow-wrap:anywhere;line-height:1.6;}
.sfs-title{font-size:23px;font-weight:800;margin:30px 0 16px;}
.sfs-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(210px,1fr));gap:18px;}
.sfs-card{border:1px solid #e0e9ef;border-radius:14px;overflow:hidden;background:white;box-shadow:0 4px 16px rgba(15,52,78,.04);}
.sfs-card a{color:inherit;text-decoration:none;display:block;height:100%;}
.sfs-card a:hover .sfs-product-name{text-decoration:underline;}
.sfs-product-photo{aspect-ratio:1/1;display:flex;align-items:center;justify-content:center;background:#eaf2f7;color:#738c9d;overflow:hidden;}
.sfs-product-photo img{width:100%;height:100%;object-fit:cover;}
.sfs-product-body{padding:15px;}
.sfs-product-name{font-size:17px;font-weight:800;color:#183d56;margin-bottom:8px;overflow-wrap:anywhere;}
.sfs-price{font-size:21px;font-weight:800;color:#17638b;}
.sfs-muted{font-size:13px;color:#6b8292;}
.sfs-badge{display:inline-block;margin-top:10px;border-radius:99px;background:#edf1f5;color:#586d7c;font-weight:750;font-size:12px;padding:5px 11px;}
.sfs-empty{border:1px dashed #c3d9e6;border-radius:14px;background:#fff;text-align:center;padding:50px 24px;color:#587487;}
@media(max-width:640px){.sfs-hero{flex-direction:column;align-items:flex-start;padding:17px;gap:15px;}.sfs-farm-photo{width:100%;height:180px;}}
</style>

<main class="sfs-wrap">
    <a class="sfs-back" href="browse_products.php<?= $preview ? '?preview=1' : '' ?>">&larr; Back to Browse Products</a>

    <?php if (!$farm): ?>
        <div class="sfs-empty">
            <h1 style="font-size:23px;font-weight:800">Farm Shop not available</h1>
            <p class="mb-0">This farm might be unavailable, or you may not have permission to preview it.</p>
        </div>
    <?php else: ?>
        <?php if ($preview): ?>
            <div class="alert alert-info">
                <strong>Seller Preview:</strong> Only you can see your own Draft products here. These products are hidden from regular buyers and cannot be ordered yet.
                <a href="farm_shop.php?farm_id=<?= (int) $farmId ?>">Exit Preview</a>
            </div>
        <?php endif; ?>

        <section class="sfs-hero" aria-label="Farm shop information">
            <div class="sfs-farm-photo">
                <?php if ($farmPhotoUrl): ?>
                    <img src="<?= sfShopEscape($farmPhotoUrl) ?>" alt="<?= sfShopEscape($farm['farm_name']) ?> farm photo">
                <?php else: ?>
                    <span>Farm Shop</span>
                <?php endif; ?>
            </div>
            <div>
                <h1 class="sfs-farm-name"><?= sfShopEscape($farm['farm_name']) ?></h1>
                <?php if (trim((string) $farm['location']) !== ''): ?>
                    <div class="sfs-location">📍 <?= sfShopEscape($farm['location']) ?></div>
                <?php endif; ?>
                <?php if (trim((string) $farm['description']) !== ''): ?>
                    <p class="sfs-description"><?= sfShopEscape($farm['description']) ?></p>
                <?php endif; ?>
            </div>
        </section>

        <h2 class="sfs-title">Products from <?= sfShopEscape($farm['farm_name']) ?></h2>

        <?php if ($loadError): ?>
            <div class="sfs-empty">Could not load this farm's products. Please check the database connection.</div>
        <?php elseif (!$products): ?>
            <div class="sfs-empty">
                <?= $preview ? 'You have not added any products to this farm yet.' : 'This farm has no published products yet.' ?>
            </div>
        <?php else: ?>
            <div class="sfs-grid">
                <?php foreach ($products as $product): ?>
                    <?php
                    $photo = (string) ($product['product_photo'] ?? '');
                    $safePhoto = preg_match('~^uploads/products/[a-zA-Z0-9_.-]+$~', $photo) === 1;
                    $detailsUrl = 'product_details.php?product_id=' . (int) $product['product_id'] . ($preview ? '&preview=1' : '');
                    ?>
                    <article class="sfs-card">
                        <a href="<?= sfShopEscape($detailsUrl) ?>" aria-label="View <?= sfShopEscape($product['product_name']) ?> details">
                            <div class="sfs-product-photo">
                                <?php if ($safePhoto): ?>
                                    <img src="<?= sfShopEscape('../../' . $photo) ?>" alt="<?= sfShopEscape($product['product_name']) ?>">
                                <?php else: ?>
                                    <span>No product picture</span>
                                <?php endif; ?>
                            </div>
                            <div class="sfs-product-body">
                                <h3 class="sfs-product-name"><?= sfShopEscape($product['product_name']) ?></h3>
                                <div class="sfs-price">₱<?= number_format((float) $product['price_per_sack'], 2) ?></div>
                                <div class="sfs-muted">Per sack · <?= number_format((float) $product['kg_per_sack'], 2) ?> kg per sack</div>
                                <?php if ($preview): ?>
                                    <span class="sfs-badge"><?= sfShopEscape(ucfirst($product['status'])) ?></span>
                                <?php endif; ?>
                                <div class="sfs-muted mt-2">View Product Details &rarr;</div>
                            </div>
                        </a>
                    </article>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    <?php endif; ?>
</main>

<?php if ($is_guest): ?>
</body>
</html>
<?php else: ?>
<?php include '../../includes/footer.php'; ?>
<?php endif; ?>
