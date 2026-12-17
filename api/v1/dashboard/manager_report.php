<?php
/**
 * GET /api/v1/dashboard/manager_report.php
 * Manager performance, workload, MTTR, CSAT & drilldown report (Admin or Manager with can_view_reports).
 */
declare(strict_types=1);

require_once __DIR__ . '/../_core/bootstrap.php';

api_require_method('GET');
$actor = api_require_auth($con, ['admin', 'manager']);
api_require_permission($actor, 'can_view_reports');

$manager_id = api_int('manager_id', 0);

if ($manager_id > 0) {
    $mstmt = $con->prepare("SELECT sno, arn, fname, lname, email, mobile, status FROM manager WHERE sno = ? LIMIT 1");
    $mstmt->bind_param('i', $manager_id);
    $mstmt->execute();
    $mgr = $mstmt->get_result()->fetch_assoc();
    $mstmt->close();
    if (!$mgr) {
        api_error('Manager not found.', 404);
    }

    $tstmt = $con->prepare("SELECT t.sno, t.ticket_id, t.date, t.status, t.priority, t.csat_rating, u.fname AS u_fname, u.lname AS u_lname FROM ticket t LEFT JOIN `user` u ON t.user_id = u.sno WHERE t.assigned_id = ? ORDER BY t.sno DESC LIMIT 20");
    $tstmt->bind_param('i', $manager_id);
    $tstmt->execute();
    $tickets = $tstmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $tstmt->close();

    $hstmt = $con->prepare("SELECT th.sno, th.ticket_id, th.message, th.date_time FROM ticket_history th WHERE TRIM(th.user_type) = 'Manager' AND th.user_id = ? ORDER BY th.sno DESC LIMIT 15");
    $hstmt->bind_param('i', $manager_id);
    $hstmt->execute();
    $replies = $hstmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $hstmt->close();

    $pstmt = $con->prepare("SELECT sno, ticket_id, problem, vendor_name, total_amount, vendor_status, admin_status, date_time FROM ticket_problem WHERE user_id = ? ORDER BY sno DESC LIMIT 10");
    $pstmt->bind_param('i', $manager_id);
    $pstmt->execute();
    $problems = $pstmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $pstmt->close();

    api_ok([
        'manager'  => $mgr,
        'tickets'  => $tickets,
        'replies'  => $replies,
        'problems' => $problems,
    ], 'Manager activity report loaded.');
}

// Aggregate all active managers
$mres = mysqli_query($con, "SELECT sno, arn, fname, lname, email, mobile, status FROM manager WHERE status != 0 ORDER BY sno ASC");
$report = [];
while ($m = mysqli_fetch_assoc($mres)) {
    $msno = (int)$m['sno'];
    $ts = $con->prepare("
        SELECT
            COUNT(*) AS total_tickets,
            SUM(CASE WHEN status = 2 THEN 1 ELSE 0 END) AS resolved_tickets,
            SUM(CASE WHEN status IN (0, 1) THEN 1 ELSE 0 END) AS active_tickets,
            ROUND(AVG(CASE WHEN csat_rating > 0 THEN csat_rating ELSE NULL END), 2) AS avg_csat
        FROM ticket WHERE assigned_id = ?
    ");
    $ts->bind_param('i', $msno);
    $ts->execute();
    $stats = $ts->get_result()->fetch_assoc() ?: [];
    $ts->close();

    $total_t = (int)($stats['total_tickets'] ?? 0);
    $res_t = (int)($stats['resolved_tickets'] ?? 0);
    $act_t = (int)($stats['active_tickets'] ?? 0);
    $rate = $total_t > 0 ? round(($res_t / $total_t) * 100, 1) : 0.0;
    $workload = $act_t > 8 ? 'Overloaded' : ($act_t >= 3 ? 'Optimal' : 'Light');

    $report[] = [
        'manager_id'       => $msno,
        'arn'              => $m['arn'],
        'name'             => trim($m['fname'] . ' ' . $m['lname']),
        'email'            => $m['email'],
        'total_tickets'    => $total_t,
        'resolved_tickets' => $res_t,
        'active_tickets'   => $act_t,
        'resolution_rate'  => $rate,
        'avg_csat'         => $stats['avg_csat'] !== null ? (float)$stats['avg_csat'] : null,
        'workload'         => $workload,
    ];
}

api_ok($report, 'Managers performance report loaded.');
