<?php
/**
 * POST /api/v1/auth/login.php
 * Authenticates user, manager, vendor, or admin and issues a Bearer token.
 */
declare(strict_types=1);

require_once __DIR__ . '/../_core/bootstrap.php';

api_require_method('POST');
api_rate_limit_check($con, 'auth/login', 20, 300);

$role = strtolower(api_str('role', 'user'));
$email = api_str('email');
$password = (string)(api_param('password', ''));
$device_name = substr(api_str('device_name', 'Mobile App'), 0, 255);
$platform = strtolower(api_str('platform', 'android'));
if (!in_array($platform, ['android', 'ios', 'web'], true)) {
    $platform = 'android';
}

if (!in_array($role, ['user', 'manager', 'vendor', 'admin'], true)) {
    api_error('Invalid role. Allowed: user, manager, vendor, admin.', 422);
}
if (!filter_var($email, FILTER_VALIDATE_EMAIL) || $password === '') {
    api_error('Valid email and password are required.', 422);
}

$row = null;
$table = '';
if ($role === 'user') {
    $table = 'user';
    $stmt = $con->prepare("SELECT * FROM `user` WHERE email = ? AND status = 1 LIMIT 1");
} elseif ($role === 'manager') {
    $table = 'manager';
    $stmt = $con->prepare("SELECT * FROM `manager` WHERE email = ? AND status = 1 LIMIT 1");
} elseif ($role === 'vendor') {
    $table = 'admin';
    $stmt = $con->prepare("SELECT * FROM `admin` WHERE email = ? AND status = 1 LIMIT 1");
} else {
    $table = 'admin';
    $stmt = $con->prepare("SELECT * FROM `admin` WHERE email = ? AND status = 0 LIMIT 1");
}

$stmt->bind_param('s', $email);
$stmt->execute();
$row = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$row) {
    api_error('Invalid credentials or inactive account.', 401);
}

$stored_pw = (string)($row['password'] ?? '');
$verified = password_verify($password, $stored_pw);
if (!$verified && $stored_pw !== '' && hash_equals($stored_pw, $password)) {
    // Auto-migrate legacy plaintext password
    $verified = true;
    $new_hash = password_hash($password, PASSWORD_DEFAULT);
    $uid_tmp = (int)$row['sno'];
    $up = $con->prepare("UPDATE `$table` SET password = ? WHERE sno = ?");
    if ($up) {
        $up->bind_param('si', $new_hash, $uid_tmp);
        $up->execute();
        $up->close();
    }
}

if (!$verified) {
    api_error('Invalid credentials.', 401);
}

api_rate_limit_reset($con, 'auth/login');

$uid = (int)$row['sno'];
$plain_token = bin2hex(random_bytes(32));
$token_hash = hash('sha256', $plain_token);
$token_arn = 'arn:disticket:token:' . bin2hex(random_bytes(8));

$ins = $con->prepare("
    INSERT INTO api_tokens (arn, user_type, user_id, token_hash, device_name, platform, last_used_at, expires_at, created_at)
    VALUES (?, ?, ?, ?, ?, ?, NOW(), DATE_ADD(NOW(), INTERVAL 90 DAY), NOW())
");
$ins->bind_param('ssisss', $token_arn, $role, $uid, $token_hash, $device_name, $platform);
$ins->execute();
$ins->close();

if (empty($row['arn']) && function_exists('ensure_entity_arn')) {
    $extra = [
        'name'   => $row['name'] ?? trim(($row['fname'] ?? '') . ' ' . ($row['lname'] ?? '')),
        'status' => $row['status'] ?? 0,
    ];
    $row['arn'] = ensure_entity_arn($con, $table, $uid, $extra) ?: '';
}

unset($row['password']);
if (isset($row['profile_image'])) {
    $row['profile_image_url'] = api_img_url($row['profile_image']);
}

$permissions = [];
$effective_permissions = [];
$perm_version = 1;
if ($role === 'manager') {
    $permissions = api_load_manager_permissions($con, $uid, (int)($row['can_manage_teams'] ?? 0));
    $effective_permissions = api_load_manager_effective_permissions($con, $uid, (int)($row['can_manage_teams'] ?? 0));
    $perm_version = (int)($row['perm_version'] ?? 1);
} elseif ($role === 'admin') {
    $permissions = [
        'can_diagnose'           => 1,
        'can_assign_tickets'     => 1,
        'can_manage_vendors'     => 1,
        'can_approve_quotations' => 1,
        'can_manage_teams'       => 1,
        'can_view_reports'       => 1,
        'can_create_tickets'     => 1,
    ];
}

api_ok([
    'token'                 => $plain_token,
    'token_type'            => 'Bearer',
    'expires_in'            => 90 * 86400,
    'role'                  => $role,
    'user_id'               => $uid,
    'profile'               => $row,
    'permissions'           => $permissions,
    'effective_permissions' => $effective_permissions,
    'perm_version'          => $perm_version,
], 'Login successful.');
