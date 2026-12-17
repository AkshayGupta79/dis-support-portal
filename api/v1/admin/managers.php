<?php
/**
 * GET/POST/PUT/DELETE /api/v1/admin/managers.php
 * Manager accounts CRUD & status toggles (Admin only; Manager can GET list for assignment).
 */
declare(strict_types=1);

require_once __DIR__ . '/../_core/bootstrap.php';

$method = api_require_method(['GET', 'POST', 'PUT', 'DELETE']);
$actor = api_require_auth($con, ['admin', 'manager']);

if ($method === 'GET') {
    $res = mysqli_query($con, "SELECT sno, arn, fname, lname, email, mobile, status, can_manage_teams, profile_image, date FROM manager WHERE status != 0 ORDER BY sno DESC");
    $rows = $res ? mysqli_fetch_all($res, MYSQLI_ASSOC) : [];
    foreach ($rows as &$r) {
        $r['profile_image_url'] = api_img_url($r['profile_image'] ?? '');
    }
    api_ok($rows, 'Managers loaded.');
}

if ($actor['role'] !== 'admin') {
    api_error('Forbidden: Admin access required.', 403);
}

if ($method === 'DELETE') {
    $sno = api_int('sno', 0);
    $d = $con->prepare("DELETE FROM manager WHERE sno = ?");
    $d->bind_param('i', $sno);
    $d->execute();
    $d->close();
    api_ok(['sno' => $sno], 'Manager deleted.');
}

$sno = api_int('sno', api_int('manager_id', 0));
$action = strtolower(api_str('action'));

if ($action === 'toggle_status' && $sno > 0) {
    $status = api_int('status', 1);
    $u = $con->prepare("UPDATE manager SET status = ? WHERE sno = ?");
    $u->bind_param('ii', $status, $sno);
    $u->execute();
    $u->close();
    api_ok(['sno' => $sno, 'status' => $status], 'Manager status updated.');
}

$fname = api_str('fname');
$lname = api_str('lname');
$email = api_str('email');
$raw_mobile = api_str('mobile');
$password = (string)api_param('password', '');
$can_manage_teams = api_int('can_manage_teams', 0) ? 1 : 0;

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
        $u = $con->prepare("UPDATE manager SET fname=?, lname=?, email=?, mobile=?, can_manage_teams=?, password=? WHERE sno=?");
        $u->bind_param('ssssisi', $fname, $lname, $email, $mobile, $can_manage_teams, $hpw, $sno);
    } else {
        $u = $con->prepare("UPDATE manager SET fname=?, lname=?, email=?, mobile=?, can_manage_teams=? WHERE sno=?");
        $u->bind_param('ssssii', $fname, $lname, $email, $mobile, $can_manage_teams, $sno);
    }
    $u->execute();
    $u->close();
    api_ok(['sno' => $sno], 'Manager updated.');
}

if ($password === '') {
    api_error('Password is required for new manager.', 422);
}
$hpw = password_hash($password, PASSWORD_DEFAULT);
$date_str = date('d-m-Y');
$empty = '';
$ins = $con->prepare("INSERT INTO manager (fname, lname, email, mobile, password, status, can_manage_teams, profile_image, date) VALUES (?, ?, ?, ?, ?, 1, ?, ?, ?)");
$ins->bind_param('sssssiss', $fname, $lname, $email, $mobile, $hpw, $can_manage_teams, $empty, $date_str);
$ins->execute();
$new_sno = (int)$con->insert_id;
$ins->close();
$arn = ensure_entity_arn($con, 'manager', $new_sno, ['name' => trim($fname . ' ' . $lname)]);

api_created(['sno' => $new_sno, 'arn' => $arn], 'Manager created.');
