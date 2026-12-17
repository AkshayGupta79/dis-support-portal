<?php
/**
 * POST /api/v1/tickets/call_type.php
 * Updates ticket workflow stage (call_type_id); auto-closes if call_type.is_terminal = 1.
 */
declare(strict_types=1);

require_once __DIR__ . '/../_core/bootstrap.php';

api_require_method('POST');
$actor = api_require_auth($con, ['manager', 'admin']);

$identifier = api_str('ticket_id', api_str('arn', api_str('sno')));
$ticket = api_resolve_ticket($con, $identifier);
if (!$ticket) {
    api_error('Ticket not found.', 404);
}

$new_ct_id = api_int('call_type_id', api_int('new_call_type_id', 0));
if ($new_ct_id <= 0) {
    api_error('Valid call_type_id is required.', 422);
}

$ct_stmt = $con->prepare("SELECT id, name, is_terminal FROM call_type WHERE id = ? AND status = 1 LIMIT 1");
$ct_stmt->bind_param('i', $new_ct_id);
$ct_stmt->execute();
$ct = $ct_stmt->get_result()->fetch_assoc();
$ct_stmt->close();
if (!$ct) {
    api_error('Call type not found or inactive.', 404);
}

$is_terminal = (int)$ct['is_terminal'] === 1;
$new_status = $is_terminal ? 2 : 1;
$t_sno = (int)$ticket['sno'];
$tid = $ticket['ticket_id'];

$con->begin_transaction();
try {
    if ($is_terminal) {
        $upd = $con->prepare("UPDATE ticket SET call_type_id = ?, status = 2, closed_at = NOW(), updated_at = NOW() WHERE sno = ?");
    } else {
        $upd = $con->prepare("UPDATE ticket SET call_type_id = ?, status = 1, updated_at = NOW() WHERE sno = ?");
    }
    $upd->bind_param('ii', $new_ct_id, $t_sno);
    $upd->execute();
    $upd->close();

    $msg = "Stage updated to: " . $ct['name'];
    $dt = date('d-m-Y-H-i');
    $st = $actor['user_type'];
    $sid = $actor['user_id'];
    $h = $con->prepare("INSERT INTO ticket_history (user_type, user_id, ticket_id, message, date_time) VALUES (?, ?, ?, ?, ?)");
    $h->bind_param('sisss', $st, $sid, $tid, $msg, $dt);
    $h->execute();
    $hsno = (int)$con->insert_id;
    $h->close();
    ensure_entity_arn($con, 'ticket_history', $hsno);

    $con->commit();
} catch (\Throwable $e) {
    $con->rollback();
    throw $e;
}

$link = "ticket_history.php?ticket_id=" . urlencode($tid);
addNotification($con, 'User', (int)$ticket['user_id'], 'Ticket Stage Updated', "Ticket {$tid} moved to {$ct['name']}.", $link);

api_ok([
    'ticket_id'    => $tid,
    'call_type_id' => $new_ct_id,
    'stage_name'   => $ct['name'],
    'status'       => $new_status,
    'is_terminal'  => $is_terminal,
], 'Ticket stage updated.');
