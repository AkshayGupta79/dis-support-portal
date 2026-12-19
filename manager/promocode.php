<?php
include('header.php');
require_perm('promocodes', 'view');

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_promo'])) {
    verify_csrf();
    $promo_id = isset($_POST['promo_id']) ? (int)$_POST['promo_id'] : 0;
    require_perm('promocodes', $promo_id === 0 ? 'create' : 'edit');
    $code     = strtoupper(trim((string)($_POST['code'] ?? '')));
    $discount = trim((string)($_POST['discount'] ?? ''));

    if ($code !== '' && $discount !== '') {
        if ($promo_id === 0) {
            $stmt = $con->prepare("INSERT INTO `promocode` (code, discount_amount, status) VALUES (?, ?, '1')");
            $stmt->bind_param("ss", $code, $discount);
            $stmt->execute();
            $stmt->close();
        } else {
            $stmt = $con->prepare("UPDATE `promocode` SET code = ?, discount_amount = ? WHERE sno = ?");
            $stmt->bind_param("ssi", $code, $discount, $promo_id);
            $stmt->execute();
            $stmt->close();
        }
    }
    echo "<script>window.location.href='promocode.php';</script>";
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['toggle_promo_id'])) {
    verify_csrf();
    require_perm('promocodes', 'edit');
    $pid = (int)$_POST['toggle_promo_id'];
    $new_st = (string)($_POST['new_status'] ?? '1');
    $stmt = $con->prepare("UPDATE `promocode` SET status = ? WHERE sno = ?");
    $stmt->bind_param("si", $new_st, $pid);
    $stmt->execute();
    $stmt->close();
    echo "<script>window.location.href='promocode.php';</script>";
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_promo_id'])) {
    verify_csrf();
    require_perm('promocodes', 'delete');
    $did = (int)$_POST['delete_promo_id'];
    $stmt = $con->prepare("DELETE FROM `promocode` WHERE sno = ?");
    $stmt->bind_param("i", $did);
    $stmt->execute();
    $stmt->close();
    echo "<script>window.location.href='promocode.php';</script>";
    exit;
}

$cat = mysqli_query($con, "SELECT * FROM `promocode` ORDER BY sno DESC");
?>

<div class="main-content">
<div class="page-content">
<div class="container-fluid">

    <div class="d-flex align-items-center justify-content-between mb-4">
        <h4 class="mb-0 fw-bold">Manage Promo Codes</h4>
        <?php if (has_perm('promocodes', 'create')) { ?>
            <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#promoModal" onclick="openAddPromoModal()">Add Promo Code</button>
        <?php } ?>
    </div>

    <div class="card">
        <div class="card-body">
            <table id="example" class="table table-bordered dt-responsive nowrap table-striped align-middle" style="width:100%">
                <thead class="table-light">
                    <tr><th>S.No</th><th>Code</th><th>Discount Amount</th><th>Status</th><th>Actions</th></tr>
                </thead>
                <tbody>
                <?php $i = 1; while ($row = mysqli_fetch_assoc($cat)) {
                    $st = (string)$row['status'];
                ?>
                    <tr>
                        <td><?php echo $i++; ?></td>
                        <td><strong><?php echo htmlspecialchars((string)$row['code'], ENT_QUOTES, 'UTF-8'); ?></strong></td>
                        <td><?php echo htmlspecialchars((string)$row['discount_amount'], ENT_QUOTES, 'UTF-8'); ?></td>
                        <td><?php echo ($st === '1') ? '<span class="badge bg-success">Active</span>' : '<span class="badge bg-danger">Inactive</span>'; ?></td>
                        <td>
                            <?php if (has_perm('promocodes', 'edit')) { ?>
                                <button type="button" class="btn btn-sm btn-info" onclick='openEditPromoModal(<?php echo htmlspecialchars(json_encode($row), ENT_QUOTES, "UTF-8"); ?>)'>Edit</button>
                                <form method="POST" class="d-inline">
                                    <?php echo csrf_field(); ?>
                                    <input type="hidden" name="toggle_promo_id" value="<?php echo (int)$row['sno']; ?>">
                                    <input type="hidden" name="new_status" value="<?php echo ($st === '1') ? '0' : '1'; ?>">
                                    <button type="submit" class="btn btn-sm btn-warning"><?php echo ($st === '1') ? 'Deactivate' : 'Activate'; ?></button>
                                </form>
                            <?php } ?>
                            <?php if (has_perm('promocodes', 'delete')) { ?>
                                <form method="POST" class="d-inline" onsubmit="return confirm('Delete this promo code?');">
                                    <?php echo csrf_field(); ?>
                                    <input type="hidden" name="delete_promo_id" value="<?php echo (int)$row['sno']; ?>">
                                    <button type="submit" class="btn btn-sm btn-danger">Delete</button>
                                </form>
                            <?php } ?>
                        </td>
                    </tr>
                <?php } ?>
                </tbody>
            </table>
        </div>
    </div>

</div>
</div>
</div>

<div class="modal fade" id="promoModal" tabindex="-1">
    <div class="modal-dialog">
        <form method="POST" class="modal-content">
            <?php echo csrf_field(); ?>
            <input type="hidden" name="promo_id" id="promo_id" value="0">
            <div class="modal-header">
                <h5 class="modal-title" id="promoModalTitle">Add Promo Code</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <input type="text" name="code" id="promo_code" class="form-control mb-2" placeholder="Promo Code *" required>
                <input type="text" name="discount" id="promo_discount" class="form-control mb-2" placeholder="Discount Amount *" required>
            </div>
            <div class="modal-footer">
                <button type="submit" name="save_promo" class="btn btn-primary">Save</button>
            </div>
        </form>
    </div>
</div>

<script>
function openAddPromoModal() {
    document.getElementById('promoModalTitle').innerText = 'Add Promo Code';
    document.getElementById('promo_id').value = '0';
    document.getElementById('promo_code').value = '';
    document.getElementById('promo_discount').value = '';
}
function openEditPromoModal(p) {
    document.getElementById('promoModalTitle').innerText = 'Edit Promo Code';
    document.getElementById('promo_id').value = p.sno;
    document.getElementById('promo_code').value = p.code || '';
    document.getElementById('promo_discount').value = p.discount_amount || '';
    new bootstrap.Modal(document.getElementById('promoModal')).show();
}
</script>

<?php include('footer.php'); ?>
