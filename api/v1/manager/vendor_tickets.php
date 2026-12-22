<?php
/**
 * GET/POST /api/v1/manager/vendor_tickets.php
 * View/create linked vendor_tickets (6-stage flow) and send OK Signal after payment verification.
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
$uid = (int)$actor['user_id'];

if ($method === 'GET') {
    api_require_perm($con, $actor, 'tickets', 'view');
    $st = $con->prepare("
        SELECT vt.*, a.name AS vendor_name, a.mobile AS vendor_mobile
        FROM `vendor_tickets` vt
        LEFT JOIN `admin` a ON a.sno = vt.vendor_id
        WHERE vt.ticket_id = ?
        ORDER BY vt.id DESC
    ");
    $st->bind_param('s', $tid);
    $st->execute();
    $rows = $st->get_result()->fetch_all(MYSQLI_ASSOC);
    $st->close();
    foreach ($rows as &$r) {
        $r['id'] = (int)$r['id'];
        $r['vendor_id'] = (int)$r['vendor_id'];
        $r['repair_cost'] = (float)$r['repair_cost'];
        $r['quote_file_url'] = !empty($r['quote_file']) ? api_img_url($r['quote_file'], 'vendor_quotes') : '';
    }

    $vendors = [];
    $vr = mysqli_query($con, "SELECT sno, name, mobile FROM `admin` WHERE status = 1 ORDER BY name ASC");
    if ($vr) {
        while ($v = mysqli_fetch_assoc($vr)) {
            $v['sno'] = (int)$v['sno'];
            $vendors[] = $v;
        }
    }

    api_ok([
        'vendor_tickets' => $rows,
        'vendors'        => $vendors,
    ], 'Vendor tickets loaded.');
}

$action = strtolower(api_str('action', 'create'));

if ($action === 'create') {
    api_require_perm($con, $actor, 'tickets', 'edit');
    $vendor_id = api_int('vendor_id', 0);
    $issue_summary = api_str('issue_summary');
    $eta_date = api_str('eta_date');
    if ($vendor_id <= 0 || $issue_summary === '') {
        api_error('vendor_id and issue_summary are required.', 422);
    }
    $eta_val = ($eta_date !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $eta_date)) ? $eta_date : null;

    $ins = $con->prepare("INSERT INTO `vendor_tickets` (ticket_id, vendor_id, issue_summary, eta_date, status, created_by, created_at, updated_at) VALUES (?, ?, ?, ?, 'assigned', ?, NOW(), NOW())");
    $ins->bind_param('sissi', $tid, $vendor_id, $issue_summary, $eta_val, $uid);
    $ins->execute();
    $vtid = (int)$con->insert_id;
    $ins->close();

    addNotification($con, 'Vendor', $vendor_id, 'New Vendor Repair Ticket', "Ticket {$tid} assigned for repair: {$issue_summary}", 'vendor_tickets.php');
    log_activity($con, $actor['role'], $uid, 'vendor_ticket_create', 'vendor_tickets', $vtid, null, ['ticket_id' => $tid, 'vendor_id' => $vendor_id]);
    api_created(['id' => $vtid, 'ticket_id' => $tid, 'status' => 'assigned'], 'Linked vendor ticket created.');
}

if ($action === 'ok_signal') {
    api_require_perm($con, $actor, 'verify_payments', 'edit');
    $vtid = api_int('vendor_ticket_id', 0);
    if ($vtid <= 0) {
        api_error('vendor_ticket_id is required.', 422);
    }

    $chk = $con->prepare("SELECT * FROM `vendor_tickets` WHERE id = ? AND ticket_id = ? LIMIT 1");
    $chk->bind_param('is', $vtid, $tid);
    $chk->execute();
    $vt = $chk->get_result()->fetch_assoc();
    $chk->close();
    if (!$vt) {
        api_error('Vendor ticket not found.', 404);
    }

    $con->begin_transaction();
    try {
        $up = $con->prepare("UPDATE `vendor_tickets` SET status = 'ok_signal_sent', updated_at = NOW() WHERE id = ?");
        $up->bind_param('i', $vtid);
        $up->execute();
        $up->close();

        $dt = date('d-m-Y-H-i');
        $ut = $actor['user_type'];
        $client_msg = 'Payment verified & OK Signal sent to repair partner. Repair work is proceeding.';
        $cm = $con->prepare("INSERT INTO `ticket_message` (user_type, user_id, ticket_id, message, is_internal, date_time) VALUES (?, ?, ?, ?, 0, ?)");
        if ($cm) {
            $cm->bind_param('sisss', $ut, $uid, $tid, $client_msg, $dt);
            $cm->execute();
            $cm->close();
        }

        log_activity($con, $actor['role'], $uid, 'vendor_ok_signal_sent', 'vendor_tickets', $vtid, ['status' => $vt['status']], ['status' => 'ok_signal_sent']);
        $con->commit();
    } catch (\Throwable $e) {
        $con->rollback();
        throw $e;
    }

    addNotification($con, 'Vendor', (int)$vt['vendor_id'], 'OK Signal Received', "OK Signal sent for ticket {$tid}. Proceed with repair.", 'vendor_tickets.php');
    addNotification($con, 'User', (int)$ticket['user_id'], 'Repair Approved', "Ticket {$tid}: repair approved and proceeding.", "ticket_history.php?ticket_id=" . urlencode($tid));
    api_ok(['id' => $vtid, 'status' => 'ok_signal_sent'], 'OK Signal sent to vendor and client timeline updated.');
}

api_error('Invalid action. Allowed: create, ok_signal.', 422);
