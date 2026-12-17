<?php
/**
 * POST /api/v1/problems/create.php
 * Manager or Admin raises a vendor problem / parts request for a ticket.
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

$vendor_id = api_int('vendor_id', 0);
$problem = api_str('problem');
if ($vendor_id <= 0 || $problem === '') {
    api_error('vendor_id and problem description are required.', 422);
}

$vs = $con->prepare("SELECT name FROM `admin` WHERE sno = ? AND status = 1 LIMIT 1");
$vs->bind_param('i', $vendor_id);
$vs->execute();
$vrow = $vs->get_result()->fetch_assoc();
$vs->close();
if (!$vrow) {
    api_error('Vendor not found or inactive.', 404);
}

$tid = $ticket['ticket_id'];
$vname = $vrow['name'];
$ut = $actor['user_type'];
$uid = $actor['user_id'];

$ins = $con->prepare("
    INSERT INTO ticket_problem (user_type, user_id, ticket_id, problem, vendor_id, vendor_name, parts_cost, labor_cost, tax_amount, total_amount, vendor_status, admin_status, level1_manager_approval, level2_client_approval, payment_status, date_time)
    VALUES (?, ?, ?, ?, ?, ?, 0, 0, 0, 0, 0, 0, 0, 0, 'UNPAID', NOW())
");
$ins->bind_param('sissis', $ut, $uid, $tid, $problem, $vendor_id, $vname);
$ins->execute();
$new_sno = (int)$con->insert_id;
$ins->close();

$arn = ensure_entity_arn($con, 'ticket_problem', $new_sno, ['vendor_name' => $vname]);
addNotification($con, 'Vendor', $vendor_id, 'New Problem Assigned', "New problem raised for ticket {$tid}.", 'order_request.php');

api_created(['sno' => $new_sno, 'arn' => $arn, 'ticket_id' => $tid], 'Vendor problem created.');
