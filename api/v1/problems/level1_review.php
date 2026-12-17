<?php
/**
 * POST /api/v1/problems/level1_review.php
 * Admin or Manager (can_approve_quotations) approves or rejects a vendor quotation.
 */
declare(strict_types=1);

require_once __DIR__ . '/../_core/bootstrap.php';

api_require_method('POST');
$actor = api_require_auth($con, ['admin', 'manager']);
api_require_permission($actor, 'can_approve_quotations');

$prob_sno = api_int('sno', api_int('problem_id', 0));
$decision = strtolower(api_str('decision')); // approve | reject
if ($prob_sno <= 0 || !in_array($decision, ['approve', 'reject'], true)) {
    api_error('Valid problem sno and decision (approve|reject) are required.', 422);
}

$ps = $con->prepare("SELECT tp.*, t.sno AS t_sno, t.user_id AS client_id FROM ticket_problem tp LEFT JOIN ticket t ON tp.ticket_id = t.ticket_id WHERE tp.sno = ? LIMIT 1");
$ps->bind_param('i', $prob_sno);
$ps->execute();
$prob = $ps->get_result()->fetch_assoc();
$ps->close();
if (!$prob) {
    api_error('Problem not found.', 404);
}

$tid = $prob['ticket_id'];
$con->begin_transaction();
try {
    if ($decision === 'approve') {
        $u = $con->prepare("UPDATE ticket_problem SET admin_status = 1, level1_manager_approval = 1 WHERE sno = ?");
        $u->bind_param('i', $prob_sno);
        $u->execute();
        $u->close();

        if ((float)$prob['total_amount'] > 0 && !empty($prob['t_sno'])) {
            $t_sno = (int)$prob['t_sno'];
            $tu = $con->prepare("UPDATE ticket SET call_type_id = 6, updated_at = NOW() WHERE sno = ?");
            $tu->bind_param('i', $t_sno);
            $tu->execute();
            $tu->close();
        }
        $log_msg = "Level-1 quotation approved (₹{$prob['total_amount']}).";
    } else {
        $u = $con->prepare("UPDATE ticket_problem SET admin_status = 2, level1_manager_approval = 2, vendor_status = 0 WHERE sno = ?");
        $u->bind_param('i', $prob_sno);
        $u->execute();
        $u->close();
        $log_msg = "Level-1 quotation rejected and returned to vendor.";
    }

    $dt = date('d-m-Y-H-i');
    $ut = $actor['user_type'];
    $uid = $actor['user_id'];
    $hs = $con->prepare("INSERT INTO ticket_history (user_type, user_id, ticket_id, message, date_time) VALUES (?, ?, ?, ?, ?)");
    $hs->bind_param('sisss', $ut, $uid, $tid, $log_msg, $dt);
    $hs->execute();
    $hsno = (int)$con->insert_id;
    $hs->close();
    ensure_entity_arn($con, 'ticket_history', $hsno);

    $con->commit();
} catch (\Throwable $e) {
    $con->rollback();
    throw $e;
}

$link = "ticket_history.php?ticket_id=" . urlencode($tid);
if ($decision === 'approve' && !empty($prob['client_id'])) {
    addNotification($con, 'User', (int)$prob['client_id'], 'Quotation Ready for Approval', "Quotation for ticket {$tid} (₹{$prob['total_amount']}) is ready for your approval.", $link);
} elseif ($decision === 'reject') {
    addNotification($con, 'Vendor', (int)$prob['vendor_id'], 'Quotation Rejected', "Quotation for ticket {$tid} was rejected. Please revise.", 'order_request.php');
}

api_ok(['sno' => $prob_sno, 'decision' => $decision], "Quotation {$decision}d.");
