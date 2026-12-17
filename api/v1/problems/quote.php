<?php
/**
 * POST /api/v1/problems/quote.php
 * Vendor submits remark, spare parts detail, and cost breakdown (server computes total_amount).
 */
declare(strict_types=1);

require_once __DIR__ . '/../_core/bootstrap.php';

api_require_method('POST');
$actor = api_require_auth($con, ['vendor']);

$prob_sno = api_int('sno', api_int('problem_id', 0));
if ($prob_sno <= 0) {
    api_error('Valid problem sno is required.', 422);
}

if ($replay = api_sync_check_replay($con, $actor['role'], $actor['user_id'])) {
    api_ok($replay, 'Quotation submitted (idempotent replay).');
}

$chk = $con->prepare("SELECT sno, ticket_id, user_id, vendor_id FROM ticket_problem WHERE sno = ? AND vendor_id = ? LIMIT 1");
$chk->bind_param('ii', $prob_sno, $actor['user_id']);
$chk->execute();
$prob = $chk->get_result()->fetch_assoc();
$chk->close();
if (!$prob) {
    api_error('Problem not found or not assigned to you.', 404);
}

$vendor_remark = api_str('vendor_remark');
$spare_parts = api_str('spare_parts_detail');
$parts_cost = max(0.0, api_float('parts_cost', 0.0));
$labor_cost = max(0.0, api_float('labor_cost', 0.0));
$tax_amount = max(0.0, api_float('tax_amount', 0.0));
$total_amount = round($parts_cost + $labor_cost + $tax_amount, 2);

$upd = $con->prepare("
    UPDATE ticket_problem
    SET vendor_remark = ?, spare_parts_detail = ?, parts_cost = ?, labor_cost = ?, tax_amount = ?, total_amount = ?,
        vendor_status = 1, admin_status = 0, level1_manager_approval = 0, level2_client_approval = 0, payment_status = 'UNPAID'
    WHERE sno = ? AND vendor_id = ?
");
$upd->bind_param('ssddddii', $vendor_remark, $spare_parts, $parts_cost, $labor_cost, $tax_amount, $total_amount, $prob_sno, $actor['user_id']);
$upd->execute();
$upd->close();

$tid = $prob['ticket_id'];
$link = "ticket_history.php?ticket_id=" . urlencode($tid);
if ((int)$prob['user_id'] > 0) {
    addNotification($con, 'Manager', (int)$prob['user_id'], 'Vendor Quote Submitted', "Vendor submitted quotation (₹{$total_amount}) for ticket {$tid}.", $link);
}
$ar = mysqli_query($con, "SELECT sno FROM `admin` WHERE status = 0");
while ($a = mysqli_fetch_assoc($ar)) {
    addNotification($con, 'Admin', (int)$a['sno'], 'Vendor Quote Pending Audit', "Quotation for ticket {$tid} awaiting L1 review.", 'vendor_problem_request.php');
}

$resp = [
    'sno'          => $prob_sno,
    'ticket_id'    => $tid,
    'total_amount' => $total_amount,
];
api_sync_record($con, $actor['role'], $actor['user_id'], 'problems/quote', $resp);
api_ok($resp, 'Quotation submitted successfully.');
