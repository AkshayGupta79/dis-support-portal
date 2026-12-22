<?php
/**
 * GET /api/v1/auth/me.php
 * Returns current authenticated actor profile, ARN, and role permissions.
 */
declare(strict_types=1);

require_once __DIR__ . '/../_core/bootstrap.php';

api_require_method('GET');
$actor = api_require_auth($con);

$profile = $actor['profile'];
if (isset($profile['profile_image'])) {
    $profile['profile_image_url'] = api_img_url($profile['profile_image']);
}
if (isset($profile['payment_qr'])) {
    $profile['payment_qr_url'] = api_img_url($profile['payment_qr']);
}
if (isset($profile['kyc_doc_file'])) {
    $profile['kyc_doc_url'] = api_img_url($profile['kyc_doc_file']);
}

$extra = [];
if ($actor['role'] === 'user') {
    $cg_id = isset($profile['company_group_id']) ? (int)$profile['company_group_id'] : null;
    $extra['company_group'] = api_load_user_company_group($con, $cg_id);
    $extra['amc_subscription'] = api_load_user_amc_summary($con, $actor['user_id']);
}

api_ok(array_merge([
    'role'                  => $actor['role'],
    'user_id'               => $actor['user_id'],
    'profile'               => $profile,
    'permissions'           => $actor['permissions'],
    'effective_permissions' => $actor['effective_permissions'] ?? [],
    'perm_version'          => $actor['perm_version'] ?? 1,
], $extra), 'Authenticated profile loaded.');
