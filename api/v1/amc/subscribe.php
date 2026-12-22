<?php
/**
 * POST /api/v1/amc/subscribe.php
 * Purchases or renews an AMC plan for the authenticated client.
 */
declare(strict_types=1);

require_once __DIR__ . '/../_core/bootstrap.php';

api_require_method('POST');
$actor = api_require_auth($con, ['user']);
$uid = $actor['user_id'];

$plan_id = api_int('plan_id', 0);
if ($plan_id <= 0) {
    api_error('Valid plan_id is required.', 422);
}

$ps = $con->prepare("SELECT * FROM `amc_plans` WHERE id = ? AND status = 1 LIMIT 1");
$ps->bind_param('i', $plan_id);
$ps->execute();
$plan = $ps->get_result()->fetch_assoc();
$ps->close();
if (!$plan) {
    api_error('AMC plan not found or inactive.', 404);
}

$days = max(1, (int)$plan['duration_days']);
$calls = max(1, (int)$plan['call_limit']);
$price = (float)$plan['price'];
$scope = (string)($plan['product_scope'] ?? 'All Hardware');
$valid_from = date('Y-m-d');
$valid_till = date('Y-m-d', strtotime("+{$days} days"));
$txn_id = 'AMC-PAY-' . strtoupper(bin2hex(random_bytes(5)));
$gateway = substr(strtolower(api_str('gateway', 'online')), 0, 40);

$con->begin_transaction();
try {
    // Expire any previous active personal subscription for this user
    $exp = $con->prepare("UPDATE `user_amc_subscriptions` SET status = 'expired' WHERE user_id = ? AND status = 'active'");
    $exp->bind_param('i', $uid);
    $exp->execute();
    $exp->close();

    $ins = $con->prepare("
        INSERT INTO `user_amc_subscriptions` (user_id, plan_id, total_calls, used_calls, valid_from, valid_till, product_scope, status, assigned_by, created_at)
        VALUES (?, ?, ?, 0, ?, ?, ?, 'active', ?, NOW())
    ");
    $ins->bind_param('iiisssi', $uid, $plan_id, $calls, $valid_from, $valid_till, $scope, $uid);
    $ins->execute();
    $sub_id = (int)$con->insert_id;
    $ins->close();

    $u_upd = $con->prepare("UPDATE `user` SET amc = ? WHERE sno = ?");
    $pname = (string)$plan['plan_name'];
    $u_upd->bind_param('si', $pname, $uid);
    $u_upd->execute();
    $u_upd->close();

    $pt = $con->prepare("INSERT INTO `payment_transactions` (reference_type, reference_id, user_id, gateway, gateway_txn_id, amount, status, created_at) VALUES ('amc_subscription', ?, ?, ?, ?, ?, 'success', NOW())");
    $sub_ref = (string)$sub_id;
    $pt->bind_param('sissd', $sub_ref, $uid, $gateway, $txn_id, $price);
    $pt->execute();
    $pt->close();

    $con->commit();
} catch (\Throwable $e) {
    $con->rollback();
    throw $e;
}

log_activity($con, 'User', $uid, 'amc_subscribed', 'user_amc_subscriptions', $sub_id, null, [
    'plan_id'    => $plan_id,
    'plan_name'  => $plan['plan_name'],
    'calls'      => $calls,
    'valid_till' => $valid_till,
    'txn_id'     => $txn_id,
]);

if (function_exists('addNotification')) {
    addNotification($con, 'User', $uid, 'AMC Plan Activated', "{$plan['plan_name']} ({$calls} calls) active until {$valid_till}.", 'amc_plans.php');
}

api_created([
    'subscription_id' => $sub_id,
    'transaction_id'  => $txn_id,
    'subscription'    => api_load_user_amc_summary($con, $uid),
], 'AMC plan activated successfully.');
