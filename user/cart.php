<?php
include('header.php');
require_once __DIR__ . '/../includes/activity_helper.php';
require_once __DIR__ . '/../includes/mailer_helper.php';
require_once __DIR__ . '/../includes/whatsapp_helper.php';
core_ensure_schema($con);

if (!isset($_SESSION['user_cart']) || !is_array($_SESSION['user_cart'])) {
    $_SESSION['user_cart'] = [];
}

// ADD ITEM VIA GET (?add=sno)
if (isset($_GET['add']) && ctype_digit((string)$_GET['add'])) {
    $pid = (int)$_GET['add'];
    $qty = isset($_GET['qty']) && ctype_digit((string)$_GET['qty']) ? max(1, (int)$_GET['qty']) : 1;
    $ps = $con->prepare("SELECT sno FROM `product` WHERE sno = ? AND availability = 1 LIMIT 1");
    $ps->bind_param("i", $pid);
    $ps->execute();
    if ($ps->get_result()->fetch_assoc()) {
        $_SESSION['user_cart'][$pid] = ($_SESSION['user_cart'][$pid] ?? 0) + $qty;
    }
    $ps->close();
    echo "<script>window.location.href='cart.php';</script>";
    exit;
}

// REMOVE ITEM
if (isset($_GET['remove']) && ctype_digit((string)$_GET['remove'])) {
    unset($_SESSION['user_cart'][(int)$_GET['remove']]);
    echo "<script>window.location.href='cart.php';</script>";
    exit;
}

// CHECKOUT & PAYMENT GATEWAY
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['checkout_order'])) {
    if (!user_verify_csrf($_POST['csrf_token'] ?? '')) {
        die("<script>alert('Invalid security token.');window.location.href='cart.php';</script>");
    }
    $shipping = trim((string)($_POST['shipping_address'] ?? $u_address ?? ''));
    if (empty($_SESSION['user_cart'])) {
        echo "<script>alert('Your cart is empty.');window.location.href='cart.php';</script>";
        exit;
    }

    $ids = array_map('intval', array_keys($_SESSION['user_cart']));
    $id_list = implode(',', $ids);
    $prod_rows = [];
    $pq = mysqli_query($con, "SELECT sno, name, price, stock_qty FROM `product` WHERE sno IN ({$id_list}) AND availability = 1");
    if ($pq) {
        while ($r = mysqli_fetch_assoc($pq)) $prod_rows[(int)$r['sno']] = $r;
    }

    $grand_total = 0.0;
    $items = [];
    foreach ($_SESSION['user_cart'] as $pid => $qty) {
        if (!isset($prod_rows[$pid])) continue;
        $q = max(1, (int)$qty);
        $up = (float)$prod_rows[$pid]['price'];
        $lt = $up * $q;
        $grand_total += $lt;
        $items[] = ['pid' => $pid, 'name' => $prod_rows[$pid]['name'], 'qty' => $q, 'unit_price' => $up, 'line_total' => $lt];
    }

    if (!empty($items)) {
        $ord_no = 'ORD-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(3)));
        $txn_id = 'PG-' . date('YmdHis') . '-' . strtoupper(bin2hex(random_bytes(3)));
        $first = $items[0];
        $total_qty = array_sum(array_column($items, 'qty'));

        mysqli_begin_transaction($con);
        try {
            $ost = $con->prepare("INSERT INTO `ecommerce_orders` (order_number, user_id, product_id, quantity, unit_price, total_amount, payment_status, order_status, shipping_address, stock_deducted) VALUES (?, ?, ?, ?, ?, ?, 'paid', 'confirmed', ?, 1)");
            $ost->bind_param("siiidds", $ord_no, $u_user_id, $first['pid'], $total_qty, $first['unit_price'], $grand_total, $shipping);
            $ost->execute();
            $oid = (int)$con->insert_id;
            $ost->close();

            $ist = $con->prepare("INSERT INTO `ecommerce_order_items` (order_id, product_id, quantity, unit_price, line_total) VALUES (?, ?, ?, ?, ?)");
            $stk = $con->prepare("UPDATE `product` SET stock_qty = GREATEST(0, stock_qty - ?) WHERE sno = ?");
            foreach ($items as $it) {
                $ist->bind_param("iiidd", $oid, $it['pid'], $it['qty'], $it['unit_price'], $it['line_total']);
                $ist->execute();
                $stk->bind_param("ii", $it['qty'], $it['pid']);
                $stk->execute();
            }
            $ist->close();
            $stk->close();

            $pt = $con->prepare("INSERT INTO `payment_transactions` (reference_type, reference_id, user_id, gateway, gateway_txn_id, amount, status) VALUES ('order', ?, ?, 'online', ?, ?, 'success')");
            $pt->bind_param("sisd", $ord_no, $u_user_id, $txn_id, $grand_total);
            $pt->execute();
            $pt->close();

            mysqli_commit($con);
            $_SESSION['user_cart'] = [];
            log_activity($con, 'User', $u_user_id, 'ecommerce_order_placed', 'ecommerce_orders', $oid, null, ['order_number' => $ord_no, 'total' => $grand_total, 'txn_id' => $txn_id]);

            if (!empty($useremail)) {
                send_custom_notification_email($useremail, "[DIS-Ticket] Order Confirmed ({$ord_no})", "<p>Thank you! Your hardware order <strong>{$ord_no}</strong> of <strong>₹" . number_format($grand_total, 2) . "</strong> is confirmed. Payment Ref: {$txn_id}</p>");
            }
            if (!empty($u_mobile)) {
                send_whatsapp_notification($con, $u_mobile, "DIS-Ticket: Order {$ord_no} (Rs.{$grand_total}) confirmed! Track in My Orders.", 'order_placed');
            }
            echo "<script>window.location.href='orders.php?placed=" . urlencode($ord_no) . "';</script>";
            exit;
        } catch (Throwable $e) {
            mysqli_rollback($con);
        }
    }
}

$cart_items = [];
$cart_total = 0.0;
if (!empty($_SESSION['user_cart'])) {
    $ids = array_map('intval', array_keys($_SESSION['user_cart']));
    $id_list = implode(',', $ids);
    $cq = mysqli_query($con, "SELECT sno, name, price, image, category FROM `product` WHERE sno IN ({$id_list})");
    if ($cq) {
        while ($p = mysqli_fetch_assoc($cq)) {
            $qty = max(1, (int)($_SESSION['user_cart'][(int)$p['sno']] ?? 1));
            $sub = (float)$p['price'] * $qty;
            $cart_total += $sub;
            $p['qty'] = $qty;
            $p['subtotal'] = $sub;
            $cart_items[] = $p;
        }
    }
}
?>

<div class="main-content">
<div class="page-content">
<div class="container-fluid">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <h4 class="mb-0 fw-bold">Shopping Cart &amp; Checkout</h4>
        <a href="product.php" class="btn btn-sm btn-outline-primary">Continue Shopping</a>
    </div>

    <?php if (empty($cart_items)): ?>
        <div class="card"><div class="card-body text-center py-5">
            <i class="ri-shopping-cart-line fs-36 text-muted"></i>
            <h5 class="mt-2">Your cart is empty</h5>
            <a href="product.php" class="btn btn-primary mt-2">Browse Hardware Store</a>
        </div></div>
    <?php else: ?>
        <div class="row g-3">
            <div class="col-lg-8">
                <div class="card"><div class="card-body table-responsive">
                    <table class="table table-bordered align-middle fs-13 mb-0">
                        <thead class="table-light"><tr><th>Product</th><th>Price</th><th>Qty</th><th>Subtotal</th><th></th></tr></thead>
                        <tbody>
                            <?php foreach ($cart_items as $ci): ?>
                            <tr>
                                <td class="fw-semibold"><?php echo htmlspecialchars($ci['name'], ENT_QUOTES, 'UTF-8'); ?> <span class="badge bg-info-subtle text-info"><?php echo htmlspecialchars($ci['category'] ?? 'Other', ENT_QUOTES, 'UTF-8'); ?></span></td>
                                <td>₹<?php echo number_format((float)$ci['price'], 2); ?></td>
                                <td><?php echo (int)$ci['qty']; ?></td>
                                <td class="fw-bold">₹<?php echo number_format((float)$ci['subtotal'], 2); ?></td>
                                <td><a href="cart.php?remove=<?php echo (int)$ci['sno']; ?>" class="btn btn-sm btn-soft-danger">Remove</a></td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div></div>
            </div>
            <div class="col-lg-4">
                <div class="card"><div class="card-header"><h5 class="card-title mb-0">Checkout Summary</h5></div>
                <div class="card-body">
                    <div class="d-flex justify-content-between mb-3 fs-15">
                        <span>Total Payable:</span>
                        <strong class="text-success">₹<?php echo number_format($cart_total, 2); ?></strong>
                    </div>
                    <form method="POST">
                        <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars(user_csrf_token(), ENT_QUOTES, 'UTF-8'); ?>">
                        <div class="mb-3">
                            <label class="form-label fs-12">Shipping / Delivery Address</label>
                            <textarea name="shipping_address" class="form-control" rows="3" required><?php echo htmlspecialchars((string)($u_address ?? ''), ENT_QUOTES, 'UTF-8'); ?></textarea>
                        </div>
                        <button type="submit" name="checkout_order" class="btn btn-success w-100"><i class="ri-secure-payment-line me-1"></i> Pay &amp; Place Order</button>
                    </form>
                </div></div>
            </div>
        </div>
    <?php endif; ?>
</div>
</div>
</div>
<?php include('footer.php'); ?>
