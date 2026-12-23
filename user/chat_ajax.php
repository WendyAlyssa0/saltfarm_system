<?php
include("../includes/auth_check.php");
include("../config/database.php");
require_once("../includes/seller_check.php");

header('Content-Type: application/json');

if (($_SESSION['role'] ?? '') !== 'user') {
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit();
}

$user_id = (int)($_SESSION['user_id'] ?? 0);
$view_mode = $_SESSION['current_view'] ?? 'buying'; // 'buying' or 'selling'
$action = $_POST['action'] ?? '';

// ACTION: SEND MESSAGE
if ($action === 'send_message') {
    $receiver_id = (int)($_POST['receiver_id'] ?? 0);
    $message_text = trim($_POST['message'] ?? '');

    if ($receiver_id <= 0 || $message_text === '') {
        echo json_encode(['success' => false, 'message' => 'Invalid message.']);
        exit();
    }

    $checkUser = mysqli_query($conn, "SELECT user_id FROM users WHERE user_id = '$receiver_id' AND role = 'user' LIMIT 1");
    if (mysqli_num_rows($checkUser) == 0) {
        echo json_encode(['success' => false, 'message' => 'Receiver not found.']);
        exit();
    }

    $stmt = mysqli_prepare($conn, "INSERT INTO messages (sender_id, receiver_id, message, view_mode) VALUES (?, ?, ?, ?)");
    mysqli_stmt_bind_param($stmt, "iiss", $user_id, $receiver_id, $message_text, $view_mode);
    
    if (mysqli_stmt_execute($stmt)) {
        echo json_encode(['success' => true]);
    } else {
        echo json_encode(['success' => false, 'message' => 'Database error.']);
    }
    exit();
}

// ACTION: FETCH MESSAGES
if ($action === 'fetch_messages') {
    $contact_id = (int)($_POST['contact_id'] ?? 0);

    if ($contact_id <= 0) {
        echo json_encode(['success' => false, 'message' => 'Invalid contact.']);
        exit();
    }

    $query = mysqli_query($conn, "
        SELECT * FROM messages 
        WHERE ((sender_id = '$user_id' AND receiver_id = '$contact_id') 
           OR (sender_id = '$contact_id' AND receiver_id = '$user_id'))
        AND view_mode = '$view_mode'
        ORDER BY created_at ASC
    ");

    mysqli_query($conn, "UPDATE messages SET is_read = 1 WHERE sender_id = '$contact_id' AND receiver_id = '$user_id' AND is_read = 0 AND view_mode = '$view_mode'");

    $messages = [];
    while ($row = mysqli_fetch_assoc($query)) {
        $messages[] = [
            'id' => $row['message_id'],
            'sender' => (int)$row['sender_id'],
            'message' => htmlspecialchars($row['message'], ENT_QUOTES, 'UTF-8'),
            'time' => date('h:i A', strtotime($row['created_at'])),
            'is_me' => ((int)$row['sender_id'] === $user_id)
        ];
    }

    echo json_encode(['success' => true, 'messages' => $messages]);
    exit();
}

// ACTION: FETCH CONTACTS
if ($action === 'fetch_contacts') {
    $contacts = [];
    $target_id = (int)($_POST['target_id'] ?? 0);
    
    $query = mysqli_query($conn, "
        SELECT 
            u.user_id, 
            u.name, 
            u.seller_status,
            (SELECT message FROM messages WHERE ((sender_id = '$user_id' AND receiver_id = u.user_id) OR (sender_id = u.user_id AND receiver_id = '$user_id')) AND view_mode = '$view_mode' ORDER BY created_at DESC LIMIT 1) AS last_message,
            (SELECT created_at FROM messages WHERE ((sender_id = '$user_id' AND receiver_id = u.user_id) OR (sender_id = u.user_id AND receiver_id = '$user_id')) AND view_mode = '$view_mode' ORDER BY created_at DESC LIMIT 1) AS last_message_time,
            (SELECT COUNT(*) FROM messages WHERE sender_id = u.user_id AND receiver_id = '$user_id' AND is_read = 0 AND view_mode = '$view_mode') AS unread_count
        FROM users u
        WHERE u.user_id != '$user_id' 
          AND u.role = 'user'
          AND (
              EXISTS (SELECT 1 FROM messages WHERE ((sender_id = '$user_id' AND receiver_id = u.user_id) OR (sender_id = u.user_id AND receiver_id = '$user_id')) AND view_mode = '$view_mode')
              OR u.user_id = '$target_id'
          )
        ORDER BY last_message_time DESC, u.name ASC
    ");

    while ($row = mysqli_fetch_assoc($query)) {
        $contacts[] = [
            'id' => $row['user_id'],
            'name' => $row['name'],
            'role' => ($row['seller_status'] === 'approved') ? 'Seller' : 'Buyer',
            'last_message' => $row['last_message'] ? htmlspecialchars($row['last_message']) : 'No messages yet',
            'unread' => (int)$row['unread_count']
        ];
    }

    echo json_encode(['success' => true, 'contacts' => $contacts]);
    exit();
}
?>