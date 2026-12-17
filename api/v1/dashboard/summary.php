<?php
/**
 * GET /api/v1/dashboard/summary.php
 * Role-aware dashboard KPIs, recent tickets, and activity stream.
 */
declare(strict_types=1);

require_once __DIR__ . '/../_core/bootstrap.php';

api_require_method('GET');
$actor = api_require_auth($con);
$role = $actor['role'];
$uid = $actor['user_id'];

if ($role === 'user') {
    $stmt = $con->prepare("
        SELECT
            SUM(CASE WHEN status = 0 THEN 1 ELSE 0 END) AS pending_count,
            SUM(CASE WHEN status = 1 THEN 1 ELSE 0 END) AS assigned_count,
            SUM(CASE WHEN status != 2 THEN 1 ELSE 0 END) AS active_count,
            SUM(CASE WHEN status = 2 THEN 1 ELSE 0 END) AS closed_count,
            COUNT(*) AS total_count
        FROM ticket
        WHERE user_id = ?
    ");
    $stmt->bind_param('i', $uid);
    $stmt->execute();
    $counts = $stmt->get_result()->fetch_assoc() ?: [];
    $stmt->close();

    $rstmt = $con->prepare("
        SELECT t.sno, t.arn, t.ticket_id, t.date, t.status, t.priority, t.call_type_id, t.assigned_id,
               t.hardware_category, t.service_mode, t.device_brand, t.device_model,
               ct.name AS call_type_name, ct.color AS call_type_color,
               m.fname AS mgr_fname, m.lname AS mgr_lname
        FROM ticket t
        LEFT JOIN call_type ct ON t.call_type_id = ct.id
        LEFT JOIN manager m ON t.assigned_id = m.sno
        WHERE t.user_id = ? AND t.status != 2
        ORDER BY t.sno DESC LIMIT 5
    ");
    $rstmt->bind_param('i', $uid);
    $rstmt->execute();
    $recent = $rstmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $rstmt->close();

    $diag_map = [];
    $quote_map = [];
    if (!empty($recent)) {
        $tids = array_values(array_unique(array_column($recent, 'ticket_id')));
        $ph = implode(',', array_fill(0, count($tids), '?'));
        $t_types = str_repeat('s', count($tids));

        $ds = $con->prepare("SELECT ticket_id, COUNT(*) AS cnt FROM diagnosis WHERE ticket_id IN ({$ph}) GROUP BY ticket_id");
        if ($ds) {
            $ds->bind_param($t_types, ...$tids);
            $ds->execute();
            $dres = $ds->get_result();
            while ($dr = $dres->fetch_assoc()) {
                $diag_map[$dr['ticket_id']] = (int)$dr['cnt'];
            }
            $ds->close();
        }

        $qs = $con->prepare("SELECT ticket_id, COUNT(*) AS cnt FROM ticket_problem WHERE ticket_id IN ({$ph}) AND admin_status = 1 GROUP BY ticket_id");
        if ($qs) {
            $qs->bind_param($t_types, ...$tids);
            $qs->execute();
            $qres = $qs->get_result();
            while ($qr = $qres->fetch_assoc()) {
                $quote_map[$qr['ticket_id']] = (int)$qr['cnt'];
            }
            $qs->close();
        }
    }

    foreach ($recent as &$rt) {
        $tid_k = (string)$rt['ticket_id'];
        $ct_id = (int)($rt['call_type_id'] ?? 1);
        $step = 1;
        if ((int)$rt['status'] === 2 || $ct_id === 8) {
            $step = 6;
        } elseif ($ct_id === 7 || $ct_id === 5) {
            $step = 5;
        } elseif ($ct_id === 6 || ($quote_map[$tid_k] ?? 0) > 0) {
            $step = 4;
        } elseif (($diag_map[$tid_k] ?? 0) > 0) {
            $step = 3;
        } elseif ((int)$rt['assigned_id'] > 0) {
            $step = 2;
        }
        $rt['repair_step'] = $step;
    }

    $raw_amc = trim((string)($actor['profile']['amc'] ?? ''));
    $is_amc = $raw_amc !== '' && strcasecmp($raw_amc, 'none') !== 0 && strcasecmp($raw_amc, 'Non-AMC') !== 0 && $raw_amc !== '0';

    api_ok([
        'amc_plan'       => [
            'plan_name'     => $raw_amc !== '' ? $raw_amc : 'Non-AMC',
            'is_amc_active' => $is_amc,
            'frt_sla_hours' => $is_amc ? 12 : 24,
            'res_sla_hours' => $is_amc ? 24 : 48,
        ],
        'kpis'           => array_map('intval', $counts),
        'recent_tickets' => $recent,
    ], 'User dashboard loaded.');
}

if ($role === 'vendor') {
    $stmt = $con->prepare("
        SELECT
            COUNT(*) AS total_problems,
            SUM(CASE WHEN vendor_status = 0 THEN 1 ELSE 0 END) AS pending_problems,
            SUM(CASE WHEN vendor_status = 1 THEN 1 ELSE 0 END) AS replied_problems,
            SUM(CASE WHEN payment_status = 'PAID' THEN 1 ELSE 0 END) AS paid_problems
        FROM ticket_problem
        WHERE vendor_id = ?
    ");
    $stmt->bind_param('i', $uid);
    $stmt->execute();
    $counts = $stmt->get_result()->fetch_assoc() ?: [];
    $stmt->close();

    $rstmt = $con->prepare("SELECT sno, arn, ticket_id, problem, vendor_status, admin_status, level1_manager_approval, level2_client_approval, total_amount, payment_status, date_time FROM ticket_problem WHERE vendor_id = ? AND vendor_status = 0 ORDER BY sno DESC LIMIT 5");
    $rstmt->bind_param('i', $uid);
    $rstmt->execute();
    $recent = $rstmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $rstmt->close();

    api_ok([
        'kpis'             => array_map('intval', $counts),
        'pending_problems' => $recent,
    ], 'Vendor dashboard loaded.');
}

// Manager or Admin
$q = mysqli_query($con, "
    SELECT
        SUM(CASE WHEN status = 0 THEN 1 ELSE 0 END) AS pending_count,
        SUM(CASE WHEN status = 1 THEN 1 ELSE 0 END) AS assigned_count,
        SUM(CASE WHEN status != 2 THEN 1 ELSE 0 END) AS active_count,
        SUM(CASE WHEN status = 2 THEN 1 ELSE 0 END) AS closed_count,
        COUNT(*) AS total_count
    FROM ticket
");
$counts = mysqli_fetch_assoc($q) ?: [];
$kpis = array_map('intval', $counts);

if ($role === 'manager') {
    $ms = $con->prepare("
        SELECT
            SUM(CASE WHEN status != 2 THEN 1 ELSE 0 END) AS my_active,
            SUM(CASE WHEN status = 2 THEN 1 ELSE 0 END) AS my_closed
        FROM ticket WHERE assigned_id = ?
    ");
    $ms->bind_param('i', $uid);
    $ms->execute();
    $my = $ms->get_result()->fetch_assoc() ?: [];
    $ms->close();
    $kpis['my_active'] = (int)($my['my_active'] ?? 0);
    $kpis['my_closed'] = (int)($my['my_closed'] ?? 0);
}

$recent_res = mysqli_query($con, "
    SELECT t.sno, t.arn, t.ticket_id, t.date, t.status, t.priority, t.call_type_id,
           u.fname AS u_fname, u.lname AS u_lname, u.company_name AS u_company,
           m.fname AS mgr_fname, m.lname AS mgr_lname,
           ct.name AS call_type_name, ct.color AS call_type_color
    FROM ticket t
    LEFT JOIN `user` u ON t.user_id = u.sno
    LEFT JOIN manager m ON t.assigned_id = m.sno
    LEFT JOIN call_type ct ON t.call_type_id = ct.id
    WHERE t.status != 2
    ORDER BY t.sno DESC LIMIT 5
");
$recent_tickets = $recent_res ? mysqli_fetch_all($recent_res, MYSQLI_ASSOC) : [];

// 7-day analytics
$weekly = [];
for ($i = 6; $i >= 0; $i--) {
    $d_str = date('d-m-Y', strtotime("-{$i} days"));
    $label = date('D', strtotime("-{$i} days"));
    $wstmt = $con->prepare("
        SELECT
            COUNT(*) AS created_cnt,
            SUM(CASE WHEN status = 2 THEN 1 ELSE 0 END) AS resolved_cnt
        FROM ticket WHERE date LIKE CONCAT(?, '%')
    ");
    $wstmt->bind_param('s', $d_str);
    $wstmt->execute();
    $wrow = $wstmt->get_result()->fetch_assoc() ?: [];
    $wstmt->close();
    $weekly[] = [
        'date'     => $d_str,
        'label'    => $label,
        'created'  => (int)($wrow['created_cnt'] ?? 0),
        'resolved' => (int)($wrow['resolved_cnt'] ?? 0),
    ];
}

// Live activity stream (merged latest diagnoses + quotations + SLA alerts)
$diag_res = mysqli_query($con, "SELECT d.id, d.ticket_id, d.status, d.diagnosed_at, m.fname, m.lname FROM diagnosis d LEFT JOIN manager m ON d.diagnosed_by = m.sno ORDER BY d.id DESC LIMIT 5");
$diagnoses = $diag_res ? mysqli_fetch_all($diag_res, MYSQLI_ASSOC) : [];

$prob_res = mysqli_query($con, "SELECT sno, ticket_id, vendor_name, total_amount, payment_status, date_time FROM ticket_problem WHERE total_amount > 0 ORDER BY sno DESC LIMIT 5");
$quotations = $prob_res ? mysqli_fetch_all($prob_res, MYSQLI_ASSOC) : [];

api_ok([
    'kpis'           => $kpis,
    'recent_tickets' => $recent_tickets,
    'weekly_chart'   => $weekly,
    'recent_activity' => [
        'diagnoses'  => $diagnoses,
        'quotations' => $quotations,
    ],
], 'Dashboard summary loaded.');
