<?php
include('header.php');
require_once __DIR__ . '/../includes/rbac_helper.php';
require_once __DIR__ . '/../includes/activity_helper.php';
core_ensure_schema($con);

$admin_id = (int)($u_user_id ?? 1);

// SAVE AMC PLAN
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_plan'])) {
    verify_csrf();
    $pid = (int)($_POST['plan_id'] ?? 0);
    $pname = trim((string)($_POST['plan_name'] ?? ''));
    $price = (float)($_POST['price'] ?? 0);
    $days = max(1, (int)($_POST['duration_days'] ?? 365));
    $calls = max(1, (int)($_POST['call_limit'] ?? 4));
    $scope = trim((string)($_POST['product_scope'] ?? 'All Hardware'));
    $desc = trim((string)($_POST['description'] ?? ''));
    $status = isset($_POST['status']) ? (int)$_POST['status'] : 1;

    if ($pname !== '') {
        if ($pid === 0) {
            $st = $con->prepare("INSERT INTO `amc_plans` (plan_name, price, duration_days, call_limit, product_scope, description, status) VALUES (?, ?, ?, ?, ?, ?, ?)");
            $st->bind_param("sdiissi", $pname, $price, $days, $calls, $scope, $desc, $status);
            $st->execute();
            $pid = (int)$con->insert_id;
            $st->close();
            log_activity($con, 'Admin', $admin_id, 'amc_plan_created', 'amc_plans', $pid, null, ['plan_name' => $pname, 'price' => $price, 'call_limit' => $calls]);
        } else {
            $st = $con->prepare("UPDATE `amc_plans` SET plan_name=?, price=?, duration_days=?, call_limit=?, product_scope=?, description=?, status=? WHERE id=?");
            $st->bind_param("sdiissii", $pname, $price, $days, $calls, $scope, $desc, $status, $pid);
            $st->execute();
            $st->close();
            log_activity($con, 'Admin', $admin_id, 'amc_plan_updated', 'amc_plans', $pid, null, ['plan_name' => $pname, 'price' => $price, 'call_limit' => $calls]);
        }
    }
    echo "<script>window.location.href='amc_plans.php?saved=plan';</script>";
    exit;
}

// ASSIGN / RENEW USER AMC SUBSCRIPTION
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['assign_subscription'])) {
    verify_csrf();
    $uid = (int)($_POST['user_id'] ?? 0);
    $plan_id = (int)($_POST['plan_id'] ?? 0);
    $custom_calls = (int)($_POST['total_calls'] ?? 0);
    $valid_from = trim((string)($_POST['valid_from'] ?? date('Y-m-d')));
    $valid_till = trim((string)($_POST['valid_till'] ?? date('Y-m-d', strtotime('+365 days'))));
    $scope = trim((string)($_POST['product_scope'] ?? 'All Hardware'));

    if ($uid > 0 && $plan_id > 0) {
        $pq = $con->prepare("SELECT call_limit, duration_days, product_scope FROM `amc_plans` WHERE id = ?");
        $pq->bind_param("i", $plan_id);
        $pq->execute();
        $plan = $pq->get_result()->fetch_assoc();
        $pq->close();

        if ($plan) {
            $total_calls = $custom_calls > 0 ? $custom_calls : (int)$plan['call_limit'];
            if ($scope === '') $scope = (string)$plan['product_scope'];

            $ins = $con->prepare("INSERT INTO `user_amc_subscriptions` (user_id, plan_id, total_calls, used_calls, valid_from, valid_till, product_scope, status, assigned_by) VALUES (?, ?, ?, 0, ?, ?, ?, 'active', ?)");
            $ins->bind_param("iiisssi", $uid, $plan_id, $total_calls, $valid_from, $valid_till, $scope, $admin_id);
            $ins->execute();
            $sub_id = (int)$con->insert_id;
            $ins->close();

            $u_upd = $con->prepare("UPDATE `user` SET amc = 'Yearly AMC' WHERE sno = ?");
            $u_upd->bind_param("i", $uid);
            $u_upd->execute();
            $u_upd->close();

            log_activity($con, 'Admin', $admin_id, 'amc_subscription_assigned', 'user_amc_subscriptions', $sub_id, null, ['user_id' => $uid, 'plan_id' => $plan_id, 'total_calls' => $total_calls]);
        }
    }
    echo "<script>window.location.href='amc_plans.php?saved=sub';</script>";
    exit;
}

$plans = [];
$pq = mysqli_query($con, "SELECT * FROM `amc_plans` ORDER BY id DESC");
if ($pq) { while ($r = mysqli_fetch_assoc($pq)) $plans[] = $r; }

$users = [];
$uq = mysqli_query($con, "SELECT sno, fname, lname, company_name, email FROM `user` WHERE status != '0' ORDER BY fname ASC");
if ($uq) { while ($r = mysqli_fetch_assoc($uq)) $users[] = $r; }

$subs = [];
$sq = mysqli_query($con, "
    SELECT s.*, p.plan_name, p.price, u.fname, u.lname, u.company_name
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

    <div class="d-flex justify-content-between align-items-center mb-3">
        <div>
            <h4 class="mb-1 fw-bold">Configurable AMC Engine &amp; Subscriptions</h4>
            <p class="text-muted mb-0 fs-13">Configure AMC call-limit plans (e.g., ₹4,000/4 calls, ₹10,000/10 calls, or custom) and assign/renew client subscriptions.</p>
        </div>
    </div>

    <?php if (!empty($_GET['saved'])): ?>
        <div class="alert alert-success alert-dismissible fade show">AMC configuration saved successfully.<button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>
    <?php endif; ?>

    <div class="row g-3">
        <!-- Create Plan -->
        <div class="col-lg-5">
            <div class="card mb-3">
                <div class="card-header"><h5 class="card-title mb-0">Create / Configure AMC Plan</h5></div>
                <div class="card-body">
                    <form method="POST">
                        <?php echo csrf_field(); ?>
                        <input type="hidden" name="plan_id" value="0">
                        <div class="mb-2">
                            <label class="form-label fs-12">Plan Name</label>
                            <input type="text" name="plan_name" class="form-control" required placeholder="e.g. Gold AMC (10 Calls/Yr)">
                        </div>
                        <div class="row g-2 mb-2">
                            <div class="col-4">
                                <label class="form-label fs-12">Price (₹)</label>
                                <input type="number" step="0.01" name="price" class="form-control" required value="4000">
                            </div>
                            <div class="col-4">
                                <label class="form-label fs-12">Call Limit</label>
                                <input type="number" name="call_limit" class="form-control" required value="4" min="1">
                            </div>
                            <div class="col-4">
                                <label class="form-label fs-12">Days</label>
                                <input type="number" name="duration_days" class="form-control" required value="365" min="1">
                            </div>
                        </div>
                        <div class="mb-2">
                            <label class="form-label fs-12">Product Scope</label>
                            <input type="text" name="product_scope" class="form-control" value="All Hardware">
                        </div>
                        <div class="mb-3">
                            <label class="form-label fs-12">Description</label>
                            <textarea name="description" class="form-control" rows="2"></textarea>
                        </div>
                        <button type="submit" name="save_plan" class="btn btn-primary w-100">Save AMC Plan</button>
                    </form>
                </div>
            </div>

            <!-- Assign Subscription -->
            <div class="card">
                <div class="card-header"><h5 class="card-title mb-0">Assign / Renew Client AMC</h5></div>
                <div class="card-body">
                    <form method="POST">
                        <?php echo csrf_field(); ?>
                        <div class="mb-2">
                            <label class="form-label fs-12">Client / User</label>
                            <select name="user_id" class="form-select" required>
                                <option value="">-- Select Client --</option>
                                <?php foreach ($users as $u): ?>
                                    <option value="<?php echo (int)$u['sno']; ?>">
                                        <?php echo htmlspecialchars(trim($u['fname'] . ' ' . $u['lname']) . ($u['company_name'] ? ' [' . $u['company_name'] . ']' : ''), ENT_QUOTES, 'UTF-8'); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="mb-2">
                            <label class="form-label fs-12">AMC Plan</label>
                            <select name="plan_id" class="form-select" required>
                                <?php foreach ($plans as $p): ?>
                                    <option value="<?php echo (int)$p['id']; ?>">
                                        <?php echo htmlspecialchars($p['plan_name'] . ' — ₹' . number_format((float)$p['price'], 0) . ' (' . $p['call_limit'] . ' calls)', ENT_QUOTES, 'UTF-8'); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="row g-2 mb-2">
                            <div class="col-4">
                                <label class="form-label fs-12">Custom Calls (opt)</label>
                                <input type="number" name="total_calls" class="form-control" placeholder="Plan default">
                            </div>
                            <div class="col-4">
                                <label class="form-label fs-12">Valid From</label>
                                <input type="date" name="valid_from" class="form-control" value="<?php echo date('Y-m-d'); ?>" required>
                            </div>
                            <div class="col-4">
                                <label class="form-label fs-12">Valid Till</label>
                                <input type="date" name="valid_till" class="form-control" value="<?php echo date('Y-m-d', strtotime('+365 days')); ?>" required>
                            </div>
                        </div>
                        <div class="mb-3">
                            <label class="form-label fs-12">Covered Scope</label>
                            <input type="text" name="product_scope" class="form-control" value="All Hardware">
                        </div>
                        <button type="submit" name="assign_subscription" class="btn btn-success w-100">Assign / Renew AMC</button>
                    </form>
                </div>
            </div>
        </div>

        <!-- Plans & Subscriptions Lists -->
        <div class="col-lg-7">
            <div class="card mb-3">
                <div class="card-header"><h5 class="card-title mb-0">Configured AMC Plans</h5></div>
                <div class="card-body table-responsive">
                    <table class="table table-sm table-bordered align-middle fs-12">
                        <thead class="table-light">
                            <tr><th>Plan</th><th>Price</th><th>Calls</th><th>Days</th><th>Scope</th></tr>
                        </thead>
                        <tbody>
                            <?php foreach ($plans as $p): ?>
                            <tr>
                                <td class="fw-semibold"><?php echo htmlspecialchars($p['plan_name'], ENT_QUOTES, 'UTF-8'); ?></td>
                                <td>₹<?php echo number_format((float)$p['price'], 2); ?></td>
                                <td><span class="badge bg-primary-subtle text-primary"><?php echo (int)$p['call_limit']; ?> Calls</span></td>
                                <td><?php echo (int)$p['duration_days']; ?>d</td>
                                <td><?php echo htmlspecialchars($p['product_scope'], ENT_QUOTES, 'UTF-8'); ?></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>

            <div class="card">
                <div class="card-header"><h5 class="card-title mb-0">Active &amp; Recent Subscriptions</h5></div>
                <div class="card-body table-responsive">
                    <table class="table table-sm table-bordered align-middle fs-12">
                        <thead class="table-light">
                            <tr><th>Client</th><th>Plan</th><th>Calls Used</th><th>Validity</th><th>Status</th></tr>
                        </thead>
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
