<?php
/**
 * GET/POST /api/v1/manager/amc_plans.php
 * Permission-gated AMC Plans management for Managers/Admins.
 */
declare(strict_types=1);

require_once __DIR__ . '/../_core/bootstrap.php';

$method = api_require_method(['GET', 'POST']);
$actor = api_require_auth($con, ['manager', 'admin']);
$uid = (int)$actor['user_id'];

if ($method === 'GET') {
    api_require_perm($con, $actor, 'amc_plans', 'view');
    $res = mysqli_query($con, "SELECT id, plan_name, price, duration_days, call_limit, product_scope, description, status, created_at FROM `amc_plans` ORDER BY id DESC");
    $plans = [];
    if ($res) {
        while ($r = mysqli_fetch_assoc($res)) {
            $r['id'] = (int)$r['id'];
            $r['price'] = (float)$r['price'];
            $r['duration_days'] = (int)$r['duration_days'];
            $r['call_limit'] = (int)$r['call_limit'];
            $r['status'] = (int)$r['status'];
            $plans[] = $r;
        }
    }
    api_ok($plans, 'AMC plans loaded.');
}

$action = strtolower(api_str('action', 'create'));
if ($action === 'toggle') {
    api_require_perm($con, $actor, 'amc_plans', 'edit');
    $id = api_int('id', 0);
    if ($id <= 0) {
        api_error('id is required.', 422);
    }
    $up = $con->prepare("UPDATE `amc_plans` SET status = IF(status = 1, 0, 1) WHERE id = ?");
    $up->bind_param('i', $id);
    $up->execute();
    $up->close();
    log_activity($con, $actor['role'], $uid, 'amc_plan_toggle', 'amc_plans', $id);
    api_ok(['id' => $id], 'AMC plan status toggled.');
}

api_require_perm($con, $actor, 'amc_plans', 'create');
$plan_name = api_str('plan_name');
$price = api_float('price', 0.0);
$duration_days = api_int('duration_days', 365);
$call_limit = api_int('call_limit', 12);
$product_scope = api_str('product_scope', 'All Hardware');
$description = api_str('description');

if ($plan_name === '' || $price <= 0) {
    api_error('plan_name and positive price are required.', 422);
}

$ins = $con->prepare("INSERT INTO `amc_plans` (plan_name, price, duration_days, call_limit, product_scope, description, status, created_at) VALUES (?, ?, ?, ?, ?, ?, 1, NOW())");
$ins->bind_param('sdiiss', $plan_name, $price, $duration_days, $call_limit, $product_scope, $description);
$ins->execute();
$new_id = (int)$con->insert_id;
$ins->close();

log_activity($con, $actor['role'], $uid, 'amc_plan_create', 'amc_plans', $new_id, null, ['plan_name' => $plan_name, 'price' => $price]);
api_created(['id' => $new_id, 'plan_name' => $plan_name], 'AMC plan created.');
