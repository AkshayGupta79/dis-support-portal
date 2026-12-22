<?php
/**
 * GET /api/v1/orders/index.php
 * Lists the authenticated client's hardware e-commerce orders and line items.
 */
declare(strict_types=1);

require_once __DIR__ . '/../_core/bootstrap.php';

api_require_method('GET');
$actor = api_require_auth($con, ['user']);
$uid = $actor['user_id'];
[$page, $limit, $offset] = api_pagination_params(20, 100);

$cs = $con->prepare("SELECT COUNT(*) AS cnt FROM `ecommerce_orders` WHERE user_id = ?");
$cs->bind_param('i', $uid);
$cs->execute();
$total = (int)($cs->get_result()->fetch_assoc()['cnt'] ?? 0);
$cs->close();

$stmt = $con->prepare("
    SELECT o.*, p.name AS primary_product_name, p.image AS primary_product_image
    FROM `ecommerce_orders` o
    LEFT JOIN `product` p ON p.sno = o.product_id
    WHERE o.user_id = ?
    ORDER BY o.id DESC
    LIMIT ? OFFSET ?
");
$stmt->bind_param('iii', $uid, $limit, $offset);
$stmt->execute();
$orders = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

foreach ($orders as &$ord) {
    $oid = (int)$ord['id'];
    $ord['id'] = $oid;
    $ord['total_amount'] = (float)$ord['total_amount'];
    $ord['primary_product_image_url'] = api_img_url($ord['primary_product_image'] ?? '');

    $ist = $con->prepare("
        SELECT i.id, i.product_id, i.quantity, i.unit_price, i.line_total, p.name AS product_name, p.image AS product_image
        FROM `ecommerce_order_items` i
        LEFT JOIN `product` p ON p.sno = i.product_id
        WHERE i.order_id = ?
        ORDER BY i.id ASC
    ");
    $items = [];
    if ($ist) {
        $ist->bind_param('i', $oid);
        $ist->execute();
        $items = $ist->get_result()->fetch_all(MYSQLI_ASSOC);
        $ist->close();
        foreach ($items as &$it) {
            $it['product_image_url'] = api_img_url($it['product_image'] ?? '');
            $it['unit_price'] = (float)$it['unit_price'];
            $it['line_total'] = (float)$it['line_total'];
        }
    }
    $ord['items'] = $items;
}

api_ok($orders, 'Orders loaded.', 200, api_pagination_meta($page, $limit, $total));
