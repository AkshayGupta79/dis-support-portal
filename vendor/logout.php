<?php
include('config.php');
require_once __DIR__ . '/../includes/activity_helper.php';
$email = (string)($_SESSION['Venits_ecom_b'] ?? '');
if ($email !== '') {
    log_activity($con, 'Vendor', 0, 'logout', 'vendor', 0, null, ['email' => $email]);
}
session_destroy();
echo "<script>window.location.href='login.php';</script>";
