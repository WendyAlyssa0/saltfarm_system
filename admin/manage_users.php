<?php
include("../includes/auth_check.php");
include("../config/database.php");

if ($_SESSION['role'] != 'admin' && $_SESSION['role'] != 'superadmin') {
    header("Location: ../auth/login.php");
    exit();
}

$current_admin_id = intval($_SESSION['user_id'] ?? 0);
$current_admin_role = $_SESSION['role'] ?? 'admin';
$isSuperAdmin = ($current_admin_role == 'superadmin');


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


function columnExists($conn, $table, $column)
{
    $table = mysqli_real_escape_string($conn, $table);
    $column = mysqli_real_escape_string($conn, $column);
    $result = mysqli_query($conn, "SHOW COLUMNS FROM `$table` LIKE '$column'");
    return $result && mysqli_num_rows($result) > 0;
}

function cleanDate($date)
{
    if (empty($date)) { return 'No date'; }
    return date("M. d, Y", strtotime($date));
}

function roleBadge($role)
{
    if ($role == 'admin') return "<span class='sf-pill sf-blue'>Admin</span>";
    if ($role == 'superadmin') return "<span class='sf-pill sf-dark'>Super Admin</span>";
    return "<span class='sf-pill sf-gray'>User</span>";
}

function statusBadge($status)
{
    if ($status == 'inactive') return "<span class='sf-pill sf-red'>Inactive</span>";
    return "<span class='sf-pill sf-green'>Active</span>";
}

function sellerStatusBadge($status)
{
    if ($status == 'approved') return "<span class='sf-pill sf-green'>Approved Seller</span>";
    if ($status == 'pending') return "<span class='sf-pill sf-yellow'>Pending Review</span>";
    if ($status == 'rejected') return "<span class='sf-pill sf-red'>Rejected</span>";
    return "<span class='sf-pill sf-gray'>Buyer Only</span>";
}

$hasStatusColumn = columnExists($conn, 'users', 'status');
$hasCreatedAtColumn = columnExists($conn, 'users', 'created_at');
$hasContactColumn = columnExists($conn, 'users', 'contact_number');

if (isset($_GET['toggle_status'])) {
    if (!$hasStatusColumn) {
        showAlertAndRedirect("warning", "Status Column Missing", "The users table has no status column, so account activation cannot be updated.", "manage_users.php");
    }

    $target_user_id = intval($_GET['toggle_status']);
    $userQuery = mysqli_query($conn, "SELECT user_id, name, role, status FROM users WHERE user_id = '$target_user_id' LIMIT 1");

    if (!$userQuery || mysqli_num_rows($userQuery) == 0) {
        showAlertAndRedirect("error", "Invalid User", "The selected user was not found.", "manage_users.php");
    }

    $targetUser = mysqli_fetch_assoc($userQuery);

    if ($targetUser['role'] != 'user') {
        showAlertAndRedirect("warning", "Not Allowed", "Only regular user accounts can be activated or deactivated here.", "manage_users.php");
    }

    $currentStatus = $targetUser['status'] ?? 'active';
    $newStatus = ($currentStatus == 'active') ? 'inactive' : 'active';
    $newStatusSafe = mysqli_real_escape_string($conn, $newStatus);

    $updateStatus = mysqli_query($conn, "UPDATE users SET status = '$newStatusSafe' WHERE user_id = '$target_user_id' AND role = 'user'");

    if ($updateStatus) {
        showAlertAndRedirect("success", "Status Updated", "User account status was updated successfully.", "manage_users.php");
    }
    showAlertAndRedirect("error", "Update Failed", "Failed to update user status.", "manage_users.php");
}

if (isset($_GET['make_admin'])) {
    if (!$isSuperAdmin) {
        showAlertAndRedirect("warning", "Permission Denied", "Only a super admin can promote users to admin.", "manage_users.php");
    }

    $target_user_id = intval($_GET['make_admin']);
    $makeAdmin = mysqli_query($conn, "UPDATE users SET role = 'admin' WHERE user_id = '$target_user_id' AND role = 'user'");

    if ($makeAdmin && mysqli_affected_rows($conn) > 0) {
        showAlertAndRedirect("success", "User Promoted", "The user was promoted to admin successfully.", "manage_users.php");
    }
    showAlertAndRedirect("error", "Promotion Failed", "The selected user could not be promoted. Make sure the account is a regular user.", "manage_users.php");
}

if (isset($_GET['remove_admin'])) {
    if (!$isSuperAdmin) {
        showAlertAndRedirect("warning", "Permission Denied", "Only a super admin can remove admin access.", "manage_users.php");
    }

    $target_user_id = intval($_GET['remove_admin']);

    if ($target_user_id == $current_admin_id) {
        showAlertAndRedirect("warning", "Not Allowed", "You cannot remove your own admin access.", "manage_users.php");
    }

    $removeAdmin = mysqli_query($conn, "UPDATE users SET role = 'user' WHERE user_id = '$target_user_id' AND role = 'admin'");

    if ($removeAdmin && mysqli_affected_rows($conn) > 0) {
        showAlertAndRedirect("success", "Admin Removed", "Admin access was removed successfully.", "manage_users.php");
    }
    showAlertAndRedirect("error", "Update Failed", "The selected admin could not be changed back to user.", "manage_users.php");
}

if (isset($_GET['approve_seller'])) {
    $target_user_id = intval($_GET['approve_seller']);
    $targetQuery = mysqli_query($conn, "SELECT user_id, role, seller_status FROM users WHERE user_id = '$target_user_id' LIMIT 1");

    if (!$targetQuery || mysqli_num_rows($targetQuery) == 0) {
        showAlertAndRedirect("error", "Invalid User", "The selected user was not found.", "manage_users.php");
    }

    $targetUser = mysqli_fetch_assoc($targetQuery);

    if ($targetUser['role'] != 'user') {
        showAlertAndRedirect("warning", "Not Allowed", "Only regular user accounts can be approved as sellers.", "manage_users.php");
    }

    $stmt = mysqli_prepare($conn, "UPDATE users SET seller_status = 'approved', seller_status_reason = NULL, seller_status_updated_at = NOW(), seller_reviewed_by = ? WHERE user_id = ?");
    mysqli_stmt_bind_param($stmt, 'ii', $current_admin_id, $target_user_id);

    if (mysqli_stmt_execute($stmt)) {
        $notify = mysqli_prepare($conn, "INSERT INTO notifications (user_id, notification_type, message) VALUES (?, 'seller', 'Your seller application has been approved. You can now create your farm profile.')");
        mysqli_stmt_bind_param($notify, 'i', $target_user_id);
        mysqli_stmt_execute($notify);
        showAlertAndRedirect("success", "Seller Approved", "The user can now create a farm profile and sell on the marketplace.", "manage_users.php");
    }
    showAlertAndRedirect("error", "Approval Failed", "Failed to approve this seller application.", "manage_users.php");
}

if (isset($_POST['reject_seller'])) {
    $target_user_id = intval($_POST['reject_seller_id'] ?? 0);
    $reject_reason = trim($_POST['reject_reason'] ?? '');

    if ($reject_reason === '') {
        showAlertAndRedirect("warning", "Reason Required", "Please provide a reason for rejecting this seller application.", "manage_users.php");
    }
    if (strlen($reject_reason) > 255) {
    showAlertAndRedirect( "warning", "Reason Too Long", "Rejection reason must not exceed 255 bytes.", "manage_users.php" );
    }

    $stmt = mysqli_prepare($conn, "UPDATE users SET seller_status = 'rejected', seller_status_reason = ?, seller_status_updated_at = NOW(), seller_reviewed_by = ? WHERE user_id = ? AND role = 'user'");
    mysqli_stmt_bind_param($stmt, 'sii', $reject_reason, $current_admin_id, $target_user_id);

    if (mysqli_stmt_execute($stmt) && mysqli_stmt_affected_rows($stmt) > 0) {
        $notify = mysqli_prepare($conn, "INSERT INTO notifications (user_id, notification_type, message) VALUES (?, 'seller', ?)");
        $notifyMessage = "Your seller application was rejected. Reason: " . $reject_reason;
        mysqli_stmt_bind_param($notify, 'is', $target_user_id, $notifyMessage);
        mysqli_stmt_execute($notify);
        showAlertAndRedirect("success", "Application Rejected", "The seller application was rejected and the user was notified.", "manage_users.php");
    }
    showAlertAndRedirect("error", "Rejection Failed", "Failed to reject this seller application.", "manage_users.php");
}

if (isset($_POST['add_user'])) {
    $new_first = trim($_POST['new_first_name'] ?? '');
    $new_middle = trim($_POST['new_middle_name'] ?? '');
    $new_last = trim($_POST['new_last_name'] ?? '');
    $new_email = trim($_POST['new_email'] ?? '');
    $new_contact = trim($_POST['new_contact_number'] ?? '');
    $new_password = $_POST['new_password'] ?? '';
    $new_role = $_POST['new_role'] ?? 'user';
    $approve_as_seller = isset($_POST['new_approve_seller']) && $isSuperAdmin && $new_role === 'user';
    $allowedRoles = $isSuperAdmin ? ['user', 'admin'] : ['user'];

    if ($new_first === '' || $new_last === '' || $new_email === '' || $new_password === '') {
        showAlertAndRedirect("warning", "Missing Information", "First name, last name, email, and password are all required.", "manage_users.php");
    }

    if (
        strlen($new_first) > 60 ||
        strlen($new_middle) > 60 ||
        strlen($new_last) > 60 ||
        strlen($new_email) > 100
    ) {
        showAlertAndRedirect( "warning", "Input Too Long", "One or more fields exceed the allowed length.", "manage_users.php" );
    }

    if (!filter_var($new_email, FILTER_VALIDATE_EMAIL)) {
    showAlertAndRedirect( "warning", "Invalid Email", "Please enter a valid email address.", "manage_users.php" );
    }

    if (
    $new_contact !== '' &&
    !preg_match('/^(09[0-9]{9}|\+639[0-9]{9})$/D', $new_contact)
    ) {
    showAlertAndRedirect( "warning", "Invalid Contact Number", "Please enter a valid Philippine mobile number.", "manage_users.php" );
    }

    if (!in_array($new_role, $allowedRoles, true)) {
        showAlertAndRedirect("warning", "Not Allowed", "You are not permitted to create an account with that role.", "manage_users.php");
    }

   
    if (strlen($new_password) < 8) {
    showAlertAndRedirect( "warning", "Weak Password", "Password must be at least 8 characters.", "manage_users.php" );
    }


    $emailCheck = mysqli_prepare($conn, "SELECT user_id FROM users WHERE email = ? LIMIT 1");
    mysqli_stmt_bind_param($emailCheck, 's', $new_email);
    mysqli_stmt_execute($emailCheck);
    $emailResult = mysqli_stmt_get_result($emailCheck);

    if ($emailResult && mysqli_num_rows($emailResult) > 0) {
        showAlertAndRedirect("warning", "Email In Use", "An account with this email already exists.", "manage_users.php");
    }

    $new_name_parts = array_filter([$new_first, $new_middle, $new_last], fn($p) => $p !== '');
    $new_full_name = implode(' ', $new_name_parts);
    $new_hash = password_hash($new_password, PASSWORD_DEFAULT);
    $new_middle_param = $new_middle !== '' ? $new_middle : null;
    $seller_status_value = $approve_as_seller ? 'approved' : 'none';

    $insert = mysqli_prepare($conn, "INSERT INTO users (name, first_name, middle_name, last_name, email, contact_number, password, role, status, seller_status, seller_status_updated_at, seller_reviewed_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'active', ?, NOW(), ?)");

    mysqli_stmt_bind_param($insert, 'sssssssssi', $new_full_name, $new_first, $new_middle_param, $new_last, $new_email, $new_contact, $new_hash, $new_role, $seller_status_value, $current_admin_id);

    if (mysqli_stmt_execute($insert)) {
        showAlertAndRedirect("success", "User Created", $approve_as_seller ? "The account was created and is already approved to sell." : "The account was created successfully.", "manage_users.php");
    }
    showAlertAndRedirect("error", "Creation Failed", "Failed to create the new user account.", "manage_users.php");
}

$totalUsersResult = mysqli_query($conn, "SELECT COUNT(*) AS total FROM users WHERE role = 'user'");
$totalUsers = $totalUsersResult ? intval(mysqli_fetch_assoc($totalUsersResult)['total']) : 0;

$totalAdminsResult = mysqli_query($conn, "SELECT COUNT(*) AS total FROM users WHERE role = 'admin'");
$totalAdmins = $totalAdminsResult ? intval(mysqli_fetch_assoc($totalAdminsResult)['total']) : 0;

if ($hasStatusColumn) {
    $activeUsersResult = mysqli_query($conn, "SELECT COUNT(*) AS total FROM users WHERE role = 'user' AND status = 'active'");
    $activeUsers = $activeUsersResult ? intval(mysqli_fetch_assoc($activeUsersResult)['total']) : 0;

    $inactiveUsersResult = mysqli_query($conn, "SELECT COUNT(*) AS total FROM users WHERE role = 'user' AND status = 'inactive'");
    $inactiveUsers = $inactiveUsersResult ? intval(mysqli_fetch_assoc($inactiveUsersResult)['total']) : 0;
} else {
    $activeUsers = $totalUsers;
    $inactiveUsers = 0;
}

$pendingSellersResult = mysqli_query($conn, "SELECT COUNT(*) AS total FROM users WHERE role = 'user' AND seller_status = 'pending'");
$pendingSellers = $pendingSellersResult ? intval(mysqli_fetch_assoc($pendingSellersResult)['total']) : 0;

$orderColumn = $hasCreatedAtColumn ? "created_at" : "user_id";
$orderDirection = "DESC";

if ($isSuperAdmin) {
    $usersQuery = mysqli_query($conn, "
    SELECT u.*, sp.company_name AS seller_company_name, sp.business_address AS seller_business_address, sp.business_contact AS seller_business_contact, sp.business_description AS seller_business_description
    FROM users u
    LEFT JOIN seller_profiles sp ON sp.user_id = u.user_id
    WHERE u.role != 'superadmin'
    ORDER BY u.$orderColumn $orderDirection
");
} else {
    $usersQuery = mysqli_query($conn, "
    SELECT u.*, sp.company_name AS seller_company_name, sp.business_address AS seller_business_address, sp.business_contact AS seller_business_contact, sp.business_description AS seller_business_description
    FROM users u
    LEFT JOIN seller_profiles sp ON sp.user_id = u.user_id
    WHERE u.role = 'user'
    ORDER BY u.$orderColumn $orderDirection
");
}

$userRows = [];
if ($usersQuery) {
    while ($row = mysqli_fetch_assoc($usersQuery)) {
        $userRows[] = $row;
    }
}

include("../includes/header.php");
?>

<!-- Phosphor Icons for Aesthetic Look -->
<script src="https://unpkg.com/@phosphor-icons/web"></script>
<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@500;600;700;800&family=Inter:wght@400;500;600&display=swap" rel="stylesheet">

<style>
/* =====================================================
   MANAGE USERS | PREMIUM CLEAN DESIGN
   ===================================================== */
.mu-page {
    max-width: 1200px;
    margin: 8px auto 40px;
    font-family: 'Inter', -apple-system, BlinkMacSystemFont, sans-serif;
    color: #1e293b;
    display: grid;
    gap: 20px;
}

/* Required field indicator */
.mu-required {
    color: #dc2626;
    font-weight: 700;
    margin-left: 3px;
}

/* Page Header */
.mu-header {
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 16px;
    padding-bottom: 16px;
    border-bottom: 1px solid #e2e8f0;
}
.mu-header-left h1 {
    margin: 0;
    font-family: 'Plus Jakarta Sans', sans-serif;
    font-size: 26px;
    font-weight: 800;
    color: #2B6F9F;
    letter-spacing: -0.5px;
}
.mu-header-left p {
    margin: 6px 0 0;
    font-size: 14px;
    color: #64748b;
    font-weight: 500;
}
.mu-header-actions {
    display: flex;
    align-items: center;
    gap: 10px;
}

/* Buttons */
.mu-btn {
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
.mu-btn:hover { background: #f8fafc; color: #0f172a; }
.mu-btn-primary {
    background: #2B6F9F;
    border-color: #2B6F9F;
    color: #fff;
    box-shadow: 0 4px 10px rgba(43, 111, 159, 0.2);
}
.mu-btn-primary:hover { background: #1e567d; border-color: #1e567d; color: #fff; transform: translateY(-1px); }
.mu-btn i { font-size: 16px; }

/* Summary Grid */
.mu-summary-grid {
    display: grid;
    grid-template-columns: repeat(4, 1fr);
    gap: 16px;
}
.mu-stat {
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
.mu-stat-icon {
    width: 40px;
    height: 40px;
    border-radius: 10px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 20px;
    margin-bottom: 12px;
}
.mu-stat-label {
    font-size: 11px;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.5px;
    color: #64748b;
    margin-bottom: 6px;
}
.mu-stat-value {
    font-family: 'Plus Jakarta Sans', sans-serif;
    font-size: 24px;
    font-weight: 800;
    color: #0f172a;
    line-height: 1.2;
}

/* Cards */
.mu-card {
    background: #fff;
    border: 1px solid #e2e8f0;
    border-radius: 16px;
    box-shadow: 0 4px 15px -3px rgba(0,0,0,0.03);
    overflow: hidden;
}

/* Toolbar (REMOVED BORDER BOTTOM) */
.mu-toolbar {
    padding: 20px 24px 12px;
    display: flex;
    justify-content: space-between;
    align-items: center;
    flex-wrap: wrap;
    gap: 16px;
}
.mu-toolbar h3 {
    margin: 0;
    font-family: 'Plus Jakarta Sans', sans-serif;
    font-size: 18px;
    font-weight: 800;
    color: #0f172a;
}
.mu-search {
    position: relative;
    width: 280px;
}
.mu-search i {
    position: absolute;
    left: 14px;
    top: 50%;
    transform: translateY(-50%);
    color: #94a3b8;
    font-size: 16px;
}
.mu-search input {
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
.mu-search input:focus { border-color: #2B6F9F; background: #fff; box-shadow: 0 0 0 3px rgba(43, 111, 159, 0.1); }

/* Filters */
.mu-filters {
    display: flex;
    flex-wrap: wrap;
    gap: 8px;
    padding: 0 24px 20px;
}
.mu-filter-btn {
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
.mu-filter-btn:hover { background: #f8fafc; border-color: #cbd5e1; }
.mu-filter-btn.active { background: #2B6F9F; border-color: #2B6F9F; color: #fff; box-shadow: 0 2px 8px rgba(43, 111, 159, 0.25); }

/* Table Styles */
.mu-table-wrap {
    overflow-x: auto;
}
.mu-table {
    width: 100%;
    min-width: 1000px;
    border-collapse: collapse;
    table-layout: fixed;
}
.mu-table th {
    background: #f8fafc;
    color: #64748b;
    font-size: 11px;
    font-weight: 700;
    text-transform: uppercase;
    letter-spacing: 0.5px;
    padding: 16px 24px;
    border-bottom: 1px solid #e2e8f0;
    text-align: left;
    white-space: nowrap;
}
.mu-table td {
    padding: 16px 24px;
    vertical-align: middle;
    font-size: 13.5px;
    border-bottom: 1px solid #f1f5f9;
    color: #1e293b;
    font-weight: 500;
}
.mu-table tbody tr:hover { background: #f8fafc; }
.mu-table tbody tr:last-child td { border-bottom: none; }
.mu-user-row.hidden { display: none !important; }

/* Column Widths */
.mu-table th:nth-child(1), .mu-table td:nth-child(1) { width: 20%; }
.mu-table th:nth-child(2), .mu-table td:nth-child(2) { width: 12%; }
.mu-table th:nth-child(3), .mu-table td:nth-child(3) { width: 9%; }
.mu-table th:nth-child(4), .mu-table td:nth-child(4) { width: 9%; }
.mu-table th:nth-child(5), .mu-table td:nth-child(5) { width: 15%; }
.mu-table th:nth-child(6), .mu-table td:nth-child(6) { width: 12%; white-space: nowrap; }
.mu-table th:nth-child(7), .mu-table td:nth-child(7) { width: 23%; text-align: right; }

/* Clickable User Info */
.user-info-cell {
    cursor: pointer;
    transition: opacity 0.2s;
}
.user-info-cell:hover {
    opacity: 0.7;
}
.mu-user-name { font-weight: 700; color: #0f172a; font-size: 14px; text-decoration: underline; text-decoration-color: transparent; transition: text-decoration-color 0.2s; }
.user-info-cell:hover .mu-user-name { text-decoration-color: #0f172a; }
.mu-muted { display: block; margin-top: 3px; font-size: 12px; color: #64748b; font-weight: 500; }

/* Pills */
.sf-pill {
    display: inline-flex;
    align-items: center;
    justify-content: center;
    padding: 6px 10px;
    border-radius: 99px;
    font-size: 11px;
    font-weight: 700;
    line-height: 1;
    white-space: nowrap;
}
.sf-green { background: #ecfdf5; color: #059669; }
.sf-blue { background: #eff6ff; color: #2563eb; }
.sf-yellow { background: #fefce8; color: #ca8a04; }
.sf-red { background: #fef2f2; color: #dc2626; }
.sf-gray { background: #f1f5f9; color: #475569; }
.sf-dark { background: #e2e8f0; color: #0f172a; }

/* =====================================================
   FIXED ALIGNED ACTIONS COLUMN (STACKED)
   ===================================================== */
.mu-actions {
    display: flex;
    flex-direction: column;
    gap: 6px;
    align-items: flex-end;
    width: 100%;
}
.mu-actions .btn {
    width: 100%;
    max-width: 130px;
    border-radius: 6px;
    padding: 8px 12px;
    font-size: 11.5px;
    font-weight: 600;
    line-height: 1.2;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    gap: 4px;
    box-shadow: none;
    border: 1px solid #cbd5e1;
    background: #fff;
    color: #475569;
    transition: all 0.15s ease;
    margin: 0;
}
.mu-actions .btn:hover { background: #f8fafc; color: #0f172a; }
.mu-actions .btn:active { transform: scale(0.97); }

/* Button Colors */
.mu-actions .btn-outline-danger { border-color: #fecaca; color: #dc2626; }
.mu-actions .btn-outline-danger:hover { background: #fef2f2; border-color: #dc2626; }
.mu-actions .btn-outline-success { border-color: #a7f3d0; color: #059669; }
.mu-actions .btn-outline-success:hover { background: #ecfdf5; border-color: #059669; }
.mu-actions .btn-outline-primary { border-color: #bfdbfe; color: #2563eb; }
.mu-actions .btn-outline-primary:hover { background: #eff6ff; border-color: #2563eb; }
.mu-actions .btn-primary { background: #2B6F9F; border-color: #2B6F9F; color: #fff; }
.mu-actions .btn-primary:hover { background: #1e567d; border-color: #1e567d; }

/* Empty State */
.mu-empty { padding: 40px; text-align: center; color: #64748b; font-size: 14px; }

/* Responsive */
@media (max-width: 1024px) {
    .mu-summary-grid { grid-template-columns: repeat(2, 1fr); }
}
@media (max-width: 768px) {
    .mu-summary-grid { grid-template-columns: 1fr; }
    .mu-header { flex-direction: column; align-items: flex-start; }
    .mu-toolbar { flex-direction: column; align-items: flex-start; }
    .mu-search { width: 100%; }
}

/* Modal Overrides to match design */
#userDetailsModal .modal-content, #sellerApplicationModal .modal-content, #addUserModal .modal-content {
    border-radius: 16px;
    border: 1px solid #e2e8f0;
    box-shadow: 0 20px 40px -10px rgba(0,0,0,0.1);
}
#userDetailsModal .modal-header, #sellerApplicationModal .modal-header, #addUserModal .modal-header {
    background: #f8fafc;
    border-bottom: 1px solid #e2e8f0;
    border-radius: 16px 16px 0 0;
    padding: 20px 24px;
}
#userDetailsModal .modal-title, #sellerApplicationModal .modal-title, #addUserModal .modal-title {
    font-family: 'Plus Jakarta Sans', sans-serif;
    font-weight: 800;
    color: #2B6F9F;
}
#userDetailsModal .modal-footer, #sellerApplicationModal .modal-footer, #addUserModal .modal-footer {
    border-top: 1px solid #e2e8f0;
    padding: 16px 24px;
}
#userDetailsModal .btn, #sellerApplicationModal .btn, #addUserModal .btn {
    border-radius: 8px;
    font-weight: 600;
}
#addUserModal .form-control, #addUserModal .form-select {
    border-radius: 8px;
    font-size: 14px;
    padding: 10px 14px;
    border-color: #e2e8f0;
}
#addUserModal .form-control:focus, #addUserModal .form-select:focus {
    border-color: #2B6F9F;
    box-shadow: 0 0 0 3px rgba(43, 111, 159, 0.1);
}
</style>

<div class="mu-page">

    <!-- HEADER -->
    <header class="mu-header">
        <div class="mu-header-left">
            <h1>Manage Users</h1>
            <p><?php echo $isSuperAdmin ? 'Manage buyers, sellers, pending applications, and administrators.' : 'Manage buyers and review seller applications.'; ?></p>
        </div>
        <div class="mu-header-actions">
            <a href="home.php" class="mu-btn">
                <i class="ph ph-arrow-left"></i> Home
            </a>
            <button type="button" class="mu-btn mu-btn-primary" data-bs-toggle="modal" data-bs-target="#addUserModal">
                <i class="ph ph-user-plus"></i> Add User
            </button>
        </div>
    </header>

    <!-- SUMMARY STATS -->
    <div class="mu-summary-grid">
        <div class="mu-stat">
            <div class="mu-stat-icon icon-blue" style="background:#eff6ff; color:#2563eb;"><i class="ph ph-users"></i></div>
            <div class="mu-stat-label">Users</div>
            <div class="mu-stat-value"><?php echo htmlspecialchars($totalUsers); ?></div>
        </div>

        <?php if ($isSuperAdmin) { ?>
        <div class="mu-stat">
            <div class="mu-stat-icon icon-purple" style="background:#f5f3ff; color:#7c3aed;"><i class="ph ph-shield-check"></i></div>
            <div class="mu-stat-label">Admins</div>
            <div class="mu-stat-value"><?php echo htmlspecialchars($totalAdmins); ?></div>
        </div>
        <?php } ?>

        <div class="mu-stat">
            <div class="mu-stat-icon icon-orange" style="background:#fff7ed; color:#ea580c;"><i class="ph ph-hourglass"></i></div>
            <div class="mu-stat-label">Pending Sellers</div>
            <div class="mu-stat-value"><?php echo htmlspecialchars($pendingSellers); ?></div>
        </div>

        <div class="mu-stat">
            <div class="mu-stat-icon icon-green" style="background:#ecfdf5; color:#059669;"><i class="ph ph-user-check"></i></div>
            <div class="mu-stat-label">Active Users</div>
            <div class="mu-stat-value"><?php echo htmlspecialchars($activeUsers); ?></div>
        </div>
    </div>

    <!-- MAIN TABLE CARD -->
    <div class="mu-card">
        <div class="mu-toolbar">
            <h3>Accounts</h3>
            <div class="mu-search">
                <i class="ph ph-magnifying-glass"></i>
                <input type="text" id="adminUserSearch" placeholder="Search name, email, role...">
            </div>
        </div>

        <div class="mu-filters">
            <button type="button" class="mu-filter-btn active" data-filter="all">All</button>
            <button type="button" class="mu-filter-btn" data-filter="buyer">Buyers</button>
            <button type="button" class="mu-filter-btn" data-filter="seller">Sellers</button>
            <button type="button" class="mu-filter-btn" data-filter="pending-seller">Pending Sellers</button>
            <?php if ($isSuperAdmin) { ?>
                <button type="button" class="mu-filter-btn" data-filter="admin">Admins</button>
            <?php } ?>
        </div>

        <div id="adminUserNoResults" class="mu-empty" style="display:none;">
            <i class="ph ph-magnifying-glass" style="font-size:32px; color:#cbd5e1; margin-bottom:12px; display:block;"></i>
            No matching users found.
        </div>

        <div class="mu-table-wrap" id="adminUserTableCard">
            <table class="mu-table">
                <thead>
                    <tr>
                        <th>User</th>
                        <th>Contact</th>
                        <th>Role</th>
                        <th>Status</th>
                        <th>Seller</th>
                        <th>Joined</th>
                        <th class="text-end">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (!empty($userRows)) { ?>
                        <?php foreach ($userRows as $user) { ?>
                            <?php
                            $targetId = intval($user['user_id']);
                            $name = $user['name'] ?? 'Unnamed User';
                            $email = $user['email'] ?? 'No email';
                            $contact = $hasContactColumn ? ($user['contact_number'] ?? '') : '';
                            $role = $user['role'] ?? 'user';
                            $status = $hasStatusColumn ? ($user['status'] ?? 'active') : 'active';
                            $sellerStatusCol = $user['seller_status'] ?? 'none';
                            $sellerReasonCol = $user['seller_status_reason'] ?? '';
                            $sellerCompany = $user['seller_company_name'] ?? '';
                            $sellerBusinessAddress = $user['seller_business_address'] ?? '';
                            $sellerBusinessContact = $user['seller_business_contact'] ?? '';
                            $sellerBusinessDescription = $user['seller_business_description'] ?? '';
                            $joined = $hasCreatedAtColumn ? cleanDate($user['created_at'] ?? '') : 'No date';
                            
                            $searchText = strtolower($name . ' ' . $email . ' ' . $contact . ' ' . $role . ' ' . $status . ' ' . $sellerStatusCol . ' ' . $joined);
                            ?>

                            <tr class="mu-user-row" data-role="<?php echo htmlspecialchars($role); ?>" data-status="<?php echo htmlspecialchars($status); ?>" data-seller-status="<?php echo htmlspecialchars($sellerStatusCol); ?>" data-search="<?php echo htmlspecialchars($searchText); ?>">
                                
                                <!-- Clickable User Info Column -->
                                <td class="user-info-cell" 
                                    data-bs-toggle="modal" 
                                    data-bs-target="#userDetailsModal"
                                    data-name="<?php echo htmlspecialchars($name); ?>" 
                                    data-email="<?php echo htmlspecialchars($email); ?>" 
                                    data-contact="<?php echo htmlspecialchars($contact); ?>" 
                                    data-role="<?php echo htmlspecialchars($role); ?>" 
                                    data-status="<?php echo htmlspecialchars($status); ?>" 
                                    data-seller-status="<?php echo htmlspecialchars($sellerStatusCol); ?>" 
                                    data-seller-reason="<?php echo htmlspecialchars($sellerReasonCol); ?>" 
                                    data-joined="<?php echo htmlspecialchars($joined); ?>"
                                    title="Click to view details">
                                    
                                    <div class="mu-user-name"><?php echo htmlspecialchars($name); ?></div>
                                    <span class="mu-muted"><?php echo htmlspecialchars($email); ?></span>
                                </td>

                                <td>
                                    <?php if (!empty($contact)) { ?>
                                        <?php echo htmlspecialchars($contact); ?>
                                    <?php } else { ?>
                                        <span class="mu-muted" style="font-style:italic;">No contact</span>
                                    <?php } ?>
                                </td>
                                <td><?php echo roleBadge($role); ?></td>
                                <td>
                                    <?php if ($hasStatusColumn && $role == 'user') { ?>
                                        <?php echo statusBadge($status); ?>
                                    <?php } elseif ($role == 'admin') { ?>
                                        <span class="sf-pill sf-blue">Admin</span>
                                    <?php } else { ?>
                                        <span class="sf-pill sf-gray">N/A</span>
                                    <?php } ?>
                                </td>
                                <td>
                                    <?php if ($role == 'user') { ?>
                                        <?php echo sellerStatusBadge($sellerStatusCol); ?>
                                        <?php if ($sellerStatusCol == 'rejected' && !empty($sellerReasonCol)) { ?>
                                            <div class="mu-muted" title="<?php echo htmlspecialchars($sellerReasonCol); ?>" style="max-width:140px; white-space:nowrap; overflow:hidden; text-overflow:ellipsis;">
                                                <?php echo htmlspecialchars($sellerReasonCol); ?>
                                            </div>
                                        <?php } ?>
                                    <?php } else { ?>
                                        <span class="sf-pill sf-gray">N/A</span>
                                    <?php } ?>
                                </td>
                                <td><?php echo htmlspecialchars($joined); ?></td>
                                
                                <!-- Actions Column -->
                                <td>
                                    <div class="mu-actions">
                                        <?php if ($role == 'user' && $sellerStatusCol == 'pending') { ?>
                                            <button type="button" class="btn btn-outline-primary seller-application-btn" data-bs-toggle="modal" data-bs-target="#sellerApplicationModal" data-name="<?php echo htmlspecialchars($name); ?>" data-email="<?php echo htmlspecialchars($email); ?>" data-company="<?php echo htmlspecialchars($sellerCompany); ?>" data-business-address="<?php echo htmlspecialchars($sellerBusinessAddress); ?>" data-business-contact="<?php echo htmlspecialchars($sellerBusinessContact); ?>" data-business-description="<?php echo htmlspecialchars($sellerBusinessDescription); ?>">
                                                Review App
                                            </button>
                                            <button type="button" class="btn btn-outline-success user-action-btn" data-url="manage_users.php?approve_seller=<?php echo $targetId; ?>" data-title="Approve Seller?" data-text="This user will be able to create a farm profile and sell." data-confirm="Yes, approve">
                                                Approve
                                            </button>
                                            <button type="button" class="btn btn-outline-danger reject-seller-btn" data-user-id="<?php echo $targetId; ?>">
                                                Reject
                                            </button>
                                        <?php } ?>

                                        <?php if ($hasStatusColumn && $role == 'user') { ?>
                                            <?php if ($status == 'active') { ?>
                                                <button type="button" class="btn btn-outline-danger user-action-btn" data-url="manage_users.php?toggle_status=<?php echo $targetId; ?>" data-title="Deactivate User?" data-text="This user will not be allowed to access the system." data-confirm="Yes, deactivate">
                                                    Deactivate
                                                </button>
                                            <?php } else { ?>
                                                <button type="button" class="btn btn-outline-success user-action-btn" data-url="manage_users.php?toggle_status=<?php echo $targetId; ?>" data-title="Activate User?" data-text="This user will be allowed to access the system again." data-confirm="Yes, activate">
                                                    Activate
                                                </button>
                                            <?php } ?>
                                        <?php } ?>

                                        <?php if ($isSuperAdmin && $role == 'user') { ?>
                                            <button type="button" class="btn btn-primary user-action-btn" data-url="manage_users.php?make_admin=<?php echo $targetId; ?>" data-title="Promote to Admin?" data-text="This user will be able to access the admin panel." data-confirm="Yes, promote">
                                                Make Admin
                                            </button>
                                        <?php } ?>

                                        <?php if ($isSuperAdmin && $role == 'admin') { ?>
                                            <button type="button" class="btn btn-outline-danger user-action-btn" data-url="manage_users.php?remove_admin=<?php echo $targetId; ?>" data-title="Remove Admin Access?" data-text="This admin will become a regular user account." data-confirm="Yes, remove">
                                                Remove Admin
                                            </button>
                                        <?php } ?>
                                    </div>
                                </td>
                            </tr>
                        <?php } ?>
                    <?php } else { ?>
                        <tr>
                            <td colspan="7" class="mu-empty">No user accounts found.</td>
                        </tr>
                    <?php } ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const userDetailsModal = document.getElementById('userDetailsModal');
    const sellerApplicationModal = document.getElementById('sellerApplicationModal');
    const addUserModal = document.getElementById('addUserModal');

    if (userDetailsModal) document.body.appendChild(userDetailsModal);
    if (sellerApplicationModal) document.body.appendChild(sellerApplicationModal);
    if (addUserModal) document.body.appendChild(addUserModal);

    const searchInput = document.getElementById('adminUserSearch');
    const rows = document.querySelectorAll('.mu-user-row');
    const filterButtons = document.querySelectorAll('.mu-filter-btn');
    const noResults = document.getElementById('adminUserNoResults');
    const tableCard = document.getElementById('adminUserTableCard');

    const newUserRole = document.getElementById('newUserRole');
    const sellerApprovalOption = document.getElementById('sellerApprovalOption');
    const sellerApprovalCheckbox = document.getElementById('newApproveSeller');

    function updateSellerApprovalOption() {
        if (!newUserRole || !sellerApprovalOption) return;
        if (newUserRole.value === 'admin') {
            sellerApprovalOption.style.display = 'none';
            if (sellerApprovalCheckbox) sellerApprovalCheckbox.checked = false;
        } else {
            sellerApprovalOption.style.display = 'block';
        }
    }

    if (newUserRole) {
        newUserRole.addEventListener('change', updateSellerApprovalOption);
        updateSellerApprovalOption();
    }

    document.querySelectorAll('.seller-application-btn').forEach(function (button) {
        button.addEventListener('click', function () {
            document.getElementById('sellerAppName').textContent = this.getAttribute('data-name') || 'Not provided';
            document.getElementById('sellerAppEmail').textContent = this.getAttribute('data-email') || 'Not provided';
            document.getElementById('sellerAppCompany').textContent = this.getAttribute('data-company') || 'Not provided';
            document.getElementById('sellerAppContact').textContent = this.getAttribute('data-business-contact') || 'Not provided';
            document.getElementById('sellerAppAddress').textContent = this.getAttribute('data-business-address') || 'Not provided';
            document.getElementById('sellerAppDescription').textContent = this.getAttribute('data-business-description') || 'No description provided.';
        });
    });

    // Attach click listener to the entire User Info Cell
    document.querySelectorAll('.user-info-cell').forEach(function (cell) {
        cell.addEventListener('click', function () {
            const name = this.getAttribute('data-name') || 'Not provided';
            const email = this.getAttribute('data-email') || 'Not provided';
            const contact = this.getAttribute('data-contact') || 'Not provided';
            const role = this.getAttribute('data-role') || 'user';
            const status = this.getAttribute('data-status') || 'active';
            const sellerStatus = this.getAttribute('data-seller-status') || 'none';
            const sellerReason = this.getAttribute('data-seller-reason') || '';
            const joined = this.getAttribute('data-joined') || 'No date';

            document.getElementById('detailName').textContent = name;
            document.getElementById('detailEmail').textContent = email;
            document.getElementById('detailContact').textContent = contact !== '' ? contact : 'No contact number';
            
            let roleLabel = 'User';
            if (role === 'admin') roleLabel = 'Admin';
            else if (role === 'superadmin') roleLabel = 'Super Admin';
            document.getElementById('detailRole').textContent = roleLabel;

            document.getElementById('detailStatus').textContent = status === 'active' ? 'Active' : 'Inactive';

            let sellerLabel = 'Buyer Only';
            if (sellerStatus === 'approved') sellerLabel = 'Approved Seller';
            else if (sellerStatus === 'pending') sellerLabel = 'Pending Review';
            else if (sellerStatus === 'rejected') sellerLabel = 'Rejected';
            document.getElementById('detailSellerStatus').textContent = sellerLabel;

            document.getElementById('detailJoined').textContent = joined;

            const reasonContainer = document.getElementById('sellerReasonContainer');
            const reasonText = document.getElementById('detailSellerReason');

            if (sellerStatus === 'rejected' && sellerReason.trim() !== '') {
                reasonContainer.style.display = 'block';
                reasonText.textContent = sellerReason;
            } else {
                reasonContainer.style.display = 'none';
                reasonText.textContent = '';
            }
        });
    });

    let activeFilter = 'all';

    function applyFilters() {
        const keyword = searchInput ? searchInput.value.toLowerCase().trim() : '';
        let visibleCount = 0;

        rows.forEach(function (row) {
            const text = (row.getAttribute('data-search') || '').toLowerCase();
            const role = row.getAttribute('data-role') || '';
            const sellerStatus = row.getAttribute('data-seller-status') || '';
            const matchesSearch = keyword === '' || text.includes(keyword);
            
            let matchesFilter = true;
            if (activeFilter === 'buyer') {
                matchesFilter = role === 'user' && sellerStatus !== 'approved' && sellerStatus !== 'pending';
            } else if (activeFilter === 'seller') {
                matchesFilter = role === 'user' && sellerStatus === 'approved';
            } else if (activeFilter === 'pending-seller') {
                matchesFilter = role === 'user' && sellerStatus === 'pending';
            } else if (activeFilter === 'admin') {
                matchesFilter = role === 'admin';
            }

            if (matchesSearch && matchesFilter) {
                row.classList.remove('hidden');
                visibleCount++;
            } else {
                row.classList.add('hidden');
            }
        });

        if ((keyword !== '' || activeFilter !== 'all') && visibleCount === 0) {
            if (noResults) noResults.style.display = 'block';
            if (tableCard) tableCard.style.display = 'none';
        } else {
            if (noResults) noResults.style.display = 'none';
            if (tableCard) tableCard.style.display = 'block';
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

    document.querySelectorAll('.user-action-btn').forEach(function (button) {
        button.addEventListener('click', function () {
            const url = this.getAttribute('data-url');
            const title = this.getAttribute('data-title');
            const text = this.getAttribute('data-text');
            const confirmText = this.getAttribute('data-confirm');

            Swal.fire({
                icon: 'warning',
                title: title,
                text: text,
                showCancelButton: true,
                confirmButtonText: confirmText,
                cancelButtonText: 'Cancel',
                confirmButtonColor: '#2B6F9F',
                cancelButtonColor: '#64748b'
            }).then(function (result) {
                if (result.isConfirmed) window.location.href = url;
            });
        });
    });

    document.querySelectorAll('.reject-seller-btn').forEach(function (button) {
        button.addEventListener('click', function () {
            const userId = this.getAttribute('data-user-id');
            Swal.fire({
                icon: 'warning',
                title: 'Reject Seller Application?',              
                input: 'textarea',
                inputLabel: 'Reason for rejection *',
                inputPlaceholder: 'Explain why this application is being rejected...',
                inputAttributes: {
                maxlength: '255'
},
didOpen: function () {
    const label = Swal.getPopup().querySelector('.swal2-input-label');

    if (label) {
        label.innerHTML =
            'Reason for rejection <span style="color:#dc2626;font-weight:700">*</span>';
    }
},
inputValidator: function (value) {
    if (!value || !value.trim()) {
        return 'Please provide a reason for rejection.';
    }

    if (value.trim().length > 255) {
        return 'Reason must not exceed 255 characters.';
    }
},

                showCancelButton: true,
                confirmButtonText: 'Reject Application',
                cancelButtonText: 'Cancel',
                confirmButtonColor: '#dc2626',
                cancelButtonColor: '#64748b'
            }).then(function (result) {
                if (result.isConfirmed) {
                    document.getElementById('rejectSellerIdInput').value = userId;
                    document.getElementById('rejectSellerReasonInput').value = result.value;
                    document.getElementById('rejectSellerForm').submit();
                }
            });
        });
    });
});
</script>

<form method="POST" id="rejectSellerForm" style="display:none;">
    <input type="hidden" name="reject_seller" value="1">
    <input type="hidden" name="reject_seller_id" id="rejectSellerIdInput" value="">
    <input type="hidden" name="reject_reason" id="rejectSellerReasonInput" value="">
</form>

<!-- MODALS -->

<div class="modal fade" id="userDetailsModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title"><i class="ph ph-user"></i> Account Details</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="mb-3">
                    <small class="text-muted">Full Name</small>
                    <div class="fw-bold" id="detailName">—</div>
                </div>
                <div class="mb-3">
                    <small class="text-muted">Email Address</small>
                    <div id="detailEmail">—</div>
                </div>
                <div class="mb-3">
                    <small class="text-muted">Contact Number</small>
                    <div id="detailContact">—</div>
                </div>
                <div class="row g-3">
                    <div class="col-md-6">
                        <small class="text-muted">Role</small>
                        <div class="fw-semibold" id="detailRole">—</div>
                    </div>
                    <div class="col-md-6">
                        <small class="text-muted">Account Status</small>
                        <div class="fw-semibold" id="detailStatus">—</div>
                    </div>
                    <div class="col-md-6">
                        <small class="text-muted">Seller Status</small>
                        <div class="fw-semibold" id="detailSellerStatus">—</div>
                    </div>
                    <div class="col-md-6">
                        <small class="text-muted">Date Joined</small>
                        <div class="fw-semibold" id="detailJoined">—</div>
                    </div>
                </div>
                <div class="mt-3" id="sellerReasonContainer" style="display:none;">
                    <small class="text-muted">Seller Rejection Reason</small>
                    <div class="alert alert-warning mt-1 mb-0" id="detailSellerReason"></div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="sellerApplicationModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title"><i class="ph ph-file-text"></i> Seller Application</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="row g-3">
                    <div class="col-md-6">
                        <small class="text-muted">Applicant Name</small>
                        <div class="fw-semibold" id="sellerAppName">—</div>
                    </div>
                    <div class="col-md-6">
                        <small class="text-muted">Account Email</small>
                        <div class="fw-semibold" id="sellerAppEmail">—</div>
                    </div>
                    <div class="col-md-6">
                        <small class="text-muted">Farm / Business Name</small>
                        <div class="fw-semibold" id="sellerAppCompany">—</div>
                    </div>
                    <div class="col-md-6">
                        <small class="text-muted">Business Contact Number</small>
                        <div class="fw-semibold" id="sellerAppContact">—</div>
                    </div>
                    <div class="col-md-12">
                        <small class="text-muted">Business Address</small>
                        <div class="fw-semibold" id="sellerAppAddress">—</div>
                    </div>
                    <div class="col-md-12">
                        <small class="text-muted">Business Description</small>
                        <div class="border rounded p-3 mt-1 bg-light" id="sellerAppDescription">—</div>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>

<div class="modal fade" id="addUserModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="POST">
                <div class="modal-header">
                    <h5 class="modal-title"><i class="ph ph-user-plus"></i> Add New User</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="row g-2">
                        <div class="col-md-4">
                            <label class="form-label small fw-semibold">First Name <span class="mu-required">*</span></label>
                            <input type="text" name="new_first_name" class="form-control" maxlength="60" required>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-semibold">Middle Name</label>
                            <input type="text" name="new_middle_name" class="form-control">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label small fw-semibold">Last Name <span class="mu-required">*</span></label>
                            <input type="text" name="new_last_name" class="form-control" maxlength="60" required>
                        </div>
                    </div>

                    <div class="mb-2 mt-2">
                        <label class="form-label small fw-semibold">Email <span class="mu-required">*</span></label>
                        <input type="email" name="new_email" class="form-control" maxlength="100" required>
                    </div>

                    <div class="mb-2">
                        <label class="form-label small fw-semibold">Contact Number</label>
                        <input type="text" name="new_contact_number" class="form-control" maxlength="13" pattern="09[0-9]{9}|\+639[0-9]{9}" title="Enter 09XXXXXXXXX or +639XXXXXXXXX" placeholder="09XXXXXXXXX">
                    </div>

                    <div class="mb-2">
                        <label class="form-label small fw-semibold">Temporary Password <span class="mu-required">*</span></label>
                        <input type="password" name="new_password" class="form-control" minlength="8" required>
                    </div>

                    <!-- FIX: Dropdown replaced with static text if not Super Admin -->
                    <div class="mb-2">
                        <label class="form-label small fw-semibold">Role <span class="mu-required">*</span></label>
                        <?php if ($isSuperAdmin) { ?>
                            <select name="new_role" id="newUserRole" class="form-select">
                                <option value="user">User</option>
                                <option value="admin">Admin</option>
                            </select>
                        <?php } else { ?>
                            <input type="text" class="form-control" value="User" readonly style="background-color: #f8fafc; cursor: not-allowed;">
                            <input type="hidden" name="new_role" id="newUserRole" value="user">
                        <?php } ?>
                    </div>

                    <?php if ($isSuperAdmin) { ?>
                        <div class="form-check" id="sellerApprovalOption">
                            <input class="form-check-input" type="checkbox" name="new_approve_seller" id="newApproveSeller" value="1">
                            <label class="form-check-label small" for="newApproveSeller">Grant Seller / Farmer access</label>
                        </div>
                    <?php } ?>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" name="add_user" class="btn btn-primary" style="background:#2B6F9F; border-color:#2B6F9F;">Create Account</button>
                </div>
            </form>
        </div>
    </div>
</div>

<?php include("../includes/footer.php"); ?>