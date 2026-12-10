<?php
include('config.php');
header('Content-Type: application/json');

if (!isset($_SESSION['Manaits_ecom_b'])) {
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

// Fetch manager user details
$useremail = $_SESSION['Manaits_ecom_b'];
$q = mysqli_query($con, "SELECT sno FROM `manager` WHERE email = '$useremail'");
$juw = mysqli_fetch_assoc($q);
if (!$juw) {
    echo json_encode(['success' => false, 'message' => 'Manager details not found']);
    exit;
}
$u_user_id = $juw['sno'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $title = isset($_POST['title']) ? trim($_POST['title']) : '';
    $content = isset($_POST['content']) ? trim($_POST['content']) : '';

    if (empty($title) || empty($content)) {
        echo json_encode(['success' => false, 'message' => 'Title and Content are required']);
        exit;
    }

    $title_esc = mysqli_real_escape_string($con, $title);
    $content_esc = mysqli_real_escape_string($con, $content);

    $sql = "INSERT INTO `canned_responses` (title, content, created_by_type, created_by_id) 
            VALUES ('$title_esc', '$content_esc', 'Manager', '$u_user_id')";
    if (mysqli_query($con, $sql)) {
        echo json_encode(['success' => true, 'message' => 'Template saved successfully']);
        exit;
    } else {
        echo json_encode(['success' => false, 'message' => 'Failed to save template: ' . mysqli_error($con)]);
        exit;
    }
}
echo json_encode(['success' => false, 'message' => 'Invalid Request']);
?>
