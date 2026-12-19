<?php
include('header.php');
require_perm('call_types', 'view');

// Create or Update Call Type
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_call_type'])) {
    verify_csrf();
    $ct_id      = isset($_POST['call_type_id']) ? (int)$_POST['call_type_id'] : 0;
    require_perm('call_types', $ct_id === 0 ? 'create' : 'edit');

    $name       = trim((string)($_POST['name'] ?? ''));
    $color      = trim((string)($_POST['color'] ?? '#0d6efd'));
    $icon       = trim((string)($_POST['icon'] ?? 'ri-phone-line'));
    $sort_order = (int)($_POST['sort_order'] ?? 0);
    $status     = isset($_POST['status']) ? ((int)$_POST['status'] === 1 ? 1 : 0) : 1;

    if ($name !== '') {
        if ($ct_id === 0) {
            $stmt = $con->prepare("INSERT INTO `call_type` (name, color, icon, sort_order, status) VALUES (?, ?, ?, ?, ?)");
            $stmt->bind_param("sssii", $name, $color, $icon, $sort_order, $status);
            $stmt->execute();
            $new_id = (int)$stmt->insert_id;
            $stmt->close();
            if ($new_id > 0 && function_exists('ensure_entity_arn')) {
                ensure_entity_arn($con, 'call_type', $new_id, ['name' => $name]);
            }
        } else {
            $stmt = $con->prepare("UPDATE `call_type` SET name = ?, color = ?, icon = ?, sort_order = ?, status = ? WHERE id = ?");
            $stmt->bind_param("sssiii", $name, $color, $icon, $sort_order, $status, $ct_id);
            $stmt->execute();
            $stmt->close();
        }
    }
    echo "<script>window.location.href='call_type.php';</script>";
    exit;
}

// Delete Call Type
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_ct_id'])) {
    verify_csrf();
    require_perm('call_types', 'delete');
    $del_id = (int)$_POST['delete_ct_id'];
    if ($del_id > 0) {
        $stmt = $con->prepare("DELETE FROM `call_type` WHERE id = ?");
        $stmt->bind_param("i", $del_id);
        $stmt->execute();
        $stmt->close();
    }
    echo "<script>window.location.href='call_type.php';</script>";
    exit;
}

$call_types_q = mysqli_query($con, "
    SELECT ct.*, COUNT(t.sno) AS active_ticket_count
    FROM `call_type` ct
    LEFT JOIN `ticket` t ON ct.id = t.call_type_id
    GROUP BY ct.id
    ORDER BY ct.sort_order ASC, ct.id ASC
");
?>

<div class="main-content">
<div class="page-content">
<div class="container-fluid">

    <div class="d-flex align-items-center justify-content-between mb-4">
        <h4 class="mb-0 fw-bold">Call Types Workflow</h4>
        <?php if (has_perm('call_types', 'create')) { ?>
            <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#ctModal" onclick="openAddCtModal()">Add Call Type</button>
        <?php } ?>
    </div>

    <div class="card">
        <div class="card-body">
            <table id="example" class="table table-bordered dt-responsive nowrap table-striped align-middle" style="width:100%">
                <thead class="table-light">
                    <tr>
                        <th>Order</th>
                        <th>Name</th>
                        <th>Badge Preview</th>
                        <th class="text-center">Tickets</th>
                        <th class="text-center">Status</th>
                        <th class="text-center">Actions</th>
                    </tr>
                </thead>
                <tbody>
                <?php while ($ct = mysqli_fetch_assoc($call_types_q)) {
                    $ct_json = htmlspecialchars(json_encode($ct), ENT_QUOTES, 'UTF-8');
                ?>
                    <tr>
                        <td><?php echo (int)$ct['sort_order']; ?></td>
                        <td><strong><?php echo htmlspecialchars($ct['name'], ENT_QUOTES, 'UTF-8'); ?></strong></td>
                        <td>
                            <span class="badge" style="background-color: <?php echo htmlspecialchars($ct['color'], ENT_QUOTES, 'UTF-8'); ?>;">
                                <i class="<?php echo htmlspecialchars($ct['icon'], ENT_QUOTES, 'UTF-8'); ?> me-1"></i>
                                <?php echo htmlspecialchars($ct['name'], ENT_QUOTES, 'UTF-8'); ?>
                            </span>
                        </td>
                        <td class="text-center"><?php echo (int)$ct['active_ticket_count']; ?></td>
                        <td class="text-center"><?php echo ((int)$ct['status'] === 1) ? '<span class="badge bg-success">Active</span>' : '<span class="badge bg-danger">Inactive</span>'; ?></td>
                        <td class="text-center">
                            <?php if (has_perm('call_types', 'edit')) { ?>
                                <button type="button" class="btn btn-sm btn-info" onclick='openEditCtModal(<?php echo $ct_json; ?>)'>Edit</button>
                            <?php } ?>
                            <?php if (has_perm('call_types', 'delete') && (int)$ct['active_ticket_count'] === 0) { ?>
                                <form method="POST" class="d-inline" onsubmit="return confirm('Delete this call type?');">
                                    <?php echo csrf_field(); ?>
                                    <input type="hidden" name="delete_ct_id" value="<?php echo (int)$ct['id']; ?>">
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

<div class="modal fade" id="ctModal" tabindex="-1">
    <div class="modal-dialog">
        <form method="POST" class="modal-content">
            <?php echo csrf_field(); ?>
            <input type="hidden" name="call_type_id" id="ct_id" value="0">
            <div class="modal-header">
                <h5 class="modal-title" id="ctModalTitle">Add Call Type</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <input type="text" name="name" id="ct_name" class="form-control mb-2" placeholder="Name *" required>
                <input type="color" name="color" id="ct_color" class="form-control form-control-color mb-2" value="#0d6efd" title="Badge Color">
                <input type="text" name="icon" id="ct_icon" class="form-control mb-2" placeholder="Icon class (e.g. ri-phone-line)" value="ri-phone-line">
                <input type="number" name="sort_order" id="ct_sort" class="form-control mb-2" placeholder="Sort Order" value="0">
                <select name="status" id="ct_status" class="form-select">
                    <option value="1">Active</option>
                    <option value="0">Inactive</option>
                </select>
            </div>
            <div class="modal-footer">
                <button type="submit" name="save_call_type" class="btn btn-primary">Save</button>
            </div>
        </form>
    </div>
</div>

<script>
function openAddCtModal() {
    document.getElementById('ctModalTitle').innerText = 'Add Call Type';
    document.getElementById('ct_id').value = '0';
    document.getElementById('ct_name').value = '';
    document.getElementById('ct_color').value = '#0d6efd';
    document.getElementById('ct_icon').value = 'ri-phone-line';
    document.getElementById('ct_sort').value = '0';
    document.getElementById('ct_status').value = '1';
}
function openEditCtModal(ct) {
    document.getElementById('ctModalTitle').innerText = 'Edit Call Type';
    document.getElementById('ct_id').value = ct.id;
    document.getElementById('ct_name').value = ct.name || '';
    document.getElementById('ct_color').value = ct.color || '#0d6efd';
    document.getElementById('ct_icon').value = ct.icon || 'ri-phone-line';
    document.getElementById('ct_sort').value = ct.sort_order || '0';
    document.getElementById('ct_status').value = String(ct.status);
    new bootstrap.Modal(document.getElementById('ctModal')).show();
}
</script>

<?php include('footer.php'); ?>
