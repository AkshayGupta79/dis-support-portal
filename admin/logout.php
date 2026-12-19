<?php
include('config.php');
require_once __DIR__ . '/../includes/activity_helper.php';
$email = (string)($_SESSION['ADMINits_ecom_b'] ?? '');
if ($email !== '') {
    log_activity($con, 'Admin', 0, 'logout', 'admin', 0, null, ['email' => $email]);
}
session_destroy();
echo "<script>window.location.href='login.php';</script>";
