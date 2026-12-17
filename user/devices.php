<?php include('header.php'); ?>

<?php
// Handle Add / Edit Device
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_device'])) {
    if (!user_verify_csrf($_POST['csrf_token'] ?? '')) {
        die("<script>alert('Invalid security token.');window.location.href='devices.php';</script>");
    }

    $dev_id = (int)($_POST['device_id'] ?? 0);
    $device_name = trim((string)($_POST['device_name'] ?? ''));
    $hardware_category = trim((string)($_POST['hardware_category'] ?? 'Laptop'));
    $device_brand = trim((string)($_POST['device_brand'] ?? ''));
    $device_model = trim((string)($_POST['device_model'] ?? ''));
    $device_serial = trim((string)($_POST['device_serial'] ?? ''));
    $warranty_note = trim((string)($_POST['warranty_note'] ?? ''));

    if ($device_name !== '') {
        if ($dev_id > 0) {
            $u = $con->prepare("UPDATE user_devices SET device_name=?, hardware_category=?, device_brand=?, device_model=?, device_serial=?, warranty_note=? WHERE id=? AND user_id=?");
            $u->bind_param("ssssssii", $device_name, $hardware_category, $device_brand, $device_model, $device_serial, $warranty_note, $dev_id, $u_user_id);
            $u->execute();
            $u->close();
        } else {
            $arn = 'arn:disticket:device:' . bin2hex(random_bytes(8));
            $ins = $con->prepare("INSERT INTO user_devices (arn, user_id, device_name, hardware_category, device_brand, device_model, device_serial, warranty_note, status, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 1, NOW())");
            $ins->bind_param("sissssss", $arn, $u_user_id, $device_name, $hardware_category, $device_brand, $device_model, $device_serial, $warranty_note);
            $ins->execute();
            $ins->close();
        }
    }
    echo "<script>window.location.href='devices.php';</script>";
    exit;
}

// Handle Delete Device
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_device_id'])) {
    if (!user_verify_csrf($_POST['csrf_token'] ?? '')) {
        die("<script>alert('Invalid security token.');window.location.href='devices.php';</script>");
    }
    $del_id = (int)$_POST['delete_device_id'];
    if ($del_id > 0) {
        $d = $con->prepare("UPDATE user_devices SET status = 0 WHERE id = ? AND user_id = ?");
        $d->bind_param("ii", $del_id, $u_user_id);
        $d->execute();
        $d->close();
    }
    echo "<script>window.location.href='devices.php';</script>";
    exit;
}

$d_stmt = $con->prepare("SELECT * FROM user_devices WHERE user_id = ? AND status = 1 ORDER BY id DESC");
$d_stmt->bind_param("i", $u_user_id);
$d_stmt->execute();
$devices = $d_stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$d_stmt->close();

$csrf = htmlspecialchars(user_csrf_token(), ENT_QUOTES, 'UTF-8');
$categories = ['Laptop', 'Desktop', 'Printer', 'CCTV / NVR', 'Server', 'Network / Router', 'UPS / Power', 'Other'];
?>

<div class="main-content">
<div class="page-content">
<div class="container-fluid">

    <div class="d-flex align-items-center justify-content-between flex-wrap gap-2 mb-4">
        <div>
            <h4 class="mb-1" style="font-weight: 700;">My Hardware &amp; Devices</h4>
            <p class="text-muted mb-0 fs-13">Save your recurring hardware assets to raise repair tickets in 1 click.</p>
        </div>
    </div>

    <div class="row">
        <div class="col-lg-4 mb-4">
            <div class="card">
                <div class="card-header">
                    <h5 class="card-title mb-0">Add / Save Hardware Asset</h5>
                </div>
                <div class="card-body">
                    <form method="POST" action="devices.php">
                        <input type="hidden" name="csrf_token" value="<?php echo $csrf; ?>">
                        <div class="mb-3">
                            <label class="form-label">Device Nickname *</label>
                            <input type="text" name="device_name" class="form-control" required placeholder="e.g. Reception HP Printer">
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Hardware Category *</label>
                            <select name="hardware_category" class="form-select" required>
                                <?php foreach ($categories as $cat): ?>
                                    <option value="<?php echo htmlspecialchars($cat, ENT_QUOTES, 'UTF-8'); ?>"><?php echo htmlspecialchars($cat, ENT_QUOTES, 'UTF-8'); ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Brand</label>
                                <input type="text" name="device_brand" class="form-control" placeholder="HP, Dell, Hikvision">
                            </div>
                            <div class="col-md-6 mb-3">
                                <label class="form-label">Model</label>
                                <input type="text" name="device_model" class="form-control" placeholder="LaserJet M404">
                            </div>
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Serial Number</label>
                            <input type="text" name="device_serial" class="form-control" placeholder="S/N">
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Warranty / AMC Note</label>
                            <input type="text" name="warranty_note" class="form-control" placeholder="e.g. Under AMC till Dec 2026">
                        </div>
                        <button type="submit" name="save_device" class="btn btn-primary w-100">
                            <i class="ri-save-line me-1"></i> Save Device
                        </button>
                    </form>
                </div>
            </div>
        </div>

        <div class="col-lg-8 mb-4">
            <div class="card">
                <div class="card-header">
                    <h5 class="card-title mb-0">Saved Devices (<?php echo count($devices); ?>)</h5>
                </div>
                <div class="card-body">
                    <?php if (empty($devices)): ?>
                        <div class="text-center py-4 text-muted">
                            <i class="ri-macbook-line fs-1 d-block mb-2"></i>
                            No hardware devices saved yet. Add your first device on the left.
                        </div>
                    <?php else: ?>
                        <div class="table-responsive">
                            <table class="table table-bordered align-middle mb-0">
                                <thead class="table-light">
                                    <tr>
                                        <th>Device</th>
                                        <th>Category</th>
                                        <th>Brand / Model</th>
                                        <th>Serial</th>
                                        <th>Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($devices as $dev): ?>
                                        <tr>
                                            <td>
                                                <strong><?php echo htmlspecialchars((string)$dev['device_name'], ENT_QUOTES, 'UTF-8'); ?></strong>
                                                <?php if (!empty($dev['warranty_note'])): ?>
                                                    <br><small class="text-muted"><?php echo htmlspecialchars((string)$dev['warranty_note'], ENT_QUOTES, 'UTF-8'); ?></small>
                                                <?php endif; ?>
                                            </td>
                                            <td><span class="badge bg-info-subtle text-info"><?php echo htmlspecialchars((string)$dev['hardware_category'], ENT_QUOTES, 'UTF-8'); ?></span></td>
                                            <td><?php echo htmlspecialchars(trim(($dev['device_brand'] ?? '') . ' ' . ($dev['device_model'] ?? '')), ENT_QUOTES, 'UTF-8') ?: '-'; ?></td>
                                            <td><?php echo htmlspecialchars((string)($dev['device_serial'] ?: '-'), ENT_QUOTES, 'UTF-8'); ?></td>
                                            <td>
                                                <div class="d-flex gap-1">
                                                    <a href="ticket_add.php?device_id=<?php echo (int)$dev['id']; ?>" class="btn btn-sm btn-primary">
                                                        <i class="ri-tools-line me-1"></i> Raise Ticket
                                                    </a>
                                                    <form method="POST" action="devices.php" style="display:inline;" onsubmit="return confirm('Remove this device?');">
                                                        <input type="hidden" name="csrf_token" value="<?php echo $csrf; ?>">
                                                        <input type="hidden" name="delete_device_id" value="<?php echo (int)$dev['id']; ?>">
                                                        <button type="submit" class="btn btn-sm btn-outline-danger"><i class="ri-delete-bin-line"></i></button>
                                                    </form>
                                                </div>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

</div>
</div>
</div>

<?php include('footer.php'); ?>
