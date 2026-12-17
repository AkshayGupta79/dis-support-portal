<?php
/**
 * GET/POST/PUT/DELETE /api/v1/master/promocodes.php
 * Promocode validation (all authenticated) & Admin CRUD.
 */
declare(strict_types=1);

require_once __DIR__ . '/../_core/bootstrap.php';

$method = api_require_method(['GET', 'POST', 'PUT', 'DELETE']);
$actor = api_require_auth($con);

$action = strtolower(api_str('action'));
if ($action === 'validate') {
    $code = strtoupper(api_str('code'));
    if ($code === '') {
        api_error('Promocode is required.', 422);
    }
    $stmt = $con->prepare("SELECT sno, arn, code, discount_amount, status FROM promocode WHERE UPPER(code) = ? AND status = 1 LIMIT 1");
    $stmt->bind_param('s', $code);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    if (!$row) {
        api_error('Invalid or inactive promocode.', 404);
    }
    api_ok($row, 'Promocode is valid.');
}

if ($actor['role'] !== 'admin') {
    api_error('Forbidden: Admin access required.', 403);
}

if ($method === 'GET') {
    $res = mysqli_query($con, "SELECT * FROM promocode ORDER BY sno DESC");
    api_ok($res ? mysqli_fetch_all($res, MYSQLI_ASSOC) : [], 'Promocodes loaded.');
}

if ($method === 'DELETE') {
    $sno = api_int('sno', 0);
    if ($sno <= 0) {
        api_error('Valid sno is required.', 422);
    }
    $d = $con->prepare("DELETE FROM promocode WHERE sno = ?");
    $d->bind_param('i', $sno);
    $d->execute();
    $d->close();
    api_ok(['sno' => $sno], 'Promocode deleted.');
}

if ($action === 'toggle_status') {
    $sno = api_int('sno', 0);
    $status = api_int('status', 1);
    $u = $con->prepare("UPDATE promocode SET status = ? WHERE sno = ?");
    $u->bind_param('ii', $status, $sno);
    $u->execute();
    $u->close();
    api_ok(['sno' => $sno, 'status' => $status], 'Promocode status updated.');
}

$code = strtoupper(api_str('code'));
$discount = api_int('discount_amount', api_int('discount', 0));
if ($code === '' || $discount <= 0) {
    api_error('code and positive discount_amount are required.', 422);
}

$ins = $con->prepare("INSERT INTO promocode (code, discount_amount, status) VALUES (?, ?, 1)");
$ins->bind_param('si', $code, $discount);
$ins->execute();
$new_sno = (int)$con->insert_id;
$ins->close();
$arn = ensure_entity_arn($con, 'promocode', $new_sno, ['code' => $code]);

api_created(['sno' => $new_sno, 'arn' => $arn, 'code' => $code, 'discount_amount' => $discount], 'Promocode created.');
