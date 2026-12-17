<?php
/**
 * POST /api/v1/notifications/read.php
 * Marks a single notification or all notifications as read (ownership-scoped).
 */
declare(strict_types=1);

require_once __DIR__ . '/../_core/bootstrap.php';

api_require_method('POST');
$actor = api_require_auth($con);

$utype = $actor['user_type'];
$uid = $actor['user_id'];
$mark_all = api_int('mark_all', 0) === 1;
$sno = api_int('sno', api_int('id', 0));
$scope_sql = "LOWER(user_type) = LOWER(?) AND (user_id = ? OR (user_id = 0 AND ? IN ('Admin', 'Manager')))";

if ($mark_all) {
    $stmt = $con->prepare("UPDATE notifications SET is_read = 1 WHERE {$scope_sql}");
    $stmt->bind_param('sis', $utype, $uid, $utype);
    $stmt->execute();
    $stmt->close();
    api_ok(null, 'All notifications marked as read.');
}

if ($sno <= 0) {
    api_error('Notification sno or mark_all=1 is required.', 422);
}

$stmt = $con->prepare("UPDATE notifications SET is_read = 1 WHERE sno = ? AND {$scope_sql}");
$stmt->bind_param('isis', $sno, $utype, $uid, $utype);
$stmt->execute();
$stmt->close();

api_ok(['sno' => $sno], 'Notification marked as read.');
