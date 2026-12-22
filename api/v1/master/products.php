<?php
/**
 * GET/POST/PUT/DELETE /api/v1/master/products.php
 * Product catalog CRUD (Admin & Manager for writes; all authenticated for GET).
 */
declare(strict_types=1);

require_once __DIR__ . '/../_core/bootstrap.php';

$method = api_require_method(['GET', 'POST', 'PUT', 'DELETE']);
$actor = api_require_auth($con);

if ($method === 'GET') {
    [$page, $limit, $offset] = api_pagination_params(20, 100);
    $avail = api_param('avail', 'all');
    $where = '';
    $types = '';
    $params = [];
    if ($avail === '1' || $avail === '0') {
        $where = 'WHERE availability = ?';
        $types = 'i';
        $params[] = (int)$avail;
    }

    $cstmt = $con->prepare("SELECT COUNT(*) AS cnt FROM product {$where}");
    if ($types !== '') {
        $cstmt->bind_param($types, ...$params);
    }
    $cstmt->execute();
    $total = (int)($cstmt->get_result()->fetch_assoc()['cnt'] ?? 0);
    $cstmt->close();

    $stmt = $con->prepare("SELECT * FROM product {$where} ORDER BY sno DESC LIMIT ? OFFSET ?");
    $types2 = $types . 'ii';
    $params2 = array_merge($params, [$limit, $offset]);
    $stmt->bind_param($types2, ...$params2);
    $stmt->execute();
    $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    foreach ($rows as &$r) {
        $r['image_url'] = api_img_url($r['image'] ?? '');
    }
    api_ok($rows, 'Products loaded.', 200, api_pagination_meta($page, $limit, $total));
}

if (!in_array($actor['role'], ['admin', 'manager'], true)) {
    api_error('Forbidden: Admin or Manager role required.', 403);
}
if ($actor['role'] === 'manager') {
    $act = ($method === 'DELETE') ? 'delete' : ((api_int('sno', api_int('id', 0)) > 0) ? 'edit' : 'create');
    api_require_perm($con, $actor, 'products', $act);
}

if ($method === 'DELETE') {
    $sno = api_int('sno', 0);
    if ($sno <= 0) {
        api_error('Valid product sno is required.', 422);
    }
    $del = $con->prepare("DELETE FROM product WHERE sno = ?");
    $del->bind_param('i', $sno);
    $del->execute();
    $del->close();
    api_ok(['sno' => $sno], 'Product deleted.');
}

$sno = api_int('sno', 0);
$action = api_str('action');
if ($action === 'toggle' && $sno > 0) {
    $t = $con->prepare("UPDATE product SET availability = IF(availability = 1, 0, 1) WHERE sno = ?");
    $t->bind_param('i', $sno);
    $t->execute();
    $t->close();
    api_ok(['sno' => $sno], 'Product availability toggled.');
}

$name = api_str('name');
$price = api_float('price', 0.0);
$detail = api_str('detail');
$availability = api_int('availability', 1) ? 1 : 0;
if ($name === '') {
    api_error('Product name is required.', 422);
}

$img_name = null;
if (!empty($_FILES['image']['name'])) {
    $err = api_validate_upload($_FILES['image'], ['jpg', 'jpeg', 'png', 'webp'], 5242880);
    if ($err !== null) {
        api_error($err, 422);
    }
    $img_name = validate_and_upload_image($_FILES['image'], api_root_img_dir());
}

if ($sno > 0) {
    if ($img_name !== null) {
        $u = $con->prepare("UPDATE product SET name = ?, price = ?, detail = ?, availability = ?, image = ? WHERE sno = ?");
        $u->bind_param('sdsisi', $name, $price, $detail, $availability, $img_name, $sno);
    } else {
        $u = $con->prepare("UPDATE product SET name = ?, price = ?, detail = ?, availability = ? WHERE sno = ?");
        $u->bind_param('sdsii', $name, $price, $detail, $availability, $sno);
    }
    $u->execute();
    $u->close();
    api_ok(['sno' => $sno], 'Product updated.');
}

$img_val = $img_name ?? '';
$ins = $con->prepare("INSERT INTO product (name, image, price, detail, availability) VALUES (?, ?, ?, ?, ?)");
$ins->bind_param('ssdsi', $name, $img_val, $price, $detail, $availability);
$ins->execute();
$new_sno = (int)$con->insert_id;
$ins->close();
$arn = ensure_entity_arn($con, 'product', $new_sno, ['name' => $name]);

api_created(['sno' => $new_sno, 'arn' => $arn], 'Product created.');
