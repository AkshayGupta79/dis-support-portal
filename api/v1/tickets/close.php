<?php
/**
 * POST /api/v1/tickets/close.php
 * Closes a ticket (status=2, call_type_id=8, closed_at=NOW()).
 */
declare(strict_types=1);

require_once __DIR__ . '/../_core/bootstrap.php';

api_require_method('POST');
$actor = api_require_auth($con, ['user', 'manager', 'admin']);

$identifier = api_str('ticket_id', api_str('arn', api_str('sno')));
$ticket = api_resolve_ticket($con, $identifier);
if (!$ticket) {
    api_error('Ticket not found.', 404);
}
if ($actor['role'] === 'user' && (int)$ticket['user_id'] !== $actor['user_id']) {
    api_error('Forbidden: you do not own this ticket.', 403);
}

$t_sno = (int)$ticket['sno'];
$tid = $ticket['ticket_id'];

$con->begin_transaction();
try {
    $upd = $con->prepare("UPDATE ticket SET status = 2, call_type_id = 8, closed_at = NOW(), updated_at = NOW() WHERE sno = ?");
    $upd->bind_param('i', $t_sno);
    $upd->execute();
    $upd->close();

    $msg = api_str('message', 'Ticket closed.');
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

$amc_deduction = ['deducted' => false, 'status' => 'not_applicable'];
if ((int)$ticket['status'] !== 2 && strcasecmp((string)($ticket['service_mode'] ?? ''), 'AMC') === 0) {
    $amc_deduction = amc_deduct_call_on_close($con, (int)$ticket['user_id'], $tid);
}
log_activity($con, $actor['user_type'], $actor['user_id'], 'ticket_closed', 'ticket', $tid, null, ['amc_deduction' => $amc_deduction]);

$link = "ticket_history_complete.php?ticket_id=" . urlencode($tid);
if ($actor['role'] !== 'user') {
    addNotification($con, 'User', (int)$ticket['user_id'], 'Ticket Closed', "Ticket {$tid} has been closed.", $link);
}
if ((int)$ticket['assigned_id'] > 0 && ($actor['role'] !== 'manager' || (int)$ticket['assigned_id'] !== $actor['user_id'])) {
    addNotification($con, 'Manager', (int)$ticket['assigned_id'], 'Ticket Closed', "Ticket {$tid} has been closed.", $link);
}

api_ok(['ticket_id' => $tid, 'status' => 2, 'amc_deduction' => $amc_deduction], 'Ticket closed successfully.');
