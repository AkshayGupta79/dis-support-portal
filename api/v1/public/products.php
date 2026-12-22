<?php
/**
 * GET /api/v1/public/products.php
 * Returns paginated product catalog.
 */
declare(strict_types=1);

require_once __DIR__ . '/../_core/bootstrap.php';

api_require_method('GET');
[$page, $limit, $offset] = api_pagination_params(20, 100);

$avail = $_GET['avail'] ?? '1';
$category = trim((string)($_GET['category'] ?? ''));
$where_parts = [];
$types = '';
$params = [];

if ($avail === '1' || $avail === '0') {
    $where_parts[] = 'availability = ?';
    $types .= 'i';
    $params[] = (int)$avail;
}
if ($category !== '' && strcasecmp($category, 'all') !== 0) {
    $where_parts[] = 'category = ?';
    $types .= 's';
    $params[] = $category;
}
$where = !empty($where_parts) ? ('WHERE ' . implode(' AND ', $where_parts)) : '';

$cnt_sql = "SELECT COUNT(*) AS cnt FROM product {$where}";
$cstmt = $con->prepare($cnt_sql);
if ($types !== '') {
    $cstmt->bind_param($types, ...$params);
}
$cstmt->execute();
$total = (int)($cstmt->get_result()->fetch_assoc()['cnt'] ?? 0);
$cstmt->close();

$sql = "SELECT sno, arn, name, image, price, detail, availability, category, stock_qty, is_ecommerce_visible FROM product {$where} ORDER BY sno DESC LIMIT ? OFFSET ?";
$stmt = $con->prepare($sql);
if ($types !== '') {
    $types2 = $types . 'ii';
    $params2 = array_merge($params, [$limit, $offset]);
    $stmt->bind_param($types2, ...$params2);
} else {
    $stmt->bind_param('ii', $limit, $offset);
}
$stmt->execute();
$res = $stmt->get_result();
$items = [];
while ($r = $res->fetch_assoc()) {
    $r['sno'] = (int)$r['sno'];
    $r['price'] = (float)$r['price'];
    $r['availability'] = (int)$r['availability'];
    $r['stock_qty'] = (int)($r['stock_qty'] ?? 0);
    $r['is_ecommerce_visible'] = (int)($r['is_ecommerce_visible'] ?? 1);
    $r['category'] = (string)($r['category'] ?? 'Other');
    $r['image_url'] = api_img_url($r['image'] ?? '');
    $items[] = $r;
}
$stmt->close();

api_ok($items, 'Products loaded.', 200, api_pagination_meta($page, $limit, $total));
