<?php

define('SMS_GATEWAY_CONFIGURED', false);

if (!function_exists('sendSms')) {
    
    function sendSms($toNumber, $message, $conn = null)
    {
        $sent = false; // stays false until a real gateway is wired in

        if ($conn) {
            $toNumber_e = mysqli_real_escape_string($conn, $toNumber);
            $message_e = mysqli_real_escape_string($conn, $message);
            $status = $sent ? 'sent' : 'not_configured';

            mysqli_query($conn, "
                INSERT INTO sms_log (to_number, message, status, created_at)
                VALUES ('$toNumber_e', '$message_e', '$status', NOW())
            ");
        }

        return $sent;
    }
}
?>
