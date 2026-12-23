<?php
include("../../includes/auth_check.php");
include("../../config/database.php");
include("../../includes/notify_helper.php");

$base_url = "/saltfarm_system";

if ($_SESSION['role'] != 'user') {
    header("Location: " . $base_url . "/auth/login.php");
    exit();
}

$user_id = intval($_SESSION['user_id']);
$error = null;


function showAlertAndRedirect($icon, $title, $text, $redirect)
{
    $_SESSION['flash_modal'] = [
        'icon' => $icon,
        'title' => $title,
        'text' => $text
    ];

    header("Location: " . $redirect, true, 303);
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

function cleanLabel($value)
{
    $value = strtolower(trim((string)$value));

    if ($value == 'bank_deposit') {
        return "Bank";
    }

    if ($value == 'pending_verification') {
        return "For review";
    }

    if ($value == '') {
        return "Not set";
    }

    return ucfirst(str_replace("_", " ", $value));
}

function paymentLabel($method)
{
    $method = strtolower(trim((string)$method));

    if ($method == 'bank_deposit') {
        return "Bank";
    }

    if ($method == 'cash') {
        return "Cash";
    }

    return cleanLabel($method);
}

function orderStatusBadge($status)
{
    $status = strtolower(trim((string)$status));

    if ($status == 'completed') {
        return "<span class='sf-pill sf-green'>Completed</span>";
    } elseif ($status == 'confirmed') {
        return "<span class='sf-pill sf-blue'>Confirmed</span>";
    } elseif ($status == 'scheduled') {
        return "<span class='sf-pill sf-cyan'>Scheduled</span>";
    } elseif ($status == 'cancelled') {
        return "<span class='sf-pill sf-gray'>Cancelled</span>";
    } elseif ($status == 'rejected') {
        return "<span class='sf-pill sf-red'>Rejected</span>";
    }

    return "<span class='sf-pill sf-orange'>Pending</span>";
}

function paymentStatusBadge($status)
{
    $status = strtolower(trim((string)$status));

    if ($status == 'paid') {
        return "<span class='sf-pill sf-green'>Paid</span>";
    } elseif ($status == 'pending_verification') {
        return "<span class='sf-pill sf-orange'>For Review</span>";
    } elseif ($status == 'rejected') {
        return "<span class='sf-pill sf-red'>Rejected</span>";
    } elseif ($status == 'unpaid') {
        return "<span class='sf-pill sf-gray'>Unpaid</span>";
    }

    return "<span class='sf-pill sf-gray'>No Payment</span>";
}

function fulfillmentLabel($type)
{
    $type = strtolower(trim((string)$type));

    if ($type == 'pickup') {
        return "Pickup";
    }

    if ($type == 'delivery') {
        return "Delivery";
    }

    return cleanLabel($type);
}

function storedProofPath($proof)
{
    if (empty($proof)) {
        return "";
    }

    if (strpos($proof, "uploads/") === 0) {
        return "../../" . $proof;
    }

    return "../../uploads/" . $proof;
}

if (!isset($_GET['order_id'])) {
    showAlertAndRedirect(
        "error",
        "Invalid Request",
        "No order was selected.",
        "../orders/my_orders.php"
    );
}

$order_id = intval($_GET['order_id']);

$orderQuery = mysqli_query($conn, "
    SELECT 
        orders.*,
        farms.farm_name,
        farms.location,
        farms.contact_info,
        farms.farmer_id,
        farmer.name AS farmer_name,
        farmer.email AS farmer_email,
        farmer.contact_number AS farmer_contact,
        payments.payment_id,
        payments.payment_method,
        payments.payment_status,
        payments.proof_of_payment,
        payments.payment_date
    FROM orders
    INNER JOIN farms ON orders.farm_id = farms.farm_id
    INNER JOIN users AS farmer ON farms.farmer_id = farmer.user_id
    INNER JOIN payments ON orders.order_id = payments.order_id
    WHERE orders.order_id = '$order_id'
    AND orders.buyer_id = '$user_id'
    LIMIT 1
");

if (!$orderQuery || mysqli_num_rows($orderQuery) == 0) {
    showAlertAndRedirect(
        "error",
        "Order Not Found",
        "The selected order could not be found.",
        "../orders/my_orders.php"
    );
}

$order = mysqli_fetch_assoc($orderQuery);

$order_status = $order['order_status'] ?? 'pending';
$payment_method = $order['payment_method'] ?? '';
$payment_status = $order['payment_status'] ?? 'unpaid';
$order_quantity_sacks = floatval($order['quantity'] ?? 0);
$price_per_sack = floatval($order['price_per_unit'] ?? 0);
$total_amount = floatval($order['total_amount'] ?? 0);

if ($order_quantity_sacks <= 0 && floatval($order['quantity_kg'] ?? 0) > 0) {
    $order_quantity_sacks = floatval($order['quantity_kg']);
}

$order_quantity_sacks = round($order_quantity_sacks, 2);

if ($total_amount <= 0 && $order_quantity_sacks > 0 && $price_per_sack > 0) {
    $total_amount = round($order_quantity_sacks * $price_per_sack, 2);
}

$current_proof_path = storedProofPath($order['proof_of_payment'] ?? '');

if ($payment_method != 'bank_deposit') {
    showAlertAndRedirect(
        "warning",
        "Upload Not Required",
        "Proof upload is only for bank payments.",
        "../orders/order_details.php?order_id=$order_id"
    );
}

if ($payment_status == 'paid') {
    showAlertAndRedirect(
        "info",
        "Already Paid",
        "This order is already marked as paid.",
        "../orders/order_details.php?order_id=$order_id"
    );
}

if ($payment_status == 'pending_verification') {
    showAlertAndRedirect(
        "info",
        "Proof Submitted",
        "Your proof is waiting for review.",
        "../orders/order_details.php?order_id=$order_id"
    );
}

if ($order_status == 'cancelled' || $order_status == 'rejected' || $order_status == 'completed') {
    showAlertAndRedirect(
        "warning",
        "Upload Not Allowed",
        "You cannot upload proof for this order.",
        "../orders/order_details.php?order_id=$order_id"
    );
}

if (isset($_POST['upload_proof'])) {
    if (!isset($_FILES['proof_file']) || empty($_FILES['proof_file']['name'])) {
        $error = "Please select a proof file.";
    } else {
        $upload_dir = "../../uploads/";

        if (!is_dir($upload_dir)) {
            mkdir($upload_dir, 0755, true);
        }

        $original_name = $_FILES['proof_file']['name'];
        $tmp_name = $_FILES['proof_file']['tmp_name'];
        $file_size = intval($_FILES['proof_file']['size']);
        $file_error = intval($_FILES['proof_file']['error']);
        $file_ext = strtolower(pathinfo($original_name, PATHINFO_EXTENSION));

        $allowed_ext = ['jpg', 'jpeg', 'png', 'webp', 'pdf'];
        $allowed_mimes = [
            'jpg' => 'image/jpeg',
            'jpeg' => 'image/jpeg',
            'png' => 'image/png',
            'webp' => 'image/webp',
            'pdf' => 'application/pdf'
        ];
        $max_size = 5 * 1024 * 1024;

        // SECURITY FIX: Check the actual file MIME type, not just the extension
        $finfo = new finfo(FILEINFO_MIME_TYPE);
        $mime_type = $finfo->file($tmp_name);

        if ($file_error !== UPLOAD_ERR_OK) {
            $error = "Upload failed. Please try again.";
        } elseif (!in_array($file_ext, $allowed_ext)) {
            $error = "Only JPG, JPEG, PNG, WEBP, and PDF files are allowed.";
        } elseif (!isset($allowed_mimes[$file_ext]) || $mime_type !== $allowed_mimes[$file_ext]) {
            $error = "Invalid file type. Please upload a real image or PDF.";
        } elseif ($file_size <= 0 || $file_size > $max_size) {
            $error = "File size must be 5MB or below.";
        } else {
            $safe_file_name = "proof_order_" . $order_id . "_" . time() . "_" . bin2hex(random_bytes(4)) . "." . $file_ext;
            $target_path = $upload_dir . $safe_file_name;

            if (move_uploaded_file($tmp_name, $target_path)) {
                $safe_file_name_db = mysqli_real_escape_string($conn, $safe_file_name);

                $updatePayment = mysqli_query($conn, "
                    UPDATE payments
                    SET proof_of_payment = '$safe_file_name_db',
                        payment_status = 'pending_verification',
                        payment_date = NULL
                    WHERE order_id = '$order_id'
                    AND payment_method = 'bank_deposit'
                ");

                if ($updatePayment) {
                    
                    // SECURITY FIX: Only delete the old file AFTER the DB update succeeds
                    if (!empty($order['proof_of_payment'])) {
                        $old_path = storedProofPath($order['proof_of_payment']);
                        if (!empty($old_path) && file_exists($old_path)) {
                            @unlink($old_path);
                        }
                    }

                    notifyUser(
                        $conn,
                        $order['farmer_id'],
                        "Payment proof uploaded for Order ID: " . $order_id,
                        'seller'
                    );

                    showAlertAndRedirect(
                        "success",
                        "Proof Uploaded",
                        "Your proof was submitted.",
                        "../orders/order_details.php?order_id=$order_id"
                    );
                } else {
                    // If DB fails, delete the NEW file so we don't leave orphans
                    if (file_exists($target_path)) {
                        @unlink($target_path);
                    }

                    $error = "Failed to update payment record. Please try again.";
                }
            } else {
                $error = "Failed to upload file. Please try again.";
            }
        }
    }
}

include("../../includes/header.php");
?>

<style>
    .sf-upload-page {
        max-width: 920px; 
        margin: 0 auto; 
        display: grid;
        gap: 6px; 
    }

    .sf-required {
        color: #dc2626;
        font-weight: 700;
        margin-left: 3px;
    }

    .sf-panel {
        background: #ffffff;
        border: 1px solid #dbe7f0; 
        border-radius: 14px; 
        box-shadow: 0 6px 16px rgba(15, 23, 42, 0.04); 
        overflow: hidden;
    }

    .sf-head {
        padding: 10px 16px; 
        border-top: 3px solid #d6b77b; 
        display: flex;
        justify-content: space-between;
        align-items: center;
        gap: 10px; 
        flex-wrap: wrap;
    }

    .sf-head::before {
        content: none !important;
        display: none !important;
    }

    .sf-title {
        margin: 0;
        font-size: 19px; 
        font-weight: 900;
        color: #102a43;
        line-height: 1.1; 
    }

    .sf-btn-sm,
    .sf-actions .btn {
        border-radius: 9px; 
        padding: 7px 11px; 
        font-size: 12.5px; 
        font-weight: 800;
    }

    .sf-summary {
        padding: 11px 14px; 
    }

    .sf-summary-top,
    .sf-chip-row,
    .sf-actions {
        display: flex;
        gap: 8px; 
        flex-wrap: wrap;
        align-items: center;
    }

    .sf-summary-top {
        justify-content: space-between;
    }

    .sf-order-code {
        margin: 0;
        font-size: 16px; 
        font-weight: 900;
        color: #0f172a;
    }

    .sf-date {
        margin-top: 3px; 
        font-size: 12px; 
        color: #64748b;
        font-weight: 700;
    }

    .sf-pill {
        display: inline-flex;
        align-items: center;
        padding: 5px 9px; 
        border-radius: 999px; 
        font-size: 11px; 
        font-weight: 900;
        line-height: 1;
        white-space: nowrap;
    }

    .sf-green { background: #ecfdf5; color: #047857; }
    .sf-blue { background: #eff6ff; color: #1d4ed8; }
    .sf-cyan { background: #ecfeff; color: #0e7490; }
    .sf-orange { background: #fff7ed; color: #9a3412; }
    .sf-red { background: #fef2f2; color: #b91c1c; }
    .sf-gray { background: #f1f5f9; color: #475569; }

    .sf-chip {
        display: inline-flex;
        align-items: center;
        gap: 5px; 
        padding: 6px 9px; 
        border-radius: 999px; 
        border: 1px solid #dbe7f0; 
        background: #f8fbfd;
        color: #334155;
        font-size: 12px; 
        font-weight: 800;
        white-space: nowrap;
    }

    .sf-card-head {
        padding: 10px 14px; 
        border-bottom: 1px solid #edf2f7; 
    }

    .sf-card-title {
        margin: 0;
        font-size: 15px; 
        font-weight: 900;
        color: #102a43;
    }

    .sf-card-body {
        padding: 12px 14px; 
    }

    .sf-info-grid {
        display: grid;
        grid-template-columns: repeat(3, minmax(0, 1fr)); 
        gap: 8px; 
    }

    .sf-info-box {
        background: #f8fbfd;
        border: 1px solid #e2ebf2; 
        border-radius: 12px; 
        padding: 10px; 
    }

    .sf-info-label,
    .sf-mini-label {
        font-size: 10.5px; 
        text-transform: uppercase;
        letter-spacing: 0.3px; 
        color: #64748b;
        font-weight: 900;
    }

    .sf-info-value {
        margin-top: 4px; 
        font-size: 13px; 
        color: #102a43;
        font-weight: 800;
        line-height: 1.45;
        overflow-wrap: anywhere;
    }

    .sf-mini-sub {
        display: block;
        margin-top: 3px; 
        font-size: 12px; 
        color: #64748b;
        font-weight: 700;
    }

    .sf-upload-box {
        border: 2px dashed #cbd8e3; 
        background: #fbfdff;
        border-radius: 14px; 
        padding: 18px 14px; 
        text-align: center;
        color: #64748b;
        cursor: pointer;
        transition: 0.18s ease; 
    }

    .sf-upload-box:hover {
        border-color: #d6b77b;
        background: #fffaf0;
    }

    .sf-upload-box i {
        font-size: 32px; 
        color: #0b5e8e;
        margin-bottom: 6px; 
    }

    .sf-upload-title {
        font-size: 15px; 
        font-weight: 900;
        color: #102a43;
        margin-bottom: 4px; 
    }

    .sf-upload-note,
    .sf-file-name {
        font-size: 12.5px; 
        color: #64748b;
        font-weight: 700;
    }

    .sf-file-name {
        margin-top: 9px; 
        color: #0b3c5d;
    }

    .sf-actions {
        margin-top: 10px; 
    }

    .sf-amount-box {
        background: #fffaf0;
        border: 1px solid #f3dfb8; 
        border-radius: 12px; 
        padding: 11px; 
        margin-top: 10px; 
    }

    .sf-amount-value {
        margin-top: 4px; 
        font-size: 22px; 
        font-weight: 900;
        color: #0f172a;
    }

    .sf-proof-box {
        background: #f8fbfd;
        border: 1px solid #e2ebf2; 
        border-radius: 12px; 
        padding: 11px; 
        margin-top: 10px; 
    }

    .sf-proof-box img {
        width: 100%;
        max-height: 220px; 
        object-fit: contain;
        background: #ffffff;
        border: 1px solid #dbe7f0; 
        border-radius: 10px; 
        margin-top: 8px; 
    }

    .alert {
        border-radius: 12px; 
        font-size: 13px; 
        font-weight: 700;
    }

    @media (max-width: 800px) {
        .sf-info-grid {
            grid-template-columns: 1fr; 
        }
    }
</style>

<div class="sf-upload-page">

    <div class="sf-panel sf-head">
        <h1 class="sf-title">Upload Proof</h1>

        <a href="../orders/order_details.php?order_id=<?php echo $order_id; ?>" class="btn btn-outline-secondary sf-btn-sm">
            <i class="bi bi-arrow-left"></i> Back
        </a>
    </div>

    <div class="sf-panel sf-summary">
        <div class="sf-summary-top">
            <div>
                <h2 class="sf-order-code">ORD-<?php echo str_pad($order_id, 5, "0", STR_PAD_LEFT); ?></h2>
                <div class="sf-date">
                    <?php echo !empty($order['order_date']) ? date("M d, Y", strtotime($order['order_date'])) : '-'; ?>
                </div>
            </div>

            <div class="sf-chip-row">
                <?php echo orderStatusBadge($order_status); ?>
                <?php echo paymentStatusBadge($payment_status); ?>
            </div>
        </div>

        <div class="sf-chip-row" style="margin-top: 9px;">
            <span class="sf-chip"><i class="bi bi-shop"></i> <?php echo htmlspecialchars($order['farm_name']); ?></span>
            <span class="sf-chip"><i class="bi bi-box-seam"></i> <?php echo formatNumber($order_quantity_sacks); ?> sack(s)</span>
            <span class="sf-chip"><?php echo moneyFormat($total_amount); ?></span>
        </div>
    </div>

    <div class="sf-panel">
        <div class="sf-card-head">
            <h3 class="sf-card-title">Payment Proof</h3>
        </div>

        <div class="sf-card-body">
            <?php if (!empty($error)) { ?>
                <div class="alert alert-danger">
                    <?php echo htmlspecialchars($error); ?>
                </div>
            <?php } ?>

            <?php if ($payment_status == 'rejected') { ?>
                <div class="alert alert-warning">
                    Previous proof was rejected. Upload a clearer receipt.
                </div>
            <?php } ?>

            <form method="POST" enctype="multipart/form-data" id="proofForm">
                <label class="sf-upload-box" for="proofFile">
                    <i class="bi bi-cloud-arrow-up"></i>
                    <div class="sf-upload-title">Choose proof file <span class="sf-required">*</span></div>
                    <div class="sf-upload-note">JPG, JPEG, PNG, WEBP, or PDF. Max 5MB.</div>

                    <input
                        type="file"
                        name="proof_file"
                        id="proofFile"
                        accept=".jpg,.jpeg,.png,.webp,.pdf"
                        hidden>
                    <div class="sf-file-name" id="fileNamePreview">No file selected</div>
                </label>

                <div class="sf-actions">
                    <button type="submit" name="upload_proof" class="btn btn-primary sf-btn-sm">
                        <i class="bi bi-upload"></i> Submit
                    </button>

                    <a href="../orders/order_details.php?order_id=<?php echo $order_id; ?>" class="btn btn-outline-secondary sf-btn-sm">
                        Cancel
                    </a>
                </div>
            </form>

            <?php if (!empty($order['proof_of_payment']) && $payment_status == 'rejected') { ?>
                <div class="sf-proof-box">
                    <div class="sf-mini-label">Previous Proof</div>

                    <a href="<?php echo htmlspecialchars($current_proof_path); ?>" target="_blank" class="btn btn-sm btn-outline-primary mt-2">
                        View Previous Proof
                    </a>

                    <?php
                    $ext = strtolower(pathinfo($order['proof_of_payment'], PATHINFO_EXTENSION));
                    if (in_array($ext, ['jpg', 'jpeg', 'png', 'webp'])) {
                        ?>
                        <img src="<?php echo htmlspecialchars($current_proof_path); ?>" alt="Previous Proof">
                    <?php } ?>
                </div>
            <?php } ?>
        </div>
    </div>

    <div class="sf-panel">
        <div class="sf-card-head">
            <h3 class="sf-card-title">Summary</h3>
        </div>

        <div class="sf-card-body">
            <div class="sf-info-grid">
                <div class="sf-info-box">
                    <div class="sf-info-label">Farmer</div>
                    <div class="sf-info-value">
                        <?php echo htmlspecialchars($order['farmer_name']); ?>
                        <span class="sf-mini-sub"><?php echo !empty($order['farmer_contact']) ? htmlspecialchars($order['farmer_contact']) : htmlspecialchars($order['contact_info']); ?></span>
                    </div>
                </div>

                <div class="sf-info-box">
                    <div class="sf-info-label">Fulfillment</div>
                    <div class="sf-info-value"><?php echo htmlspecialchars(fulfillmentLabel($order['fulfillment_type'])); ?></div>
                </div>

                <div class="sf-info-box">
                    <div class="sf-info-label">Payment</div>
                    <div class="sf-info-value">
                        <?php echo htmlspecialchars(paymentLabel($payment_method)); ?>
                        <span class="sf-mini-sub"><?php echo htmlspecialchars(cleanLabel($payment_status)); ?></span>
                    </div>
                </div>
            </div>

            <div class="sf-amount-box">
                <div class="sf-mini-label">Total</div>
                <div class="sf-amount-value"><?php echo moneyFormat($total_amount); ?></div>
            </div>
        </div>
    </div>
</div>


<script>
document.addEventListener('DOMContentLoaded', function () {
    const proofFile = document.getElementById('proofFile');
    const fileNamePreview = document.getElementById('fileNamePreview');

    if (!proofFile || !fileNamePreview) {
        return;
    }

        proofFile.addEventListener('change', function () {
        if (this.files && this.files.length > 0) {
            fileNamePreview.textContent = this.files[0].name;
        } else {
            fileNamePreview.textContent = 'No file selected';
        }
    });

    const proofForm = document.getElementById('proofForm');

    if (proofForm) {
        proofForm.addEventListener('submit', function (event) {
            const file = proofFile.files[0];

            if (!file) {
                event.preventDefault();
                saltAlert('Please select a proof of payment.');
                return;
            }

            const maxSize = 5 * 1024 * 1024;

            if (file.size > maxSize) {
                event.preventDefault();
                saltAlert('File size must not exceed 5MB.');
                return;
            }

            const allowedTypes = [
                'image/jpeg',
                'image/png',
                'image/webp',
                'application/pdf'
            ];

            if (!allowedTypes.includes(file.type)) {
                event.preventDefault();
                saltAlert('Only JPG, PNG, WEBP, and PDF files are allowed.');
                return;
            }
        });
    }
});
</script>


<?php include("../../includes/footer.php"); ?>