<?php
/**
 * POST /api/v1/tickets/create.php
 * Creates a new service ticket + initial chat message + notifications.
 */
declare(strict_types=1);

require_once __DIR__ . '/../_core/bootstrap.php';

api_require_method('POST');
$actor = api_require_auth($con, ['user', 'manager', 'admin']);
if ($actor['role'] === 'manager') {
    api_require_permission($actor, 'can_create_tickets');
}

if ($replay = api_sync_check_replay($con, $actor['role'], $actor['user_id'])) {
    api_ok($replay, 'Ticket created (idempotent replay).');
}

$message = api_str('message');
if ($message === '') {
    api_error('Initial problem description (message) is required.', 422);
}

$target_user_id = ($actor['role'] === 'user') ? $actor['user_id'] : api_int('user_id', 0);
if ($target_user_id <= 0) {
    api_error('Valid client user_id is required.', 422);
}

$ustmt = $con->prepare("SELECT sno, fname, lname FROM `user` WHERE sno = ? AND status = 1 LIMIT 1");
$ustmt->bind_param('i', $target_user_id);
$ustmt->execute();
$client = $ustmt->get_result()->fetch_assoc();
$ustmt->close();
if (!$client) {
    api_error('Client user not found or inactive.', 404);
}

$assigned_id = 0;
$status = 0;
$call_type_id = api_int('call_type_id', 1);
$team_id = api_int('team_id', 0);
if ($actor['role'] === 'manager') {
    $assigned_id = api_int('assigned_id', $actor['user_id']);
    $status = 1;
} elseif ($actor['role'] === 'admin') {
    $assigned_id = api_int('assigned_id', 0);
    $status = $assigned_id > 0 ? 1 : 0;
}

$priority = strtoupper(api_str('priority', 'NORMAL'));
if (!in_array($priority, ['LOW', 'NORMAL', 'HIGH', 'URGENT'], true)) {
    $priority = 'NORMAL';
}
$device_brand = substr(api_str('device_brand'), 0, 100);
$device_model = substr(api_str('device_model'), 0, 100);
$device_serial = substr(api_str('device_serial'), 0, 100);
$hardware_category = substr(api_str('hardware_category', 'Laptop'), 0, 100);
$raw_mode = api_str('service_mode', 'On-Site');
$mode_map = [
    'ONLINE'   => 'Online',
    'CALL'     => 'Call',
    'ON_SITE'  => 'On-Site',
    'ON-SITE'  => 'On-Site',
    'CARRY_IN' => 'On-Site',
    'PICKUP'   => 'On-Site',
    'AMC'      => 'AMC',
];
$service_mode = $mode_map[strtoupper($raw_mode)] ?? 'On-Site';
$call_billing_type = api_str('call_billing_type', api_str('call_type', 'Chargeable'));
$amc_info = api_load_user_amc_summary($con, $target_user_id);
$mode_rates = [
    'Online'  => 299.00,
    'Call'    => 199.00,
    'On-Site' => 599.00,
    'AMC'     => 0.00,
];
if ((strcasecmp($call_billing_type, 'AMC') === 0 || $service_mode === 'AMC') && !empty($amc_info['is_amc_active'])) {
    $service_mode = 'AMC';
    $non_amc_charge = 0.00;
} elseif (str_starts_with(strtolower($call_billing_type), 'other')) {
    $non_amc_charge = 0.00;
} else {
    $non_amc_charge = $mode_rates[$service_mode] ?? 599.00;
}
$parent_ticket_id = api_int('parent_ticket_id', 0);

// Optional fault photo upload (multipart or base64)
$fault_photo = null;
$img_dir = api_root_img_dir();
if (!empty($_FILES['fault_photo']['name'])) {
    $err = api_validate_upload($_FILES['fault_photo'], ['jpg', 'jpeg', 'png', 'webp'], 5242880);
    if ($err !== null) {
        api_error($err, 422);
    }
    $saved_fp = validate_and_upload_image($_FILES['fault_photo'], $img_dir);
    if ($saved_fp) {
        $fault_photo = $saved_fp;
        $message .= "\n" . format_chat_attachment_html($saved_fp, 'image', $_FILES['fault_photo']['name'], '../img/');
    }
} else {
    $fp_b64 = (string)api_param('fault_photo_base64', '');
    if ($fp_b64 !== '') {
        $saved_fp = compress_and_save_chat_image($fp_b64, $img_dir);
        if ($saved_fp) {
            $fault_photo = $saved_fp;
            $message .= "\n" . format_chat_attachment_html($saved_fp, 'image', 'fault_photo.jpg', '../img/');
        }
    }
}

$max_res = mysqli_query($con, "SELECT COALESCE(MAX(sno), 0) + 1 AS next_sno FROM ticket");
$next_sno = (int)(mysqli_fetch_assoc($max_res)['next_sno'] ?? 1);
$slug_name = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $client['fname'] ?: 'CLIENT'));
$ticket_id = api_str('ticket_id', 'TKT-' . substr($slug_name, 0, 8) . '-' . date('Ymd') . '-' . str_pad((string)$next_sno, 4, '0', STR_PAD_LEFT));
$date_str = date('d-m-Y-H-i');

$con->begin_transaction();
try {
    $t_team = $team_id > 0 ? $team_id : null;
    $t_parent = $parent_ticket_id > 0 ? $parent_ticket_id : null;
    $stmt = $con->prepare("
        INSERT INTO ticket (user_id, assigned_id, ticket_id, date, status, call_type_id, team_id, priority, hardware_category, service_mode, non_amc_charge, fault_photo, device_brand, device_model, device_serial, parent_ticket_id, updated_at)
        VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())
    ");
    $stmt->bind_param('iissiiisssdssssi', $target_user_id, $assigned_id, $ticket_id, $date_str, $status, $call_type_id, $t_team, $priority, $hardware_category, $service_mode, $non_amc_charge, $fault_photo, $device_brand, $device_model, $device_serial, $t_parent);
    $stmt->execute();
    $ticket_sno = (int)$con->insert_id;
    $stmt->close();

    $arn = ensure_entity_arn($con, 'ticket', $ticket_sno, [
        'name'    => trim($client['fname'] . ' ' . $client['lname']),
        'user_id' => $target_user_id,
    ]);

    $sender_type = $actor['user_type'];
    $sender_id = $actor['user_id'];
    $hstmt = $con->prepare("INSERT INTO ticket_history (user_type, user_id, ticket_id, message, date_time) VALUES (?, ?, ?, ?, ?)");
    $hstmt->bind_param('sisss', $sender_type, $sender_id, $ticket_id, $message, $date_str);
    $hstmt->execute();
    $hist_sno = (int)$con->insert_id;
    $hstmt->close();
    ensure_entity_arn($con, 'ticket_history', $hist_sno);

    $con->commit();
} catch (\Throwable $e) {
    $con->rollback();
    throw $e;
}

// Notify admins & assigned manager/user
$link = "ticket_history.php?ticket_id=" . urlencode($ticket_id);
$admin_res = mysqli_query($con, "SELECT sno FROM `admin` WHERE status = 0");
while ($a = mysqli_fetch_assoc($admin_res)) {
    addNotification($con, 'Admin', (int)$a['sno'], 'New Support Ticket', "Ticket {$ticket_id} created.", $link);
}
if ($assigned_id > 0 && ($actor['role'] !== 'manager' || $assigned_id !== $actor['user_id'])) {
    addNotification($con, 'Manager', $assigned_id, 'Ticket Assigned', "Ticket {$ticket_id} has been assigned to you.", $link);
}
if ($actor['role'] !== 'user') {
    addNotification($con, 'User', $target_user_id, 'Ticket Created', "Support ticket {$ticket_id} has been opened for you.", $link);
}

$resp = [
    'sno'             => $ticket_sno,
    'arn'             => $arn,
    'ticket_id'       => $ticket_id,
    'status'          => $status,
    'service_mode'    => $service_mode,
    'non_amc_charge'  => $non_amc_charge,
    'fault_photo_url' => api_img_url($fault_photo),
];
log_activity($con, $actor['user_type'], $actor['user_id'], 'ticket_created', 'ticket', $ticket_id, null, [
    'service_mode'   => $service_mode,
    'non_amc_charge' => $non_amc_charge,
]);
api_sync_record($con, $actor['role'], $actor['user_id'], 'tickets/create', $resp);
api_created($resp, 'Ticket created successfully.');
