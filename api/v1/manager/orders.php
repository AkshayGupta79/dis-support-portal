<?php
/**
 * GET/POST /api/v1/manager/orders.php
 * Permission-gated Hardware E-Commerce Orders list and fulfillment status updates.
 */
declare(strict_types=1);

require_once __DIR__ . '/../_core/bootstrap.php';

$method = api_require_method(['GET', 'POST']);
$actor = api_require_auth($con, ['manager', 'admin']);
$uid = (int)$actor['user_id'];

if ($method === 'GET') {
    api_require_perm($con, $actor, 'orders', 'view');
    [$page, $limit, $offset] = api_pagination_params(20, 100);
    $status = api_str('status');

    $where = '';
    $types = '';
    $params = [];
    if ($status !== '' && in_array($status, ['Pending', 'Confirmed', 'Packed', 'Shipped', 'Delivered', 'Cancelled'], true)) {
        $where = 'WHERE o.order_status = ?';
        $types = 's';
        $params[] = $status;
    }

    $cs = $con->prepare("SELECT COUNT(*) AS cnt FROM `ecommerce_orders` o {$where}");
    if ($types !== '') {
        $cs->bind_param($types, ...$params);
    }
    $cs->execute();
    $total = (int)($cs->get_result()->fetch_assoc()['cnt'] ?? 0);
    $cs->close();

    $sql = "
        SELECT o.*, u.fname AS u_fname, u.lname AS u_lname, u.email AS u_email, u.mobile AS u_mobile,
               p.name AS primary_product_name, p.image AS primary_product_image
        FROM `ecommerce_orders` o
        LEFT JOIN `user` u ON u.sno = o.user_id
        LEFT JOIN `product` p ON p.sno = o.product_id
        {$where}
        ORDER BY o.id DESC
        LIMIT ? OFFSET ?
    ";
    $st = $con->prepare($sql);
    $types2 = $types . 'ii';
    $params2 = array_merge($params, [$limit, $offset]);
    $st->bind_param($types2, ...$params2);
    $st->execute();
    $orders = $st->get_result()->fetch_all(MYSQLI_ASSOC);
    $st->close();

    foreach ($orders as &$ord) {
        $ord['id'] = (int)$ord['id'];
        $ord['total_amount'] = (float)$ord['total_amount'];
        $ord['primary_product_image_url'] = api_img_url($ord['primary_product_image'] ?? '');
    }

    api_ok($orders, 'Orders loaded.', 200, api_pagination_meta($page, $limit, $total));
}

api_require_perm($con, $actor, 'orders', 'edit');
$order_id = api_int('order_id', 0);
$new_status = api_str('order_status');
$allowed = ['Confirmed', 'Packed', 'Shipped', 'Delivered', 'Cancelled'];
if ($order_id <= 0 || !in_array($new_status, $allowed, true)) {
    api_error('Valid order_id and order_status (Confirmed, Packed, Shipped, Delivered, Cancelled) are required.', 422);
}

$chk = $con->prepare("SELECT id, user_id, order_status FROM `ecommerce_orders` WHERE id = ? LIMIT 1");
$chk->bind_param('i', $order_id);
$chk->execute();
$ord = $chk->get_result()->fetch_assoc();
$chk->close();
if (!$ord) {
    api_error('Order not found.', 404);
}

$up = $con->prepare("UPDATE `ecommerce_orders` SET order_status = ?, updated_at = NOW() WHERE id = ?");
$up->bind_param('si', $new_status, $order_id);
$up->execute();
$up->close();

log_activity($con, $actor['role'], $uid, 'order_status_update', 'ecommerce_orders', $order_id, ['order_status' => $ord['order_status']], ['order_status' => $new_status]);
addNotification($con, 'User', (int)$ord['user_id'], 'Order Status Updated', "Order #{$order_id} is now {$new_status}.", 'user/orders.php');

api_ok(['order_id' => $order_id, 'order_status' => $new_status], 'Order status updated.');
