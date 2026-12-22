<?php
/**
 * POST /api/v1/tickets/pay_query.php
 * Marks a pending_payment ticket_query as 'paid' for Back-Office verification.
 */
declare(strict_types=1);

require_once __DIR__ . '/../_core/bootstrap.php';

api_require_method('POST');
$actor = api_require_auth($con, ['user']);
$uid = $actor['user_id'];

$qid = api_int('query_id', api_int('id', 0));
if ($qid <= 0) {
    api_error('Valid query_id is required.', 422);
}

$qst = $con->prepare("
    SELECT tq.*, t.sno AS t_sno, t.assigned_id
    FROM `ticket_queries` tq
    INNER JOIN `ticket` t ON tq.ticket_id = t.ticket_id
    WHERE tq.id = ? AND t.user_id = ? AND tq.status = 'pending_payment'
    LIMIT 1
");
$qst->bind_param('ii', $qid, $uid);
$qst->execute();
$qrow = $qst->get_result()->fetch_assoc();
$qst->close();

if (!$qrow) {
    api_error('Payment query not found, not owned by you, or already paid.', 404);
}

$tid = (string)$qrow['ticket_id'];
$amt = (float)$qrow['amount'];
$txn_id = 'QRY-PAY-' . strtoupper(bin2hex(random_bytes(5)));
$gateway = substr(strtolower(api_str('gateway', 'online')), 0, 40);

$con->begin_transaction();
try {
    $upd = $con->prepare("UPDATE `ticket_queries` SET status = 'paid' WHERE id = ?");
    $upd->bind_param('i', $qid);
    $upd->execute();
    $upd->close();

    $pt = $con->prepare("INSERT INTO `payment_transactions` (reference_type, reference_id, user_id, gateway, gateway_txn_id, amount, status, created_at) VALUES ('ticket_query', ?, ?, ?, ?, ?, 'success', NOW())");
    $qref = (string)$qid;
    $pt->bind_param('sissd', $qref, $uid, $gateway, $txn_id, $amt);
    $pt->execute();
    $pt->close();

    $dt = date('d-m-Y-H-i');
    $msg = "Client paid ₹" . number_format($amt, 2) . " online for query #{$qid} ({$qrow['query_type']}). Ref: {$txn_id}.";
    $hs = $con->prepare("INSERT INTO `ticket_history` (user_type, user_id, ticket_id, message, date_time) VALUES ('User', ?, ?, ?, ?)");
    $hs->bind_param('isss', $uid, $tid, $msg, $dt);
    $hs->execute();
    $hsno = (int)$con->insert_id;
    $hs->close();
    ensure_entity_arn($con, 'ticket_history', $hsno);

    $con->commit();
} catch (\Throwable $e) {
    $con->rollback();
    throw $e;
}

log_activity($con, 'User', $uid, 'ticket_query_paid', 'ticket_queries', $qid, null, [
    'ticket_id' => $tid,
    'amount'    => $amt,
    'txn_id'    => $txn_id,
]);

if ((int)$qrow['assigned_id'] > 0) {
    addNotification($con, 'Manager', (int)$qrow['assigned_id'], 'Query Payment Received', "Client paid ₹" . number_format($amt, 2) . " on ticket {$tid}.", "ticket_history.php?ticket_id=" . urlencode($tid));
}
$ar = mysqli_query($con, "SELECT sno FROM `admin` WHERE status = 0");
if ($ar) {
    while ($a = mysqli_fetch_assoc($ar)) {
        addNotification($con, 'Admin', (int)$a['sno'], 'Query Payment Received', "Client paid ₹" . number_format($amt, 2) . " on ticket {$tid}.", "ticket_history.php?ticket_id=" . urlencode($tid));
    }
}

api_ok([
    'query_id'       => $qid,
    'status'         => 'paid',
    'transaction_id' => $txn_id,
    'amount'         => $amt,
], 'Payment recorded for verification.');
