<?php
/**
 * GET/POST/PUT/DELETE /api/v1/admin/users.php
 * Client users CRUD (Admin & Manager).
 */
declare(strict_types=1);

require_once __DIR__ . '/../_core/bootstrap.php';

$method = api_require_method(['GET', 'POST', 'PUT', 'DELETE']);
$actor = api_require_auth($con, ['admin', 'manager']);

if ($method === 'GET') {
    if ($actor['role'] === 'manager') {
        api_require_perm($con, $actor, 'users', 'view');
    }
    [$page, $limit, $offset] = api_pagination_params(20, 100);
    $type = api_str('type', 'all');
    $where = 'WHERE status != 0';
    $types = '';
    $params = [];
    if (in_array($type, ['direct_user', 'company_user'], true)) {
        $where .= ' AND type = ?';
        $types .= 's';
        $params[] = $type;
    }

    $cstmt = $con->prepare("SELECT COUNT(*) AS cnt FROM `user` {$where}");
    if ($types !== '') {
        $cstmt->bind_param($types, ...$params);
    }
    $cstmt->execute();
    $total = (int)($cstmt->get_result()->fetch_assoc()['cnt'] ?? 0);
    $cstmt->close();

    $stmt = $con->prepare("SELECT sno, arn, type, fname, lname, email, mobile, profile_image, address, company_name, company_address, amc, other, status, date FROM `user` {$where} ORDER BY sno DESC LIMIT ? OFFSET ?");
    $types2 = $types . 'ii';
    $params2 = array_merge($params, [$limit, $offset]);
    $stmt->bind_param($types2, ...$params2);
    $stmt->execute();
    $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    foreach ($rows as &$r) {
        $r['profile_image_url'] = api_img_url($r['profile_image'] ?? '');
    }
    api_ok($rows, 'Users loaded.', 200, api_pagination_meta($page, $limit, $total));
}

if ($method === 'DELETE') {
    if ($actor['role'] !== 'admin') {
        api_error('Forbidden: only Admin can delete users.', 403);
    }
    $sno = api_int('sno', 0);
    $d = $con->prepare("DELETE FROM `user` WHERE sno = ?");
    $d->bind_param('i', $sno);
    $d->execute();
    $d->close();
    api_ok(['sno' => $sno], 'User deleted.');
}

$sno = api_int('sno', api_int('user_id', 0));
if ($actor['role'] === 'manager') {
    api_require_perm($con, $actor, 'users', $sno > 0 ? 'edit' : 'create');
}
$action = strtolower(api_str('action'));
if ($action === 'toggle_status' && $sno > 0) {
    $status = api_int('status', 1);
    $u = $con->prepare("UPDATE `user` SET status = ? WHERE sno = ?");
    $u->bind_param('ii', $status, $sno);
    $u->execute();
    $u->close();
    api_ok(['sno' => $sno, 'status' => $status], 'User status updated.');
}

$type = api_str('type', 'direct_user');
if (!in_array($type, ['direct_user', 'company_user'], true)) {
    $type = 'direct_user';
}
$fname = api_str('fname');
$lname = api_str('lname');
$email = api_str('email');
$raw_mobile = api_str('mobile');
$password = (string)api_param('password', '');
$address = api_str('address');
$company_name = api_str('company_name');
$company_address = api_str('company_address');
$amc = api_str('amc');
$other = api_str('other');

if ($fname === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    api_error('fname and valid email are required.', 422);
}
$mobile = sanitize_and_validate_mobile($raw_mobile);
if (!$mobile) {
    api_error('Valid 10-digit mobile number is required.', 422);
}

if ($sno > 0) {
    if ($password !== '') {
        $hpw = password_hash($password, PASSWORD_DEFAULT);
        $u = $con->prepare("UPDATE `user` SET type=?, fname=?, lname=?, email=?, mobile=?, address=?, company_name=?, company_address=?, amc=?, other=?, password=? WHERE sno=?");
        $u->bind_param('sssssssssssi', $type, $fname, $lname, $email, $mobile, $address, $company_name, $company_address, $amc, $other, $hpw, $sno);
    } else {
        $u = $con->prepare("UPDATE `user` SET type=?, fname=?, lname=?, email=?, mobile=?, address=?, company_name=?, company_address=?, amc=?, other=? WHERE sno=?");
        $u->bind_param('ssssssssssi', $type, $fname, $lname, $email, $mobile, $address, $company_name, $company_address, $amc, $other, $sno);
    }
    $u->execute();
    $u->close();
    api_ok(['sno' => $sno], 'User updated.');
}

if ($password === '') {
    api_error('Password is required for new user.', 422);
}
$hpw = password_hash($password, PASSWORD_DEFAULT);
$date_str = date('d-m-Y');
$empty = '';
$ins = $con->prepare("INSERT INTO `user` (type, fname, lname, email, mobile, password, profile_image, address, company_name, company_address, amc, other, status, date) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1, ?)");
$ins->bind_param('sssssssssssss', $type, $fname, $lname, $email, $mobile, $hpw, $empty, $address, $company_name, $company_address, $amc, $other, $date_str);
$ins->execute();
$new_sno = (int)$con->insert_id;
$ins->close();
$arn = ensure_entity_arn($con, 'user', $new_sno, ['name' => trim($fname . ' ' . $lname)]);

api_created(['sno' => $new_sno, 'arn' => $arn], 'User created.');
