<?php
/**
 * POST /api/v1/problems/level2_review.php
 * Client authorizes (pays) or declines a Level-1 approved quotation.
 */
declare(strict_types=1);

require_once __DIR__ . '/../_core/bootstrap.php';

api_require_method('POST');
$actor = api_require_auth($con, ['user']);

$prob_sno = api_int('sno', api_int('problem_id', 0));
$decision = strtolower(api_str('decision')); // authorize | decline
if ($prob_sno <= 0 || !in_array($decision, ['authorize', 'decline'], true)) {
    api_error('Valid problem sno and decision (authorize|decline) are required.', 422);
}

$ps = $con->prepare("
    SELECT tp.*, t.sno AS t_sno, t.user_id AS client_id, t.assigned_id
    FROM ticket_problem tp
    INNER JOIN ticket t ON tp.ticket_id = t.ticket_id
    WHERE tp.sno = ? AND t.user_id = ? AND tp.level1_manager_approval = 1
    LIMIT 1
");
$ps->bind_param('ii', $prob_sno, $actor['user_id']);
$ps->execute();
$prob = $ps->get_result()->fetch_assoc();
$ps->close();
if (!$prob) {
    api_error('Quotation not found, not owned by you, or not yet L1-approved.', 404);
}

$tid = $prob['ticket_id'];
$t_sno = (int)$prob['t_sno'];
$txn_id = null;

$con->begin_transaction();
try {
    if ($decision === 'authorize') {
        $txn_id = 'TXN-DIS-' . strtoupper(bin2hex(random_bytes(5)));
        $u = $con->prepare("UPDATE ticket_problem SET level2_client_approval = 1, payment_status = 'PAID', payment_txn_id = ?, payment_date = NOW() WHERE sno = ?");
        $u->bind_param('si', $txn_id, $prob_sno);
        $u->execute();
        $u->close();

        $tu = $con->prepare("UPDATE ticket SET call_type_id = 3, updated_at = NOW() WHERE sno = ?");
        $tu->bind_param('i', $t_sno);
        $tu->execute();
        $tu->close();
        $log_msg = "Client authorized quotation & paid ₹{$prob['total_amount']} (Ref: {$txn_id}).";
    } else {
        $u = $con->prepare("UPDATE ticket_problem SET level2_client_approval = 2 WHERE sno = ?");
        $u->bind_param('i', $prob_sno);
        $u->execute();
        $u->close();
        $log_msg = "Client declined quotation (₹{$prob['total_amount']}).";
    }

    $dt = date('d-m-Y-H-i');
    $uid = $actor['user_id'];
    $hs = $con->prepare("INSERT INTO ticket_history (user_type, user_id, ticket_id, message, date_time) VALUES ('User', ?, ?, ?, ?)");
    $hs->bind_param('isss', $uid, $tid, $log_msg, $dt);
    $hs->execute();
    $hsno = (int)$con->insert_id;
    $hs->close();
    ensure_entity_arn($con, 'ticket_history', $hsno);

    $con->commit();
} catch (\Throwable $e) {
    $con->rollback();
    throw $e;
}

addNotification($con, 'Vendor', (int)$prob['vendor_id'], 'Client Quotation Update', $log_msg, 'order_request.php');
if ((int)$prob['assigned_id'] > 0) {
    addNotification($con, 'Manager', (int)$prob['assigned_id'], 'Client Quotation Update', $log_msg, "ticket_history.php?ticket_id=" . urlencode($tid));
}

api_ok([
    'sno'            => $prob_sno,
    'decision'       => $decision,
    'payment_txn_id' => $txn_id,
], "Quotation {$decision}d.");
