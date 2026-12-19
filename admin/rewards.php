<?php
include('header.php');
require_once __DIR__ . '/../includes/rbac_helper.php';
require_once __DIR__ . '/../includes/activity_helper.php';
core_ensure_schema($con);

$admin_id = (int)($u_user_id ?? 1);

// SAVE CONFIGURABLE REWARD RULES
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_reward_rules'])) {
    verify_csrf();
    $rules = [
        'reward_online_solve' => (string)max(0, (int)($_POST['reward_online_solve'] ?? 15)),
        'reward_diagnosis'    => (string)max(0, (int)($_POST['reward_diagnosis'] ?? 10)),
        'reward_csat_5'       => (string)max(0, (int)($_POST['reward_csat_5'] ?? 20)),
    ];
    $st = $con->prepare("INSERT INTO `gateway_settings` (setting_key, setting_value) VALUES (?, ?) ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)");
    foreach ($rules as $k => $v) {
        $st->bind_param("ss", $k, $v);
        $st->execute();
    }
    $st->close();
    log_activity($con, 'Admin', $admin_id, 'reward_rules_updated', 'gateway_settings', 0, null, $rules);
    echo "<script>window.location.href='rewards.php?saved=rules';</script>";
    exit;
}

// AWARD MANUAL BONUS OR APPROVE / REJECT REWARD LOG
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_bonus_points'])) {
    verify_csrf();
    $mid = (int)($_POST['manager_id'] ?? 0);
    $pts = (int)($_POST['points'] ?? 0);
    $notes = trim((string)($_POST['notes'] ?? 'Admin Bonus'));
    if ($mid > 0 && $pts !== 0) {
        $st = $con->prepare("INSERT INTO `manager_rewards_log` (manager_id, ticket_id, event_type, points, status, notes) VALUES (?, '', 'admin_bonus', ?, 'approved', ?)");
        $st->bind_param("iis", $mid, $pts, $notes);
        $st->execute();
        $rid = (int)$con->insert_id;
        $st->close();
        log_activity($con, 'Admin', $admin_id, 'reward_bonus_granted', 'manager_rewards_log', $rid, null, ['manager_id' => $mid, 'points' => $pts]);
    }
    echo "<script>window.location.href='rewards.php?saved=bonus';</script>";
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['reward_action'])) {
    verify_csrf();
    $rid = (int)($_POST['reward_id'] ?? 0);
    $act = ($_POST['reward_action'] ?? '') === 'approved' ? 'approved' : 'rejected';
    if ($rid > 0) {
        $st = $con->prepare("UPDATE `manager_rewards_log` SET status=? WHERE id=?");
        $st->bind_param("si", $act, $rid);
        $st->execute();
        $st->close();
        log_activity($con, 'Admin', $admin_id, 'reward_' . $act, 'manager_rewards_log', $rid);
    }
    echo "<script>window.location.href='rewards.php?saved=status';</script>";
    exit;
}

$rules = ['reward_online_solve' => '15', 'reward_diagnosis' => '10', 'reward_csat_5' => '20'];
$rq = mysqli_query($con, "SELECT setting_key, setting_value FROM `gateway_settings` WHERE setting_key LIKE 'reward_%'");
if ($rq) { while ($r = mysqli_fetch_assoc($rq)) $rules[$r['setting_key']] = $r['setting_value']; }

// Employee Analytics (batched query — zero N+1)
$employees = [];
$eq = mysqli_query($con, "
    SELECT m.sno, m.fname, m.lname, m.email,
           COUNT(DISTINCT t.sno) AS total_tickets,
           SUM(CASE WHEN t.status = '2' THEN 1 ELSE 0 END) AS completed_calls,
           SUM(CASE WHEN t.triage_status = 'online_solved' THEN 1 ELSE 0 END) AS online_solved,
           SUM(CASE WHEN t.status = '2' AND (t.closed_at IS NULL OR TIMESTAMPDIFF(HOUR, t.date, t.closed_at) <= 48) THEN 1 ELSE 0 END) AS sla_met,
           AVG(CASE WHEN t.csat_rating > 0 THEN t.csat_rating ELSE NULL END) AS avg_csat
    FROM `manager` m
    LEFT JOIN `ticket` t ON t.assigned_id = m.sno OR t.engineer_id = m.sno
    WHERE m.status != '0'
    GROUP BY m.sno
    ORDER BY completed_calls DESC, m.fname ASC
");
if ($eq) { while ($r = mysqli_fetch_assoc($eq)) $employees[$r['sno']] = $r; }

$pts_map = [];
$pq = mysqli_query($con, "SELECT manager_id, COALESCE(SUM(CASE WHEN status='approved' THEN points ELSE 0 END),0) AS approved_pts FROM `manager_rewards_log` GROUP BY manager_id");
if ($pq) { while ($r = mysqli_fetch_assoc($pq)) $pts_map[(int)$r['manager_id']] = (int)$r['approved_pts']; }

$reward_logs = [];
$rlq = mysqli_query($con, "SELECT l.*, m.fname, m.lname FROM `manager_rewards_log` l LEFT JOIN `manager` m ON m.sno = l.manager_id ORDER BY l.id DESC LIMIT 100");
if ($rlq) { while ($r = mysqli_fetch_assoc($rlq)) $reward_logs[] = $r; }
?>

<div class="main-content">
<div class="page-content">
<div class="container-fluid">

    <h4 class="mb-3 fw-bold">Employee Analytics &amp; Rewards System</h4>
    <?php if (!empty($_GET['saved'])): ?><div class="alert alert-success">Saved successfully.</div><?php endif; ?>

    <div class="row g-3 mb-3">
        <div class="col-lg-5">
            <div class="card h-100">
                <div class="card-header"><h5 class="card-title mb-0">Configurable Reward Rules</h5></div>
                <div class="card-body">
                    <form method="POST" class="row g-2">
                        <?php echo csrf_field(); ?>
                        <div class="col-4">
                            <label class="form-label fs-11">Online Solve Pts</label>
                            <input type="number" name="reward_online_solve" class="form-control form-control-sm" value="<?php echo htmlspecialchars($rules['reward_online_solve'], ENT_QUOTES, 'UTF-8'); ?>">
                        </div>
                        <div class="col-4">
                            <label class="form-label fs-11">Diagnosis Pts</label>
                            <input type="number" name="reward_diagnosis" class="form-control form-control-sm" value="<?php echo htmlspecialchars($rules['reward_diagnosis'], ENT_QUOTES, 'UTF-8'); ?>">
                        </div>
                        <div class="col-4">
                            <label class="form-label fs-11">5-Star CSAT Pts</label>
                            <input type="number" name="reward_csat_5" class="form-control form-control-sm" value="<?php echo htmlspecialchars($rules['reward_csat_5'], ENT_QUOTES, 'UTF-8'); ?>">
                        </div>
                        <div class="col-12 mt-2"><button type="submit" name="save_reward_rules" class="btn btn-sm btn-primary w-100">Save Reward Rules</button></div>
                    </form>
                </div>
            </div>
        </div>
        <div class="col-lg-7">
            <div class="card h-100">
                <div class="card-header"><h5 class="card-title mb-0">Grant / Adjust Employee Bonus Points</h5></div>
                <div class="card-body">
                    <form method="POST" class="row g-2 align-items-end">
                        <?php echo csrf_field(); ?>
                        <div class="col-md-4">
                            <label class="form-label fs-11">Manager / Employee</label>
                            <select name="manager_id" class="form-select form-select-sm" required>
                                <?php foreach ($employees as $mid => $emp): ?>
                                    <option value="<?php echo (int)$mid; ?>"><?php echo htmlspecialchars(trim($emp['fname'] . ' ' . $emp['lname']), ENT_QUOTES, 'UTF-8'); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label fs-11">Points (+/-)</label>
                            <input type="number" name="points" class="form-control form-control-sm" value="25" required>
                        </div>
                        <div class="col-md-3">
                            <label class="form-label fs-11">Reason / Notes</label>
                            <input type="text" name="notes" class="form-control form-control-sm" placeholder="Performance bonus">
                        </div>
                        <div class="col-md-2"><button type="submit" name="add_bonus_points" class="btn btn-sm btn-success w-100">Grant</button></div>
                    </form>
                </div>
            </div>
        </div>
    </div>

    <div class="card mb-3">
        <div class="card-header"><h5 class="card-title mb-0">Employee Performance Scorecard</h5></div>
        <div class="card-body table-responsive">
            <table class="table table-sm table-bordered align-middle fs-12">
                <thead class="table-light">
                    <tr><th>Employee</th><th>Completed / Total</th><th>Online Solve %</th><th>SLA Compliance %</th><th>CSAT Avg</th><th>Approved Points</th></tr>
                </thead>
                <tbody>
                    <?php foreach ($employees as $mid => $emp):
                        $comp = (int)$emp['completed_calls'];
                        $onl = $comp > 0 ? round(((int)$emp['online_solved'] / $comp) * 100, 1) : 0;
                        $sla = $comp > 0 ? round(((int)$emp['sla_met'] / $comp) * 100, 1) : 100;
                        $csat = $emp['avg_csat'] !== null ? round((float)$emp['avg_csat'], 2) . ' / 5' : 'N/A';
                    ?>
                    <tr>
                        <td class="fw-semibold"><?php echo htmlspecialchars(trim($emp['fname'] . ' ' . $emp['lname']), ENT_QUOTES, 'UTF-8'); ?></td>
                        <td><?php echo $comp . ' / ' . (int)$emp['total_tickets']; ?></td>
                        <td><?php echo $onl; ?>%</td>
                        <td><?php echo $sla; ?>%</td>
                        <td><?php echo $csat; ?></td>
                        <td><span class="badge bg-warning-subtle text-warning fw-bold"><?php echo $pts_map[(int)$mid] ?? 0; ?> pts</span></td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

    <div class="card">
        <div class="card-header"><h5 class="card-title mb-0">Reward Points Approval Queue</h5></div>
        <div class="card-body table-responsive">
            <table class="table table-sm table-bordered align-middle fs-12">
                <thead class="table-light"><tr><th>#</th><th>Employee</th><th>Event</th><th>Ticket</th><th>Points</th><th>Status</th><th>Action</th></tr></thead>
                <tbody>
                    <?php foreach ($reward_logs as $rl): ?>
                    <tr>
                        <td><?php echo (int)$rl['id']; ?></td>
                        <td><?php echo htmlspecialchars(trim(($rl['fname'] ?? '') . ' ' . ($rl['lname'] ?? '')), ENT_QUOTES, 'UTF-8'); ?></td>
                        <td><?php echo htmlspecialchars($rl['event_type'], ENT_QUOTES, 'UTF-8'); ?></td>
                        <td><?php echo htmlspecialchars($rl['ticket_id'], ENT_QUOTES, 'UTF-8'); ?></td>
                        <td class="fw-bold"><?php echo (int)$rl['points']; ?></td>
                        <td><span class="badge bg-info-subtle text-info"><?php echo htmlspecialchars($rl['status'] ?? 'approved', ENT_QUOTES, 'UTF-8'); ?></span></td>
                        <td>
                            <form method="POST" class="d-inline">
                                <?php echo csrf_field(); ?>
                                <input type="hidden" name="reward_id" value="<?php echo (int)$rl['id']; ?>">
                                <button type="submit" name="reward_action" value="approved" class="btn btn-xs btn-success py-0 px-1 fs-11">Approve</button>
                                <button type="submit" name="reward_action" value="rejected" class="btn btn-xs btn-danger py-0 px-1 fs-11">Reject</button>
                            </form>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

</div>
</div>
</div>

<?php include('footer.php'); ?>
