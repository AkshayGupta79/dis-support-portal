<?php
/**
 * POST /api/v1/tickets/reopen.php
 * Reopens a closed ticket owned by the client within 7 days of closure (creates linked child ticket).
 */
declare(strict_types=1);

require_once __DIR__ . '/../_core/bootstrap.php';

api_require_method('POST');
$actor = api_require_auth($con, ['user']);
$uid = $actor['user_id'];

$identifier = api_str('ticket_id', api_str('arn', api_str('sno')));
$old = api_resolve_ticket($con, $identifier);
if (!$old) {
    api_error('Ticket not found.', 404);
}
if ((int)$old['user_id'] !== $uid) {
    api_error('Forbidden: you do not own this ticket.', 403);
}
if ((int)$old['status'] !== 2) {
    api_error('Only closed tickets can be reopened.', 422);
}

$closed_ts = !empty($old['closed_at']) ? strtotime((string)$old['closed_at']) : strtotime((string)($old['updated_at'] ?? ''));
if (!$closed_ts || (time() - $closed_ts) > 7 * 86400) {
    api_error('Reopen window (7 days) has expired. Please create a new ticket.', 422);
}

$reason = api_str('reason', api_str('message'));
if ($reason === '') {
    api_error('Please provide a reason for reopening this ticket.', 422);
}

$p = $actor['profile'];
$max_res = mysqli_query($con, "SELECT COALESCE(MAX(sno), 0) + 1 AS next_sno FROM ticket");
$next_sno = (int)(mysqli_fetch_assoc($max_res)['next_sno'] ?? 1);
$slug = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string)($p['fname'] ?? 'CLIENT')));
$new_tid = 'TKT-' . substr($slug, 0, 8) . '-' . date('Ymd') . '-' . str_pad((string)$next_sno, 4, '0', STR_PAD_LEFT);
$date_str = date('d-m-Y-H-i');

$old_sno = (int)$old['sno'];
$old_tid = $old['ticket_id'];
$hw_cat = $old['hardware_category'] ?? 'Laptop';
$svc_mode = $old['service_mode'] ?? 'ON_SITE';
$brand = $old['device_brand'] ?? '';
$model = $old['device_model'] ?? '';
$serial = $old['device_serial'] ?? '';
$prio = $old['priority'] ?? 'HIGH';
$assigned = (int)($old['assigned_id'] ?? 0);
$new_status = $assigned > 0 ? 1 : 0;

$con->begin_transaction();
try {
    $ins = $con->prepare("
        INSERT INTO ticket (user_id, assigned_id, ticket_id, date, status, call_type_id, priority, hardware_category, service_mode, device_brand, device_model, device_serial, parent_ticket_id, updated_at)
        VALUES (?, ?, ?, ?, ?, 1, ?, ?, ?, ?, ?, ?, ?, NOW())
    ");
    $ins->bind_param('iississssssi', $uid, $assigned, $new_tid, $date_str, $new_status, $prio, $hw_cat, $svc_mode, $brand, $model, $serial, $old_sno);
    $ins->execute();
    $new_sno = (int)$con->insert_id;
    $ins->close();

    $arn = ensure_entity_arn($con, 'ticket', $new_sno, [
        'name'    => trim(($p['fname'] ?? '') . ' ' . ($p['lname'] ?? '')),
        'user_id' => $uid,
    ]);

    $msg = "Reopened from {$old_tid}: {$reason}";
    $hs = $con->prepare("INSERT INTO ticket_history (user_type, user_id, ticket_id, message, date_time) VALUES ('User', ?, ?, ?, ?)");
    $hs->bind_param('isss', $uid, $new_tid, $msg, $date_str);
    $hs->execute();
    $hsno = (int)$con->insert_id;
    $hs->close();
    ensure_entity_arn($con, 'ticket_history', $hsno);

    $con->commit();
} catch (\Throwable $e) {
    $con->rollback();
    throw $e;
}

$link = "ticket_history.php?ticket_id=" . urlencode($new_tid);
if ($assigned > 0) {
    addNotification($con, 'Manager', $assigned, 'Ticket Reopened', "Ticket {$old_tid} reopened as {$new_tid}.", $link);
}
$ar = mysqli_query($con, "SELECT sno FROM `admin` WHERE status = 0");
while ($a = mysqli_fetch_assoc($ar)) {
    addNotification($con, 'Admin', (int)$a['sno'], 'Ticket Reopened', "Ticket {$old_tid} reopened as {$new_tid}.", $link);
}

api_created([
    'sno'              => $new_sno,
    'arn'              => $arn,
    'ticket_id'        => $new_tid,
    'parent_ticket_id' => $old_sno,
    'status'           => $new_status,
], 'Ticket reopened successfully.');
