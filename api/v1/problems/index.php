<?php
/**
 * GET /api/v1/problems/index.php
 * Role-scoped vendor problems & quotations list.
 */
declare(strict_types=1);

require_once __DIR__ . '/../_core/bootstrap.php';

api_require_method('GET');
$actor = api_require_auth($con);
[$page, $limit, $offset] = api_pagination_params(20, 100);

$role = $actor['role'];
$uid = $actor['user_id'];
$ticket_id = api_str('ticket_id');
$vendor_status = api_param('vendor_status');
$admin_status = api_param('admin_status');

$where = [];
$types = '';
$params = [];

if ($role === 'vendor') {
    $where[] = 'tp.vendor_id = ?';
    $types .= 'i';
    $params[] = $uid;
} elseif ($role === 'user') {
    $where[] = 't.user_id = ? AND tp.admin_status = 1';
    $types .= 'i';
    $params[] = $uid;
}

if ($ticket_id !== '') {
    $where[] = 'tp.ticket_id = ?';
    $types .= 's';
    $params[] = $ticket_id;
}
if ($vendor_status !== null && $vendor_status !== '') {
    $where[] = 'tp.vendor_status = ?';
    $types .= 'i';
    $params[] = (int)$vendor_status;
}
if ($admin_status !== null && $admin_status !== '') {
    $where[] = 'tp.admin_status = ?';
    $types .= 'i';
    $params[] = (int)$admin_status;
}

$where_sql = !empty($where) ? ('WHERE ' . implode(' AND ', $where)) : '';

$cstmt = $con->prepare("SELECT COUNT(*) AS cnt FROM ticket_problem tp LEFT JOIN ticket t ON tp.ticket_id = t.ticket_id {$where_sql}");
if ($types !== '') {
    $cstmt->bind_param($types, ...$params);
}
$cstmt->execute();
$total = (int)($cstmt->get_result()->fetch_assoc()['cnt'] ?? 0);
$cstmt->close();

$sql = "
    SELECT tp.*,
           m.fname AS mgr_fname, m.lname AS mgr_lname,
           t.user_id AS client_user_id, t.device_brand, t.device_model
    FROM ticket_problem tp
    LEFT JOIN manager m ON tp.user_type = 'Manager' AND tp.user_id = m.sno
    LEFT JOIN ticket t ON tp.ticket_id = t.ticket_id
    {$where_sql}
    ORDER BY tp.sno DESC
    LIMIT ? OFFSET ?
";
$stmt = $con->prepare($sql);
$types2 = $types . 'ii';
$params2 = array_merge($params, [$limit, $offset]);
$stmt->bind_param($types2, ...$params2);
$stmt->execute();
$items = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

api_ok($items, 'Problems loaded.', 200, api_pagination_meta($page, $limit, $total));
