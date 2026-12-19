<?php
include('header.php');
require_once __DIR__ . '/../includes/core_schema_helper.php';
core_ensure_schema($con);

// Performance metrics for logged-in manager
$stats_q = $con->prepare("
    SELECT
        COUNT(*) AS total_assigned,
        SUM(CASE WHEN status = '2' THEN 1 ELSE 0 END) AS completed_calls,
        SUM(CASE WHEN triage_status = 'online_solved' THEN 1 ELSE 0 END) AS online_solved,
        AVG(CASE WHEN csat_rating IS NOT NULL AND csat_rating > 0 THEN csat_rating ELSE NULL END) AS avg_csat
    FROM `ticket`
    WHERE assigned_id = ? OR engineer_id = ?
");
$stats_q->bind_param("ii", $u_user_id, $u_user_id);
$stats_q->execute();
$perf = $stats_q->get_result()->fetch_assoc() ?: ['total_assigned' => 0, 'completed_calls' => 0, 'online_solved' => 0, 'avg_csat' => 0];
$stats_q->close();

$total_assigned = (int)($perf['total_assigned'] ?? 0);
$completed_calls = (int)($perf['completed_calls'] ?? 0);
$online_solved = (int)($perf['online_solved'] ?? 0);
$online_rate = $completed_calls > 0 ? round(($online_solved / $completed_calls) * 100, 1) : 0.0;
$avg_csat = $perf['avg_csat'] !== null ? round((float)$perf['avg_csat'], 2) : 0.0;

$pts_q = $con->prepare("SELECT COALESCE(SUM(points), 0) AS total_pts FROM `manager_rewards_log` WHERE manager_id = ?");
$pts_q->bind_param("i", $u_user_id);
$pts_q->execute();
$total_points = (int)($pts_q->get_result()->fetch_assoc()['total_pts'] ?? 0);
$pts_q->close();

$logs = [];
$lq = $con->prepare("SELECT * FROM `manager_rewards_log` WHERE manager_id = ? ORDER BY id DESC LIMIT 100");
$lq->bind_param("i", $u_user_id);
$lq->execute();
$lr = $lq->get_result();
while ($r = $lr->fetch_assoc()) $logs[] = $r;
$lq->close();
?>

<div class="main-content">
<div class="page-content">
<div class="container-fluid">

    <div class="d-flex justify-content-between align-items-center mb-3">
        <div>
            <h4 class="mb-1 fw-bold">My Performance &amp; Rewards</h4>
            <p class="text-muted mb-0 fs-13">Your live service metrics, online-solve rate, CSAT score, and earned reward points.</p>
        </div>
        <span class="badge bg-warning-subtle text-warning fs-14 py-2 px-3"><i class="ri-award-line me-1"></i> <?php echo $total_points; ?> Points</span>
    </div>

    <div class="row g-3 mb-4">
        <div class="col-md-3">
            <div class="card card-animate mb-0"><div class="card-body">
                <p class="text-uppercase fw-medium text-muted fs-12 mb-1">Completed Calls</p>
                <h4 class="fw-bold mb-0"><?php echo $completed_calls; ?> <small class="text-muted fs-12">/ <?php echo $total_assigned; ?></small></h4>
            </div></div>
        </div>
        <div class="col-md-3">
            <div class="card card-animate mb-0"><div class="card-body">
                <p class="text-uppercase fw-medium text-muted fs-12 mb-1">Online Solve Rate</p>
                <h4 class="fw-bold text-primary mb-0"><?php echo $online_rate; ?>%</h4>
            </div></div>
        </div>
        <div class="col-md-3">
            <div class="card card-animate mb-0"><div class="card-body">
                <p class="text-uppercase fw-medium text-muted fs-12 mb-1">CSAT Average</p>
                <h4 class="fw-bold text-success mb-0"><?php echo $avg_csat > 0 ? $avg_csat . ' / 5' : 'N/A'; ?></h4>
            </div></div>
        </div>
        <div class="col-md-3">
            <div class="card card-animate mb-0"><div class="card-body">
                <p class="text-uppercase fw-medium text-muted fs-12 mb-1">Earned Reward Points</p>
                <h4 class="fw-bold text-warning mb-0"><?php echo $total_points; ?></h4>
            </div></div>
        </div>
    </div>

    <div class="card">
        <div class="card-header"><h5 class="card-title mb-0">Reward &amp; Milestone History</h5></div>
        <div class="card-body table-responsive">
            <table class="table table-sm table-bordered align-middle fs-12">
                <thead class="table-light"><tr><th>#</th><th>Date</th><th>Ticket</th><th>Event</th><th>Points</th><th>Notes</th></tr></thead>
                <tbody>
                    <?php if (empty($logs)): ?>
                        <tr><td colspan="6" class="text-center text-muted py-3">No reward events recorded yet. Resolve calls or submit diagnoses to earn points!</td></tr>
                    <?php else: foreach ($logs as $l): ?>
                        <tr>
                            <td><?php echo (int)$l['id']; ?></td>
                            <td><?php echo htmlspecialchars($l['created_at'], ENT_QUOTES, 'UTF-8'); ?></td>
                            <td><?php echo htmlspecialchars($l['ticket_id'], ENT_QUOTES, 'UTF-8'); ?></td>
                            <td><span class="badge bg-info-subtle text-info"><?php echo htmlspecialchars($l['event_type'], ENT_QUOTES, 'UTF-8'); ?></span></td>
                            <td class="fw-bold text-success">+<?php echo (int)$l['points']; ?></td>
                            <td><?php echo htmlspecialchars($l['notes'] ?? '', ENT_QUOTES, 'UTF-8'); ?></td>
                        </tr>
                    <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>
    </div>

</div>
</div>
</div>

<?php include('footer.php'); ?>
