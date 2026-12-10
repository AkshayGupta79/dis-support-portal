<?php include('header.php'); 

// Fetch all call types ordered by sort_order
$call_types_q = mysqli_query($con, "
    SELECT ct.*, 
           COUNT(t.sno) as active_ticket_count
    FROM `call_type` ct
    LEFT JOIN `ticket` t ON ct.id = t.call_type_id
    GROUP BY ct.id
    ORDER BY ct.sort_order ASC, ct.id ASC
");

// UPDATE CALL TYPE
if(isset($_POST['save_call_type']))
{
    $ct_id      = isset($_POST['call_type_id']) ? intval($_POST['call_type_id']) : 0;
    $name       = trim($_POST['name']);
    $color      = trim($_POST['color'] ?? '#0d6efd');
    $icon       = trim($_POST['icon'] ?? 'ri-phone-line');
    $sort_order = intval($_POST['sort_order'] ?? 0);
    $status     = isset($_POST['status']) ? intval($_POST['status']) : 1;

    if($ct_id > 0 && !empty($name)) 
    {
        $stmt = $con->prepare("UPDATE `call_type` SET name = ?, color = ?, icon = ?, sort_order = ?, status = ? WHERE id = ?");
        $stmt->bind_param("sssiii", $name, $color, $icon, $sort_order, $status, $ct_id);
        $stmt->execute();
        $stmt->close();

        if (function_exists('ensure_entity_arn')) {
            ensure_entity_arn($con, 'call_type', $ct_id, ['name' => $name]);
        }
    }

    echo "<script>window.location.href='call_type.php';</script>";
    exit;
}
?>

<div class="main-content">
<div class="page-content">
<div class="container-fluid">

    <div class="d-flex align-items-center justify-content-between mb-4">
        <div>
            <h4 class="mb-1" style="font-weight: 700;">Dynamic 8-Stage Call Types</h4>
            <p class="text-muted mb-0 fs-13">Configure the operational workflow stages for field service tickets, badging colors, and icons.</p>
        </div>
        <div>
            <span class="badge bg-info-subtle text-info fs-12 px-3 py-2">
                <i class="ri-information-line me-1"></i> 8 Standard Canonical Stages Active
            </span>
        </div>
    </div>

    <div class="row">
        <div class="col-12">
            <div class="card">
                <div class="card-body">
                    <table id="example" class="table table-bordered dt-responsive nowrap table-striped align-middle" style="width:100%">
                        <thead class="table-light">
                            <tr>
                                <th style="width: 50px;">Stage #</th>
                                <th>Call Type Name</th>
                                <th>Slug</th>
                                <th>ARN</th>
                                <th style="text-align: center;">Badge Preview</th>
                                <th style="text-align: center;">Active Tickets</th>
                                <th style="text-align: center;">Terminal Stage?</th>
                                <th style="text-align: center; width: 100px;">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                        <?php
                        while($ct = mysqli_fetch_assoc($call_types_q)) {
                        ?>
                            <tr>
                                <td style="text-align: center;">
                                    <span class="badge bg-light text-dark border"><?php echo $ct['sort_order']; ?></span>
                                </td>
                                <td>
                                    <strong><?php echo htmlspecialchars($ct['name'], ENT_QUOTES, 'UTF-8'); ?></strong>
                                    <?php if($ct['is_default']) { ?>
                                        <span class="badge bg-primary-subtle text-primary ms-1 fs-11">Default for New</span>
                                    <?php } ?>
                                </td>
                                <td><code><?php echo htmlspecialchars($ct['slug'], ENT_QUOTES, 'UTF-8'); ?></code></td>
                                <td><code class="fs-11 text-muted"><?php echo htmlspecialchars($ct['arn'] ?? '', ENT_QUOTES, 'UTF-8'); ?></code></td>
                                <td style="text-align: center;">
                                    <span class="badge px-3 py-1 fs-12" style="background-color: <?php echo htmlspecialchars($ct['color'], ENT_QUOTES, 'UTF-8'); ?>; color: #fff;">
                                        <i class="<?php echo htmlspecialchars($ct['icon'], ENT_QUOTES, 'UTF-8'); ?> me-1"></i><?php echo htmlspecialchars($ct['name'], ENT_QUOTES, 'UTF-8'); ?>
                                    </span>
                                </td>
                                <td style="text-align: center;">
                                    <span class="badge bg-secondary-subtle text-secondary fs-12"><?php echo $ct['active_ticket_count']; ?> ticket(s)</span>
                                </td>
                                <td style="text-align: center;">
                                    <?php if($ct['is_terminal']) { ?>
                                        <span class="badge bg-success"><i class="ri-check-line me-1"></i>Yes (Closed/Resolved)</span>
                                    <?php } else { ?>
                                        <span class="badge bg-light text-muted border">In Progress Stage</span>
                                    <?php } ?>
                                </td>
                                <td style="text-align: center;">
                                    <button class="btn btn-sm btn-info" onclick='openEditCallTypeModal(<?php echo json_encode($ct); ?>)'>
                                        <i class="ri-edit-line me-1"></i> Edit
                                    </button>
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
</div>
</div>

<!-- EDIT CALL TYPE MODAL -->
<div class="modal fade" id="callTypeModal" tabindex="-1" aria-labelledby="callTypeModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <form method="POST">
                <input type="hidden" name="call_type_id" id="modal_call_type_id" value="0">
                <div class="modal-header">
                    <h5 class="modal-title" id="callTypeModalLabel">Edit Call Type</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label for="modal_ct_name" class="form-label">Display Name <span class="text-danger">*</span></label>
                        <input type="text" class="form-control" id="modal_ct_name" name="name" required>
                    </div>
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label for="modal_ct_color" class="form-label">Badge Color</label>
                            <input type="color" class="form-control form-control-color w-100" id="modal_ct_color" name="color" value="#0d6efd">
                        </div>
                        <div class="col-md-6 mb-3">
                            <label for="modal_ct_order" class="form-label">Sort Order</label>
                            <input type="number" class="form-control" id="modal_ct_order" name="sort_order" min="1" max="20" required>
                        </div>
                    </div>
                    <div class="mb-3">
                        <label for="modal_ct_icon" class="form-label">Remix Icon Class</label>
                        <input type="text" class="form-control" id="modal_ct_icon" name="icon" placeholder="e.g. ri-phone-line">
                        <div class="fs-12 text-muted mt-1">Use any icon from Remix Icon suite (e.g. ri-phone-line, ri-time-line, ri-store-2-line, ri-checkbox-circle-line)</div>
                    </div>
                    <div class="mb-3">
                        <label for="modal_ct_status" class="form-label">Status</label>
                        <select class="form-select" id="modal_ct_status" name="status">
                            <option value="1">Active</option>
                            <option value="0">Disabled</option>
                        </select>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" name="save_call_type" class="btn btn-primary">Update Call Type</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
function openEditCallTypeModal(data) {
    document.getElementById('modal_call_type_id').value = data.id;
    document.getElementById('modal_ct_name').value = data.name;
    document.getElementById('modal_ct_color').value = data.color;
    document.getElementById('modal_ct_order').value = data.sort_order;
    document.getElementById('modal_ct_icon').value = data.icon;
    document.getElementById('modal_ct_status').value = data.status;
    var myModal = new bootstrap.Modal(document.getElementById('callTypeModal'));
    myModal.show();
}
</script>

<?php include('footer.php'); ?>
