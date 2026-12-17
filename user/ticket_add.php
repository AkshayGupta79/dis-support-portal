<?php include('header.php'); ?>

<?php
function generateTicketID($con, $fullName) {
    $result = mysqli_query($con, "SELECT MAX(sno) as max_id FROM ticket");
    $row = mysqli_fetch_assoc($result);
    $next_id = ($row['max_id'] ? (int)$row['max_id'] : 0) + 1;
    $date_part = date('Ymd');
    $clean_name = strtoupper(preg_replace('/[^a-zA-Z0-9]/', '_', trim($fullName)));
    $clean_name = trim(preg_replace('/_+/', '_', $clean_name), '_');
    if (empty($clean_name)) {
        $clean_name = 'USER';
    }
    return 'TKT-' . $clean_name . '-' . $date_part . '-' . str_pad((string)$next_id, 4, '0', STR_PAD_LEFT);
}

// Fetch user's saved devices for 1-click intake
$dev_stmt = $con->prepare("SELECT * FROM user_devices WHERE user_id = ? AND status = 1 ORDER BY id DESC");
$dev_stmt->bind_param("i", $u_user_id);
$dev_stmt->execute();
$saved_devices = $dev_stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$dev_stmt->close();

// Pre-fill from ?device_id= or ?product_id=
$prefill = [
    'hardware_category' => 'Laptop',
    'device_brand'      => '',
    'device_model'      => '',
    'device_serial'     => '',
    'message'           => '',
];
if (!empty($_GET['device_id'])) {
    $did = (int)$_GET['device_id'];
    $ds = $con->prepare("SELECT * FROM user_devices WHERE id = ? AND user_id = ? AND status = 1 LIMIT 1");
    $ds->bind_param("ii", $did, $u_user_id);
    $ds->execute();
    if ($drow = $ds->get_result()->fetch_assoc()) {
        $prefill['hardware_category'] = $drow['hardware_category'] ?: 'Laptop';
        $prefill['device_brand'] = $drow['device_brand'] ?? '';
        $prefill['device_model'] = $drow['device_model'] ?? '';
        $prefill['device_serial'] = $drow['device_serial'] ?? '';
    }
    $ds->close();
} elseif (!empty($_GET['product_id'])) {
    $pid = (int)$_GET['product_id'];
    $ps = $con->prepare("SELECT name, price FROM product WHERE sno = ? LIMIT 1");
    $ps->bind_param("i", $pid);
    $ps->execute();
    if ($prow = $ps->get_result()->fetch_assoc()) {
        $prefill['device_model'] = $prow['name'] ?? '';
        $prefill['message'] = "Quote / Enquiry regarding hardware product: " . ($prow['name'] ?? '') . " (Listed Price: ₹" . ($prow['price'] ?? '0') . ").";
    }
    $ps->close();
}

$upload_error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_ticket'])) {
    if (!user_verify_csrf($_POST['csrf_token'] ?? '')) {
        die("<script>alert('Invalid security token.');window.location.href='ticket_add.php';</script>");
    }

    $ticket_id = trim((string)($_POST['ticket_id'] ?? ''));
    if ($ticket_id === '') {
        $ticket_id = generateTicketID($con, $u_fname . ' ' . $u_lname);
    }
    $message = trim((string)($_POST['message'] ?? ''));
    $hardware_category = trim((string)($_POST['hardware_category'] ?? 'Laptop'));
    $device_brand = substr(trim((string)($_POST['device_brand'] ?? '')), 0, 100);
    $device_model = substr(trim((string)($_POST['device_model'] ?? '')), 0, 100);
    $device_serial = substr(trim((string)($_POST['device_serial'] ?? '')), 0, 100);
    $service_mode = strtoupper(trim((string)($_POST['service_mode'] ?? 'ON_SITE')));
    if (!in_array($service_mode, ['ON_SITE', 'CARRY_IN', 'PICKUP'], true)) {
        $service_mode = 'ON_SITE';
    }
    $priority = strtoupper(trim((string)($_POST['priority'] ?? 'NORMAL')));
    if (!in_array($priority, ['LOW', 'NORMAL', 'HIGH', 'URGENT'], true)) {
        $priority = 'NORMAL';
    }

    $fault_photo = '';
    if (!empty($_FILES['fault_photo']['name'])) {
        $f = $_FILES['fault_photo'];
        $ext = strtolower(pathinfo((string)$f['name'], PATHINFO_EXTENSION));
        $allowed_exts = ['jpg', 'jpeg', 'png', 'webp'];
        if ($f['error'] !== UPLOAD_ERR_OK || $f['size'] > 5 * 1024 * 1024 || !in_array($ext, $allowed_exts, true)) {
            $upload_error = 'Fault photo must be JPG, PNG, or WEBP under 5MB.';
        } else {
            $finfo = finfo_open(FILEINFO_MIME_TYPE);
            $mime = $finfo ? finfo_file($finfo, $f['tmp_name']) : '';
            if ($finfo) { finfo_close($finfo); }
            if (!in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)) {
                $upload_error = 'Invalid image MIME type.';
            } else {
                $fault_photo = 'fault_' . date('YmdHis') . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
                if (!move_uploaded_file($f['tmp_name'], __DIR__ . '/../img/' . $fault_photo)) {
                    $fault_photo = '';
                    $upload_error = 'Failed to save fault photo.';
                }
            }
        }
    }

    if ($upload_error === '' && $message !== '') {
        $con->begin_transaction();
        try {
            $date_now = date('Y-m-d H:i:s');
            $ins = $con->prepare("
                INSERT INTO ticket (ticket_id, date, user_id, status, call_type_id, priority, hardware_category, service_mode, fault_photo, device_brand, device_model, device_serial, updated_at)
                VALUES (?, ?, ?, 0, 1, ?, ?, ?, ?, ?, ?, ?, NOW())
            ");
            $ins->bind_param("ssisssssss", $ticket_id, $date_now, $u_user_id, $priority, $hardware_category, $service_mode, $fault_photo, $device_brand, $device_model, $device_serial);
            $ins->execute();
            $ticket_sno = (int)$con->insert_id;
            $ins->close();

            if ($ticket_sno > 0 && function_exists('ensure_entity_arn')) {
                $client_name = trim(($u_fname ?? '') . ' ' . ($u_lname ?? '')) ?: 'client';
                ensure_entity_arn($con, 'ticket', $ticket_sno, ['name' => $client_name, 'user_id' => $u_user_id]);
            }

            $hist_msg = $message;
            if ($fault_photo !== '' && function_exists('format_chat_attachment_html')) {
                $hist_msg .= "\n" . format_chat_attachment_html($fault_photo, 'image', 'Fault Photo', '../img/');
            }
            $h_stmt = $con->prepare("INSERT INTO ticket_history (user_type, user_id, ticket_id, message, date_time) VALUES ('User', ?, ?, ?, NOW())");
            $h_stmt->bind_param("iss", $u_user_id, $ticket_id, $hist_msg);
            $h_stmt->execute();
            $h1_sno = (int)$con->insert_id;
            $h_stmt->close();
            if ($h1_sno > 0 && function_exists('ensure_entity_arn')) {
                ensure_entity_arn($con, 'ticket_history', $h1_sno);
            }

            $con->commit();
        } catch (\Throwable $e) {
            $con->rollback();
            throw $e;
        }

        $adm_stmt = $con->prepare("SELECT sno FROM `admin` WHERE status = 0");
        $adm_stmt->execute();
        $adm_res = $adm_stmt->get_result();
        while ($adm = $adm_res->fetch_assoc()) {
            addNotification($con, 'Admin', $adm['sno'], 'New Ticket Registered', "Ticket ID: $ticket_id ($hardware_category) is pending assignment.", "ticket_request.php");
        }
        $adm_stmt->close();

        echo "<script>window.location.href='ticket_request.php';</script>";
        exit;
    }
}

$ticket_id = generateTicketID($con, $u_fname . ' ' . $u_lname);
$csrf = htmlspecialchars(user_csrf_token(), ENT_QUOTES, 'UTF-8');
$categories = ['Laptop', 'Desktop', 'Printer', 'CCTV / NVR', 'Server', 'Network / Router', 'UPS / Power', 'Other'];
?>

<div class="main-content">
<div class="page-content">
<div class="container-fluid">

    <div class="d-flex align-items-center justify-content-between mb-4">
        <div>
            <h4 class="mb-1" style="font-weight: 700;">Support Tickets</h4>
            <p class="text-muted mb-0 fs-13">Submit structured hardware repair details or select one of your saved devices.</p>
        </div>
        <a href="devices.php" class="btn btn-outline-primary btn-sm"><i class="ri-macbook-line me-1"></i> Manage My Devices</a>
    </div>

    <?php if ($upload_error !== ''): ?>
        <div class="alert alert-danger"><?php echo htmlspecialchars($upload_error, ENT_QUOTES, 'UTF-8'); ?></div>
    <?php endif; ?>

    <div class="row">
        <div class="col-xxl-10 col-lg-12">
            <div class="card">
                <div class="card-header align-items-center d-flex border-bottom-0 pb-0 pt-4 px-4">
                    <div class="flex-grow-1">
                        <h5 class="card-title mb-1" style="font-weight: 700; background: linear-gradient(135deg, var(--vz-primary), var(--vz-secondary)); -webkit-background-clip: text; -webkit-text-fill-color: transparent;">Create Support Ticket</h5>
                        <p class="text-muted mb-0 fs-13">Describe your hardware issue below, and our engineering team will assist you shortly.</p>
                    </div>
                </div>
                <div class="card-body p-4">
                    <form method="POST" enctype="multipart/form-data">
                        <input type="hidden" name="csrf_token" value="<?php echo $csrf; ?>">
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label for="ticket_id" class="form-label text-muted text-uppercase fw-semibold" style="font-size: 11px;">Ticket ID</label>
                                <input type="text" name="ticket_id" id="ticket_id" class="form-control bg-light" required value="<?php echo htmlspecialchars($ticket_id, ENT_QUOTES, 'UTF-8'); ?>" readonly>
                            </div>
                            <div class="col-md-6 mb-3">
                                <label for="saved_device_select" class="form-label text-muted text-uppercase fw-semibold" style="font-size: 11px;">Quick-Fill from Saved Device (Optional)</label>
                                <select id="saved_device_select" class="form-select">
                                    <option value="">-- Select a saved device --</option>
                                    <?php foreach ($saved_devices as $sd): ?>
                                        <option value="<?php echo (int)$sd['id']; ?>"
                                            data-cat="<?php echo htmlspecialchars((string)$sd['hardware_category'], ENT_QUOTES, 'UTF-8'); ?>"
                                            data-brand="<?php echo htmlspecialchars((string)($sd['device_brand'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>"
                                            data-model="<?php echo htmlspecialchars((string)($sd['device_model'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>"
                                            data-serial="<?php echo htmlspecialchars((string)($sd['device_serial'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>">
                                            <?php echo htmlspecialchars((string)$sd['device_name'], ENT_QUOTES, 'UTF-8'); ?> (<?php echo htmlspecialchars((string)$sd['hardware_category'], ENT_QUOTES, 'UTF-8'); ?>)
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                        </div>

                        <div class="row">
                            <div class="col-md-3 mb-3">
                                <label class="form-label">Hardware Category *</label>
                                <select name="hardware_category" id="hardware_category" class="form-select" required>
                                    <?php foreach ($categories as $cat): ?>
                                        <option value="<?php echo htmlspecialchars($cat, ENT_QUOTES, 'UTF-8'); ?>" <?php echo ($prefill['hardware_category'] === $cat) ? 'selected' : ''; ?>>
                                            <?php echo htmlspecialchars($cat, ENT_QUOTES, 'UTF-8'); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-md-3 mb-3">
                                <label class="form-label">Brand</label>
                                <input type="text" name="device_brand" id="device_brand" class="form-control" value="<?php echo htmlspecialchars($prefill['device_brand'], ENT_QUOTES, 'UTF-8'); ?>" placeholder="e.g. HP, Dell, Canon">
                            </div>
                            <div class="col-md-3 mb-3">
                                <label class="form-label">Model</label>
                                <input type="text" name="device_model" id="device_model" class="form-control" value="<?php echo htmlspecialchars($prefill['device_model'], ENT_QUOTES, 'UTF-8'); ?>" placeholder="e.g. ThinkPad T14">
                            </div>
                            <div class="col-md-3 mb-3">
                                <label class="form-label">Serial Number</label>
                                <input type="text" name="device_serial" id="device_serial" class="form-control" value="<?php echo htmlspecialchars($prefill['device_serial'], ENT_QUOTES, 'UTF-8'); ?>" placeholder="Optional S/N">
                            </div>
                        </div>

                        <div class="row">
                            <div class="col-md-4 mb-3">
                                <label class="form-label">Service Mode *</label>
                                <select name="service_mode" class="form-select" required>
                                    <option value="ON_SITE">On-Site Engineer Visit</option>
                                    <option value="CARRY_IN">Carry-In to Service Center</option>
                                    <option value="PICKUP">Pickup &amp; Drop</option>
                                </select>
                            </div>
                            <div class="col-md-4 mb-3">
                                <label class="form-label">Urgency / Priority *</label>
                                <select name="priority" class="form-select" required>
                                    <option value="NORMAL" selected>Normal</option>
                                    <option value="LOW">Low</option>
                                    <option value="HIGH">High</option>
                                    <option value="URGENT">Urgent (Business Critical)</option>
                                </select>
                            </div>
                            <div class="col-md-4 mb-3">
                                <label class="form-label">Fault Photo (Optional, Max 5MB)</label>
                                <input type="file" name="fault_photo" class="form-control" accept=".jpg,.jpeg,.png,.webp">
                            </div>
                        </div>

                        <div class="row">
                            <div class="col-md-12 mb-4">
                                <label for="message" class="form-label">Describe the Issue / Concern *</label>
                                <textarea name="message" id="message" class="form-control" rows="4" required placeholder="Type the details of your hardware issue or concern here..."><?php echo htmlspecialchars($prefill['message'], ENT_QUOTES, 'UTF-8'); ?></textarea>
                            </div>
                        </div>

                        <button type="submit" name="add_ticket" class="btn btn-primary px-4 py-2" style="border-radius: 8px;">
                            <i class="ri-add-circle-line align-middle me-1 fs-16"></i> Create Ticket
                        </button>
                    </form>
                </div>
            </div>
        </div>
    </div>

</div>
</div>
</div>

<script>
document.getElementById('saved_device_select')?.addEventListener('change', function() {
    const opt = this.options[this.selectedIndex];
    if (!opt || !opt.value) return;
    if (opt.dataset.cat) document.getElementById('hardware_category').value = opt.dataset.cat;
    document.getElementById('device_brand').value = opt.dataset.brand || '';
    document.getElementById('device_model').value = opt.dataset.model || '';
    document.getElementById('device_serial').value = opt.dataset.serial || '';
});
</script>

<?php include('footer.php'); ?>
