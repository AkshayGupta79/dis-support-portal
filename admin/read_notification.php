<?php
include('config.php');
session_start();

$id = isset($_GET['id']) ? intval($_GET['id']) : 0;
$redirect = isset($_GET['redirect']) ? trim($_GET['redirect']) : 'index.php';

// Defense against Open Redirect: enforce safe local relative paths only
if (
    empty($redirect) ||
    preg_match('#^(https?|ftp|javascript|data):#i', $redirect) ||
    strpos($redirect, '//') === 0 ||
    strpos($redirect, '\\') !== false
) {
    $redirect = 'index.php';
}

if ($id > 0) {
    $stmt = $con->prepare("UPDATE notifications SET is_read = '1' WHERE sno = ?");
    if ($stmt) {
        $stmt->bind_param("i", $id);
        $stmt->execute();
        $stmt->close();
    }
}

header("Location: " . $redirect);
exit;
