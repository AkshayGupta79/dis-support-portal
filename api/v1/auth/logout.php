<?php
/**
 * POST /api/v1/auth/logout.php
 * Revokes the active Bearer token and optionally removes an FCM device token.
 */
declare(strict_types=1);

require_once __DIR__ . '/../_core/bootstrap.php';

api_require_method('POST');
$actor = api_require_auth($con);

$del = $con->prepare("DELETE FROM api_tokens WHERE id = ?");
$del->bind_param('i', $actor['token_id']);
$del->execute();
$del->close();

$fcm = api_str('fcm_token');
if ($fcm !== '') {
    $d = $con->prepare("DELETE FROM api_device_tokens WHERE LOWER(user_type) = ? AND user_id = ? AND fcm_token = ?");
    $d->bind_param('sis', $actor['role'], $actor['user_id'], $fcm);
    $d->execute();
    $d->close();
}

api_ok(null, 'Logged out successfully.');
