<?php
/**
 * GET/POST/PUT/DELETE /api/v1/devices/index.php
 * Client "My Hardware / Devices" CRUD (user_devices table).
 */
declare(strict_types=1);

require_once __DIR__ . '/../_core/bootstrap.php';

$method = api_require_method(['GET', 'POST', 'PUT', 'DELETE']);
$actor = api_require_auth($con, ['user']);
$uid = $actor['user_id'];

if ($method === 'GET') {
    $stmt = $con->prepare("
        SELECT id, arn, user_id, device_name, hardware_category, device_brand, device_model, device_serial, warranty_note, status, created_at
        FROM user_devices
        WHERE user_id = ? AND status = 1
        ORDER BY id DESC
    ");
    $stmt->bind_param('i', $uid);
    $stmt->execute();
    $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    api_ok($rows, 'Devices loaded.');
}

if ($method === 'DELETE') {
    $id = api_int('id', api_int('device_id', 0));
    if ($id <= 0) {
        api_error('Valid device id is required.', 422);
    }
    $d = $con->prepare("UPDATE user_devices SET status = 0 WHERE id = ? AND user_id = ?");
    $d->bind_param('ii', $id, $uid);
    $d->execute();
    $affected = $d->affected_rows;
    $d->close();
    if ($affected === 0) {
        api_error('Device not found.', 404);
    }
    api_ok(['id' => $id], 'Device removed.');
}

$id = api_int('id', api_int('device_id', 0));
$device_name = substr(api_str('device_name'), 0, 150);
$hardware_category = substr(api_str('hardware_category', 'Laptop'), 0, 100);
$device_brand = substr(api_str('device_brand'), 0, 100);
$device_model = substr(api_str('device_model'), 0, 100);
$device_serial = substr(api_str('device_serial'), 0, 100);
$warranty_note = substr(api_str('warranty_note'), 0, 255);

if ($device_name === '') {
    api_error('device_name is required.', 422);
}

if ($id > 0) {
    $u = $con->prepare("
        UPDATE user_devices
        SET device_name = ?, hardware_category = ?, device_brand = ?, device_model = ?, device_serial = ?, warranty_note = ?
        WHERE id = ? AND user_id = ? AND status = 1
    ");
    $u->bind_param('ssssssii', $device_name, $hardware_category, $device_brand, $device_model, $device_serial, $warranty_note, $id, $uid);
    $u->execute();
    $u->close();
    api_ok(['id' => $id], 'Device updated.');
}

$arn = 'arn:disticket:device:' . bin2hex(random_bytes(8));
$ins = $con->prepare("
    INSERT INTO user_devices (arn, user_id, device_name, hardware_category, device_brand, device_model, device_serial, warranty_note, status, created_at)
    VALUES (?, ?, ?, ?, ?, ?, ?, ?, 1, NOW())
");
$ins->bind_param('sissssss', $arn, $uid, $device_name, $hardware_category, $device_brand, $device_model, $device_serial, $warranty_note);
$ins->execute();
$new_id = (int)$con->insert_id;
$ins->close();

api_created([
    'id'                => $new_id,
    'arn'               => $arn,
    'device_name'       => $device_name,
    'hardware_category' => $hardware_category,
    'device_brand'      => $device_brand,
    'device_model'      => $device_model,
    'device_serial'     => $device_serial,
    'warranty_note'     => $warranty_note,
], 'Device saved.');
