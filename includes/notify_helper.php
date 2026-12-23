<?php

if (!function_exists('notifyUser')) {
    function notifyUser($conn, $user_id, $message, $type = 'buyer')
    {
        if (!in_array($type, ['buyer', 'seller', 'admin'], true)) {
            $type = 'buyer';
        }

        $user_id = intval($user_id);
        $message_safe = mysqli_real_escape_string($conn, $message);
        $type_safe = mysqli_real_escape_string($conn, $type);

        mysqli_query($conn, "
            INSERT INTO notifications (user_id, notification_type, message)
            VALUES ('$user_id', '$type_safe', '$message_safe')
        ");
    }
}
?>
