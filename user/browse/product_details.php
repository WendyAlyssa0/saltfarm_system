<?php
require_once '../../includes/optional_auth.php';
require_once '../../config/database.php';

function saltDetailEscape($value): string
{
    return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES, 'UTF-8');
}

$productId = filter_input(INPUT_GET, 'product_id', FILTER_VALIDATE_INT);
$productId = ($productId !== false && $productId !== null && $productId > 0) ? $productId : 0;
$viewerId = (int) ($_SESSION['user_id'] ?? 0);
$preview = (($_GET['preview'] ?? '') === '1' && $viewerId > 0);
$product = null;

if ($productId > 0) {
    $sql = "SELECT p.product_id, p.product_name, p.description, p.quality_description,
                   p.product_photo, p.price_per_sack, p.kg_per_sack, p.status,
                   f.farm_id, f.farm_name, f.location, f.description AS farm_description
            FROM products AS p
            INNER JOIN farms AS f ON f.farm_id = p.farm_id";

    if ($preview) {
        // A seller may preview ONLY products belonging to their own account.
        $sql .= ' WHERE p.product_id = ? AND f.farmer_id = ? LIMIT 1';
        $stmt = mysqli_prepare($conn, $sql);
        if ($stmt) {
            mysqli_stmt_bind_param($stmt, 'ii', $productId, $viewerId);
        }
    } else {
        // Public visitors may never view draft or inactive product details.
        $sql .= " INNER JOIN users AS u ON u.user_id = f.farmer_id
                  WHERE p.product_id = ?
                    AND p.status = 'active'
                    AND f.availability_status = 'available'
                    AND u.seller_status = 'approved'
                    AND u.status = 'active'
                  LIMIT 1";
        $stmt = mysqli_prepare($conn, $sql);
        if ($stmt) {
            mysqli_stmt_bind_param($stmt, 'i', $productId);
        }
    }

    if ($stmt) {
        if (mysqli_stmt_execute($stmt)) {
            $result = mysqli_stmt_get_result($stmt);
            if ($result) {
                $product = mysqli_fetch_assoc($result) ?: null;
            }
        }
        mysqli_stmt_close($stmt);
    }
}

if (!$product) {
    http_response_code(404);
}

$backHref = 'browse_products.php' . ($preview ? '?preview=1' : '');
$photo = (string) ($product['product_photo'] ?? '');
$hasPhoto = preg_match('~^uploads/products/[a-zA-Z0-9_.-]+$~', $photo) === 1;

if ($is_guest):
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Salt Product Details | SaltFarm Marketplace</title>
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
.spd-wrap{max-width:1060px;margin:0 auto;padding:24px 12px 60px;color:#183d56;}
.spd-back{display:inline-flex;align-items:center;color:#236a92;text-decoration:none;font-weight:650;margin-bottom:20px;}
.spd-back:hover{text-decoration:underline;}
.spd-card{display:grid;grid-template-columns:minmax(0,1fr) minmax(0,1fr);gap:28px;padding:25px;background:#fff;border:1px solid #dce8f0;border-radius:15px;box-shadow:0 5px 22px rgba(21,74,103,.05);}
.spd-photo{aspect-ratio:1/1;background:#eef4f8;border-radius:12px;overflow:hidden;display:flex;align-items:center;justify-content:center;color:#7b94a5;}
.spd-photo img{width:100%;height:100%;object-fit:contain;}
.spd-name{font-weight:800;font-size:clamp(24px,3.4vw,34px);line-height:1.25;margin-bottom:12px;overflow-wrap:anywhere;}
.spd-price{font-weight:850;font-size:clamp(26px,4vw,36px);color:#17638b;margin:15px 0 5px;}
.spd-muted{font-size:14px;color:#698295;}
.spd-seller{margin:22px 0;padding:15px;background:#f3f8fc;border:1px solid #e1edf4;border-radius:10px;}
.spd-seller-name{font-weight:750;font-size:17px;color:#194d6d;}
.spd-badge{display:inline-block;padding:5px 11px;border-radius:99px;background:#edf1f5;color:#586d7c;font-weight:750;font-size:12px;margin-top:12px;}
.spd-disabled{width:100%;margin-top:18px;background:#eef2f6;border:1px solid #dce5ed;color:#6a7c8c;border-radius:9px;font-weight:700;padding:13px;cursor:not-allowed;}
.spd-info{background:white;border:1px solid #e0e9f0;border-radius:15px;padding:24px;margin-top:22px;}
.spd-info h2{font-size:20px;font-weight:800;margin-bottom:12px;}
.spd-copy{color:#37576d;white-space:pre-line;overflow-wrap:anywhere;line-height:1.65;}
.spd-note{margin-top:12px;color:#697f91;font-size:13px;}
.spd-empty{background:white;border:1px dashed #c3d9e6;text-align:center;border-radius:14px;padding:55px 24px;color:#587487;}
@media(max-width:720px){.spd-card{grid-template-columns:1fr;padding:16px;gap:18px;}.spd-info{padding:18px;}}
</style>

<main class="spd-wrap">
    <a class="spd-back" href="<?= saltDetailEscape($backHref) ?>">&larr; Back to Browse Products</a>

    <?php if (!$product): ?>
        <div class="spd-empty">
            <h1 style="font-size:23px;font-weight:800">Product not available</h1>
            <p class="mb-0">This product may be a draft, unavailable, or does not exist.</p>
        </div>
    <?php else: ?>
        <?php if ($preview): ?>
            <div class="alert alert-info">
                <strong>Seller Preview:</strong> This product is visible only to its owner while previewing. Draft products are hidden from regular buyers.
            </div>
        <?php endif; ?>

        <section class="spd-card" aria-label="Salt product details">
            <div class="spd-photo">
                <?php if ($hasPhoto): ?>
                    <img src="<?= saltDetailEscape('../../' . $photo) ?>"
                         alt="<?= saltDetailEscape($product['product_name']) ?>">
                <?php else: ?>
                    <span>No product picture</span>
                <?php endif; ?>
            </div>
            <div>
                <h1 class="spd-name"><?= saltDetailEscape($product['product_name']) ?></h1>
                <div class="spd-price">₱<?= number_format((float) $product['price_per_sack'], 2) ?></div>
                <div class="spd-muted">Per sack · <?= number_format((float) $product['kg_per_sack'], 2) ?> kg per sack</div>

                <?php if ($preview): ?>
                    <span class="spd-badge"><?= saltDetailEscape(ucfirst($product['status'])) ?></span>
                <?php endif; ?>

                <div class="spd-seller">
                    <div class="spd-muted mb-1">Sold by</div>
                    <a class="spd-seller-name" href="farm_shop.php?farm_id=<?= (int) $product['farm_id'] ?><?= $preview ? '&amp;preview=1' : '' ?>" style="text-decoration:none;display:inline-block;">
                        <?= saltDetailEscape($product['farm_name']) ?> &rarr;
                    </a>
                    <?php if (!empty($product['location'])): ?>
                        <div class="spd-muted mt-1"><?= saltDetailEscape($product['location']) ?></div>
                    <?php endif; ?>
                    <div class="spd-note">Click the farm name to see all products from this seller.</div>
                </div>

                <button type="button" class="spd-disabled" disabled>Ordering Coming Soon</button>
                <p class="spd-note">Product-specific stock and checkout are not connected yet. No orders can be placed here.</p>
            </div>
        </section>

        <section class="spd-info">
            <h2>Salt Quality</h2>
            <div class="spd-copy"><?= saltDetailEscape($product['quality_description'] ?: 'No quality description provided.') ?></div>
        </section>
        <section class="spd-info">
            <h2>Product Description</h2>
            <div class="spd-copy"><?= saltDetailEscape($product['description'] ?: 'No product description provided.') ?></div>
        </section>
    <?php endif; ?>
</main>

<?php if ($is_guest): ?>
</body>
</html>
<?php else: ?>
<?php include '../../includes/footer.php'; ?>
<?php endif; ?>
