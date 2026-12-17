<?php
/**
 * POST /api/v1/tickets/assign.php
 * Assigns or reassigns a ticket to a manager/team/engineer and logs to ticket_history.
 */
declare(strict_types=1);

require_once __DIR__ . '/../_core/bootstrap.php';

api_require_method('POST');
$actor = api_require_auth($con, ['admin', 'manager']);
api_require_permission($actor, 'can_assign_tickets');

$identifier = api_str('ticket_id', api_str('arn', api_str('sno')));
$ticket = api_resolve_ticket($con, $identifier);
if (!$ticket) {
    api_error('Ticket not found.', 404);
}

$assigned_id = api_int('assigned_id', 0);
$team_id = api_int('team_id', (int)($ticket['team_id'] ?? 0));
$engineer_id = api_int('engineer_id', (int)($ticket['engineer_id'] ?? 0));
$priority = strtoupper(api_str('priority', (string)($ticket['priority'] ?? 'NORMAL')));
if (!in_array($priority, ['LOW', 'NORMAL', 'HIGH', 'URGENT'], true)) {
    $priority = 'NORMAL';
}
$note = api_str('message', 'Ticket assigned.');

$t_sno = (int)$ticket['sno'];
$tid = $ticket['ticket_id'];
$new_ct = (int)$ticket['call_type_id'];
if ($new_ct <= 2) {
    $new_ct = 3;
}
$t_team = $team_id > 0 ? $team_id : null;
$t_eng = $engineer_id > 0 ? $engineer_id : null;

$con->begin_transaction();
try {
    $upd = $con->prepare("UPDATE ticket SET assigned_id = ?, team_id = ?, engineer_id = ?, priority = ?, status = 1, call_type_id = ?, updated_at = NOW() WHERE sno = ?");
    $upd->bind_param('iiisii', $assigned_id, $t_team, $t_eng, $priority, $new_ct, $t_sno);
    $upd->execute();
    $upd->close();

    $dt = date('d-m-Y-H-i');
    $st = $actor['user_type'];
    $sid = $actor['user_id'];
    $h = $con->prepare("INSERT INTO ticket_history (user_type, user_id, ticket_id, message, date_time) VALUES (?, ?, ?, ?, ?)");
    $h->bind_param('sisss', $st, $sid, $tid, $note, $dt);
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
if ($assigned_id > 0) {
    addNotification($con, 'Manager', $assigned_id, 'Ticket Assigned', "Ticket {$tid} has been assigned to you.", $link);
}
addNotification($con, 'User', (int)$ticket['user_id'], 'Engineer Assigned', "Your ticket {$tid} has been assigned.", $link);

api_ok([
    'ticket_id'    => $tid,
    'assigned_id'  => $assigned_id,
    'team_id'      => $team_id,
    'priority'     => $priority,
    'call_type_id' => $new_ct,
], 'Ticket assigned successfully.');
