<?php
include('header.php');
require_perm('orders', 'view');
require_once __DIR__ . '/../includes/activity_helper.php';
core_ensure_schema($con);

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_order_status'])) {
    verify_csrf();
    require_perm('orders', 'edit');
    $oid = (int)($_POST['order_id'] ?? 0);
    $ost = in_array($_POST['order_status'] ?? '', ['pending', 'confirmed', 'shipped', 'delivered', 'cancelled'], true) ? $_POST['order_status'] : 'pending';
    $pst = in_array($_POST['payment_status'] ?? '', ['pending', 'paid', 'failed', 'refunded'], true) ? $_POST['payment_status'] : 'pending';
    if ($oid > 0) {
        $st = $con->prepare("UPDATE `ecommerce_orders` SET order_status=?, payment_status=? WHERE id=?");
        $st->bind_param("ssi", $ost, $pst, $oid);
        $st->execute();
        $st->close();
        log_activity($con, 'Manager', $u_user_id, 'ecommerce_order_updated', 'ecommerce_orders', $oid, null, ['order_status' => $ost, 'payment_status' => $pst]);
    }
    echo "<script>window.location.href='orders.php?saved=1';</script>";
    exit;
}

$orders = [];
$oq = mysqli_query($con, "
    SELECT o.*, u.fname, u.lname, p.name AS product_name
    FROM `ecommerce_orders` o
    LEFT JOIN `user` u ON u.sno = o.user_id
    LEFT JOIN `product` p ON p.sno = o.product_id
    ORDER BY o.id DESC LIMIT 150
");
if ($oq) { while ($r = mysqli_fetch_assoc($oq)) $orders[] = $r; }
?>

<div class="main-content">
<div class="page-content">
<div class="container-fluid">
    <h4 class="mb-3 fw-bold">Hardware E-Commerce Orders</h4>
    <?php if (!empty($_GET['saved'])): ?><div class="alert alert-success">Order updated.</div><?php endif; ?>
    <div class="card">
        <div class="card-body table-responsive">
            <table class="table table-sm table-bordered align-middle fs-12">
                <thead class="table-light"><tr><th>Order #</th><th>Client</th><th>Product</th><th>Total</th><th>Status</th></tr></thead>
                <tbody>
                    <?php foreach ($orders as $o): ?>
                    <tr>
                        <td class="fw-semibold"><?php echo htmlspecialchars($o['order_number'], ENT_QUOTES, 'UTF-8'); ?></td>
                        <td><?php echo htmlspecialchars(trim(($o['fname'] ?? '') . ' ' . ($o['lname'] ?? '')), ENT_QUOTES, 'UTF-8'); ?></td>
                        <td><?php echo htmlspecialchars(($o['product_name'] ?? 'Product') . ' x' . $o['quantity'], ENT_QUOTES, 'UTF-8'); ?></td>
                        <td>₹<?php echo number_format((float)$o['total_amount'], 2); ?></td>
                        <td>
                            <?php if (has_perm('orders', 'edit')): ?>
                            <form method="POST" class="d-flex gap-1">
                                <?php echo csrf_field(); ?>
                                <input type="hidden" name="order_id" value="<?php echo (int)$o['id']; ?>">
                                <select name="order_status" class="form-select form-select-sm" style="width:auto;">
                                    <?php foreach (['pending', 'confirmed', 'shipped', 'delivered', 'cancelled'] as $os): ?>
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
                            <?php else: ?>
                                <span class="badge bg-secondary"><?php echo htmlspecialchars($o['order_status'] . ' / ' . $o['payment_status'], ENT_QUOTES, 'UTF-8'); ?></span>
                            <?php endif; ?>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>
</div>
</div>
<?php include('footer.php'); ?>
