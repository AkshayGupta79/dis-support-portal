<?php
/**
 * DIS-Ticket Enterprise Field Service Management (FSM)
 * Automated SLA Intelligence & Auto-Escalation Cron Runner
 * 
 * Execution Modes:
 *   1. CLI Command: php cron/sla_escalation_runner.php
 *   2. Web Cron:    https://your-domain.com/cron/sla_escalation_runner.php?secret=DISTICKET_CRON_2026
 * 
 * Modeled after Enterprise ADR 12 Specifications
 */

declare(strict_types=1);

require_once __DIR__ . '/../config.php';

// Web Security: verify secret token if invoked via browser / HTTP
$is_cli = (php_sapi_name() === 'cli' && empty($_SERVER['REQUEST_METHOD']));
if (!$is_cli) {
    $secret = $_GET['secret'] ?? '';
    $expected_secret = defined('CRON_SECRET') ? CRON_SECRET : 'DISTICKET_CRON_2026';
    if ($secret !== $expected_secret) {
        http_response_code(403);
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'message' => 'Unauthorized cron execution.']);
        exit;
    }
}

$now = time();
$date_now_str = date('Y-m-d H:i:s');

// Fetch all active open tickets
$t_query = mysqli_query($con, "
    SELECT t.sno, t.ticket_id, t.arn, t.user_id, t.assigned_id, t.date, t.priority, t.status, t.call_type_id,
           u.fname, u.lname, u.email, u.mobile, u.amc,
           m.fname as mgr_fname, m.lname as mgr_lname, m.email as mgr_email
    FROM ticket t
    LEFT JOIN user u ON t.user_id = u.sno
    LEFT JOIN manager m ON t.assigned_id = m.sno
    WHERE t.status IN ('0', '1')
    ORDER BY t.sno ASC
");

$total_active = 0;
$frt_warnings = 0;
$breaches_escalated = 0;
$actions_log = [];

while ($t = mysqli_fetch_assoc($t_query)) {
    $total_active++;
    $t_sno      = (int)$t['sno'];
    $ticket_id  = $t['ticket_id'];
    $created_ts = !empty($t['date']) ? strtotime($t['date']) : $now;
    $elapsed_h  = round(($now - $created_ts) / 3600, 1);
    $is_amc     = !empty($t['amc']) && strcasecmp(trim($t['amc']), 'none') !== 0 && $t['amc'] !== '0';

    // SLA Thresholds: AMC contracts receive tighter SLA limits
    $frt_threshold = $is_amc ? 12.0 : 24.0;
    $res_threshold = $is_amc ? 24.0 : 48.0;

    // Check manager replies on this ticket
    $h_stmt = $con->prepare("SELECT COUNT(*) AS reply_cnt FROM ticket_history WHERE ticket_id = ? AND TRIM(user_type) = 'Manager'");
    $h_stmt->bind_param("s", $ticket_id);
    $h_stmt->execute();
    $reply_cnt = (int)($h_stmt->get_result()->fetch_assoc()['reply_cnt'] ?? 0);
    $h_stmt->close();

    // ---------------------------------------------------------------------
    // 1. First Response Time (FRT) Audit
    // ---------------------------------------------------------------------
    if ($reply_cnt === 0 && $elapsed_h >= $frt_threshold) {
        // Prevent spamming: check if notification already sent in last 20 hours
        $chk_stmt = $con->prepare("
            SELECT COUNT(*) AS already_sent 
            FROM notifications 
            WHERE message LIKE ? AND date_time >= DATE_SUB(NOW(), INTERVAL 20 HOUR)
        ");
        $like_pat = "%First Response Warning for {$ticket_id}%";
        $chk_stmt->bind_param("s", $like_pat);
        $chk_stmt->execute();
        $already_sent = (int)($chk_stmt->get_result()->fetch_assoc()['already_sent'] ?? 0);
        $chk_stmt->close();

        if ($already_sent === 0) {
            $amc_tag = $is_amc ? " (AMC Client)" : "";
            $msg = "First Response Warning for {$ticket_id}{$amc_tag}: No manager reply for {$elapsed_h}h.";
            $link = "ticket_history.php?ticket_id=" . urlencode($ticket_id);

            // Alert assigned manager or broadcast to all managers if unassigned
            $target_mgr = (int)$t['assigned_id'];
            addNotification($con, 'Manager', (string)$target_mgr, '⚠️ SLA First Response Warning', $msg, $link);

            // Alert Admins
            addNotification($con, 'Admin', '0', '⚠️ SLA First Response Warning', $msg, $link);

            $frt_warnings++;
            $actions_log[] = "[FRT Warning] Ticket {$ticket_id} ({$elapsed_h}h elapsed, 0 replies) -> Alert dispatched";
        }
    }

    // ---------------------------------------------------------------------
    // 2. Resolution Time SLA Breach Audit
    // ---------------------------------------------------------------------
    if ($elapsed_h >= $res_threshold) {
        $curr_priority = strtoupper($t['priority'] ?? 'NORMAL');

        // Check if breach notification already dispatched in last 20 hours
        $chk_b_stmt = $con->prepare("
            SELECT COUNT(*) AS breach_sent 
            FROM notifications 
            WHERE message LIKE ? AND date_time >= DATE_SUB(NOW(), INTERVAL 20 HOUR)
        ");
        $like_b_pat = "%SLA Resolution Breach on {$ticket_id}%";
        $chk_b_stmt->bind_param("s", $like_b_pat);
        $chk_b_stmt->execute();
        $breach_sent = (int)($chk_b_stmt->get_result()->fetch_assoc()['breach_sent'] ?? 0);
        $chk_b_stmt->close();

        if ($breach_sent === 0) {
            // Auto-escalate priority to URGENT if not already
            if ($curr_priority !== 'URGENT') {
                $upd_stmt = $con->prepare("UPDATE ticket SET priority = 'URGENT' WHERE sno = ?");
                $upd_stmt->bind_param("i", $t_sno);
                $upd_stmt->execute();
                $upd_stmt->close();
            }

            $amc_str = $is_amc ? " [AMC Contract]" : "";
            $b_msg = "SLA Resolution Breach on {$ticket_id}{$amc_str}: Open for {$elapsed_h}h (Limit: {$res_threshold}h). Priority auto-escalated to URGENT.";
            $b_link = "ticket_history.php?ticket_id=" . urlencode($ticket_id);

            // Dispatch Critical Alert to Admins & Assigned Manager
            addNotification($con, 'Admin', '0', '🚨 Critical SLA Breach Alert', $b_msg, $b_link);
            if ((int)$t['assigned_id'] > 0) {
                addNotification($con, 'Manager', (string)$t['assigned_id'], '🚨 Critical SLA Breach Alert', $b_msg, $b_link);
            }

            $breaches_escalated++;
            $actions_log[] = "[SLA Breach] Ticket {$ticket_id} ({$elapsed_h}h open) -> Escalated to URGENT & Admin Alerted";
        }
    }
}

$report = [
    'success'             => true,
    'timestamp'           => $date_now_str,
    'total_active_audited'=> $total_active,
    'frt_warnings_sent'   => $frt_warnings,
    'breaches_escalated'  => $breaches_escalated,
    'actions'             => $actions_log
];

if ($is_cli) {
    echo "================================================================================" . PHP_EOL;
    echo " ⏱️  DIS-TICKET: SLA AUTO-ESCALATION RUNNER REPORT ({$date_now_str})" . PHP_EOL;
    echo "================================================================================" . PHP_EOL;
    echo "  Total Active Tickets Audited: {$total_active}" . PHP_EOL;
    echo "  FRT Warnings Dispatched:     {$frt_warnings}" . PHP_EOL;
    echo "  SLA Breaches Escalated:       {$breaches_escalated}" . PHP_EOL;
    if (!empty($actions_log)) {
        echo PHP_EOL . "  Actions Log:" . PHP_EOL;
        foreach ($actions_log as $act) {
            echo "   • {$act}" . PHP_EOL;
        }
    } else {
        echo "  All active tickets within healthy SLA thresholds." . PHP_EOL;
    }
    echo "================================================================================" . PHP_EOL;
} else {
    header('Content-Type: application/json; charset=UTF-8');
    echo json_encode($report, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
}
exit(0);
