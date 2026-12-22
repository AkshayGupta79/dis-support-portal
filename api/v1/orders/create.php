<?php
/**
 * POST /api/v1/orders/create.php
 * Hardware E-Commerce checkout: validates stock, deducts stock_qty, creates ecommerce_orders + items, logs activity & notifications.
 */
declare(strict_types=1);

require_once __DIR__ . '/../_core/bootstrap.php';

api_require_method('POST');
$actor = api_require_auth($con, ['user']);
$uid = $actor['user_id'];
$profile = $actor['profile'];

$items_in = api_param('items', []);
if (!is_array($items_in) || empty($items_in)) {
    api_error('Cart items array is required.', 422);
}

$shipping_address = api_str('shipping_address', (string)($profile['address'] ?? ''));
if ($shipping_address === '') {
    api_error('Shipping address is required.', 422);
}
$gateway = substr(strtolower(api_str('payment_method', 'online')), 0, 40);

$clean_items = [];
foreach ($items_in as $entry) {
    if (!is_array($entry)) {
        continue;
    }
    $pid = (int)($entry['product_id'] ?? $entry['sno'] ?? 0);
    $qty = (int)($entry['quantity'] ?? 1);
    if ($pid > 0 && $qty > 0) {
        $clean_items[$pid] = ($clean_items[$pid] ?? 0) + $qty;
    }
}
if (empty($clean_items)) {
    api_error('No valid cart items provided.', 422);
}

$ord_no = 'ORD-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(3)));
$txn_id = 'ECOM-PAY-' . strtoupper(bin2hex(random_bytes(5)));

$con->begin_transaction();
try {
    $line_records = [];
    $grand_total = 0.0;
    $total_qty = 0;
    $first_pid = 0;
    $first_price = 0.0;

    foreach ($clean_items as $pid => $qty) {
        $ps = $con->prepare("SELECT sno, name, price, stock_qty, availability FROM `product` WHERE sno = ? LIMIT 1 FOR UPDATE");
        $ps->bind_param('i', $pid);
        $ps->execute();
        $prod = $ps->get_result()->fetch_assoc();
        $ps->close();

        if (!$prod || (int)$prod['availability'] !== 1) {
            throw new \RuntimeException("Product #{$pid} is unavailable.");
        }
        $stock = (int)($prod['stock_qty'] ?? 0);
        if ($stock > 0 && $qty > $stock) {
            throw new \RuntimeException("Insufficient stock for {$prod['name']} (Available: {$stock}).");
        }

        $unit = (float)$prod['price'];
        $line = $unit * $qty;
        $grand_total += $line;
        $total_qty += $qty;
        if ($first_pid === 0) {
            $first_pid = $pid;
            $first_price = $unit;
        }
        $line_records[] = [
            'product_id' => $pid,
            'name'       => (string)$prod['name'],
            'quantity'   => $qty,
            'unit_price' => $unit,
            'line_total' => $line,
            'has_stock'  => $stock > 0,
        ];
    }

    $ost = $con->prepare("
        INSERT INTO `ecommerce_orders` (order_number, user_id, product_id, quantity, unit_price, total_amount, payment_status, order_status, shipping_address, stock_deducted)
        VALUES (?, ?, ?, ?, ?, ?, 'paid', 'confirmed', ?, 1)
    ");
    $ost->bind_param('siiidds', $ord_no, $uid, $first_pid, $total_qty, $first_price, $grand_total, $shipping_address);
    $ost->execute();
    $order_id = (int)$con->insert_id;
    $ost->close();

    $ist = $con->prepare("INSERT INTO `ecommerce_order_items` (order_id, product_id, quantity, unit_price, line_total) VALUES (?, ?, ?, ?, ?)");
    $dst = $con->prepare("UPDATE `product` SET stock_qty = GREATEST(0, stock_qty - ?) WHERE sno = ?");

    foreach ($line_records as $lr) {
        $ist->bind_param('iiidd', $order_id, $lr['product_id'], $lr['quantity'], $lr['unit_price'], $lr['line_total']);
        $ist->execute();

        if ($lr['has_stock']) {
            $dst->bind_param('ii', $lr['quantity'], $lr['product_id']);
            $dst->execute();
        }
    }
    $ist->close();
    $dst->close();

    $pt = $con->prepare("INSERT INTO `payment_transactions` (reference_type, reference_id, user_id, gateway, gateway_txn_id, amount, status, created_at) VALUES ('order', ?, ?, ?, ?, ?, 'success', NOW())");
    $pt->bind_param('sissd', $ord_no, $uid, $gateway, $txn_id, $grand_total);
    $pt->execute();
    $pt->close();

    $con->commit();
} catch (\RuntimeException $re) {
    $con->rollback();
    api_error($re->getMessage(), 422);
} catch (\Throwable $e) {
    $con->rollback();
    throw $e;
}

log_activity($con, 'User', $uid, 'ecommerce_order_placed', 'ecommerce_orders', $order_id, null, [
    'order_number' => $ord_no,
    'total'        => $grand_total,
    'txn_id'       => $txn_id,
]);

if (!empty($profile['mobile'])) {
    send_whatsapp_notification($con, (string)$profile['mobile'], "Order {$ord_no} confirmed (₹" . number_format($grand_total, 2) . "). Thank you for shopping with DIS Support!", 'order_confirmed');
}
addNotification($con, 'User', $uid, 'Order Confirmed', "Order {$ord_no} of ₹" . number_format($grand_total, 2) . " has been confirmed.", 'orders.php');
$ar = mysqli_query($con, "SELECT sno FROM `admin` WHERE status = 0");
if ($ar) {
    while ($a = mysqli_fetch_assoc($ar)) {
        addNotification($con, 'Admin', (int)$a['sno'], 'New E-Commerce Order', "Order {$ord_no} placed (₹" . number_format($grand_total, 2) . ").", 'orders.php');
    }
}

api_created([
    'order_id'       => $order_id,
    'order_number'   => $ord_no,
    'transaction_id' => $txn_id,
    'total_amount'   => $grand_total,
    'order_status'   => 'confirmed',
    'payment_status' => 'paid',
], 'Order placed successfully.');
