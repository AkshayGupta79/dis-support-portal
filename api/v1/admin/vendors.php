<?php
/**
 * GET/POST/PUT/DELETE /api/v1/admin/vendors.php
 * Vendor accounts CRUD (stored in `admin` table with status IN (1, 2)).
 */
declare(strict_types=1);

require_once __DIR__ . '/../_core/bootstrap.php';

$method = api_require_method(['GET', 'POST', 'PUT', 'DELETE']);
$actor = api_require_auth($con, ['admin', 'manager']);

if ($method === 'GET') {
    $res = mysqli_query($con, "SELECT sno, arn, name, email, mobile, profile_image, cemail AS company_name, address, status, date FROM `admin` WHERE sno != 1 AND status != 0 ORDER BY sno DESC");
    $rows = $res ? mysqli_fetch_all($res, MYSQLI_ASSOC) : [];
    foreach ($rows as &$r) {
        $r['profile_image_url'] = api_img_url($r['profile_image'] ?? '');
    }
    api_ok($rows, 'Vendors loaded.');
}

api_require_permission($actor, 'can_manage_vendors');

if ($method === 'DELETE') {
    if ($actor['role'] !== 'admin') {
        api_error('Forbidden: only Admin can delete vendors.', 403);
    }
    $sno = api_int('sno', 0);
    $d = $con->prepare("DELETE FROM `admin` WHERE sno = ? AND sno != 1 AND status != 0");
    $d->bind_param('i', $sno);
    $d->execute();
    $d->close();
    api_ok(['sno' => $sno], 'Vendor deleted.');
}

$sno = api_int('sno', api_int('vendor_id', 0));
$action = strtolower(api_str('action'));
if ($action === 'toggle_status' && $sno > 1) {
    $status = api_int('status', 1) === 2 ? 2 : 1;
    $u = $con->prepare("UPDATE `admin` SET status = ? WHERE sno = ? AND sno != 1");
    $u->bind_param('ii', $status, $sno);
    $u->execute();
    $u->close();
    api_ok(['sno' => $sno, 'status' => $status], 'Vendor status updated.');
}

$name = api_str('name');
$email = api_str('email');
$raw_mobile = api_str('mobile');
$password = (string)api_param('password', '');
$company = api_str('company_name', api_str('cemail'));
$address = api_str('address');

if ($name === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    api_error('name and valid email are required.', 422);
}
$mobile = sanitize_and_validate_mobile($raw_mobile);
if (!$mobile) {
    api_error('Valid 10-digit mobile number is required.', 422);
}

if ($sno > 1) {
    if ($password !== '') {
        $hpw = password_hash($password, PASSWORD_DEFAULT);
        $u = $con->prepare("UPDATE `admin` SET name=?, email=?, mobile=?, cemail=?, address=?, password=? WHERE sno=? AND sno!=1");
        $u->bind_param('ssssssi', $name, $email, $mobile, $company, $address, $hpw, $sno);
    } else {
        $u = $con->prepare("UPDATE `admin` SET name=?, email=?, mobile=?, cemail=?, address=? WHERE sno=? AND sno!=1");
        $u->bind_param('sssssi', $name, $email, $mobile, $company, $address, $sno);
    }
    $u->execute();
    $u->close();
    api_ok(['sno' => $sno], 'Vendor updated.');
}

if ($password === '') {
    api_error('Password is required for new vendor.', 422);
}
$hpw = password_hash($password, PASSWORD_DEFAULT);
$date_str = date('d-m-Y');
$empty = '';
$ins = $con->prepare("INSERT INTO `admin` (name, email, password, profile_image, mobile, cemail, address, pp, toc, twitter, insta, fb, site_url, late_fees, linkedin, payment_qr, status, date) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 0, ?, ?, 1, ?)");
$ins->bind_param('ssssssssssssssss', $name, $email, $hpw, $empty, $mobile, $company, $address, $empty, $empty, $empty, $empty, $empty, $empty, $empty, $empty, $date_str);
$ins->execute();
$new_sno = (int)$con->insert_id;
$ins->close();
$arn = ensure_entity_arn($con, 'admin', $new_sno, ['name' => $name, 'status' => 1]);

api_created(['sno' => $new_sno, 'arn' => $arn], 'Vendor created.');
