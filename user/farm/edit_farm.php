<?php
include("../../includes/auth_check.php");
include("../../config/database.php");
include("../../includes/geocode_helper.php");
include("../../includes/seller_check.php");

if ($_SESSION['role'] != 'user') {
    header("Location: ../../auth/login.php");
    exit();
}

$base_url = "/saltfarm_system";
requireApprovedSeller($conn, $base_url);

$user_id = intval($_SESSION['user_id']);

// SECURITY FIX: Ensure CSRF token exists
if (empty($_SESSION['checkout_csrf'])) {
    $_SESSION['checkout_csrf'] = bin2hex(random_bytes(32));
}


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


$result = mysqli_query($conn, "
    SELECT * 
    FROM farms 
    WHERE farmer_id = '$user_id' 
    LIMIT 1
");

if (mysqli_num_rows($result) == 0) {
    showAlertAndRedirect(
        "info",
        "No Farm Profile",
        "You have no farm profile yet. Please create your farm first.",
        "create_farm.php"
    );
}

$farm = mysqli_fetch_assoc($result);

if (isset($_POST['update'])) {
    
    // SECURITY FIX: Validate CSRF Token
    if (!isset($_POST['checkout_csrf']) || !hash_equals($_SESSION['checkout_csrf'] ?? '', $_POST['checkout_csrf'])) {
        $error = "Your session expired. Please refresh the page and try again.";
    } else {
        $farm_name = mysqli_real_escape_string($conn, trim($_POST['farm_name']));
        $salt_type = mysqli_real_escape_string($conn,trim((string)($_POST['salt_type'] ?? '')));
        $location = mysqli_real_escape_string($conn, trim($_POST['location']));
        $contact_info = mysqli_real_escape_string($conn, trim($_POST['contact_info']));
        $description = mysqli_real_escape_string($conn, trim($_POST['description'] ?? ''));
        $availability_status = mysqli_real_escape_string($conn, $_POST['availability_status'] ?? '');

        $farm_photo = $farm['farm_photo'] ?? "";
        $new_upload_path = null;

        
    if (
        $farm_name === '' ||
        $salt_type === '' ||
        $location === '' ||
        $contact_info === ''
    ) {

        $error = "Please complete all required farm fields.";

    } elseif (
        strlen(trim($_POST['farm_name'] ?? '')) > 150 ||
        strlen(trim((string)($_POST['salt_type'] ?? ''))) > 100 ||
        strlen(trim($_POST['location'] ?? '')) > 255 ||
        strlen(trim($_POST['contact_info'] ?? '')) > 100
   ) {
       $error = "One or more fields exceed the allowed length.";

   } elseif (!in_array(
       $availability_status,
       ['available', 'not_available'],
    true
   )) {
       $error = "Please select a valid availability status.";

   } else {

            if (isset($_FILES['farm_photo']) && $_FILES['farm_photo']['error'] == 0) {
                $upload_dir = "../../uploads/farms/";

                if (!is_dir($upload_dir)) {
                    mkdir($upload_dir, 0755, true);
                }

                $file_name = $_FILES['farm_photo']['name'];
                $file_tmp = $_FILES['farm_photo']['tmp_name'];
                $file_size = $_FILES['farm_photo']['size'];
                $file_ext = strtolower(pathinfo($file_name, PATHINFO_EXTENSION));

                $allowed_ext = ['jpg', 'jpeg', 'png', 'gif', 'webp'];
                $allowed_mimes = [
                    'jpg' => 'image/jpeg',
                    'jpeg' => 'image/jpeg',
                    'png' => 'image/png',
                    'gif' => 'image/gif',
                    'webp' => 'image/webp'
                ];

                $finfo = new finfo(FILEINFO_MIME_TYPE);
                $mime_type = $finfo->file($file_tmp);

                if (!in_array($file_ext, $allowed_ext)) {
                    $error = "Only JPG, JPEG, PNG, GIF, and WEBP files are allowed.";
                } elseif (!isset($allowed_mimes[$file_ext]) || $mime_type !== $allowed_mimes[$file_ext]) {
                    $error = "Invalid file type. Please upload a real image.";
                } elseif ($file_size > 5000000) {
                    $error = "Image size must not be more than 5MB.";
                } else {
                    $new_file_name = "farm_" . $user_id . "_" . bin2hex(random_bytes(7)) . "." . $file_ext;
                    $upload_path = $upload_dir . $new_file_name;

                    if (move_uploaded_file($file_tmp, $upload_path)) {
                        $farm_photo = "uploads/farms/" . $new_file_name;
                        $new_upload_path = $upload_path;
                    } else {
                        $error = "Failed to upload farm photo.";
                    }
                }
            } elseif (isset($_FILES['farm_photo']) && $_FILES['farm_photo']['error'] != 4) {
                $error = "There was a problem uploading the image. Please try again.";
            }

            if (!isset($error)) {
                $farm_photo = mysqli_real_escape_string($conn, $farm_photo);

                $current_location = mysqli_query($conn, "SELECT location FROM farms WHERE farmer_id = '$user_id' LIMIT 1");
                $current_location_row = $current_location ? mysqli_fetch_assoc($current_location) : null;
                $location_changed = !$current_location_row || $current_location_row['location'] !== $location;

                $coord_sql = "";
                if ($location_changed) {
                    $farm_coords = geocodeAddress($location);
                    $farm_lat = $farm_coords ? $farm_coords['lat'] : null;
                    $farm_lng = $farm_coords ? $farm_coords['lng'] : null;
                    $farm_lat_sql = $farm_lat !== null ? "'$farm_lat'" : "NULL";
                    $farm_lng_sql = $farm_lng !== null ? "'$farm_lng'" : "NULL";
                    $coord_sql = ", farm_lat = $farm_lat_sql, farm_lng = $farm_lng_sql";
                }

                $update = mysqli_query($conn, "
                    UPDATE farms 
                    SET farm_name = '$farm_name',
                        salt_type = '$salt_type',
                        location = '$location',
                        contact_info = '$contact_info',
                        description = '$description',
                        availability_status = '$availability_status',
                        farm_photo = '$farm_photo'
                        $coord_sql
                    WHERE farmer_id = '$user_id'
                ");

                if ($update) {
                    if (!empty($farm['farm_photo']) && file_exists("../../" . trim($farm['farm_photo'])) && $farm['farm_photo'] !== $farm_photo) {
                        @unlink("../../" . trim($farm['farm_photo']));
                    }
                    
                    showAlertAndRedirect(
                        "success",
                        "Farm Updated",
                        "Your farm profile was updated successfully.",
                        "my_farm.php"
                    );
                } else {
                    if ($new_upload_path && file_exists($new_upload_path)) {
                        @unlink($new_upload_path);
                    }
                    $error = "Failed to update the farm profile due to a database error. Please try again.";
                }
            }
        }
    }
}

$farm_photo_path = "";

if (!empty($farm['farm_photo'])) {
    $farm_photo_path = "../../" . trim($farm['farm_photo']);
}

include("../../includes/header.php");
?>

<!-- Add Phosphor Icons -->
<script src="https://unpkg.com/@phosphor-icons/web"></script>
<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@500;600;700;800&family=Inter:wght@400;500;600&display=swap" rel="stylesheet">

<style>
/* Required field asterisk */
.sf-required {
    color: #dc2626;
    font-weight: 700;
    margin-left: 3px;
}

/* Invalid form field */
.sf-input:focus:invalid {
    border-color: #dc2626;
    box-shadow: 0 0 0 3px rgba(220, 38, 38, 0.10);
}

/* =====================================================
   EDIT FARM | PREMIUM CLEAN DESIGN
   ===================================================== */
.sf-edit-wrapper {
    max-width: 1100px; 
    margin: 8px auto 40px;
    padding: 0 24px;
    font-family: 'Inter', -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
    color: #1e293b;
}

/* Page Header */
.sf-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    margin-bottom: 24px;
    padding-bottom: 20px;
    border-bottom: 1px solid #e2e8f0;
}

.sf-title {
    margin: 0;
    font-family: 'Plus Jakarta Sans', sans-serif;
    font-size: 28px;
    font-weight: 800;
    color: #2B6F9F; /* Premium Blue */
    letter-spacing: -0.5px;
}

.sf-subtitle {
    margin: 6px 0 0;
    font-size: 14px;
    color: #64748b;
    font-weight: 500;
}

.sf-back-link {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    height: 38px;
    padding: 0 18px;
    background: #ffffff;
    border: 1px solid #cbd5e1;
    border-radius: 8px;
    color: #475569;
    font-size: 13px;
    font-weight: 600;
    text-decoration: none;
    transition: all 0.15s ease;
    box-shadow: 0 1px 2px rgba(0,0,0,0.05);
}

.sf-back-link:hover {
    background: #f8fafc;
    border-color: #94a3b8;
    color: #0f172a;
}

/* Layout Grid */
.sf-grid {
    display: grid;
    grid-template-columns: minmax(0, 1fr) 340px;
    gap: 32px;
    align-items: start;
}

/* Panel Cards */
.sf-panel {
    background: #ffffff;
    border: 1px solid #e2e8f0;
    border-radius: 16px;
    box-shadow: 0 4px 15px -3px rgba(0,0,0,0.03);
    overflow: hidden;
}

.sf-panel-header {
    padding: 20px 24px;
    border-bottom: 1px solid #f1f5f9;
}

.sf-panel-title {
    margin: 0;
    font-family: 'Plus Jakarta Sans', sans-serif;
    font-size: 18px;
    font-weight: 800;
    color: #2B6F9F; /* Premium Blue */
}

.sf-panel-body {
    padding: 24px;
}

/* Form Elements */
.sf-form-group {
    margin-bottom: 20px;
}

.sf-form-group label {
    display: block;
    font-size: 13px;
    font-weight: 600;
    color: #334155;
    margin-bottom: 8px;
}

.sf-input {
    width: 100%;
    height: 46px;
    padding: 0 16px;
    border: 1px solid #e2e8f0;
    border-radius: 8px;
    background: #f8fafc;
    color: #0f172a;
    font-size: 14px;
    font-family: inherit;
    outline: none;
    transition: all 0.2s ease;
}

.sf-input:focus {
    background: #ffffff;
    border-color: #2B6F9F;
    box-shadow: 0 0 0 3px rgba(43, 111, 159, 0.1);
}

textarea.sf-input {
    height: 120px;
    padding: 14px 16px;
    resize: vertical;
}

/* Upload Box */
.sf-upload-wrapper {
    width: 100%;
}

.sf-upload-wrapper input[type="file"] {
    display: none;
}

.sf-upload-label {
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
    width: 100%;
    padding: 32px;
    background: #f8fafc;
    border: 2px dashed #cbd5e1;
    border-radius: 8px;
    cursor: pointer;
    transition: all 0.2s ease;
    text-align: center;
}

.sf-upload-label:hover {
    background: #f0f9ff;
    border-color: #2B6F9F;
}

.sf-upload-icon {
    width: 40px;
    height: 40px;
    margin-bottom: 12px;
    color: #64748b;
    transition: color 0.2s ease;
}

.sf-upload-label:hover .sf-upload-icon {
    color: #2B6F9F;
}

.sf-upload-text {
    font-size: 14px;
    font-weight: 600;
    color: #334155;
    margin-bottom: 4px;
}

.sf-upload-hint {
    font-size: 12px;
    color: #94a3b8;
}

.sf-file-name-display {
    display: block;
    margin-top: 10px;
    font-size: 12px;
    font-weight: 600;
    color: #2B6F9F;
    word-break: break-all;
}

/* Form Actions */
.sf-actions {
    display: flex;
    justify-content: flex-end;
    gap: 12px;
    margin-top: 32px;
    padding-top: 24px;
    border-top: 1px solid #f1f5f9;
}

.sf-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    height: 42px;
    padding: 0 24px;
    border-radius: 8px;
    font-size: 14px;
    font-weight: 600;
    cursor: pointer;
    text-decoration: none;
    transition: all 0.15s ease;
}

.sf-btn-outline {
    background: #ffffff;
    border: 1px solid #cbd5e1;
    color: #475569;
}

.sf-btn-outline:hover {
    background: #f8fafc;
    color: #0f172a;
}

.sf-btn-primary {
    background: #2B6F9F;
    border: 1px solid #2B6F9F;
    color: #ffffff;
    box-shadow: 0 4px 10px rgba(43, 111, 159, 0.2);
}

.sf-btn-primary:hover {
    background: #1e567d;
    border-color: #1e567d;
    transform: translateY(-1px);
}

/* Preview Card (Matching System) */
.sf-preview-card {
    background: #ffffff;
    border: 1px solid #e2e8f0;
    border-radius: 16px;
    overflow: hidden;
    box-shadow: 0 4px 15px -3px rgba(0,0,0,0.03);
}

.sf-preview-img-container {
    width: 100%;
    height: 200px;
    background: #f8fafc;
    position: relative;
    overflow: hidden;
}

.sf-preview-img-container img {
    width: 100%;
    height: 100%;
    object-fit: cover;
    display: block;
}

.sf-preview-no-img {
    display: flex;
    align-items: center;
    justify-content: center;
    height: 100%;
    color: #94a3b8;
    font-size: 13px;
    font-weight: 500;
}

.sf-preview-content {
    padding: 20px;
}

.sf-preview-name {
    margin: 0 0 8px;
    font-family: 'Plus Jakarta Sans', sans-serif;
    font-size: 18px;
    font-weight: 800;
    color: #0f172a;
    line-height: 1.3;
}

.sf-preview-text {
    font-size: 13px;
    color: #64748b;
    margin-bottom: 8px;
    line-height: 1.5;
    display: flex;
    align-items: flex-start;
    gap: 8px;
    font-weight: 500;
}

.sf-preview-text i {
    color: #94a3b8;
    font-size: 16px;
    margin-top: 1px;
}

.sf-preview-badge {
    display: inline-flex;
    align-items: center;
    padding: 6px 12px;
    border-radius: 8px;
    font-size: 11px;
    font-weight: 700;
    margin-top: 12px;
    letter-spacing: 0.3px;
}

.sf-preview-badge.green {
    background: #ecfdf5;
    color: #059669;
}

.sf-preview-badge.gray {
    background: #f1f5f9;
    color: #475569;
}

/* Alerts */
.sf-alert {
    background: #fef2f2;
    border: 1px solid #fecaca;
    color: #b91c1c;
    padding: 14px 20px;
    border-radius: 8px;
    margin-bottom: 24px;
    font-size: 13px;
    font-weight: 600;
    display: flex;
    align-items: center;
    gap: 8px;
}

/* Mobile Responsive */
@media (max-width: 950px) {
    .sf-grid {
        grid-template-columns: 1fr;
    }
    .sf-preview-card {
        max-width: 400px;
        margin: 0 auto;
    }
    .sf-header {
        flex-direction: column;
        align-items: flex-start;
        gap: 16px;
    }
}
</style>

<div class="sf-edit-wrapper">

    <!-- Page Header -->
    <div class="sf-header">
        <div>
            <h1 class="sf-title">Edit Farm Profile</h1>
            <p class="sf-subtitle">Update your store details and how buyers see your farm.</p>
        </div>
        <a href="my_farm.php" class="sf-back-link">
            <i class="ph ph-arrow-left"></i> Back to My Farm
        </a>
    </div>

    <?php if (isset($error)) { ?>
        <div class="sf-alert">
            <i class="ph-fill ph-warning-circle" style="font-size:18px;"></i>
            <div><?php echo htmlspecialchars($error); ?></div>
        </div>
    <?php } ?>

    <!-- Main Layout Grid -->
    <div class="sf-grid">
        
        <!-- Left Column: Form -->
        <div class="sf-panel">
            <div class="sf-panel-header">
                <h3 class="sf-panel-title">Farm Information</h3>
            </div>
            
            <div class="sf-panel-body">
                <form method="POST" enctype="multipart/form-data">
                    <input type="hidden" name="checkout_csrf" value="<?php echo $_SESSION['checkout_csrf'] ?? ''; ?>">

                    <div class="sf-form-group">
                        <label>Farm Name<span class="sf-required">*</span></label>      
                        <input type="text" name="farm_name" class="sf-input" maxlength="150" value="<?php echo htmlspecialchars($farm['farm_name']); ?>" required>
                    <div class="sf-form-group"><label for="salt_type"> Salt Type <span class="sf-required">*</span></label>
                        <input type="text" id="salt_type" name="salt_type" class="sf-input" maxlength="100" placeholder="Enter the type of salt you sell" value="<?php echo htmlspecialchars($farm['salt_type'] ?? '', ENT_QUOTES, 'UTF-8'); ?>" required></div>
                    </div>

                    <div class="sf-form-group">
                        <label>Location<span class="sf-required">*</span></label>                        
                        <input type="text" name="location" class="sf-input" maxlength="255" value="<?php echo htmlspecialchars($farm['location']); ?>" required>
                    </div>

                    <div class="sf-form-group">
                        <label>Contact Info<span class="sf-required">*</span></label>                        
                        <input type="text" name="contact_info" class="sf-input" maxlength="100" value="<?php echo htmlspecialchars($farm['contact_info']); ?>" required>
                    </div>

                    <div class="sf-form-group">
                        <label>Description</label>
                        <textarea name="description" class="sf-input" rows="4" placeholder="Describe your farm..."><?php echo htmlspecialchars($farm['description'] ?? ''); ?></textarea>
                    </div>

                    <div class="sf-form-group">
                        <label>Availability Status<span class="sf-required">*</span></label>
                        <select name="availability_status" class="sf-input" required>
                            <option value="available" <?php if ($farm['availability_status'] == 'available') echo 'selected'; ?>>Available for Orders</option>
                            <option value="not_available" <?php if ($farm['availability_status'] != 'available') echo 'selected'; ?>>Not Available</option>
                        </select>
                    </div>

                    <div class="sf-form-group">
                        <label>Change Farm Photo</label>
                        <div class="sf-upload-wrapper">
                            <input type="file" name="farm_photo" id="farm_photo_input" accept="image/*">
                            
                            <label for="farm_photo_input" class="sf-upload-label">
                                <i class="ph ph-upload-simple sf-upload-icon"></i>
                                <span class="sf-upload-text">Click to upload new photo</span>
                                <span class="sf-upload-hint">JPG, PNG or WEBP (Max 5MB)</span>
                                <span class="sf-file-name-display" id="file_name_display">Leave empty to keep current photo</span>
                            </label>
                        </div>
                    </div>

                    <div class="sf-actions">
                        <a href="my_farm.php" class="sf-btn sf-btn-outline">Cancel</a>
                        <button type="submit" name="update" class="sf-btn sf-btn-primary">Save Changes</button>
                    </div>
                </form>
            </div>
        </div>

        <!-- Right Column: PREVIEW -->
        <div class="sf-preview-card">
            <div class="sf-preview-img-container">
                <?php if (!empty($farm_photo_path)) { ?>
                    <img src="<?php echo htmlspecialchars($farm_photo_path); ?>" alt="Farm Photo">
                <?php } else { ?>
                    <div class="sf-preview-no-img">
                        <i class="ph ph-image" style="font-size: 24px; margin-right: 8px;"></i> No Photo
                    </div>
                <?php } ?>
            </div>

            <div class="sf-preview-content">
                <h3 class="sf-preview-name"><?php echo htmlspecialchars($farm['farm_name']); ?></h3>
                
                <div class="sf-preview-text">
                    <i class="ph-fill ph-map-pin"></i>
                    <span><?php echo htmlspecialchars($farm['location']); ?></span>
                </div>
                
                <div class="sf-preview-text">
                    <i class="ph-fill ph-phone"></i>
                    <span><?php echo htmlspecialchars($farm['contact_info']); ?></span>
                </div>

                <?php if ($farm['availability_status'] == 'available') { ?>
                    <span class="sf-preview-badge green"><i class="ph-fill ph-check-circle" style="margin-right:4px;"></i> Available</span>
                <?php } else { ?>
                    <span class="sf-preview-badge gray"><i class="ph-fill ph-x-circle" style="margin-right:4px;"></i> Not Available</span>
                <?php } ?>
            </div>
        </div>

    </div>
</div>

<!-- Small script to show the selected filename -->
<script>
document.getElementById('farm_photo_input').addEventListener('change', function(e) {
    const display = document.getElementById('file_name_display');
    if (e.target.files.length > 0) {
        display.textContent = "Selected: " + e.target.files[0].name;
        display.style.color = "#059669"; // Green color to indicate success
    } else {
        display.textContent = "Leave empty to keep current photo";
        display.style.color = "#2B6F9F"; // Back to blue
    }
});
</script>

<?php include("../../includes/footer.php"); ?>