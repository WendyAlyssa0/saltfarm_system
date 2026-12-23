<?php

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$is_guest = !isset($_SESSION['user_id']);
