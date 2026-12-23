<?php

$provider = isset($_GET['provider']) ? preg_replace('/[^a-z0-9_-]/i', '', $_GET['provider']) : 'google';
$provider = $provider ?: 'google';
header('Location: login.php?oauth=' . rawurlencode($provider));
exit;
