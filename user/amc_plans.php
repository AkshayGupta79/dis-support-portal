<?php
include('header.php');
require_once __DIR__ . '/../includes/activity_helper.php';
require_once __DIR__ . '/../includes/mailer_helper.php';
require_once __DIR__ . '/../includes/whatsapp_helper.php';
core_ensure_schema($con);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['purchase_amc'])) {
    if (!user_verify_csrf($_POST['csrf_token'] ?? '')) {
        die("<script>alert('Invalid security token.');window.location.href='amc_plans.php';</script>");
    }
    $plan_id = (int)($_POST['plan_id'] ?? 0);
    $pq = $con->prepare("SELECT * FROM `amc_plans` WHERE id = ? AND status = 1 LIMIT 1");
    $pq->bind_param("i", $plan_id);
    $pq->execute();
    $plan = $pq->get_result()->fetch_assoc();
    $pq->close();

    if ($plan) {
        $calls = (int)$plan['call_limit'];
        $days = max(1, (int)$plan['duration_days']);
        $price = (float)$plan['price'];
        $scope = (string)$plan['product_scope'];
        $v_from = date('Y-m-d');
        $v_till = date('Y-m-d', strtotime("+{$days} days"));
        $txn_id = 'AMC-' . date('YmdHis') . '-' . strtoupper(bin2hex(random_bytes(3)));

        mysqli_begin_transaction($con);
        try {
            $ins = $con->prepare("INSERT INTO `user_amc_subscriptions` (user_id, plan_id, total_calls, used_calls, valid_from, valid_till, product_scope, status, assigned_by) VALUES (?, ?, ?, 0, ?, ?, ?, 'active', ?)");
            $ins->bind_param("iiisssi", $u_user_id, $plan_id, $calls, $v_from, $v_till, $scope, $u_user_id);
            $ins->execute();
            $sub_id = (int)$con->insert_id;
            $ins->close();

            $pt = $con->prepare("INSERT INTO `payment_transactions` (reference_type, reference_id, user_id, gateway, gateway_txn_id, amount, status) VALUES ('amc', ?, ?, 'online', ?, ?, 'success')");
            $ref_str = (string)$sub_id;
            $pt->bind_param("sisd", $ref_str, $u_user_id, $txn_id, $price);
            $pt->execute();
            $pt->close();

            $uu = $con->prepare("UPDATE `user` SET amc = 'Yearly AMC' WHERE sno = ?");
            $uu->bind_param("i", $u_user_id);
            $uu->execute();
            $uu->close();

            mysqli_commit($con);
            log_activity($con, 'User', $u_user_id, 'amc_purchased', 'user_amc_subscriptions', $sub_id, null, ['plan_id' => $plan_id, 'amount' => $price, 'txn_id' => $txn_id]);
            if (!empty($useremail)) {
                send_custom_notification_email($useremail, "[DIS-Ticket] AMC Plan Activated ({$plan['plan_name']})", "<p>Your AMC plan <strong>" . htmlspecialchars($plan['plan_name'], ENT_QUOTES, 'UTF-8') . "</strong> ({$calls} calls, valid until {$v_till}) is now active. Ref: {$txn_id}</p>");
            }
            if (!empty($u_mobile)) {
                send_whatsapp_notification($con, $u_mobile, "DIS-Ticket: Your AMC Plan ({$plan['plan_name']}) with {$calls} calls is active until {$v_till}.", 'amc_purchased');
            }
        } catch (Throwable $e) {
            mysqli_rollback($con);
        }
    }
    echo "<script>window.location.href='amc_plans.php?purchased=1';</script>";
    exit;
}

$plans = [];
$pq = mysqli_query($con, "SELECT * FROM `amc_plans` WHERE status = 1 ORDER BY price ASC");
if ($pq) { while ($r = mysqli_fetch_assoc($pq)) $plans[] = $r; }

$my_subs = [];
$sq = $con->prepare("
    SELECT s.*, p.plan_name, p.price
    FROM `user_amc_subscriptions` s
    INNER JOIN `amc_plans` p ON p.id = s.plan_id
    LEFT JOIN `user` u ON u.sno = s.user_id
    LEFT JOIN `user` me ON me.sno = ?
    WHERE s.user_id = ? OR (me.company_group_id IS NOT NULL AND u.company_group_id = me.company_group_id)
    ORDER BY s.id DESC
");
$sq->bind_param("ii", $u_user_id, $u_user_id);
$sq->execute();
$my_subs = $sq->get_result()->fetch_all(MYSQLI_ASSOC);
$sq->close();
?>

<div class="main-content">
<div class="page-content">
<div class="container-fluid">
    <h4 class="mb-3 fw-bold">AMC Plans &amp; Call Balance</h4>
    <?php if (!empty($_GET['purchased'])): ?><div class="alert alert-success">AMC Plan activated successfully!</div><?php endif; ?>

    <div class="card mb-4">
        <div class="card-header"><h5 class="card-title mb-0">My Active / Past AMC Subscriptions (Personal &amp; Company Pool)</h5></div>
        <div class="card-body table-responsive">
            <table class="table table-sm table-bordered fs-12 mb-0">
                <thead class="table-light"><tr><th>Plan</th><th>Remaining Calls</th><th>Valid Till</th><th>Scope</th><th>Status</th></tr></thead>
                <tbody>
                    <?php if (empty($my_subs)): ?>
                        <tr><td colspan="5" class="text-center text-muted py-3">No AMC subscriptions found. Choose a plan below to get covered!</td></tr>
                    <?php else: foreach ($my_subs as $s):
                        $rem = max(0, (int)$s['total_calls'] - (int)$s['used_calls']);
                    ?>
                        <tr>
                            <td class="fw-semibold"><?php echo htmlspecialchars($s['plan_name'], ENT_QUOTES, 'UTF-8'); ?></td>
                            <td><span class="badge <?php echo $rem > 0 ? 'bg-success' : 'bg-danger'; ?>"><?php echo $rem . ' / ' . (int)$s['total_calls']; ?> Calls Left</span></td>
                            <td><?php echo htmlspecialchars($s['valid_till'], ENT_QUOTES, 'UTF-8'); ?></td>
                            <td><?php echo htmlspecialchars($s['product_scope'], ENT_QUOTES, 'UTF-8'); ?></td>
                            <td><span class="badge bg-info-subtle text-info"><?php echo htmlspecialchars($s['status'], ENT_QUOTES, 'UTF-8'); ?></span></td>
                        </tr>
                    <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>
    </div>

    <div class="row g-3">
        <?php foreach ($plans as $p): ?>
        <div class="col-md-4">
            <div class="card h-100 border-primary border-opacity-25">
                <div class="card-body d-flex flex-column">
                    <h5 class="fw-bold"><?php echo htmlspecialchars($p['plan_name'], ENT_QUOTES, 'UTF-8'); ?></h5>
                    <h3 class="text-primary fw-bold my-2">₹<?php echo number_format((float)$p['price'], 2); ?> <small class="fs-12 text-muted">/ <?php echo (int)$p['duration_days']; ?> days</small></h3>
                    <p class="fs-13 mb-2"><strong><?php echo (int)$p['call_limit']; ?> Support Calls</strong> | Scope: <?php echo htmlspecialchars($p['product_scope'], ENT_QUOTES, 'UTF-8'); ?></p>
                    <p class="text-muted fs-12 flex-grow-1"><?php echo htmlspecialchars((string)($p['description'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></p>
                    <form method="POST" class="mt-2">
                        <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars(user_csrf_token(), ENT_QUOTES, 'UTF-8'); ?>">
                        <input type="hidden" name="plan_id" value="<?php echo (int)$p['id']; ?>">
                        <button type="submit" name="purchase_amc" class="btn btn-primary w-100">Purchase / Renew AMC</button>
                    </form>
                </div>
            </div>
        </div>
        <?php endforeach; ?>
    </div>
</div>
</div>
</div>
<?php include('footer.php'); ?>
