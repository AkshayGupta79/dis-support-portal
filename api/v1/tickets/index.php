<?php
/**
 * GET /api/v1/tickets/index.php
 * Paginated, role-scoped ticket list with SLA metadata.
 */
declare(strict_types=1);

require_once __DIR__ . '/../_core/bootstrap.php';

api_require_method('GET');
$actor = api_require_auth($con);
[$page, $limit, $offset] = api_pagination_params(20, 100);

$role = $actor['role'];
$uid = $actor['user_id'];

$status_filter = strtolower(api_str('status', 'active')); // active | closed | pending | assigned | all
$scope = strtolower(api_str('scope', 'all'));            // my | unassigned | others | all
$priority = strtoupper(api_str('priority'));
$call_type_id = api_int('call_type_id', 0);
$search = api_str('search');

$where = [];
$types = '';
$params = [];

if ($role === 'user') {
    $where[] = 't.user_id = ?';
    $types .= 'i';
    $params[] = $uid;
} elseif ($role === 'vendor') {
    $where[] = 'EXISTS (SELECT 1 FROM ticket_problem tp WHERE tp.ticket_id = t.ticket_id AND tp.vendor_id = ?)';
    $types .= 'i';
    $params[] = $uid;
} elseif ($role === 'manager') {
    if ($scope === 'my') {
        $where[] = 't.assigned_id = ?';
        $types .= 'i';
        $params[] = $uid;
    } elseif ($scope === 'unassigned') {
        $where[] = '(t.assigned_id = 0 OR t.assigned_id IS NULL)';
    } elseif ($scope === 'others') {
        $where[] = 't.assigned_id > 0 AND t.assigned_id != ?';
        $types .= 'i';
        $params[] = $uid;
    }
}

if ($status_filter === 'active') {
    $where[] = 't.status != 2';
} elseif ($status_filter === 'closed') {
    $where[] = 't.status = 2';
} elseif ($status_filter === 'pending') {
    $where[] = 't.status = 0';
} elseif ($status_filter === 'assigned') {
    $where[] = 't.status = 1';
}

if (in_array($priority, ['LOW', 'NORMAL', 'HIGH', 'URGENT'], true)) {
    $where[] = 't.priority = ?';
    $types .= 's';
    $params[] = $priority;
}
if ($call_type_id > 0) {
    $where[] = 't.call_type_id = ?';
    $types .= 'i';
    $params[] = $call_type_id;
}
if ($search !== '') {
    $where[] = '(t.ticket_id LIKE ? OR u.fname LIKE ? OR u.lname LIKE ? OR u.company_name LIKE ? OR t.device_model LIKE ?)';
    $like = '%' . $search . '%';
    $types .= 'sssss';
    array_push($params, $like, $like, $like, $like, $like);
}

$where_sql = !empty($where) ? ('WHERE ' . implode(' AND ', $where)) : '';

$count_sql = "SELECT COUNT(*) AS cnt FROM ticket t LEFT JOIN `user` u ON t.user_id = u.sno {$where_sql}";
$cstmt = $con->prepare($count_sql);
if ($types !== '') {
    $cstmt->bind_param($types, ...$params);
}
$cstmt->execute();
$total = (int)($cstmt->get_result()->fetch_assoc()['cnt'] ?? 0);
$cstmt->close();

$sql = "
    SELECT t.*,
           u.fname AS u_fname, u.lname AS u_lname, u.email AS u_email, u.mobile AS u_mobile, u.company_name AS u_company, u.amc AS u_amc,
           m.fname AS m_fname, m.lname AS m_lname,
           ct.name AS call_type_name, ct.color AS call_type_color, ct.icon AS call_type_icon, ct.is_terminal AS call_type_terminal,
           tm.name AS team_name
    FROM ticket t
    LEFT JOIN `user` u ON t.user_id = u.sno
    LEFT JOIN manager m ON t.assigned_id = m.sno
    LEFT JOIN call_type ct ON t.call_type_id = ct.id
    LEFT JOIN team tm ON t.team_id = tm.id
    {$where_sql}
    ORDER BY t.sno DESC
    LIMIT ? OFFSET ?
";
$stmt = $con->prepare($sql);
$types2 = $types . 'ii';
$params2 = array_merge($params, [$limit, $offset]);
$stmt->bind_param($types2, ...$params2);
$stmt->execute();
$res = $stmt->get_result();

$items = [];
while ($r = $res->fetch_assoc()) {
    $r['sno'] = (int)$r['sno'];
    $r['user_id'] = (int)$r['user_id'];
    $r['assigned_id'] = (int)$r['assigned_id'];
    $r['status'] = (int)$r['status'];
    $r['call_type_id'] = (int)$r['call_type_id'];
    $r['fault_photo_url'] = api_img_url($r['fault_photo'] ?? '');
    $r['sla'] = api_compute_sla($r['date'] ?? '', $r['u_amc'] ?? '', $r['status']);
    $items[] = $r;
}
$stmt->close();

api_ok($items, 'Tickets loaded.', 200, api_pagination_meta($page, $limit, $total));
