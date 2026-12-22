<?php
/**
 * GET /api/v1/amc/plans.php
 * Lists active AMC plans and the authenticated user's live AMC subscription status.
 */
declare(strict_types=1);

require_once __DIR__ . '/../_core/bootstrap.php';

api_require_method('GET');
$actor = api_require_auth($con, ['user']);
$uid = $actor['user_id'];

$res = mysqli_query($con, "SELECT id, plan_name, price, duration_days, call_limit, product_scope, description FROM `amc_plans` WHERE status = 1 ORDER BY price ASC, id ASC");
$plans = [];
if ($res) {
    while ($r = mysqli_fetch_assoc($res)) {
        $r['id'] = (int)$r['id'];
        $r['price'] = (float)$r['price'];
        $r['duration_days'] = (int)$r['duration_days'];
        $r['call_limit'] = (int)$r['call_limit'];
        $plans[] = $r;
    }
}

$subscription = api_load_user_amc_summary($con, $uid);

api_ok([
    'subscription' => $subscription,
    'plans'        => $plans,
], 'AMC plans loaded.');
