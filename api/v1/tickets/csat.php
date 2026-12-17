<?php
/**
 * POST /api/v1/tickets/csat.php
 * Submits CSAT rating (1-5) and feedback for a closed ticket owned by the client.
 */
declare(strict_types=1);

require_once __DIR__ . '/../_core/bootstrap.php';

api_require_method('POST');
$actor = api_require_auth($con, ['user']);

$identifier = api_str('ticket_id', api_str('arn', api_str('sno')));
$ticket = api_resolve_ticket($con, $identifier);
if (!$ticket) {
    api_error('Ticket not found.', 404);
}
if ((int)$ticket['user_id'] !== $actor['user_id']) {
    api_error('Forbidden: you do not own this ticket.', 403);
}
if ((int)$ticket['status'] !== 2) {
    api_error('CSAT feedback can only be submitted for closed tickets.', 422);
}

$rating = api_int('csat_rating', 0);
if ($rating < 1 || $rating > 5) {
    api_error('csat_rating must be between 1 and 5.', 422);
}
$feedback = api_str('csat_feedback');
$t_sno = (int)$ticket['sno'];

$stmt = $con->prepare("UPDATE ticket SET csat_rating = ?, csat_feedback = ?, updated_at = NOW() WHERE sno = ? AND user_id = ?");
$stmt->bind_param('isii', $rating, $feedback, $t_sno, $actor['user_id']);
$stmt->execute();
$stmt->close();

api_ok([
    'ticket_id'     => $ticket['ticket_id'],
    'csat_rating'   => $rating,
    'csat_feedback' => $feedback,
], 'Thank you for your feedback.');
