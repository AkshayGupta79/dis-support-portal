<?php
include('header.php');
require_once __DIR__ . '/../includes/core_schema_helper.php';
core_ensure_schema($con);

$orders = [];
$oq = $con->prepare("
    SELECT o.*, p.name AS product_name
    FROM `ecommerce_orders` o
    LEFT JOIN `product` p ON p.sno = o.product_id
    WHERE o.user_id = ?
    ORDER BY o.id DESC
");
if ($oq) {
    $oq->bind_param("i", $u_user_id);
    $oq->execute();
    $orders = $oq->get_result()->fetch_all(MYSQLI_ASSOC);
    $oq->close();
}
?>

<div class="main-content">
<div class="page-content">
<div class="container-fluid">
    <div class="d-flex justify-content-between align-items-center mb-3">
        <h4 class="mb-0 fw-bold">My Hardware Orders</h4>
        <a href="product.php" class="btn btn-sm btn-primary">Browse Products</a>
    </div>

    <?php if (!empty($_GET['placed'])): ?>
        <div class="alert alert-success">Order <strong><?php echo htmlspecialchars($_GET['placed'], ENT_QUOTES, 'UTF-8'); ?></strong> placed &amp; payment confirmed!</div>
    <?php endif; ?>

    <div class="card"><div class="card-body table-responsive">
        <table class="table table-bordered align-middle fs-13 mb-0">
            <thead class="table-light"><tr><th>Order #</th><th>Product</th><th>Qty</th><th>Total</th><th>Payment</th><th>Fulfillment Status</th><th>Date</th></tr></thead>
            <tbody>
                <?php if (empty($orders)): ?>
                    <tr><td colspan="7" class="text-center text-muted py-4">No orders placed yet.</td></tr>
                <?php else: foreach ($orders as $o): ?>
                    <tr>
                        <td class="fw-semibold"><?php echo htmlspecialchars($o['order_number'], ENT_QUOTES, 'UTF-8'); ?></td>
                        <td><?php echo htmlspecialchars($o['product_name'] ?? 'Hardware Item', ENT_QUOTES, 'UTF-8'); ?></td>
                        <td><?php echo (int)$o['quantity']; ?></td>
                        <td class="fw-bold">₹<?php echo number_format((float)$o['total_amount'], 2); ?></td>
                        <td><span class="badge <?php echo $o['payment_status'] === 'paid' ? 'bg-success' : 'bg-warning text-dark'; ?>"><?php echo strtoupper(htmlspecialchars($o['payment_status'], ENT_QUOTES, 'UTF-8')); ?></span></td>
                        <td><span class="badge bg-info-subtle text-info"><?php echo strtoupper(htmlspecialchars($o['order_status'], ENT_QUOTES, 'UTF-8')); ?></span></td>
                        <td><?php echo htmlspecialchars($o['created_at'], ENT_QUOTES, 'UTF-8'); ?></td>
                    </tr>
                <?php endforeach; endif; ?>
            </tbody>
        </table>
    </div></div>
</div>
</div>
</div>
<?php include('footer.php'); ?>
