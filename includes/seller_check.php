<?php

function getSellerStatus($conn, $user_id)
{
    $user_id = intval($user_id);

    $stmt = mysqli_prepare(
        $conn,
        "SELECT seller_status, seller_status_reason FROM users WHERE user_id = ? LIMIT 1"
    );
    mysqli_stmt_bind_param($stmt, 'i', $user_id);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);

    if ($result && $row = mysqli_fetch_assoc($result)) {
        return [
            'status' => $row['seller_status'] ?? 'none',
            'reason' => $row['seller_status_reason'] ?? null,
        ];
    }

    return ['status' => 'none', 'reason' => null];
}

function requireApprovedSeller($conn, $base_url)
{
    $user_id = intval($_SESSION['user_id'] ?? 0);
    $seller = getSellerStatus($conn, $user_id);

    if ($seller['status'] !== 'approved') {
        $_SESSION['seller_gate_notice'] = $seller['status'];
        header("Location: " . $base_url . "/user/profile.php#seller-application");
        exit();
    }

    return $seller;
}
