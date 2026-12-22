<?php
/**
 * POST /api/v1/manager/ticket_triage.php
 * Handles Manager ticket triage: accept, reject, online_solve, field_visit.
 */
declare(strict_types=1);

require_once __DIR__ . '/../_core/bootstrap.php';

api_require_method('POST');
$actor = api_require_auth($con, ['manager', 'admin']);
api_require_perm($con, $actor, 'tickets', 'edit');

$identifier = api_str('ticket_id', api_str('arn', api_str('sno')));
$ticket = api_resolve_ticket($con, $identifier);
if (!$ticket) {
    api_error('Ticket not found.', 404);
}

$action = strtolower(api_str('action'));
if (!in_array($action, ['accept', 'reject', 'online_solve', 'field_visit'], true)) {
    api_error('Invalid triage action. Allowed: accept, reject, online_solve, field_visit.', 422);
}

$tid = (string)$ticket['ticket_id'];
$t_sno = (int)$ticket['sno'];
$uid = (int)$actor['user_id'];
$dt = date('d-m-Y-H-i');
$ut = $actor['user_type'];

if ($action === 'accept') {
    $con->begin_transaction();
    try {
        $st = $con->prepare("UPDATE `ticket` SET triage_status = 'accepted', status = CASE WHEN status = 0 THEN 1 ELSE status END, assigned_id = CASE WHEN assigned_id = 0 THEN ? ELSE assigned_id END, updated_at = NOW() WHERE sno = ?");
        $st->bind_param('ii', $uid, $t_sno);
        $st->execute();
        $st->close();

        $msg = "Ticket accepted by Manager #{$uid}.";
        $hs = $con->prepare("INSERT INTO `ticket_history` (user_type, user_id, ticket_id, message, date_time) VALUES (?, ?, ?, ?, ?)");
        $hs->bind_param('sisss', $ut, $uid, $tid, $msg, $dt);
        $hs->execute();
        $hs->close();

        log_activity($con, $actor['role'], $uid, 'ticket_triage_accept', 'ticket', $tid, ['triage_status' => $ticket['triage_status'] ?? ''], ['triage_status' => 'accepted']);
        $con->commit();
    } catch (\Throwable $e) {
        $con->rollback();
        throw $e;
    }
    api_ok(['ticket_id' => $tid, 'triage_status' => 'accepted'], 'Ticket accepted.');
}

if ($action === 'reject') {
    $reason = api_str('reason');
    if ($reason === '') {
        api_error('Rejection reason is mandatory.', 422);
    }

    $con->begin_transaction();
    try {
        $st = $con->prepare("UPDATE `ticket` SET assigned_id = 0, triage_status = 'rejected', triage_reject_reason = ?, status = 0, updated_at = NOW() WHERE sno = ?");
        $st->bind_param('si', $reason, $t_sno);
        $st->execute();
        $st->close();

        $msg = "Ticket rejected & unassigned by Manager #{$uid}. Reason: {$reason}";
        $hs = $con->prepare("INSERT INTO `ticket_history` (user_type, user_id, ticket_id, message, date_time) VALUES (?, ?, ?, ?, ?)");
        $hs->bind_param('sisss', $ut, $uid, $tid, $msg, $dt);
        $hs->execute();
        $hs->close();

        log_activity($con, $actor['role'], $uid, 'ticket_triage_reject', 'ticket', $tid, ['assigned_id' => $ticket['assigned_id']], ['assigned_id' => 0, 'triage_status' => 'rejected', 'reason' => $reason]);
        $con->commit();
    } catch (\Throwable $e) {
        $con->rollback();
        throw $e;
    }

    addNotification($con, 'Admin', 1, 'Ticket Rejected by Manager', "Ticket {$tid} rejected: {$reason}", "ticket_history.php?ticket_id=" . urlencode($tid));
    api_ok(['ticket_id' => $tid, 'triage_status' => 'rejected', 'assigned_id' => 0], 'Ticket rejected and returned to unassigned queue.');
}

if ($action === 'online_solve') {
    $reason = api_str('reason');
    $how_resolved = api_str('how_resolved');
    if ($reason === '' || $how_resolved === '') {
        api_error('Both reason and how_resolved are required for Online / Call Solve.', 422);
    }

    $con->begin_transaction();
    try {
        $st = $con->prepare("UPDATE `ticket` SET triage_status = 'online_solved', online_solve_reason = ?, online_solve_how = ?, status = 2, closed_at = NOW(), updated_at = NOW() WHERE sno = ?");
        $st->bind_param('ssi', $reason, $how_resolved, $t_sno);
        $st->execute();
        $st->close();

        // Auto-deduct 1 AMC call if user has active AMC subscription
        $user_id = (int)$ticket['user_id'];
        $amc = $con->prepare("SELECT id, remaining_calls FROM `user_amc_subscriptions` WHERE user_id = ? AND status = 'active' AND end_date >= CURDATE() AND remaining_calls > 0 ORDER BY id DESC LIMIT 1");
        if ($amc) {
            $amc->bind_param('i', $user_id);
            $amc->execute();
            $amc_row = $amc->get_result()->fetch_assoc();
            $amc->close();
            if ($amc_row) {
                $amc_id = (int)$amc_row['id'];
                $ded = $con->prepare("UPDATE `user_amc_subscriptions` SET remaining_calls = GREATEST(0, remaining_calls - 1) WHERE id = ?");
                $ded->bind_param('i', $amc_id);
                $ded->execute();
                $ded->close();
            }
        }

        // Award +15 reward points
        $pts = 15;
        $desc = "Online / Call Solve for ticket {$tid}";
        $rw = $con->prepare("INSERT INTO `manager_rewards_log` (manager_id, ticket_id, event_type, points, description, status, created_at) VALUES (?, ?, 'online_solve', ?, ?, 'approved', NOW())");
        if ($rw) {
            $rw->bind_param('isis', $uid, $tid, $pts, $desc);
            $rw->execute();
            $rw->close();
        }

        $msg = "Resolved via Online / Call Solve. Reason: {$reason} | Resolution: {$how_resolved}";
        $hs = $con->prepare("INSERT INTO `ticket_history` (user_type, user_id, ticket_id, message, date_time) VALUES (?, ?, ?, ?, ?)");
        $hs->bind_param('sisss', $ut, $uid, $tid, $msg, $dt);
        $hs->execute();
        $hs->close();

        $cm = $con->prepare("INSERT INTO `ticket_message` (user_type, user_id, ticket_id, message, is_internal, date_time) VALUES (?, ?, ?, ?, 0, ?)");
        if ($cm) {
            $cm->bind_param('sisss', $ut, $uid, $tid, $msg, $dt);
            $cm->execute();
            $cm->close();
        }

        log_activity($con, $actor['role'], $uid, 'ticket_online_solve', 'ticket', $tid, null, ['reason' => $reason, 'how_resolved' => $how_resolved, 'points' => 15]);
        $con->commit();
    } catch (\Throwable $e) {
        $con->rollback();
        throw $e;
    }

    addNotification($con, 'User', (int)$ticket['user_id'], 'Ticket Resolved', "Ticket {$tid} has been resolved online.", "ticket_history.php?ticket_id=" . urlencode($tid));
    api_ok(['ticket_id' => $tid, 'triage_status' => 'online_solved', 'status' => 2, 'points_awarded' => 15], 'Ticket resolved via Online / Call Solve (+15 pts).');
}

// field_visit
$visit_msg = 'To resolve & analyze the concern, I have to go to the client location.';
$con->begin_transaction();
try {
    $st = $con->prepare("UPDATE `ticket` SET triage_status = 'field_visit', status = CASE WHEN status = 0 THEN 1 ELSE status END, updated_at = NOW() WHERE sno = ?");
    $st->bind_param('i', $t_sno);
    $st->execute();
    $st->close();

    $cm = $con->prepare("INSERT INTO `ticket_message` (user_type, user_id, ticket_id, message, is_internal, date_time) VALUES (?, ?, ?, ?, 0, ?)");
    if ($cm) {
        $cm->bind_param('sisss', $ut, $uid, $tid, $visit_msg, $dt);
        $cm->execute();
        $cm->close();
    }

    $hs = $con->prepare("INSERT INTO `ticket_history` (user_type, user_id, ticket_id, message, date_time) VALUES (?, ?, ?, ?, ?)");
    $hs->bind_param('sisss', $ut, $uid, $tid, $visit_msg, $dt);
    $hs->execute();
    $hs->close();

    log_activity($con, $actor['role'], $uid, 'ticket_field_visit', 'ticket', $tid, null, ['triage_status' => 'field_visit']);
    $con->commit();
} catch (\Throwable $e) {
    $con->rollback();
    throw $e;
}

addNotification($con, 'User', (int)$ticket['user_id'], 'Field Visit Scheduled', "Engineer update on ticket {$tid}: {$visit_msg}", "ticket_history.php?ticket_id=" . urlencode($tid));
api_ok(['ticket_id' => $tid, 'triage_status' => 'field_visit', 'message' => $visit_msg], 'Field visit update posted to client timeline.');
