<?php
include('header.php');
require_once __DIR__ . '/../includes/rbac_helper.php';
require_once __DIR__ . '/../includes/activity_helper.php';
core_ensure_schema($con);

$admin_id = (int)($u_user_id ?? 1);

// SAVE PAYMENT GATEWAY & WHATSAPP HOOK SETTINGS
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_gateway_settings'])) {
    verify_csrf();
    $keys = [
        'pg_provider'         => trim((string)($_POST['pg_provider'] ?? 'razorpay')),
        'pg_mode'             => trim((string)($_POST['pg_mode'] ?? 'test')),
        'pg_key_id'           => trim((string)($_POST['pg_key_id'] ?? '')),
        'pg_key_secret'       => trim((string)($_POST['pg_key_secret'] ?? '')),
        'whatsapp_enabled'    => isset($_POST['whatsapp_enabled']) ? '1' : '0',
        'whatsapp_api_url'    => trim((string)($_POST['whatsapp_api_url'] ?? '')),
        'whatsapp_api_token'  => trim((string)($_POST['whatsapp_api_token'] ?? '')),
    ];
    $st = $con->prepare("INSERT INTO `gateway_settings` (setting_key, setting_value) VALUES (?, ?) ON DUPLICATE KEY UPDATE setting_value = VALUES(setting_value)");
    foreach ($keys as $k => $v) {
        if (($k === 'pg_key_secret' || $k === 'whatsapp_api_token') && $v === '') {
            continue; // Keep existing secret if left blank
        }
        $st->bind_param("ss", $k, $v);
        $st->execute();
    }
    $st->close();
    log_activity($con, 'Admin', $admin_id, 'gateway_settings_updated', 'gateway_settings', 0, null, ['pg_provider' => $keys['pg_provider'], 'pg_mode' => $keys['pg_mode'], 'whatsapp_enabled' => $keys['whatsapp_enabled']]);
    echo "<script>window.location.href='orders.php?saved=cfg';</script>";
    exit;
}

// CREATE ORDER (Admin Assisted / Walk-In / E-Commerce)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['create_order'])) {
    verify_csrf();
    $uid = (int)($_POST['user_id'] ?? 0);
    $pid = (int)($_POST['product_id'] ?? 0);
    $qty = max(1, (int)($_POST['quantity'] ?? 1));
    $addr = trim((string)($_POST['shipping_address'] ?? ''));

    if ($uid > 0 && $pid > 0) {
        $ps = $con->prepare("SELECT price FROM `product` WHERE sno = ?");
        $ps->bind_param("i", $pid);
        $ps->execute();
        $pr = $ps->get_result()->fetch_assoc();
        $ps->close();
        if ($pr) {
            $uprice = (float)$pr['price'];
            $tot = $uprice * $qty;
            $ord_no = 'ORD-' . date('Ymd') . '-' . strtoupper(bin2hex(random_bytes(3)));
            $st = $con->prepare("INSERT INTO `ecommerce_orders` (order_number, user_id, product_id, quantity, unit_price, total_amount, shipping_address) VALUES (?, ?, ?, ?, ?, ?, ?)");
            $st->bind_param("siiidds", $ord_no, $uid, $pid, $qty, $uprice, $tot, $addr);
            $st->execute();
            $oid = (int)$con->insert_id;
            $st->close();
            if ($oid > 0) {
                $ist = $con->prepare("INSERT INTO `ecommerce_order_items` (order_id, product_id, quantity, unit_price, line_total) VALUES (?, ?, ?, ?, ?)");
                $ist->bind_param("iiidd", $oid, $pid, $qty, $uprice, $tot);
                $ist->execute();
                $ist->close();
            }
            log_activity($con, 'Admin', $admin_id, 'ecommerce_order_created', 'ecommerce_orders', $oid, null, ['order_number' => $ord_no, 'total' => $tot]);
        }
    }
    echo "<script>window.location.href='orders.php?saved=order';</script>";
    exit;
}

// UPDATE ORDER / PAYMENT STATUS (+ AUTO STOCK DEDUCTION ON CONFIRMED PAYMENT)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_order_status'])) {
    verify_csrf();
    $oid = (int)($_POST['order_id'] ?? 0);
    $ost = in_array($_POST['order_status'] ?? '', ['pending', 'confirmed', 'packed', 'shipped', 'delivered', 'cancelled'], true) ? $_POST['order_status'] : 'pending';
    $pst = in_array($_POST['payment_status'] ?? '', ['pending', 'paid', 'failed', 'refunded'], true) ? $_POST['payment_status'] : 'pending';
    if ($oid > 0) {
        mysqli_begin_transaction($con);
        try {
            $oq_cur = $con->prepare("SELECT product_id, quantity, stock_deducted FROM `ecommerce_orders` WHERE id=? FOR UPDATE");
            $oq_cur->bind_param("i", $oid);
            $oq_cur->execute();
            $cur_ord = $oq_cur->get_result()->fetch_assoc();
            $oq_cur->close();

            $deducted = (int)($cur_ord['stock_deducted'] ?? 0);
            if ($pst === 'paid' && $deducted === 0 && $cur_ord) {
                $items_q = $con->prepare("SELECT product_id, quantity FROM `ecommerce_order_items` WHERE order_id = ?");
                $items_q->bind_param("i", $oid);
                $items_q->execute();
                $items_res = $items_q->get_result()->fetch_all(MYSQLI_ASSOC);
                $items_q->close();
                if (empty($items_res) && !empty($cur_ord['product_id'])) {
                    $items_res = [['product_id' => (int)$cur_ord['product_id'], 'quantity' => (int)$cur_ord['quantity']]];
                }
                $stk_upd = $con->prepare("UPDATE `product` SET stock_qty = GREATEST(0, stock_qty - ?) WHERE sno = ?");
                foreach ($items_res as $it) {
                    $q_val = max(1, (int)$it['quantity']);
                    $p_val = (int)$it['product_id'];
                    $stk_upd->bind_param("ii", $q_val, $p_val);
                    $stk_upd->execute();
                }
                $stk_upd->close();
                $deducted = 1;
            }

            $st = $con->prepare("UPDATE `ecommerce_orders` SET order_status=?, payment_status=?, stock_deducted=? WHERE id=?");
            $st->bind_param("ssii", $ost, $pst, $deducted, $oid);
            $st->execute();
            $st->close();
            mysqli_commit($con);
            log_activity($con, 'Admin', $admin_id, 'ecommerce_order_updated', 'ecommerce_orders', $oid, null, ['order_status' => $ost, 'payment_status' => $pst, 'stock_deducted' => $deducted]);
        } catch (Throwable $ex) {
            mysqli_rollback($con);
        }
    }
    echo "<script>window.location.href='orders.php?saved=upd';</script>";
    exit;
}

$cfg = [];
$cq = mysqli_query($con, "SELECT setting_key, setting_value FROM `gateway_settings`");
if ($cq) { while ($r = mysqli_fetch_assoc($cq)) $cfg[$r['setting_key']] = $r['setting_value']; }

$orders = [];
$oq = mysqli_query($con, "
    SELECT o.*, u.fname, u.lname, p.name AS product_name
    FROM `ecommerce_orders` o
    LEFT JOIN `user` u ON u.sno = o.user_id
    LEFT JOIN `product` p ON p.sno = o.product_id
    ORDER BY o.id DESC LIMIT 150
");
if ($oq) { while ($r = mysqli_fetch_assoc($oq)) $orders[] = $r; }

$users = [];
$uq = mysqli_query($con, "SELECT sno, fname, lname FROM `user` WHERE status != '0' ORDER BY fname ASC");
if ($uq) { while ($r = mysqli_fetch_assoc($uq)) $users[] = $r; }

$products = [];
$pq = mysqli_query($con, "SELECT sno, name, price FROM `product` WHERE availability = 1 ORDER BY name ASC");
if ($pq) { while ($r = mysqli_fetch_assoc($pq)) $products[] = $r; }
?>

<div class="main-content">
<div class="page-content">
<div class="container-fluid">

    <div class="d-flex justify-content-between align-items-center mb-3">
        <div>
            <h4 class="mb-1 fw-bold">Hardware E-Commerce Orders &amp; Gateway Config</h4>
            <p class="text-muted mb-0 fs-13">Manage hardware orders, payment status, Payment Gateway keys, and WhatsApp notification hooks.</p>
        </div>
    </div>

    <?php if (!empty($_GET['saved'])): ?>
        <div class="alert alert-success alert-dismissible fade show">Updated successfully.<button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>
    <?php endif; ?>

    <div class="row g-3">
        <div class="col-lg-4">
            <div class="card mb-3">
                <div class="card-header"><h5 class="card-title mb-0">Create Hardware Order</h5></div>
                <div class="card-body">
                    <form method="POST">
                        <?php echo csrf_field(); ?>
                        <div class="mb-2">
                            <label class="form-label fs-12">Client</label>
                            <select name="user_id" class="form-select form-select-sm" required>
                                <option value="">-- Select Client --</option>
                                <?php foreach ($users as $u): ?>
                                    <option value="<?php echo (int)$u['sno']; ?>"><?php echo htmlspecialchars(trim($u['fname'] . ' ' . $u['lname']), ENT_QUOTES, 'UTF-8'); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="mb-2">
                            <label class="form-label fs-12">Hardware Product</label>
                            <select name="product_id" class="form-select form-select-sm" required>
                                <option value="">-- Select Product --</option>
                                <?php foreach ($products as $p): ?>
                                    <option value="<?php echo (int)$p['sno']; ?>"><?php echo htmlspecialchars($p['name'] . ' (₹' . $p['price'] . ')', ENT_QUOTES, 'UTF-8'); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="mb-2">
                            <label class="form-label fs-12">Quantity</label>
                            <input type="number" name="quantity" class="form-control form-control-sm" value="1" min="1" required>
                        </div>
                        <div class="mb-3">
                            <label class="form-label fs-12">Shipping Address</label>
                            <textarea name="shipping_address" class="form-control form-control-sm" rows="2"></textarea>
                        </div>
                        <button type="submit" name="create_order" class="btn btn-primary btn-sm w-100">Create Order</button>
                    </form>
                </div>
            </div>

            <div class="card">
                <div class="card-header"><h5 class="card-title mb-0">Payment Gateway &amp; WhatsApp Hook</h5></div>
                <div class="card-body">
                    <form method="POST">
                        <?php echo csrf_field(); ?>
                        <div class="row g-2 mb-2">
                            <div class="col-6">
                                <label class="form-label fs-12">Gateway</label>
                                <select name="pg_provider" class="form-select form-select-sm">
                                    <?php foreach (['razorpay', 'cashfree', 'payu', 'manual'] as $gp): ?>
                                        <option value="<?php echo $gp; ?>" <?php echo ($cfg['pg_provider'] ?? 'razorpay') === $gp ? 'selected' : ''; ?>><?php echo strtoupper($gp); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-6">
                                <label class="form-label fs-12">Mode</label>
                                <select name="pg_mode" class="form-select form-select-sm">
                                    <option value="test" <?php echo ($cfg['pg_mode'] ?? 'test') === 'test' ? 'selected' : ''; ?>>Test / Sandbox</option>
                                    <option value="live" <?php echo ($cfg['pg_mode'] ?? 'test') === 'live' ? 'selected' : ''; ?>>Live</option>
                                </select>
                            </div>
                        </div>
                        <div class="mb-2">
                            <label class="form-label fs-12">Gateway Key ID</label>
                            <input type="text" name="pg_key_id" class="form-control form-control-sm" value="<?php echo htmlspecialchars($cfg['pg_key_id'] ?? '', ENT_QUOTES, 'UTF-8'); ?>">
                        </div>
                        <div class="mb-3">
                            <label class="form-label fs-12">Gateway Secret (leave blank to keep)</label>
                            <input type="password" name="pg_key_secret" class="form-control form-control-sm" placeholder="••••••••">
                        </div>
                        <hr class="my-2">
                        <div class="form-check form-switch mb-2">
                            <input class="form-check-input" type="checkbox" name="whatsapp_enabled" id="wa_en" value="1" <?php echo ($cfg['whatsapp_enabled'] ?? '0') === '1' ? 'checked' : ''; ?>>
                            <label class="form-check-label fs-12" for="wa_en">Enable WhatsApp Notification Hook</label>
                        </div>
                        <div class="mb-2">
                            <label class="form-label fs-12">WhatsApp Webhook / API URL</label>
                            <input type="url" name="whatsapp_api_url" class="form-control form-control-sm" value="<?php echo htmlspecialchars($cfg['whatsapp_api_url'] ?? '', ENT_QUOTES, 'UTF-8'); ?>" placeholder="https://...">
                        </div>
                        <div class="mb-3">
                            <label class="form-label fs-12">WhatsApp Bearer Token (leave blank to keep)</label>
                            <input type="password" name="whatsapp_api_token" class="form-control form-control-sm" placeholder="••••••••">
                        </div>
                        <button type="submit" name="save_gateway_settings" class="btn btn-dark btn-sm w-100">Save Settings</button>
                    </form>
                </div>
            </div>
        </div>

        <div class="col-lg-8">
            <div class="card">
                <div class="card-header"><h5 class="card-title mb-0">Hardware Orders</h5></div>
                <div class="card-body table-responsive">
                    <table class="table table-sm table-bordered align-middle fs-12">
                        <thead class="table-light">
                            <tr><th>Order #</th><th>Client</th><th>Product</th><th>Total</th><th>Status &amp; Payment</th></tr>
                        </thead>
                        <tbody>
                            <?php if (empty($orders)): ?>
                                <tr><td colspan="5" class="text-center text-muted py-3">No hardware orders yet.</td></tr>
                            <?php else: foreach ($orders as $o): ?>
                                <tr>
                                    <td class="fw-semibold"><?php echo htmlspecialchars($o['order_number'], ENT_QUOTES, 'UTF-8'); ?></td>
                                    <td><?php echo htmlspecialchars(trim(($o['fname'] ?? '') . ' ' . ($o['lname'] ?? '')), ENT_QUOTES, 'UTF-8'); ?></td>
                                    <td><?php echo htmlspecialchars(($o['product_name'] ?? 'Product') . ' x' . $o['quantity'], ENT_QUOTES, 'UTF-8'); ?></td>
                                    <td>₹<?php echo number_format((float)$o['total_amount'], 2); ?></td>
                                    <td>
                                        <form method="POST" class="d-flex gap-1 align-items-center">
                                            <?php echo csrf_field(); ?>
                                            <input type="hidden" name="order_id" value="<?php echo (int)$o['id']; ?>">
                                            <select name="order_status" class="form-select form-select-sm" style="width:auto;">
                                                <?php foreach (['pending', 'confirmed', 'packed', 'shipped', 'delivered', 'cancelled'] as $os): ?>
                                                    <option value="<?php echo $os; ?>" <?php echo $o['order_status'] === $os ? 'selected' : ''; ?>><?php echo $os; ?></option>
                                                <?php endforeach; ?>
                                            </select>
                                            <select name="payment_status" class="form-select form-select-sm" style="width:auto;">
                                                <?php foreach (['pending', 'paid', 'failed', 'refunded'] as $ps): ?>
                                                    <option value="<?php echo $ps; ?>" <?php echo $o['payment_status'] === $ps ? 'selected' : ''; ?>><?php echo $ps; ?></option>
                                                <?php endforeach; ?>
                                            </select>
                                            <button type="submit" name="update_order_status" class="btn btn-sm btn-success">Save</button>
                                        </form>
                                    </td>
                                </tr>
                            <?php endforeach; endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

</div>
</div>
</div>

<?php include('footer.php'); ?>
