<?php
/**
 * GET/POST /api/v1/manager/sub_queries.php
 * List, raise, and verify Ticket Sub-Queries (Part Purchase, Service Charge, Courtesy ₹0, Repair Intake).
 */
declare(strict_types=1);

require_once __DIR__ . '/../_core/bootstrap.php';

$method = api_require_method(['GET', 'POST']);
$actor = api_require_auth($con, ['manager', 'admin']);

$identifier = api_str('ticket_id', api_str('arn', api_str('sno')));
$ticket = api_resolve_ticket($con, $identifier);
if (!$ticket) {
    api_error('Ticket not found.', 404);
}
$tid = (string)$ticket['ticket_id'];
$t_sno = (int)$ticket['sno'];
$uid = (int)$actor['user_id'];

if ($method === 'GET') {
    api_require_perm($con, $actor, 'tickets', 'view');
    $st = $con->prepare("SELECT * FROM `ticket_queries` WHERE ticket_id = ? ORDER BY id DESC");
    $st->bind_param('s', $tid);
    $st->execute();
    $rows = $st->get_result()->fetch_all(MYSQLI_ASSOC);
    $st->close();
    foreach ($rows as &$r) {
        $r['id'] = (int)$r['id'];
        $r['amount'] = (float)$r['amount'];
        $r['verified_by'] = $r['verified_by'] !== null ? (int)$r['verified_by'] : null;
    }
    api_ok($rows, 'Sub-queries loaded.');
}

$action = strtolower(api_str('action', 'raise'));

if ($action === 'raise') {
    api_require_perm($con, $actor, 'tickets', 'edit');
    $query_type = strtolower(api_str('query_type'));
    if (!in_array($query_type, ['part_purchase', 'service_charge', 'repair_intake', 'courtesy_zero'], true)) {
        api_error('Invalid query_type. Allowed: part_purchase, service_charge, repair_intake, courtesy_zero.', 422);
    }
    $notes = api_str('notes');
    $amount = api_float('amount', 0.0);
    if ($query_type === 'courtesy_zero') {
        $amount = 0.0;
    }
    $status = ($amount > 0) ? 'pending_payment' : 'pending_quote';
    $raised_by = ($actor['role'] === 'admin' ? 'Admin' : 'Manager') . ' #' . $uid;

    $ins = $con->prepare("INSERT INTO `ticket_queries` (ticket_id, query_type, amount, status, raised_by, notes, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, NOW(), NOW())");
    $ins->bind_param('ssdsss', $tid, $query_type, $amount, $status, $raised_by, $notes);
    $ins->execute();
    $qid = (int)$con->insert_id;
    $ins->close();

    log_activity($con, $actor['role'], $uid, 'ticket_subquery_raise', 'ticket_queries', $qid, null, ['ticket_id' => $tid, 'query_type' => $query_type, 'amount' => $amount]);
    api_created(['id' => $qid, 'ticket_id' => $tid, 'query_type' => $query_type, 'status' => $status, 'amount' => $amount], 'Sub-query raised.');
}

if ($action === 'verify') {
    api_require_perm($con, $actor, 'verify_payments', 'edit');
    $qid = api_int('query_id', 0);
    if ($qid <= 0) {
        api_error('query_id is required.', 422);
    }

    $chk = $con->prepare("SELECT * FROM `ticket_queries` WHERE id = ? AND ticket_id = ? LIMIT 1");
    $chk->bind_param('is', $qid, $tid);
    $chk->execute();
    $qrow = $chk->get_result()->fetch_assoc();
    $chk->close();
    if (!$qrow) {
        api_error('Sub-query not found for this ticket.', 404);
    }

    $is_courtesy = api_int('is_courtesy', 0) === 1 || $qrow['query_type'] === 'courtesy_zero';
    $amount = api_float('amount', (float)$qrow['amount']);
    if ($is_courtesy) {
        $amount = 0.0;
        $new_status = 'courtesy_verified';
    } else {
        $mark_paid = api_int('mark_paid', 1) === 1;
        $new_status = $mark_paid ? 'verified' : 'pending_payment';
    }

    $con->begin_transaction();
    try {
        $up = $con->prepare("UPDATE `ticket_queries` SET amount = ?, status = ?, verified_by = ?, updated_at = NOW() WHERE id = ?");
        $up->bind_param('dsii', $amount, $new_status, $uid, $qid);
        $up->execute();
        $up->close();

        if (in_array($new_status, ['verified', 'courtesy_verified'], true)) {
            $tu = $con->prepare("UPDATE `ticket` SET charge_verified_at = NOW(), updated_at = NOW() WHERE sno = ?");
            if ($tu) {
                $tu->bind_param('i', $t_sno);
                $tu->execute();
                $tu->close();
            }
        }

        log_activity($con, $actor['role'], $uid, 'ticket_subquery_verify', 'ticket_queries', $qid, ['status' => $qrow['status'], 'amount' => $qrow['amount']], ['status' => $new_status, 'amount' => $amount]);
        $con->commit();
    } catch (\Throwable $e) {
        $con->rollback();
        throw $e;
    }

    api_ok(['id' => $qid, 'status' => $new_status, 'amount' => $amount], 'Sub-query updated & verified.');
}

api_error('Invalid action. Allowed: raise, verify.', 422);
