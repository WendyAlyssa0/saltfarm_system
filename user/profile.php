<?php
include("../includes/auth_check.php");
include("../config/database.php");
include("../includes/seller_check.php");

if (($_SESSION['role'] ?? '') !== 'user') {
    header("Location: ../auth/login.php");
    exit();
}

$user_id = (int) ($_SESSION['user_id'] ?? 0);

$error = "";
$success = "";

if (empty($_SESSION['profile_csrf'])) {
    $_SESSION['profile_csrf'] = bin2hex(random_bytes(32));
}

/* =====================================================
   HELPERS
===================================================== */

if (!function_exists('pfEscape')) {
    function pfEscape($value) {
        return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES, 'UTF-8');
    }
}

if (!function_exists('pfGetUser')) {
    function pfGetUser($conn, $user_id) {
        $stmt = mysqli_prepare($conn, "SELECT * FROM users WHERE user_id = ? LIMIT 1");
        mysqli_stmt_bind_param($stmt, "i", $user_id);
        mysqli_stmt_execute($stmt);
        $result = mysqli_stmt_get_result($stmt);
        return $result ? mysqli_fetch_assoc($result) : null;
    }
}

if (!function_exists('pfGetCompany')) {
    function pfGetCompany($conn, $user_id) {
        $profile = [
            'company_name' => '',
            'business_address' => '',
            'business_contact' => '',
            'business_description' => ''
        ];

        $stmt = mysqli_prepare($conn, "
            SELECT company_name, business_address, business_contact, business_description
            FROM seller_profiles
            WHERE user_id = ?
            LIMIT 1
        ");

        mysqli_stmt_bind_param($stmt, "i", $user_id);
        mysqli_stmt_execute($stmt);
        $result = mysqli_stmt_get_result($stmt);

        if ($result && ($row = mysqli_fetch_assoc($result))) {
            return $row;
        }
        return $profile;
    }
}

if (!function_exists('pfSaveCompany')) {
    function pfSaveCompany($conn, $user_id, $data) {
        $stmt = mysqli_prepare($conn, "
            INSERT INTO seller_profiles (
                user_id, company_name, business_address, business_contact, business_description
            )
            VALUES (?, ?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE
                company_name = VALUES(company_name),
                business_address = VALUES(business_address),
                business_contact = VALUES(business_contact),
                business_description = VALUES(business_description)
        ");

        mysqli_stmt_bind_param(
            $stmt,
            "issss",
            $user_id,
            $data['company_name'],
            $data['business_address'],
            $data['business_contact'],
            $data['business_description']
        );

        return mysqli_stmt_execute($stmt);
    }
}

/* =====================================================
   LOAD ACCOUNT INFORMATION
===================================================== */

$user = pfGetUser($conn, $user_id);
$sellerProfile = pfGetCompany($conn, $user_id);

if (!$user) {
    header("Location: ../auth/login.php");
    exit();
}

/* =====================================================
   HANDLE FORMS
===================================================== */

if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!isset($_POST['profile_csrf']) || !hash_equals($_SESSION['profile_csrf'], (string) $_POST['profile_csrf'])) {
        $error = "Your session has expired. Please refresh the page.";

    /* UPDATE PERSONAL INFORMATION */
    } elseif (isset($_POST['update_profile'])) {
        $name = trim($_POST['name'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $contact = trim($_POST['contact_number'] ?? '');
        
    if ($name === '' || $email === '') {
        $error = "Full Name and Email Address are required.";

    } elseif (strlen($name) > 100 || strlen($email) > 100) {
        $error = "Name or email exceeds the allowed length.";

    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = "Please enter a valid email address.";

    } elseif (
        $contact !== '' &&
        !preg_match('/^(09[0-9]{9}|\+639[0-9]{9})$/D', $contact)
    ) {
        $error = "Please enter a valid Philippine mobile number.";
    } else {

            $check = mysqli_prepare($conn, "SELECT user_id FROM users WHERE email = ? AND user_id != ? LIMIT 1");
            mysqli_stmt_bind_param($check, "si", $email, $user_id);
            mysqli_stmt_execute($check);
            $checkResult = mysqli_stmt_get_result($check);

            if ($checkResult && mysqli_num_rows($checkResult) > 0) {
                $error = "Email is already used by another account.";
            } else {
                $stmt = mysqli_prepare($conn, "UPDATE users SET name = ?, email = ?, contact_number = ? WHERE user_id = ?");
                mysqli_stmt_bind_param($stmt, "sssi", $name, $email, $contact, $user_id);

                if (mysqli_stmt_execute($stmt)) {
                    $_SESSION['name'] = $name;
                    $success = "Personal information updated successfully.";
                } else {
                    $error = "Unable to update your personal information.";
                }
            }
        }

    /* CHANGE PASSWORD */
    } elseif (isset($_POST['update_password'])) {
        $current = (string) ($_POST['current_password'] ?? '');
        $new = (string) ($_POST['new_password'] ?? '');
        $confirm = (string) ($_POST['confirm_password'] ?? '');

        $password_ok = password_verify($current, $user['password']);

        if (!$password_ok) {
            $error = "Current password is incorrect.";
        } elseif ($new !== $confirm) {
            $error = "New password and confirmation do not match.";
        } elseif (strlen($new) < 8) {
            $error = "New password must contain at least 8 characters.";
        } else {
            $hashed = password_hash($new, PASSWORD_DEFAULT);
            $stmt = mysqli_prepare($conn, "UPDATE users SET password = ? WHERE user_id = ?");
            mysqli_stmt_bind_param($stmt, "si", $hashed, $user_id);

            if (mysqli_stmt_execute($stmt)) {
                $success = "Password changed successfully.";
            } else {
                $error = "Unable to change your password.";
            }
        }

    /* COMPANY PROFILE / SELLER APPLICATION */
    } elseif (isset($_POST['save_company_profile']) || isset($_POST['apply_seller'])) {
        $data = [
            'company_name' => trim($_POST['company_name'] ?? ''),
            'business_address' => trim($_POST['business_address'] ?? ''),
            'business_contact' => trim($_POST['business_contact'] ?? ''),
            'business_description' => trim($_POST['business_description'] ?? '')
        ];

        $sellerProfile = $data;
        $sellerStatus = $user['seller_status'] ?? 'none';
        $isApplication = isset($_POST['apply_seller']);

        
    if (
        $data['company_name'] === '' ||
        $data['business_address'] === '' ||
        $data['business_contact'] === ''
    ) {
        $error = "Business name, address, and contact number are required.";

    } elseif (
        strlen($data['company_name']) > 150 ||
        strlen($data['business_address']) > 255
    ) {
        $error = "Business name or address exceeds the allowed length.";

    } elseif (
        !preg_match(
        '/^(09[0-9]{9}|\+639[0-9]{9})$/D',
        $data['business_contact']
    )
    ) {
    $error = "Please enter a valid Philippine mobile number.";

    
        } elseif ($isApplication && $sellerStatus === 'pending') {
            $error = "Your seller application is already under review.";
        } elseif (!$isApplication && $sellerStatus !== 'approved') {
            $error = "Only approved sellers can update a company profile.";
        } else {
            if ($isApplication) {
                mysqli_begin_transaction($conn);
                $saved = pfSaveCompany($conn, $user_id, $data);

                if ($saved) {
                    $stmt = mysqli_prepare($conn, "
                        UPDATE users SET seller_status = 'pending', seller_status_reason = NULL, seller_status_updated_at = NOW() WHERE user_id = ?
                    ");
                    mysqli_stmt_bind_param($stmt, "i", $user_id);
                    $saved = mysqli_stmt_execute($stmt);
                }

                if ($saved) {
                    // Notify Admins about the new application
                    $adminQuery = mysqli_query($conn, "SELECT user_id FROM users WHERE role IN ('admin', 'superadmin')");
                    if ($adminQuery) {
                        while ($admin = mysqli_fetch_assoc($adminQuery)) {
                            $admin_id = $admin['user_id'];
                            $adminMessage = mysqli_real_escape_string(
                                $conn, 
                                "New seller application submitted by " . $user['name'] . " (" . $user['email'] . ")."
                            );
                            mysqli_query($conn, "
                                INSERT INTO notifications (user_id, notification_type, message)
                                VALUES ('$admin_id', 'admin', '$adminMessage')
                            ");
                        }
                    }

                    mysqli_commit($conn);
                    $success = "Your seller application has been submitted for review.";
                } else {
                    mysqli_rollback($conn);
                    $error = "Unable to submit your seller application.";
                }
            } else {
                if (pfSaveCompany($conn, $user_id, $data)) {
                    $success = "Company profile saved successfully.";
                } else {
                    $error = "Unable to save your company profile.";
                }
            }
        }
    }

    /* REFRESH SAVED INFORMATION */
    $user = pfGetUser($conn, $user_id);
    if ($success !== '') {
        $sellerProfile = pfGetCompany($conn, $user_id);
    }
}

/* =====================================================
   DISPLAY VALUES
===================================================== */

$sellerStatus = $user['seller_status'] ?? 'none';
$sellerReason = $user['seller_status_reason'] ?? '';
$currentMode = $_SESSION['current_view'] ?? 'buying';

$isSellerMode = $currentMode === 'selling' && $sellerStatus === 'approved';
$modeLabel = $isSellerMode ? 'Seller Mode' : 'Buyer Mode';
$modeIcon = $isSellerMode ? 'ph-storefront' : 'ph-shopping-bag';

$nameForInitial = trim((string) ($user['name'] ?? ''));
$initial = $nameForInitial !== '' ? strtoupper(substr($nameForInitial, 0, 1)) : 'U';

$profileDefaultAddress = null;
$profileAddressCount = 0;

$addressQuery = mysqli_prepare($conn, "
    SELECT recipient_name, mobile_number, full_address, is_default
    FROM user_addresses
    WHERE user_id = ?
    ORDER BY is_default DESC, created_at DESC, address_id DESC
");

if ($addressQuery) {
    mysqli_stmt_bind_param($addressQuery, "i", $user_id);
    if (mysqli_stmt_execute($addressQuery)) {
        $addressResult = mysqli_stmt_get_result($addressQuery);
        if ($addressResult) {
            while ($addressRow = mysqli_fetch_assoc($addressResult)) {
                $profileAddressCount++;
                if ((int)$addressRow['is_default'] === 1) {
                    $profileDefaultAddress = $addressRow;
                }
            }
        }
    }
    mysqli_stmt_close($addressQuery);
}

include("../includes/header.php");
?>

<!-- Phosphor Icons for Aesthetic Look -->
<script src="https://unpkg.com/@phosphor-icons/web"></script>
<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@500;600;700;800&family=Inter:wght@400;500;600&display=swap" rel="stylesheet">

<style>
/* =====================================================
   PROFILE SETTINGS | PREMIUM CLEAN DESIGN
   ===================================================== */
.pf-page {
    max-width: 1080px;
    margin: 8px auto 40px;
    font-family: 'Inter', -apple-system, BlinkMacSystemFont, sans-serif;
    color: #1e293b;
    display: grid;
    gap: 20px;
}

/* Required field indicator */
.pf-required {
    color: #dc2626;
    font-weight: 700;
    margin-left: 3px;
}


/* Header */
.pf-page .pf-heading {
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 16px;
    padding: 0 4px;
}
.pf-page .pf-heading h1 {
    margin: 0;
    font-family: 'Plus Jakarta Sans', sans-serif;
    font-size: 28px;
    font-weight: 800;
    color: #2B6F9F; /* Premium Blue */
    letter-spacing: -0.5px;
}
.pf-page .pf-heading p {
    margin: 6px 0 0;
    color: #64748b;
    font-size: 14px;
    font-weight: 500;
}

/* Layout Grid */
.pf-page .pf-grid {
    display: grid;
    grid-template-columns: minmax(0, 1fr) 340px;
    gap: 24px;
    align-items: start;
}
.pf-page .pf-col {
    display: flex;
    flex-direction: column;
    gap: 24px;
}

/* Cards */
.pf-page .pf-card {
    background: #ffffff;
    border: 1px solid #e2e8f0;
    border-radius: 16px;
    box-shadow: 0 4px 15px -3px rgba(0,0,0,0.03);
    padding: 24px;
    min-width: 0;
}

/* Section Titles */
.pf-page .pf-section-title {
    display: flex;
    align-items: center;
    gap: 12px;
    margin-bottom: 20px;
}
.pf-page .pf-section-icon {
    width: 40px;
    height: 40px;
    flex-shrink: 0;
    display: grid;
    place-items: center;
    border-radius: 10px;
    background: #f0f9ff;
    color: #2B6F9F;
    font-size: 20px;
}
.pf-page .pf-section-title h2 {
    color: #0f172a;
    font-family: 'Plus Jakarta Sans', sans-serif;
    font-size: 18px;
    font-weight: 800;
    margin: 0;
}

/* Buttons */
.pf-page .pf-btn {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 8px;
    height: 40px;
    padding: 0 16px;
    border: 1px solid #e2e8f0;
    border-radius: 8px;
    background: #fff;
    color: #475569;
    font-size: 13px;
    font-weight: 600;
    text-decoration: none;
    cursor: pointer;
    transition: all 0.2s;
}
.pf-page .pf-btn i { font-size: 16px; }
.pf-page .pf-btn:hover { background: #f8fafc; color: #0f172a; border-color: #cbd5e1; }
.pf-page .pf-btn-primary {
    background: #2B6F9F;
    color: white;
    border-color: #2B6F9F;
    box-shadow: 0 4px 10px rgba(43, 111, 159, 0.2);
}
.pf-page .pf-btn-primary:hover {
    background: #1e567d;
    border-color: #1e567d;
    color: white;
    transform: translateY(-1px);
    box-shadow: 0 6px 14px rgba(43, 111, 159, 0.3);
}

/* =====================================================
   ACCOUNT OVERVIEW (REFINED)
   ===================================================== */
.pf-page .pf-overview {
    display: flex;
    align-items: center;
    gap: 24px;
    padding-top: 8px;
}
.pf-page .pf-avatar {
    width: 88px;
    height: 88px;
    flex-shrink: 0;
    border-radius: 50%;
    display: grid;
    place-items: center;
    background: #eff6ff;
    color: #2B6F9F;
    font-family: 'Plus Jakarta Sans', sans-serif;
    font-size: 36px;
    font-weight: 800;
    border: 2px solid #fff;
    box-shadow: 0 4px 12px rgba(43, 111, 159, 0.1);
}
.pf-page .pf-overview-info { min-width: 0; flex: 1; display: flex; flex-direction: column; gap: 8px; }
.pf-page .pf-overview-name {
    margin: 0;
    font-family: 'Plus Jakarta Sans', sans-serif;
    font-size: 24px;
    font-weight: 800;
    color: #0f172a;
    line-height: 1.2;
}
.pf-page .pf-overview-meta {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 12px;
    color: #64748b;
    font-size: 14px;
    font-weight: 500;
}
.pf-page .pf-overview-meta span {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    overflow-wrap: anywhere;
}
.pf-page .pf-overview-meta i { color: #94a3b8; font-size: 16px; }
.pf-page .pf-mode {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    padding: 6px 12px;
    background: #f8fafc;
    color: #475569;
    font-size: 12px;
    font-weight: 700;
    border-radius: 8px;
    border: 1px solid #e2e8f0;
    align-self: flex-start;
}
.pf-page .pf-mode i { font-size: 16px; color: #2B6F9F; }

/* Forms */
.pf-page .pf-fields {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 16px;
}
.pf-page .pf-field { min-width: 0; display: flex; flex-direction: column; gap: 6px; }
.pf-page .pf-field.full { grid-column: 1 / -1; }
.pf-page .pf-field label {
    font-size: 12px;
    font-weight: 600;
    color: #475569;
}
.pf-page .pf-field input,
.pf-page .pf-field textarea {
    width: 100%;
    padding: 0 14px;
    height: 42px;
    border: 1px solid #e2e8f0;
    border-radius: 8px;
    background: #f8fafc;
    color: #0f172a;
    font-family: inherit;
    font-size: 14px;
    outline: none;
    transition: all 0.2s;
}
.pf-page .pf-field textarea {
    padding: 12px 14px;
    height: auto;
    min-height: 90px;
    resize: vertical;
}
.pf-page .pf-field input:focus,
.pf-page .pf-field textarea:focus {
    background: #fff;
    border-color: #2B6F9F;
    box-shadow: 0 0 0 3px rgba(43, 111, 159, 0.1);
}
.pf-page .pf-form-actions { margin-top: 20px; }

/* Status Boxes */
.pf-page .pf-status {
    display: flex;
    align-items: flex-start;
    gap: 12px;
    padding: 16px;
    border-radius: 10px;
    border: 1px solid transparent;
}
.pf-page .pf-status i { font-size: 22px; flex-shrink: 0; }
.pf-page .pf-status strong { display: block; font-size: 15px; font-weight: 700; margin-bottom: 4px; }
.pf-page .pf-status p { font-size: 13px; line-height: 1.5; margin: 0; font-weight: 500; }
.pf-page .pf-status.approved { background: #ecfdf5; color: #059669; border-color: #a7f3d0; }
.pf-page .pf-status.pending { background: #fff7ed; color: #ea580c; border-color: #fed7aa; }
.pf-page .pf-status.rejected { background: #fef2f2; color: #dc2626; border-color: #fecaca; }
.pf-page .pf-status.none { background: #f8fafc; color: #475569; border-color: #e2e8f0; }

/* Address Box */
.pf-page .pf-address-info {
    padding: 16px;
    border-radius: 10px;
    background: #f8fafc;
    border: 1px solid #e2e8f0;
    color: #64748b;
    font-size: 13px;
    line-height: 1.6;
    margin-bottom: 16px;
    font-weight: 500;
}
.pf-page .pf-default-address-title {
    display: flex;
    align-items: center;
    gap: 6px;
    margin-bottom: 8px;
    color: #059669;
    font-weight: 700;
    font-size: 12px;
    text-transform: uppercase;
    letter-spacing: 0.5px;
}
.pf-page .pf-default-address-title i { font-size: 16px; }
.pf-page .pf-address-info strong { display: block; color: #0f172a; font-size: 14px; margin-bottom: 2px; }
.pf-page .pf-address-contact { margin-bottom: 8px; color: #475569; }
.pf-page .pf-address-line { color: #0f172a; }

/* Password Note */
.pf-page .pf-password-note {
    color: #94a3b8;
    font-size: 12px;
    margin: 8px 0 16px;
    font-weight: 500;
}

/* Feedback Messages */
.pf-page .pf-message {
    margin-bottom: 16px;
    border-radius: 8px;
    padding: 14px 16px;
    font-size: 13px;
    font-weight: 600;
    display: flex;
    align-items: center;
    gap: 8px;
}
.pf-page .pf-message.error { background: #fef2f2; color: #b91c1c; border: 1px solid #fecaca; }
.pf-page .pf-message.success { background: #ecfdf5; color: #047857; border: 1px solid #a7f3d0; }

/* Responsive */
@media (max-width: 950px) {
    .pf-page .pf-grid { grid-template-columns: 1fr; }
}
@media (max-width: 650px) {
    .pf-page .pf-fields { grid-template-columns: 1fr; }
    .pf-page .pf-heading h1 { font-size: 24px; }
    .pf-page .pf-heading { flex-direction: column; align-items: flex-start; }
    .pf-page .pf-heading .pf-btn { width: 100%; }
    .pf-page .pf-card { padding: 20px; }
    .pf-page .pf-overview { flex-direction: column; align-items: flex-start; text-align: center; }
    .pf-page .pf-overview-info { align-items: center; }
}
</style>

<div class="pf-page">

    <!-- PAGE HEADING -->
    <header class="pf-heading">
        <div>
            <h1>Profile Settings</h1>
            <p>Manage your personal information, security, and seller status.</p>
        </div>
        <a href="home.php" class="pf-btn">
            <i class="ph ph-arrow-left"></i>
            Back to Dashboard
        </a>
    </header>

    <!-- FEEDBACK -->
    <?php if ($error !== ''): ?>
        <div class="pf-message error" role="alert">
            <i class="ph-fill ph-warning-circle" style="font-size:18px;"></i>
            <?php echo pfEscape($error); ?>
        </div>
    <?php endif; ?>

    <?php if ($success !== ''): ?>
        <div class="pf-message success" role="status">
            <i class="ph-fill ph-check-circle" style="font-size:18px;"></i>
            <?php echo pfEscape($success); ?>
        </div>
    <?php endif; ?>

    <div class="pf-grid">

        <!-- LEFT COLUMN -->
        <div class="pf-col">

            <!-- ACCOUNT OVERVIEW -->
            <section class="pf-card">
                <div class="pf-section-title">
                    <div class="pf-section-icon"><i class="ph-fill ph-user"></i></div>
                    <h2>Account Overview</h2>
                </div>

                <div class="pf-overview">
                    <div class="pf-avatar" aria-hidden="true">
                        <?php echo pfEscape($initial); ?>
                    </div>

                    <div class="pf-overview-info">
                        <h3 class="pf-overview-name"><?php echo pfEscape($user['name']); ?></h3>

                        <div class="pf-overview-meta">
                            <span><i class="ph ph-envelope-simple"></i> <?php echo pfEscape($user['email']); ?></span>
                            <?php if (!empty($user['contact_number'])): ?>
                                <span><i class="ph ph-phone"></i> <?php echo pfEscape($user['contact_number']); ?></span>
                            <?php endif; ?>
                        </div>

                        <span class="pf-mode">
                            <i class="<?php echo pfEscape($modeIcon); ?>"></i>
                            <?php echo pfEscape($modeLabel); ?>
                        </span>
                    </div>
                </div>
            </section>

            <!-- PERSONAL INFORMATION -->
            <section class="pf-card">
                <div class="pf-section-title">
                    <div class="pf-section-icon"><i class="ph-fill ph-identification-card"></i></div>
                    <h2>Personal Information</h2>
                </div>

                <form method="POST">
                    <input type="hidden" name="profile_csrf" value="<?php echo pfEscape($_SESSION['profile_csrf']); ?>">

                    <div class="pf-fields">
                        <div class="pf-field">
                            <label for="pf-name">Full Name<span class="pf-required">*</span></label>
                            <input id="pf-name" type="text"  maxlength="100" name="name" value="<?php echo pfEscape($user['name']); ?>" required>
                        </div>

                        <div class="pf-field">
                            <label for="pf-email">Email Address<span class="pf-required">*</span></label>
                            <input id="pf-email" type="email" name="email" maxlength="100" value="<?php echo pfEscape($user['email']); ?>" required>
                        </div>

                        <div class="pf-field full">
                            <label for="pf-phone">Contact Number</label>                            
                            <input id="pf-phone" type="tel" name="contact_number" maxlength="13" pattern="(?:09[0-9]{9}|\+639[0-9]{9})" title="Enter 09XXXXXXXXX or +639XXXXXXXXX" placeholder="09XXXXXXXXX" value="<?php echo pfEscape($user['contact_number'] ?? ''); ?>">
                        </div>
                    </div>

                    <div class="pf-form-actions">
                        <button type="submit" name="update_profile" class="pf-btn pf-btn-primary">
                            <i class="ph ph-check"></i> Save Changes
                        </button>
                    </div>
                </form>
            </section>

            <!-- COMPANY / SELLER PROFILE -->
            <?php if ($sellerStatus === 'approved'): ?>
                <section class="pf-card" id="company-profile">
                    <div class="pf-section-title">
                        <div class="pf-section-icon"><i class="ph-fill ph-storefront"></i></div>
                        <h2>Company / Seller Profile</h2>
                    </div>

                    <form method="POST">
                        <input type="hidden" name="profile_csrf" value="<?php echo pfEscape($_SESSION['profile_csrf']); ?>">

                        <div class="pf-fields">
                            <div class="pf-field">
                                <label for="pf-company">Company Name<span class="pf-required">*</span></label>
                                <input id="pf-company" type="text" name="company_name" maxlength="150" value="<?php echo pfEscape($sellerProfile['company_name']); ?>" required>
                            </div>

                            <div class="pf-field">
                                <label for="pf-business-contact">Business Contact Number<span class="pf-required">*</span></label>
                                <input id="pf-business-contact" type="tel" name="business_contact" maxlength="13" inputmode="tel" pattern="09[0-9]{9}|\+639[0-9]{9}" title="Enter 09XXXXXXXXX or +639XXXXXXXXX" placeholder="09XXXXXXXXX" value="<?php echo pfEscape($sellerProfile['business_contact']); ?>" required>
                            </div>

                            <div class="pf-field full">
                                <label for="pf-business-address">Business Address<span class="pf-required">*</span></label>
                                <input id="pf-business-address" type="text" name="business_address" maxlength="255" value="<?php echo pfEscape($sellerProfile['business_address']); ?>" required>
                            </div>

                            <div class="pf-field full">
                                <label for="pf-business-description">Business Description</label>
                                <textarea id="pf-business-description" name="business_description" rows="3"><?php echo pfEscape($sellerProfile['business_description']); ?></textarea>
                            </div>
                        </div>

                        <div class="pf-form-actions">
                            <button type="submit" name="save_company_profile" class="pf-btn pf-btn-primary">
                                <i class="ph ph-floppy-disk"></i> Save Company Profile
                            </button>
                        </div>
                    </form>
                </section>
            <?php endif; ?>

        </div>

        <!-- RIGHT COLUMN -->
        <div class="pf-col">

            <!-- SELLER STATUS -->
            <section class="pf-card" id="seller-application">
                <div class="pf-section-title">
                    <div class="pf-section-icon"><i class="ph-fill ph-seal-check"></i></div>
                    <h2>Seller Status</h2>
                </div>

                <?php if ($sellerStatus === 'approved'): ?>
                    <div class="pf-status approved">
                        <i class="ph-fill ph-check-circle"></i>
                        <div>
                            <strong>Approved Seller</strong>
                            <p>Your seller account is approved.</p>
                        </div>
                    </div>

                <?php elseif ($sellerStatus === 'pending'): ?>
                    <div class="pf-status pending">
                        <i class="ph-fill ph-hourglass-medium"></i>
                        <div>
                            <strong>Application Under Review</strong>
                            <p>Your seller application has been submitted. Please wait for an admin to review it.</p>
                        </div>
                    </div>

                <?php elseif ($sellerStatus === 'rejected'): ?>
                    <div class="pf-status rejected">
                        <i class="ph-fill ph-x-circle"></i>
                        <div>
                            <strong>Application Rejected</strong>
                            <p>Your seller application was rejected. You may update your details and submit again.</p>
                            <?php if ($sellerReason !== ''): ?>
                                <p style="margin-top:8px;"><strong>Reason:</strong> <?php echo pfEscape($sellerReason); ?></p>
                            <?php endif; ?>
                        </div>
                    </div>

                <?php else: ?>
                    <div class="pf-status none">
                        <i class="ph-fill ph-info"></i>
                        <div>
                            <strong>Become a Seller</strong>
                            <p>Apply to sell salt through the marketplace. An admin must approve your application before Seller Mode becomes available.</p>
                        </div>
                    </div>
                <?php endif; ?>

                <?php if ($sellerStatus !== 'approved' && $sellerStatus !== 'pending'): ?>
                    <form method="POST" style="margin-top:20px;">
                        <input type="hidden" name="profile_csrf" value="<?php echo pfEscape($_SESSION['profile_csrf']); ?>">

                        <div class="pf-fields">
                            <div class="pf-field full">
                                <label for="pf-apply-company">Farm / Business Name <span class="pf-required">*</span></label>
                                <input id="pf-apply-company" type="text" name="company_name" maxlength="150" value="<?php echo pfEscape($sellerProfile['company_name']); ?>" required>
                            </div>

                            <div class="pf-field full">
                                <label for="pf-apply-contact">Business Contact Number <span class="pf-required">*</span></label>
                                <input id="pf-apply-contact" type="tel" name="business_contact" maxlength="13" inputmode="tel" pattern="09[0-9]{9}|\+639[0-9]{9}" title="Enter 09XXXXXXXXX or +639XXXXXXXXX" placeholder="09XXXXXXXXX" value="<?php echo pfEscape($sellerProfile['business_contact']); ?>" required>
                            </div>

                            <div class="pf-field full">
                                <label for="pf-apply-address">Business Address <span class="pf-required">*</span></label>
                                <input id="pf-apply-address" type="text" name="business_address" maxlength="255" value="<?php echo pfEscape($sellerProfile['business_address']); ?>" required>
                            </div>

                            <div class="pf-field full">
                                <label for="pf-apply-description">Business Description (optional)</label>
                                <textarea id="pf-apply-description" name="business_description" rows="3"><?php echo pfEscape($sellerProfile['business_description']); ?></textarea>
                            </div>
                        </div>

                        <div class="pf-form-actions">
                            <button type="submit" name="apply_seller" class="pf-btn pf-btn-primary">
                                <i class="ph ph-paper-plane-tilt"></i>
                                <?php echo $sellerStatus === 'rejected' ? 'Re-submit Seller Application' : 'Submit Seller Application'; ?>
                            </button>
                        </div>
                    </form>
                <?php endif; ?>
            </section>

            <!-- DELIVERY ADDRESSES -->
            <section class="pf-card">
                <div class="pf-section-title">
                    <div class="pf-section-icon"><i class="ph-fill ph-map-pin"></i></div>
                    <h2>Delivery Addresses</h2>
                </div>

                <div class="pf-address-info">
                    <?php if ($profileDefaultAddress): ?>
                        <div class="pf-default-address-title">
                            <i class="ph-fill ph-check-circle" aria-hidden="true"></i> Default delivery address
                        </div>
                        <strong><?php echo pfEscape($profileDefaultAddress['recipient_name']); ?></strong>
                        <?php if (!empty($profileDefaultAddress['mobile_number'])): ?>
                            <div class="pf-address-contact"><?php echo pfEscape($profileDefaultAddress['mobile_number']); ?></div>
                        <?php endif; ?>
                        <div class="pf-address-line"><?php echo pfEscape($profileDefaultAddress['full_address']); ?></div>
                    <?php elseif ($profileAddressCount > 0): ?>
                        You have saved delivery addresses, but none is marked as default. Choose a default address to make checkout easier.
                    <?php else: ?>
                        No delivery address saved yet. Add one to use during checkout.
                    <?php endif; ?>
                </div>

                <a href="addresses.php" class="pf-btn" style="width:100%;">
                    <i class="ph ph-map-pin-line"></i> Manage Addresses
                </a>
            </section>

            <!-- PASSWORD & SECURITY -->
            <section class="pf-card" id="password-security">
                <div class="pf-section-title">
                    <div class="pf-section-icon"><i class="ph-fill ph-shield-check"></i></div>
                    <h2>Password & Security</h2>
                </div>

                <form method="POST">
                    <input type="hidden" name="profile_csrf" value="<?php echo pfEscape($_SESSION['profile_csrf']); ?>">

                    <div class="pf-fields">
                        <div class="pf-field full">
                            <label for="pf-current-password">Current Password<span class="pf-required">*</span></label>
                            <input id="pf-current-password" type="password" name="current_password" autocomplete="current-password" required>
                        </div>

                        <div class="pf-field full">
                            <label for="pf-new-password">New Password<span class="pf-required">*</span></label>
                            <input id="pf-new-password" type="password" name="new_password" autocomplete="new-password" minlength="8" required>
                        </div>

                        <div class="pf-field full">
                            <label for="pf-confirm-password">Confirm New Password<span class="pf-required">*</span></label>
                            <input id="pf-confirm-password" type="password" name="confirm_password" autocomplete="new-password" minlength="8" required>
                        </div>
                    </div>

                    <p class="pf-password-note">Use at least 8 characters for your new password.</p>

                    <div class="pf-form-actions" style="margin-top: 0;">
                        <button type="submit" name="update_password" class="pf-btn pf-btn-primary" style="width:100%;">
                            <i class="ph ph-lock-key"></i> Update Password
                        </button>
                    </div>
                </form>
            </section>
        </div>
    </div>
</div>

<?php include("../includes/footer.php"); ?>