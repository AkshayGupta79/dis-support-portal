<?php
/**
 * POST/DELETE /api/v1/auth/device_token.php
 * Registers or removes FCM push notification token in api_device_tokens.
 */
declare(strict_types=1);

require_once __DIR__ . '/../_core/bootstrap.php';

$method = api_require_method(['POST', 'DELETE']);
$actor = api_require_auth($con);

$fcm_token = api_str('fcm_token');
if ($fcm_token === '') {
    api_error('fcm_token is required.', 422);
}

$role = $actor['role'];
$uid = $actor['user_id'];

if ($method === 'DELETE') {
    $del = $con->prepare("DELETE FROM api_device_tokens WHERE LOWER(user_type) = ? AND user_id = ? AND fcm_token = ?");
    $del->bind_param('sis', $role, $uid, $fcm_token);
    $del->execute();
    $del->close();
    api_ok(null, 'Device token removed.');
}

$platform = strtolower(api_str('platform', 'android'));
if (!in_array($platform, ['android', 'ios'], true)) {
    $platform = 'android';
}
$app_version = substr(api_str('app_version', '1.0.0'), 0, 50);

$chk = $con->prepare("SELECT id FROM api_device_tokens WHERE LOWER(user_type) = ? AND user_id = ? AND fcm_token = ? LIMIT 1");
$chk->bind_param('sis', $role, $uid, $fcm_token);
$chk->execute();
$existing = $chk->get_result()->fetch_assoc();
$chk->close();

if ($existing) {
    $id = (int)$existing['id'];
    $upd = $con->prepare("UPDATE api_device_tokens SET platform = ?, app_version = ?, updated_at = NOW() WHERE id = ?");
    $upd->bind_param('ssi', $platform, $app_version, $id);
    $upd->execute();
    $upd->close();
    api_ok(['id' => $id], 'Device token updated.');
}

$arn = 'arn:disticket:device:' . bin2hex(random_bytes(8));
$ins = $con->prepare("INSERT INTO api_device_tokens (arn, user_type, user_id, fcm_token, platform, app_version, updated_at) VALUES (?, ?, ?, ?, ?, ?, NOW())");
$ins->bind_param('ssisss', $arn, $role, $uid, $fcm_token, $platform, $app_version);
$ins->execute();
$new_id = (int)$con->insert_id;
$ins->close();

api_created(['id' => $new_id, 'arn' => $arn], 'Device token registered.');
