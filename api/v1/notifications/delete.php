<?php
/**
 * DELETE/POST /api/v1/notifications/delete.php
 * Deletes a single notification or clears all notifications (ownership-scoped).
 */
declare(strict_types=1);

require_once __DIR__ . '/../_core/bootstrap.php';

api_require_method(['DELETE', 'POST']);
$actor = api_require_auth($con);

$utype = $actor['user_type'];
$uid = $actor['user_id'];
$clear_all = api_int('clear_all', 0) === 1;
$sno = api_int('sno', api_int('id', 0));

if ($clear_all) {
    $stmt = $con->prepare("DELETE FROM notifications WHERE LOWER(user_type) = LOWER(?) AND user_id = ?");
    $stmt->bind_param('si', $utype, $uid);
    $stmt->execute();
    $stmt->close();
    api_ok(null, 'All notifications cleared.');
}

if ($sno <= 0) {
    api_error('Notification sno or clear_all=1 is required.', 422);
}

$stmt = $con->prepare("DELETE FROM notifications WHERE sno = ? AND LOWER(user_type) = LOWER(?) AND user_id = ?");
$stmt->bind_param('isi', $sno, $utype, $uid);
$stmt->execute();
$stmt->close();

api_ok(['sno' => $sno], 'Notification deleted.');
