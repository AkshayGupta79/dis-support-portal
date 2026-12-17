<?php
/**
 * GET/POST/PUT /api/v1/master/call_types.php
 * Lists workflow stages (all authenticated); Admin can update stage metadata.
 */
declare(strict_types=1);

require_once __DIR__ . '/../_core/bootstrap.php';

$method = api_require_method(['GET', 'POST', 'PUT']);
$actor = api_require_auth($con);

if ($method === 'GET') {
    $res = mysqli_query($con, "
        SELECT ct.*, COUNT(t.sno) AS ticket_count
        FROM call_type ct
        LEFT JOIN ticket t ON t.call_type_id = ct.id
        GROUP BY ct.id
        ORDER BY ct.sort_order ASC, ct.id ASC
    ");
    $rows = $res ? mysqli_fetch_all($res, MYSQLI_ASSOC) : [];
    api_ok($rows, 'Call types loaded.');
}

if ($actor['role'] !== 'admin') {
    api_error('Forbidden: Admin access required.', 403);
}

$id = api_int('id', api_int('call_type_id', 0));
$name = api_str('name');
$color = api_str('color', '#4338ca');
$icon = api_str('icon', 'ri-price-tag-3-line');
$sort_order = api_int('sort_order', 0);
$status = api_int('status', 1);

if ($id <= 0 || $name === '') {
    api_error('Valid call_type id and name are required.', 422);
}

$upd = $con->prepare("UPDATE call_type SET name = ?, color = ?, icon = ?, sort_order = ?, status = ? WHERE id = ?");
$upd->bind_param('sssiii', $name, $color, $icon, $sort_order, $status, $id);
$upd->execute();
$upd->close();
ensure_entity_arn($con, 'call_type', $id, ['name' => $name]);

api_ok(['id' => $id, 'name' => $name], 'Call type updated.');
