<?php
/**
 * GET /api/v1/manager/rewards.php
 * Returns manager performance KPIs, reward points, and milestone history.
 */
declare(strict_types=1);

require_once __DIR__ . '/../_core/bootstrap.php';

api_require_method('GET');
$actor = api_require_auth($con, ['manager', 'admin']);
$uid = (int)$actor['user_id'];
if ($actor['role'] === 'admin' && api_int('manager_id', 0) > 0) {
    $uid = api_int('manager_id', 0);
}

$st = $con->prepare("
    SELECT COUNT(*) AS completed_calls,
           SUM(CASE WHEN triage_status = 'online_solved' THEN 1 ELSE 0 END) AS online_solved,
           ROUND(AVG(NULLIF(csat_rating, 0)), 2) AS csat_avg,
           COUNT(NULLIF(csat_rating, 0)) AS csat_count
    FROM `ticket`
    WHERE (assigned_id = ? OR engineer_id = ?) AND status = 2
");
$completed_calls = 0;
$online_solved = 0;
$csat_avg = 0.0;
$csat_count = 0;
if ($st) {
    $st->bind_param('ii', $uid, $uid);
    $st->execute();
    $row = $st->get_result()->fetch_assoc();
    $st->close();
    $completed_calls = (int)($row['completed_calls'] ?? 0);
    $online_solved = (int)($row['online_solved'] ?? 0);
    $csat_avg = (float)($row['csat_avg'] ?? 0.0);
    $csat_count = (int)($row['csat_count'] ?? 0);
}

$online_solve_pct = $completed_calls > 0 ? round(($online_solved / $completed_calls) * 100, 1) : 0.0;

$total_points = 0;
$ps = $con->prepare("SELECT COALESCE(SUM(points), 0) AS total_points FROM `manager_rewards_log` WHERE manager_id = ? AND status = 'approved'");
if ($ps) {
    $ps->bind_param('i', $uid);
    $ps->execute();
    $total_points = (int)($ps->get_result()->fetch_assoc()['total_points'] ?? 0);
    $ps->close();
}

$history = [];
$hs = $con->prepare("SELECT id, ticket_id, event_type, points, description, status, created_at FROM `manager_rewards_log` WHERE manager_id = ? ORDER BY id DESC LIMIT 50");
if ($hs) {
    $hs->bind_param('i', $uid);
    $hs->execute();
    $history = $hs->get_result()->fetch_all(MYSQLI_ASSOC);
    $hs->close();
    foreach ($history as &$h) {
        $h['id'] = (int)$h['id'];
        $h['points'] = (int)$h['points'];
    }
}

api_ok([
    'completed_calls'  => $completed_calls,
    'online_solved'    => $online_solved,
    'online_solve_pct' => $online_solve_pct,
    'csat_avg'         => $csat_avg,
    'csat_count'       => $csat_count,
    'reward_points'    => $total_points,
    'milestones'       => $history,
], 'Manager rewards loaded.');
