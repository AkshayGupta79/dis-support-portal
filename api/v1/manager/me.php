<?php
/**
 * GET /api/v1/manager/me.php
 * Returns authenticated manager profile, effective_permissions, perm_version, and quick rewards summary.
 */
declare(strict_types=1);

require_once __DIR__ . '/../_core/bootstrap.php';

api_require_method('GET');
$actor = api_require_auth($con, ['manager', 'admin']);
$uid = (int)$actor['user_id'];

$profile = $actor['profile'];
if (isset($profile['profile_image'])) {
    $profile['profile_image_url'] = api_img_url($profile['profile_image']);
}

$completed_calls = 0;
$online_solved = 0;
$reward_points = 0;
$csat_avg = 0.0;

if ($actor['role'] === 'manager') {
    $st = $con->prepare("
        SELECT COUNT(*) AS completed_calls,
               SUM(CASE WHEN triage_status = 'online_solved' THEN 1 ELSE 0 END) AS online_solved,
               ROUND(AVG(NULLIF(csat_rating, 0)), 2) AS csat_avg
        FROM `ticket`
        WHERE (assigned_id = ? OR engineer_id = ?) AND status = 2
    ");
    if ($st) {
        $st->bind_param('ii', $uid, $uid);
        $st->execute();
        $row = $st->get_result()->fetch_assoc();
        $st->close();
        $completed_calls = (int)($row['completed_calls'] ?? 0);
        $online_solved = (int)($row['online_solved'] ?? 0);
        $csat_avg = (float)($row['csat_avg'] ?? 0.0);
    }

    $rs = $con->prepare("SELECT COALESCE(SUM(points), 0) AS total_points FROM `manager_rewards_log` WHERE manager_id = ? AND status = 'approved'");
    if ($rs) {
        $rs->bind_param('i', $uid);
        $rs->execute();
        $reward_points = (int)($rs->get_result()->fetch_assoc()['total_points'] ?? 0);
        $rs->close();
    }
}

$online_solve_pct = $completed_calls > 0 ? round(($online_solved / $completed_calls) * 100, 1) : 0.0;

api_ok([
    'role'                  => $actor['role'],
    'user_id'               => $uid,
    'profile'               => $profile,
    'permissions'           => $actor['permissions'],
    'effective_permissions' => $actor['effective_permissions'] ?? [],
    'perm_version'          => (int)($actor['perm_version'] ?? 1),
    'rewards_summary'       => [
        'completed_calls'  => $completed_calls,
        'online_solved'    => $online_solved,
        'online_solve_pct' => $online_solve_pct,
        'csat_avg'         => $csat_avg,
        'reward_points'    => $reward_points,
    ],
], 'Manager profile loaded.');
