<?php
/**
 * GET /api/v1/tickets/gate_pass.php
 * Returns structured Gate Pass JSON for a ticket.
 */
declare(strict_types=1);

require_once __DIR__ . '/../_core/bootstrap.php';
require_once __DIR__ . '/../../../includes/gate_pass_helper.php';

api_require_method('GET');
$actor = api_require_auth($con);

$identifier = api_str('ticket_id', api_str('arn', api_str('sno')));
if ($identifier === '') {
    api_error('ticket_id or arn is required.', 422);
}

$gp = get_ticket_gate_pass_data($con, $identifier);
if (!$gp) {
    api_error('Ticket not found.', 404);
}

if ($actor['role'] === 'user') {
    $owner_id = (int)($gp['customer']['id'] ?? $gp['ticket']['user_id'] ?? 0);
    if ($owner_id !== $actor['user_id']) {
        api_error('Forbidden: you do not own this ticket.', 403);
    }
}

api_ok($gp, 'Gate pass data loaded.');
