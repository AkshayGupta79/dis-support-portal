<?php
include('config.php');
header('Content-Type: application/json');

if (!isset($_SESSION['Manaits_ecom_b'])) {
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

$useremail = $_SESSION['Manaits_ecom_b'];
$q = mysqli_query($con, "SELECT sno, can_manage_teams FROM `manager` WHERE email = '" . mysqli_real_escape_string($con, $useremail) . "'");
$juw = mysqli_fetch_assoc($q);
if (!$juw) {
    echo json_encode(['success' => false, 'message' => 'Manager details not found']);
    exit;
}
$u_user_id = (int)$juw['sno'];
require_once __DIR__ . '/../includes/rbac_helper.php';
$rbac_effective = resolve_manager_permissions($con, $u_user_id, (int)($juw['can_manage_teams'] ?? 0))['effective'];
require_perm('tickets', 'edit', true);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $sno = isset($_POST['sno']) ? (int)$_POST['sno'] : 0;
    if ($sno > 0) {
        $check = mysqli_query($con, "SELECT sno FROM canned_responses WHERE sno = $sno AND created_by_type = 'Manager' AND created_by_id = '$u_user_id'");
        if (mysqli_num_rows($check) > 0) {
            $delete = mysqli_query($con, "DELETE FROM canned_responses WHERE sno = $sno");
            if ($delete) {
                echo json_encode(['success' => true, 'message' => 'Template deleted successfully']);
                exit;
            }
        } else {
            echo json_encode(['success' => false, 'message' => 'You do not have permission to delete this template']);
            exit;
        }
    }
}
echo json_encode(['success' => false, 'message' => 'Invalid Request']);
?>
