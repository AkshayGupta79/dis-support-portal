<?php
/**
 * DELETE/POST /api/v1/tickets/delete.php
 * Deletes a ticket (Admin/Manager, or User for own pending ticket).
 */
declare(strict_types=1);

require_once __DIR__ . '/../_core/bootstrap.php';

api_require_method(['DELETE', 'POST']);
$actor = api_require_auth($con, ['admin', 'manager', 'user']);

$identifier = api_str('ticket_id', api_str('arn', api_str('sno')));
$ticket = api_resolve_ticket($con, $identifier);
if (!$ticket) {
    api_error('Ticket not found.', 404);
}

if ($actor['role'] === 'user') {
    if ((int)$ticket['user_id'] !== $actor['user_id']) {
        api_error('Forbidden: you do not own this ticket.', 403);
    }
    if ((int)$ticket['status'] !== 0) {
        api_error('Only pending unassigned tickets can be deleted by clients.', 403);
    }
}

$t_sno = (int)$ticket['sno'];
$del = $con->prepare("DELETE FROM ticket WHERE sno = ?");
$del->bind_param('i', $t_sno);
$del->execute();
$del->close();

api_ok(['sno' => $t_sno, 'ticket_id' => $ticket['ticket_id']], 'Ticket deleted.');
