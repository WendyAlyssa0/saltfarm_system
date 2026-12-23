<?php
include("../includes/auth_check.php");
include("../config/database.php");

$base_url = "/saltfarm_system";

if ($_SESSION['role'] != 'admin' && $_SESSION['role'] != 'superadmin') {
    header("Location: " . $base_url . "/auth/login.php");
    exit();
}

$user_id = (int) ($_SESSION['user_id'] ?? 0);

function nfFormatDateTime($date) {
    if (empty($date)) return 'No date';
    $timestamp = strtotime($date);
    return $timestamp ? date('M d, Y h:i A', $timestamp) : 'No date';
}

// Mark all as read
if (isset($_GET['mark_all_read'])) {
    mysqli_query($conn, "UPDATE notifications SET is_read = 1 WHERE user_id = '$user_id' AND notification_type = 'admin' AND is_read = 0");
    header("Location: notifications.php");
    exit();
}

// Fetch notifications
$notificationsQuery = mysqli_query($conn, "
    SELECT notification_id, message, is_read, created_at
    FROM notifications
    WHERE user_id = '$user_id' AND notification_type = 'admin'
    ORDER BY is_read ASC, created_at DESC
");

$notificationRows = [];
$totalNotifications = 0;
$unreadCount = 0;

if ($notificationsQuery) {
    while ($row = mysqli_fetch_assoc($notificationsQuery)) {
        $notificationRows[] = $row;
        $totalNotifications++;
        if ((int) $row['is_read'] === 0) $unreadCount++;
    }
}

include("../includes/header.php");
?>

<!-- Phosphor Icons for Aesthetic Look -->
<script src="https://unpkg.com/@phosphor-icons/web"></script>
<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@500;600;700;800&family=Inter:wght@400;500;600&display=swap" rel="stylesheet">

<style>
/* =====================================================
   ADMIN NOTIFICATIONS | PREMIUM CLEAN DESIGN
   ===================================================== */
.nf-page {
    max-width: 900px;
    margin: 40px auto;
    padding: 0 24px;
    display: grid;
    gap: 24px;
    font-family: 'Inter', sans-serif;
    color: #1e293b;
}

/* Main Card */
.nf-card {
    background: #FFFFFF;
    border: 1px solid #F1F5F9;
    border-radius: 24px;
    box-shadow: 0 20px 40px -10px rgba(0,0,0,0.03);
    overflow: hidden;
}

/* Header */
.nf-header {
    padding: 24px 32px;
    display: flex;
    justify-content: space-between;
    align-items: center;
    border-bottom: 1px solid #F1F5F9;
    background: #FFFFFF;
}
.nf-title {
    margin: 0;
    font-family: 'Plus Jakarta Sans', sans-serif;
    font-size: 22px;
    font-weight: 800;
    color: #2B6F9F; /* Premium Blue */
    display: flex;
    align-items: center;
    gap: 12px;
}
.nf-title i {
    font-size: 26px;
    background: #EFF6FF;
    padding: 8px;
    border-radius: 12px;
}

/* Buttons */
.nf-btn {
    display: inline-flex; 
    align-items: center; 
    gap: 6px;
    height: 40px; 
    padding: 0 20px; 
    background: #FFFFFF;
    border: 1px solid #E2E8F0; 
    border-radius: 8px;
    color: #475569; 
    font-size: 13px; 
    font-weight: 600;
    text-decoration: none; 
    transition: all 0.2s;
    cursor: pointer;
}
.nf-btn:hover { 
    background: #F8FAFC; 
    color: #0F172A; 
    border-color: #CBD5E1;
}
.nf-btn.primary {
    background: #2B6F9F;
    color: #FFFFFF;
    border-color: #2B6F9F;
    box-shadow: 0 4px 10px rgba(43, 111, 159, 0.2);
}
.nf-btn.primary:hover {
    background: #1e567d;
    border-color: #1e567d;
    transform: translateY(-1px);
}

/* List Items */
.nf-list { padding: 0; margin: 0; list-style: none; }
.nf-item {
    padding: 20px 32px;
    border-bottom: 1px solid #F1F5F9;
    display: flex;
    gap: 16px;
    align-items: flex-start;
    transition: background 0.2s;
}
.nf-item:hover { background: #F8FAFC; }
.nf-item:last-child { border-bottom: none; }

/* Unread State */
.nf-item.unread { background: #F0F9FF; }
.nf-item.unread:hover { background: #E0F2FE; }

/* Icons */
.nf-icon {
    width: 44px; height: 44px;
    border-radius: 12px;
    background: #F1F5F9;
    color: #64748B;
    display: flex; align-items: center; justify-content: center;
    font-size: 22px;
    flex-shrink: 0;
}
.nf-item.unread .nf-icon { 
    background: #2B6F9F; 
    color: #FFFFFF; 
}

/* Content */
.nf-content { flex: 1; }
.nf-message {
    margin: 0 0 6px;
    font-size: 14.5px;
    color: #334155;
    font-weight: 500;
    line-height: 1.5;
}
.nf-item.unread .nf-message { 
    color: #0F172A; 
    font-weight: 600; 
}
.nf-time { 
    font-size: 12.5px; 
    color: #94A3B8; 
    font-weight: 500; 
    display: flex; 
    align-items: center; 
    gap: 6px; 
}

/* Empty State */
.nf-empty { 
    padding: 80px 20px; 
    text-align: center; 
    color: #64748B; 
    display: flex;
    flex-direction: column;
    align-items: center;
    justify-content: center;
}
.nf-empty-icon {
    width: 80px;
    height: 80px;
    background: #F8FAFC;
    border-radius: 24px;
    display: flex;
    align-items: center;
    justify-content: center;
    margin-bottom: 20px;
}
.nf-empty-icon i {
    font-size: 40px; 
    color: #CBD5E1; 
}
.nf-empty h3 {
    margin: 0 0 8px; 
    font-size: 20px; 
    font-family: 'Plus Jakarta Sans', sans-serif;
    font-weight: 800;
    color: #0F172A;
}
.nf-empty p { 
    margin: 0; 
    font-size: 14.5px; 
    font-weight: 500;
}

/* Responsive */
@media (max-width: 768px) {
    .nf-page { margin: 20px auto; padding: 0 16px; }
    .nf-header { flex-direction: column; align-items: flex-start; gap: 16px; padding: 20px; }
    .nf-item { padding: 16px 20px; }
}
</style>

<div class="nf-page">
    <div class="nf-card">
        
        <!-- Header -->
        <div class="nf-header">
            <h1 class="nf-title">
                <i class="ph-fill ph-bell"></i> Admin Notifications
            </h1>
            <div style="display:flex; gap:10px;">
                <?php if ($unreadCount > 0): ?>
                    <a href="notifications.php?mark_all_read=1" class="nf-btn primary">
                        <i class="ph ph-checks"></i> Mark All Read
                    </a>
                <?php endif; ?>
                <a href="home.php" class="nf-btn">
                    <i class="ph ph-arrow-left"></i> Back
                </a>
            </div>
        </div>

        <!-- List -->
        <?php if (empty($notificationRows)): ?>
            <div class="nf-empty">
                <div class="nf-empty-icon">
                    <i class="ph ph-bell-slash"></i>
                </div>
                <h3>No notifications yet</h3>
                <p>When system alerts occur, they will appear here.</p>
            </div>
        <?php else: ?>
            <ul class="nf-list">
                <?php foreach ($notificationRows as $row): 
                    $is_read = (int)$row['is_read'];
                ?>
                    <li class="nf-item <?php echo $is_read === 0 ? 'unread' : ''; ?>">
                        <div class="nf-icon">
                            <i class="ph ph-info"></i>
                        </div>
                        <div class="nf-content">
                            <p class="nf-message"><?php echo nl2br(htmlspecialchars($row['message'])); ?></p>
                            <div class="nf-time">
                                <i class="ph ph-clock"></i> <?php echo nfFormatDateTime($row['created_at']); ?>
                            </div>
                        </div>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
        
    </div>
</div>

<?php include("../includes/footer.php"); ?>