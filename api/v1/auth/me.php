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

api_ok([
    'role'        => $actor['role'],
    'user_id'     => $actor['user_id'],
    'profile'     => $profile,
    'permissions' => $actor['permissions'],
], 'Authenticated profile loaded.');
