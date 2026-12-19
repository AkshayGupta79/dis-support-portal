<?php
include('header.php');
require_perm('amc_plans', 'view');
require_once __DIR__ . '/../includes/activity_helper.php';
core_ensure_schema($con);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['assign_subscription'])) {
    verify_csrf();
    require_perm('amc_plans', 'create');
    $uid = (int)($_POST['user_id'] ?? 0);
    $plan_id = (int)($_POST['plan_id'] ?? 0);
    $valid_from = trim((string)($_POST['valid_from'] ?? date('Y-m-d')));
    $valid_till = trim((string)($_POST['valid_till'] ?? date('Y-m-d', strtotime('+365 days'))));
    $scope = trim((string)($_POST['product_scope'] ?? 'All Hardware'));

    if ($uid > 0 && $plan_id > 0) {
        $pq = $con->prepare("SELECT call_limit, product_scope FROM `amc_plans` WHERE id = ?");
        $pq->bind_param("i", $plan_id);
        $pq->execute();
        $plan = $pq->get_result()->fetch_assoc();
        $pq->close();
        if ($plan) {
            $calls = (int)$plan['call_limit'];
            if ($scope === '') $scope = (string)$plan['product_scope'];
            $ins = $con->prepare("INSERT INTO `user_amc_subscriptions` (user_id, plan_id, total_calls, used_calls, valid_from, valid_till, product_scope, status, assigned_by) VALUES (?, ?, ?, 0, ?, ?, ?, 'active', ?)");
            $ins->bind_param("iiisssi", $uid, $plan_id, $calls, $valid_from, $valid_till, $scope, $u_user_id);
            $ins->execute();
            $sub_id = (int)$con->insert_id;
            $ins->close();

            $u_upd = $con->prepare("UPDATE `user` SET amc = 'Yearly AMC' WHERE sno = ?");
            $u_upd->bind_param("i", $uid);
            $u_upd->execute();
            $u_upd->close();

            log_activity($con, 'Manager', $u_user_id, 'amc_subscription_assigned', 'user_amc_subscriptions', $sub_id, null, ['user_id' => $uid, 'plan_id' => $plan_id]);
        }
    }
    echo "<script>window.location.href='amc_plans.php?saved=1';</script>";
    exit;
}

$plans = [];
$pq = mysqli_query($con, "SELECT * FROM `amc_plans` WHERE status = 1 ORDER BY id DESC");
if ($pq) { while ($r = mysqli_fetch_assoc($pq)) $plans[] = $r; }

$users = [];
$uq = mysqli_query($con, "SELECT sno, fname, lname, company_name FROM `user` WHERE status != '0' ORDER BY fname ASC");
if ($uq) { while ($r = mysqli_fetch_assoc($uq)) $users[] = $r; }

$subs = [];
$sq = mysqli_query($con, "
    SELECT s.*, p.plan_name, p.price, u.fname, u.lname
    FROM `user_amc_subscriptions` s
    INNER JOIN `amc_plans` p ON p.id = s.plan_id
    INNER JOIN `user` u ON u.sno = s.user_id
    ORDER BY s.id DESC LIMIT 100
");
if ($sq) { while ($r = mysqli_fetch_assoc($sq)) $subs[] = $r; }
?>

<div class="main-content">
<div class="page-content">
<div class="container-fluid">
    <h4 class="mb-3 fw-bold">AMC Plans &amp; Client Subscriptions</h4>
    <?php if (!empty($_GET['saved'])): ?><div class="alert alert-success">Subscription assigned successfully.</div><?php endif; ?>
    <div class="row g-3">
        <?php if (has_perm('amc_plans', 'create')): ?>
        <div class="col-lg-4">
            <div class="card">
                <div class="card-header"><h5 class="card-title mb-0">Assign AMC to Client</h5></div>
                <div class="card-body">
                    <form method="POST">
                        <?php echo csrf_field(); ?>
                        <div class="mb-2">
                            <label class="form-label fs-12">Client</label>
                            <select name="user_id" class="form-select form-select-sm" required>
                                <option value="">-- Select Client --</option>
                                <?php foreach ($users as $u): ?>
                                    <option value="<?php echo (int)$u['sno']; ?>"><?php echo htmlspecialchars(trim($u['fname'] . ' ' . $u['lname']), ENT_QUOTES, 'UTF-8'); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="mb-2">
                            <label class="form-label fs-12">Plan</label>
                            <select name="plan_id" class="form-select form-select-sm" required>
                                <?php foreach ($plans as $p): ?>
                                    <option value="<?php echo (int)$p['id']; ?>"><?php echo htmlspecialchars($p['plan_name'] . ' — ₹' . $p['price'], ENT_QUOTES, 'UTF-8'); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="row g-2 mb-2">
                            <div class="col-6"><label class="form-label fs-12">From</label><input type="date" name="valid_from" class="form-control form-control-sm" value="<?php echo date('Y-m-d'); ?>"></div>
                            <div class="col-6"><label class="form-label fs-12">Till</label><input type="date" name="valid_till" class="form-control form-control-sm" value="<?php echo date('Y-m-d', strtotime('+365 days')); ?>"></div>
                        </div>
                        <div class="mb-3"><label class="form-label fs-12">Scope</label><input type="text" name="product_scope" class="form-control form-control-sm" value="All Hardware"></div>
                        <button type="submit" name="assign_subscription" class="btn btn-primary btn-sm w-100">Assign AMC</button>
                    </form>
                </div>
            </div>
        </div>
        <?php endif; ?>
        <div class="<?php echo has_perm('amc_plans', 'create') ? 'col-lg-8' : 'col-lg-12'; ?>">
            <div class="card">
                <div class="card-header"><h5 class="card-title mb-0">Client AMC Subscriptions</h5></div>
                <div class="card-body table-responsive">
                    <table class="table table-sm table-bordered fs-12">
                        <thead class="table-light"><tr><th>Client</th><th>Plan</th><th>Calls</th><th>Validity</th><th>Status</th></tr></thead>
                        <tbody>
                            <?php foreach ($subs as $s): ?>
                            <tr>
                                <td><?php echo htmlspecialchars(trim($s['fname'] . ' ' . $s['lname']), ENT_QUOTES, 'UTF-8'); ?></td>
                                <td><?php echo htmlspecialchars($s['plan_name'], ENT_QUOTES, 'UTF-8'); ?></td>
                                <td><?php echo (int)$s['used_calls'] . ' / ' . (int)$s['total_calls']; ?></td>
                                <td><?php echo htmlspecialchars($s['valid_from'] . ' → ' . $s['valid_till'], ENT_QUOTES, 'UTF-8'); ?></td>
                                <td><span class="badge bg-success"><?php echo htmlspecialchars($s['status'], ENT_QUOTES, 'UTF-8'); ?></span></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>
</div>
</div>
<?php include('footer.php'); ?>
