<?php
/**
 * POST /api/v1/auth/register.php
 * Public client registration in `user` table.
 */
declare(strict_types=1);

require_once __DIR__ . '/../_core/bootstrap.php';

api_require_method('POST');
api_rate_limit_check($con, 'auth/register', 10, 600);

$fname = api_str('fname');
$lname = api_str('lname');
$email = api_str('email');
$raw_mobile = api_str('mobile');
$password = (string)api_param('password', '');
$type = api_str('type', 'direct_user');
$company_name = api_str('company_name');
$company_address = api_str('company_address');
$address = api_str('address');

if ($fname === '' || $lname === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    api_error('First name, last name, and valid email are required.', 422);
}

$mobile = sanitize_and_validate_mobile($raw_mobile);
if (!$mobile) {
    api_error('Valid 10-digit mobile number is required.', 422);
}

if (!in_array($type, ['direct_user', 'company_user'], true)) {
    $type = 'direct_user';
}

if ($password === '') {
    $password = bin2hex(random_bytes(5));
}
if (strlen($password) < 6) {
    api_error('Password must be at least 6 characters.', 422);
}

$chk = $con->prepare("SELECT sno FROM `user` WHERE email = ? LIMIT 1");
$chk->bind_param('s', $email);
$chk->execute();
if ($chk->get_result()->fetch_assoc()) {
    $chk->close();
    api_error('Email is already registered.', 409);
}
$chk->close();

$hashed = password_hash($password, PASSWORD_DEFAULT);
$date_str = date('d-m-Y');
$empty = '';

$ins = $con->prepare("
    INSERT INTO `user` (type, fname, lname, email, mobile, password, profile_image, address, company_name, company_address, amc, other, status, date)
    VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1, ?)
");
$ins->bind_param('sssssssssssss', $type, $fname, $lname, $email, $mobile, $hashed, $empty, $address, $company_name, $company_address, $empty, $empty, $date_str);
if (!$ins->execute()) {
    $ins->close();
    api_error('Failed to register account.', 500);
}
$new_id = (int)$con->insert_id;
$ins->close();

$arn = ensure_entity_arn($con, 'user', $new_id, ['name' => trim($fname . ' ' . $lname)]);

// Auto-issue Bearer token so mobile app can immediately enter authenticated state
$device_name = substr(api_str('device_name', 'Mobile App'), 0, 255);
$platform = strtolower(api_str('platform', 'android'));
if (!in_array($platform, ['android', 'ios', 'web'], true)) {
    $platform = 'android';
}
$plain_token = bin2hex(random_bytes(32));
$token_hash = hash('sha256', $plain_token);
$token_arn = 'arn:disticket:token:' . bin2hex(random_bytes(8));

$t_ins = $con->prepare("
    INSERT INTO api_tokens (arn, user_type, user_id, token_hash, device_name, platform, last_used_at, expires_at, created_at)
    VALUES (?, 'user', ?, ?, ?, ?, NOW(), DATE_ADD(NOW(), INTERVAL 90 DAY), NOW())
");
$t_ins->bind_param('sisss', $token_arn, $new_id, $token_hash, $device_name, $platform);
$t_ins->execute();
$t_ins->close();

api_created([
    'token'      => $plain_token,
    'token_type' => 'Bearer',
    'role'       => 'user',
    'user_id'    => $new_id,
    'arn'        => $arn,
    'profile'    => [
        'sno'             => $new_id,
        'arn'             => $arn,
        'type'            => $type,
        'fname'           => $fname,
        'lname'           => $lname,
        'email'           => $email,
        'mobile'          => $mobile,
        'address'         => $address,
        'company_name'    => $company_name,
        'company_address' => $company_address,
        'status'          => 1,
    ],
], 'Registration successful.');
