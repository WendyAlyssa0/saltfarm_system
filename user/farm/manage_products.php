<?php
require_once '../../includes/auth_check.php';
require_once '../../config/database.php';
require_once '../../includes/seller_check.php';

$base_url = '/saltfarm_system';
requireApprovedSeller($conn, $base_url);

$user_id = (int) ($_SESSION['user_id'] ?? 0);
if (empty($_SESSION['product_csrf'])) {
    $_SESSION['product_csrf'] = bin2hex(random_bytes(32));
}

function saltProductH($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

$stmt = mysqli_prepare($conn, 'SELECT farm_id, farm_name FROM farms WHERE farmer_id = ? LIMIT 1');
if (!$stmt) {
    http_response_code(500);
    exit('Could not load farm profile.');
}
mysqli_stmt_bind_param($stmt, 'i', $user_id);
mysqli_stmt_execute($stmt);
$result = mysqli_stmt_get_result($stmt);
$farm = $result ? mysqli_fetch_assoc($result) : null;
mysqli_stmt_close($stmt);

$productError = '';
$statusError = '';

// Product status changes: POST-only, CSRF protected, and restricted to this seller's farm.
// Publishing affects visibility only. It does not enable ordering or deduct stock.
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['product_status_action'])) {
    try {
        if (!$farm) {
            throw new InvalidArgumentException('Create your farm before managing products.');
        }
        $submittedToken = $_POST['product_csrf'] ?? null;
        if (!is_string($submittedToken) || !hash_equals($_SESSION['product_csrf'], $submittedToken)) {
            throw new InvalidArgumentException('Security token expired. Refresh the page and try again.');
        }

        $action = $_POST['product_status_action'];
        $idRaw = $_POST['product_id'] ?? null;
        if (!is_string($action) || !in_array($action, ['activate', 'deactivate'], true) ||
            !is_string($idRaw) || !ctype_digit($idRaw) || (int) $idRaw <= 0) {
            throw new InvalidArgumentException('Invalid product action.');
        }

        $productId = (int) $idRaw;
        $farmId = (int) $farm['farm_id'];
        $lookup = mysqli_prepare($conn,
            'SELECT p.product_name, p.status, p.price_per_sack, p.kg_per_sack,
                    COALESCE((SELECT SUM(pi.allocated_kg)
                              FROM product_inventory pi WHERE pi.product_id = p.product_id), 0) AS allocated_kg
             FROM products p WHERE p.product_id = ? AND p.farm_id = ? LIMIT 1'
        );
        if (!$lookup) {
            throw new RuntimeException('Could not load product status.');
        }
        mysqli_stmt_bind_param($lookup, 'ii', $productId, $farmId);
        mysqli_stmt_execute($lookup);
        $productRow = mysqli_fetch_assoc(mysqli_stmt_get_result($lookup)) ?: null;
        mysqli_stmt_close($lookup);
        if (!$productRow) {
            throw new InvalidArgumentException('Product was not found in your farm.');
        }

        $currentStatus = (string) $productRow['status'];
        if ($action === 'activate') {
            if (!in_array($currentStatus, ['draft', 'inactive'], true)) {
                throw new InvalidArgumentException('This product is already active.');
            }
            $productKgPerSack = (float) $productRow['kg_per_sack'];
            if ((float) $productRow['price_per_sack'] <= 0 || $productKgPerSack <= 0) {
                throw new InvalidArgumentException('Set a valid price and kilograms per sack before activating.');
            }
            if ((float) $productRow['allocated_kg'] + 0.000001 < $productKgPerSack) {
                throw new InvalidArgumentException(
                    'Assign at least one sack worth of product stock before activating. Use Seller > Inventory > Product Stock.'
                );
            }
            $newStatus = 'active';
        } else {
            if ($currentStatus !== 'active') {
                throw new InvalidArgumentException('Only active products can be deactivated.');
            }
            $newStatus = 'inactive';
        }

        // Include the old status to avoid overwriting another simultaneous status change.
        $update = mysqli_prepare($conn,
            'UPDATE products SET status = ? WHERE product_id = ? AND farm_id = ? AND status = ?'
        );
        if (!$update) {
            throw new RuntimeException('Could not prepare product status update.');
        }
        mysqli_stmt_bind_param($update, 'siis', $newStatus, $productId, $farmId, $currentStatus);
        mysqli_stmt_execute($update);
        $affected = mysqli_stmt_affected_rows($update);
        mysqli_stmt_close($update);
        if ($affected !== 1) {
            throw new InvalidArgumentException('Product status changed elsewhere. Refresh and try again.');
        }

        $_SESSION['flash_modal'] = [
            'icon' => 'success',
            'title' => $newStatus === 'active' ? 'Product Activated' : 'Product Deactivated',
            'text' => $newStatus === 'active'
                ? 'Your salt product is now visible to buyers. Ordering is still disabled.'
                : 'Your salt product is now hidden from regular buyers.',
        ];
        $_SESSION['product_csrf'] = bin2hex(random_bytes(32));
        header('Location: manage_products.php#my-product-listings', true, 303);
        exit;
    } catch (Throwable $e) {
        error_log('SaltFarm product status: ' . $e->getMessage());
        $statusError = ($e instanceof InvalidArgumentException)
            ? $e->getMessage()
            : 'Could not update product status. Please retry or contact the administrator.';
    }
}
$old = [
    'product_name' => '',
    'quality_description' => '',
    'description' => '',
    'price_per_sack' => '',
    'kg_per_sack' => '',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !isset($_POST['product_status_action'])) {
    $savedFilePath = null;

    foreach ($old as $key => $_) {
        $old[$key] = trim((string) ($_POST[$key] ?? ''));
    }

    try {
        if (!$farm) {
            throw new InvalidArgumentException('Create a farm profile before adding products.');
        }
        $token = (string) ($_POST['product_csrf'] ?? '');
        if (!hash_equals((string) $_SESSION['product_csrf'], $token)) {
            throw new InvalidArgumentException('Security token expired. Refresh this page and try again.');
        }

        $productName = $old['product_name'];
        $quality = $old['quality_description'];
        $description = $old['description'];
        $priceRaw = $old['price_per_sack'];
        $kgRaw = $old['kg_per_sack'];

        if ($productName === '' || strlen($productName) > 150 ||
            $quality === '' || strlen($quality) > 2000 ||
            $description === '' || strlen($description) > 5000) {
            throw new InvalidArgumentException('Complete the product name, quality and description within the allowed lengths.');
        }

        if (!is_numeric($priceRaw) || !is_numeric($kgRaw)) {
            throw new InvalidArgumentException('Enter valid numbers for price and kilograms per sack.');
        }

        $pricePerSack = round((float) $priceRaw, 2);
        $kgPerSack = round((float) $kgRaw, 2);
        if (!is_finite($pricePerSack) || !is_finite($kgPerSack) ||
            $pricePerSack <= 0 || $kgPerSack <= 0 ||
            $pricePerSack > 99999999.99 || $kgPerSack > 99999999.99) {
            throw new InvalidArgumentException('Price and kilograms per sack must be greater than zero.');
        }

        $photo = $_FILES['product_photo'] ?? null;
        if (!$photo || (int) ($photo['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            throw new InvalidArgumentException('Choose a JPG, PNG or WEBP product picture.');
        }
        $tmp = (string) ($photo['tmp_name'] ?? '');
        if (!is_uploaded_file($tmp)) {
            throw new InvalidArgumentException('The uploaded picture was not received correctly.');
        }
        if ((int) $photo['size'] <= 0 || (int) $photo['size'] > 5 * 1024 * 1024) {
            throw new InvalidArgumentException('Product picture must be 5 MB or smaller.');
        }

        $mime = (new finfo(FILEINFO_MIME_TYPE))->file($tmp);
        $allowedTypes = [
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'image/webp' => 'webp',
        ];
        if (!isset($allowedTypes[$mime]) || @getimagesize($tmp) === false) {
            throw new InvalidArgumentException('Only valid JPG, PNG or WEBP pictures are allowed.');
        }

        $uploadDir = __DIR__ . '/../../uploads/products/';
        if (!is_dir($uploadDir) && !mkdir($uploadDir, 0755, true) && !is_dir($uploadDir)) {
            throw new RuntimeException('Could not create product upload directory.');
        }

        $filename = 'salt_' . (int) $farm['farm_id'] . '_' . bin2hex(random_bytes(12)) . '.' . $allowedTypes[$mime];
        $savedFilePath = $uploadDir . $filename;
        if (!move_uploaded_file($tmp, $savedFilePath)) {
            $savedFilePath = null;
            throw new RuntimeException('Could not store the product photo.');
        }

        $productPhoto = 'uploads/products/' . $filename;
        $farmId = (int) $farm['farm_id'];
        $insert = mysqli_prepare($conn,
            "INSERT INTO products
             (farm_id, product_name, description, quality_description, product_photo,
              price_per_sack, kg_per_sack, status)
             VALUES (?, ?, ?, ?, ?, ?, ?, 'draft')"
        );
        if (!$insert) {
            throw new RuntimeException('Could not prepare product record.');
        }
        mysqli_stmt_bind_param($insert, 'issssdd',
            $farmId, $productName, $description, $quality, $productPhoto,
            $pricePerSack, $kgPerSack
        );
        if (!mysqli_stmt_execute($insert)) {
            throw new RuntimeException('Could not save product record.');
        }
        mysqli_stmt_close($insert);

        $_SESSION['flash_modal'] = [
            'icon' => 'success',
            'title' => 'Product Saved',
            'text' => 'Your salt product has been saved as a draft.',
        ];
        $_SESSION['product_csrf'] = bin2hex(random_bytes(32));
        header('Location: manage_products.php', true, 303);
        exit();

    } catch (Throwable $e) {
        if ($savedFilePath && is_file($savedFilePath)) {
            @unlink($savedFilePath);
        }
        error_log('SaltFarm product save: ' . $e->getMessage());
        $productError = $e instanceof InvalidArgumentException
            ? $e->getMessage()
            : 'Could not save the product. Please check the form or contact the administrator.';
    }
}

$products = [];
if ($farm) {
    $farmId = (int) $farm['farm_id'];
    $list = mysqli_prepare($conn,
        'SELECT p.product_id, p.product_name, p.product_photo, p.price_per_sack,
                p.kg_per_sack, p.status,
                COALESCE((SELECT SUM(pi.allocated_kg) FROM product_inventory pi
                          WHERE pi.product_id = p.product_id), 0) AS allocated_kg
         FROM products p WHERE p.farm_id = ? ORDER BY p.product_id DESC'
    );
    if ($list) {
        mysqli_stmt_bind_param($list, 'i', $farmId);
        mysqli_stmt_execute($list);
        $listResult = mysqli_stmt_get_result($list);
        if ($listResult) {
            $products = mysqli_fetch_all($listResult, MYSQLI_ASSOC);
        }
        mysqli_stmt_close($list);
    }
}

include '../../includes/header.php';
?>

<div class="container py-4" style="max-width: 950px;">
    <h2 class="mb-2">My Salt Products</h2>
    <p class="text-muted">Manage the different types of salt you sell.</p>

    <?php if (!$farm): ?>
        <div class="alert alert-warning">Please create your farm profile first.</div>
    <?php else: ?>
        <div class="card p-4 mb-4">
            <h4><?= saltProductH($farm['farm_name']) ?></h4>
            <p class="text-muted">Add a salt product with its own picture, quality and price.</p>

            <?php if ($productError !== ''): ?>
                <div class="alert alert-danger" role="alert"><?= saltProductH($productError) ?></div>
            <?php endif; ?>

            <h4 class="mb-3">Add Salt Product</h4>
            <form method="POST" enctype="multipart/form-data">
                <input type="hidden" name="product_csrf"
                       value="<?= saltProductH($_SESSION['product_csrf']) ?>">

                <div class="mb-3">
                    <label class="form-label" for="product_name">Salt Product Name <span class="text-danger">*</span></label>
                    <input class="form-control" type="text" id="product_name" name="product_name"
                           maxlength="150" placeholder="e.g. Coarse Salt"
                           value="<?= saltProductH($old['product_name']) ?>" required>
                </div>

                <div class="mb-3">
                    <label class="form-label" for="product_photo">Salt Product Picture <span class="text-danger">*</span></label>
                    <input class="form-control" type="file" id="product_photo" name="product_photo"
                           accept=".jpg,.jpeg,.png,.webp" required>
                    <small class="text-muted">JPG, PNG or WEBP, maximum 5 MB.</small>
                </div>

                <div class="mb-3">
                    <label class="form-label" for="quality_description">Salt Quality <span class="text-danger">*</span></label>
                    <textarea class="form-control" id="quality_description" name="quality_description"
                              rows="3" maxlength="2000" placeholder="Describe the quality and appearance of the salt"
                              required><?= saltProductH($old['quality_description']) ?></textarea>
                </div>

                <div class="mb-3">
                    <label class="form-label" for="description">Product Description <span class="text-danger">*</span></label>
                    <textarea class="form-control" id="description" name="description"
                              rows="3" maxlength="5000" placeholder="Describe the salt and its common uses"
                              required><?= saltProductH($old['description']) ?></textarea>
                </div>

                <div class="mb-3">
                    <label class="form-label" for="price_per_sack">Price per Sack (PHP) <span class="text-danger">*</span></label>
                    <input class="form-control" type="number" id="price_per_sack" name="price_per_sack"
                           min="0.01" max="99999999.99" step="0.01"
                           value="<?= saltProductH($old['price_per_sack']) ?>" required>
                </div>

                <div class="mb-3">
                    <label class="form-label" for="kg_per_sack">Kilograms per Sack <span class="text-danger">*</span></label>
                    <input class="form-control" type="number" id="kg_per_sack" name="kg_per_sack"
                           min="0.01" max="99999999.99" step="0.01"
                           value="<?= saltProductH($old['kg_per_sack']) ?>" required>
                </div>

                <button type="submit" class="btn btn-primary">Save Product</button>
            </form>
        </div>

        <div class="card p-4" id="my-product-listings">
            <h4 class="mb-3">My Product Listings</h4>
            <p class="text-muted small">Activate a product to show it to buyers. Even active products cannot be ordered yet.</p>
            <?php if ($statusError !== ''): ?>
                <div class="alert alert-danger" role="alert"><?= saltProductH($statusError) ?></div>
            <?php endif; ?>
            <?php if (!$products): ?>
                <p class="text-muted mb-0">No salt products added yet.</p>
            <?php else: ?>
                <div class="row g-3">
                    <?php foreach ($products as $product): ?>
                        <div class="col-12 col-md-6">
                            <div class="border rounded p-3 h-100">
                                <?php if (!empty($product['product_photo'])): ?>
                                    <img src="<?= saltProductH('../../' . $product['product_photo']) ?>"
                                         alt="Product picture" class="rounded mb-2"
                                         style="width:100%;max-height:180px;object-fit:cover;">
                                <?php endif; ?>
                                <h5><?= saltProductH($product['product_name']) ?></h5>
                                <p class="mb-1">₱<?= number_format((float) $product['price_per_sack'], 2) ?> / sack</p>
                                <small class="text-muted"><?= number_format((float) $product['kg_per_sack'], 2) ?> kg / sack</small>
                                <div class="mt-2">
                                    <?php if ($product['status'] === 'active'): ?>
                                        <span class="badge bg-success">Active</span>
                                    <?php elseif ($product['status'] === 'inactive'): ?>
                                        <span class="badge bg-secondary">Inactive</span>
                                    <?php else: ?>
                                        <span class="badge bg-secondary">Draft</span>
                                    <?php endif; ?>
                                </div>
                                <p class="small text-muted mt-2 mb-2">
                                    Assigned stock: <?= number_format((float) $product['allocated_kg'], 2) ?> kg
                                </p>
                                <div class="d-flex flex-wrap gap-2 align-items-center">
                                    <?php if ($product['status'] === 'active'): ?>
                                        <form method="POST" onsubmit="return saltConfirmSubmit(event, this, 'Hide this product from buyers?');">
                                            <input type="hidden" name="product_csrf" value="<?= saltProductH($_SESSION['product_csrf']) ?>">
                                            <input type="hidden" name="product_id" value="<?= (int) $product['product_id'] ?>">
                                            <input type="hidden" name="product_status_action" value="deactivate">
                                            <button class="btn btn-outline-danger btn-sm" type="submit">Deactivate</button>
                                        </form>
                                    <?php else: ?>
                                        <form method="POST" onsubmit="return saltConfirmSubmit(event, this, 'Publish this product to the Buyer Marketplace? Ordering will still be disabled.');">
                                            <input type="hidden" name="product_csrf" value="<?= saltProductH($_SESSION['product_csrf']) ?>">
                                            <input type="hidden" name="product_id" value="<?= (int) $product['product_id'] ?>">
                                            <input type="hidden" name="product_status_action" value="activate">
                                            <button class="btn btn-success btn-sm" type="submit">Activate</button>
                                        </form>
                                    <?php endif; ?>
                                    <a class="btn btn-outline-primary btn-sm" href="../inventory/product_stock.php?product_id=<?= (int) $product['product_id'] ?>">Product Stock</a>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    <?php endif; ?>
</div>

<?php include '../../includes/footer.php'; ?>
