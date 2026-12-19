<?php include('header.php');
require_once __DIR__ . '/../includes/rbac_helper.php';
require_once __DIR__ . '/../includes/activity_helper.php';
require_once __DIR__ . '/../includes/mailer_helper.php';
require_once __DIR__ . '/../includes/whatsapp_helper.php';
core_ensure_schema($con);

$vt_flow_steps = [
    'assigned'                 => '1. Assigned',
    'diagnosed_quoted'         => '2. Diagnosed & Quoted (Waiting OK Signal)',
    'ok_signal_sent'           => '3. OK Signal Received',
    'in_repair'                => '4. In Repair',
    'completed_sent_to_office' => '5. Completed & Sent to Office',
    'received_at_office'       => '6. Received at Office',
];

// VENDOR TICKET: SUBMIT DIAGNOSIS + QUOTE + ETA + SCREENSHOT/PDF
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['vt_submit_diagnosis_quote'])) {
    verify_csrf();
    $vtid = (int)($_POST['vt_id'] ?? 0);
    $diag_notes = trim((string)($_POST['diagnosis_notes'] ?? ''));
    $repair_cost = (float)($_POST['repair_cost'] ?? 0);
    $eta_date = trim((string)($_POST['eta_date'] ?? ''));
    $eta_val = ($eta_date !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $eta_date)) ? $eta_date : null;

    if ($vtid > 0 && $diag_notes !== '') {
        $chk = $con->prepare("SELECT id, ticket_id, status FROM `vendor_tickets` WHERE id = ? AND vendor_id = ? LIMIT 1");
        $chk->bind_param("ii", $vtid, $u_user_id);
        $chk->execute();
        $vt_row = $chk->get_result()->fetch_assoc();
        $chk->close();

        if ($vt_row && in_array($vt_row['status'], ['assigned', 'diagnosed_quoted'], true)) {
            $quote_file = null;
            if (!empty($_FILES['quote_file']['name']) && is_uploaded_file($_FILES['quote_file']['tmp_name'])) {
                $ext = strtolower(pathinfo($_FILES['quote_file']['name'], PATHINFO_EXTENSION));
                $finfo = finfo_open(FILEINFO_MIME_TYPE);
                $mime = $finfo ? finfo_file($finfo, $_FILES['quote_file']['tmp_name']) : '';
                if ($finfo) finfo_close($finfo);
                if (in_array($ext, ['jpg', 'jpeg', 'png', 'pdf'], true) && in_array($mime, ['image/jpeg', 'image/png', 'application/pdf'], true) && $_FILES['quote_file']['size'] <= 5242880) {
                    $quote_file = 'vquote_' . date('YmdHis') . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
                    move_uploaded_file($_FILES['quote_file']['tmp_name'], __DIR__ . '/../img/' . $quote_file);
                } else {
                    die("<script>alert('Invalid quote file. Allowed: JPG, PNG, PDF up to 5MB.');window.location.href='order_request.php';</script>");
                }
            }

            if ($quote_file !== null) {
                $upd = $con->prepare("UPDATE `vendor_tickets` SET diagnosis_notes=?, repair_cost=?, eta_date=?, quote_file=?, status='diagnosed_quoted' WHERE id=? AND vendor_id=?");
                $upd->bind_param("sdssii", $diag_notes, $repair_cost, $eta_val, $quote_file, $vtid, $u_user_id);
            } else {
                $upd = $con->prepare("UPDATE `vendor_tickets` SET diagnosis_notes=?, repair_cost=?, eta_date=?, status='diagnosed_quoted' WHERE id=? AND vendor_id=?");
                $upd->bind_param("sdsii", $diag_notes, $repair_cost, $eta_val, $vtid, $u_user_id);
            }
            $upd->execute();
            $upd->close();

            $tid = $vt_row['ticket_id'];
            log_activity($con, 'Vendor', $u_user_id, 'vendor_ticket_diagnosed', 'vendor_tickets', $vtid, null, ['ticket_id' => $tid, 'repair_cost' => $repair_cost, 'eta_date' => $eta_val]);

            $admin_res = mysqli_query($con, "SELECT sno, email, mobile FROM `admin` WHERE status='0'");
            while ($adm = mysqli_fetch_assoc($admin_res)) {
                addNotification($con, 'Admin', $adm['sno'], 'Vendor Diagnosed & Quoted', "Vendor $u_name submitted diagnosis & quote (₹" . number_format($repair_cost, 2) . ") on ticket $tid.", "vendor_problem.php");
                if (!empty($adm['email'])) {
                    send_custom_notification_email($adm['email'], "[DIS-Ticket] Vendor Quote #$vtid ($tid)", "<p>Vendor <strong>" . htmlspecialchars($u_name, ENT_QUOTES, 'UTF-8') . "</strong> submitted diagnosis &amp; quote of <strong>₹" . number_format($repair_cost, 2) . "</strong> for ticket <strong>" . htmlspecialchars($tid, ENT_QUOTES, 'UTF-8') . "</strong>.</p>");
                }
                if (!empty($adm['mobile'])) {
                    send_whatsapp_notification($con, $adm['mobile'], "Vendor $u_name quoted Rs.$repair_cost on ticket $tid. Waiting for OK Signal.", 'vendor_quote');
                }
            }
        }
    }
    echo "<script>window.location.href='order_request.php?vt_saved=1';</script>";
    exit;
}

// VENDOR TICKET: START REPAIR (REQUIRES OK SIGNAL)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['vt_start_repair'])) {
    verify_csrf();
    $vtid = (int)($_POST['vt_id'] ?? 0);
    $chk = $con->prepare("SELECT id, ticket_id, status FROM `vendor_tickets` WHERE id = ? AND vendor_id = ? LIMIT 1");
    $chk->bind_param("ii", $vtid, $u_user_id);
    $chk->execute();
    $vt_row = $chk->get_result()->fetch_assoc();
    $chk->close();

    if (!$vt_row || $vt_row['status'] !== 'ok_signal_sent') {
        die("<script>alert('Cannot start repair: Waiting for Back-Office OK Signal.');window.location.href='order_request.php';</script>");
    }
    $upd = $con->prepare("UPDATE `vendor_tickets` SET status='in_repair' WHERE id=? AND vendor_id=?");
    $upd->bind_param("ii", $vtid, $u_user_id);
    $upd->execute();
    $upd->close();
    log_activity($con, 'Vendor', $u_user_id, 'vendor_ticket_in_repair', 'vendor_tickets', $vtid, null, ['ticket_id' => $vt_row['ticket_id']]);
    echo "<script>window.location.href='order_request.php?vt_saved=1';</script>";
    exit;
}

// VENDOR TICKET: COMPLETE & SEND TO OFFICE
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['vt_complete_dispatch'])) {
    verify_csrf();
    $vtid = (int)($_POST['vt_id'] ?? 0);
    $chk = $con->prepare("SELECT id, ticket_id, status FROM `vendor_tickets` WHERE id = ? AND vendor_id = ? LIMIT 1");
    $chk->bind_param("ii", $vtid, $u_user_id);
    $chk->execute();
    $vt_row = $chk->get_result()->fetch_assoc();
    $chk->close();

    if ($vt_row && $vt_row['status'] === 'in_repair') {
        $upd = $con->prepare("UPDATE `vendor_tickets` SET status='completed_sent_to_office' WHERE id=? AND vendor_id=?");
        $upd->bind_param("ii", $vtid, $u_user_id);
        $upd->execute();
        $upd->close();
        $tid = $vt_row['ticket_id'];
        log_activity($con, 'Vendor', $u_user_id, 'vendor_ticket_completed', 'vendor_tickets', $vtid, null, ['ticket_id' => $tid]);
        $admin_res = mysqli_query($con, "SELECT sno FROM `admin` WHERE status='0'");
        while ($adm = mysqli_fetch_assoc($admin_res)) {
            addNotification($con, 'Admin', $adm['sno'], 'Vendor Repair Completed', "Vendor $u_name completed repair & dispatched item to office for ticket $tid.", "vendor_problem.php");
        }
    }
    echo "<script>window.location.href='order_request.php?vt_saved=1';</script>";
    exit;
}

// ============================
// UPDATE STATUS + REMARK
// ============================
if(isset($_POST['update_remark']))
{
    $sno = intval($_POST['sno']);
    $vendor_status = 1;
    $vendor_remark = trim($_POST['vendor_remark'] ?? '');
    $spare_parts_detail = trim($_POST['spare_parts_detail'] ?? '');
    $parts_cost = floatval($_POST['parts_cost'] ?? 0);
    $labor_cost = floatval($_POST['labor_cost'] ?? 0);
    $tax_amount = floatval($_POST['tax_amount'] ?? 0);
    $total_amount = $parts_cost + $labor_cost + $tax_amount;

    // Update in ticket_problem table
    $stmt = $con->prepare("
        UPDATE ticket_problem 
        SET vendor_remark = ?, 
            spare_parts_detail = ?, 
            parts_cost = ?, 
            labor_cost = ?, 
            tax_amount = ?, 
            total_amount = ?, 
            vendor_status = 1,
            level1_manager_approval = 0,
            level2_client_approval = 0,
            payment_status = 'UNPAID'
        WHERE sno = ?
    ");
    $stmt->bind_param("ssddddi", $vendor_remark, $spare_parts_detail, $parts_cost, $labor_cost, $tax_amount, $total_amount, $sno);
    $stmt->execute();
    $stmt->close();

    // Fetch reporter manager and ticket ID
    $stmt2 = $con->prepare("SELECT user_id, ticket_id FROM ticket_problem WHERE sno = ?");
    $stmt2->bind_param("i", $sno);
    $stmt2->execute();
    $prob = $stmt2->get_result()->fetch_assoc();
    $mgr_id = $prob['user_id'];
    $tid = $prob['ticket_id'];
    $stmt2->close();

    $cost_text = ($total_amount > 0) ? " with estimate of ₹" . number_format($total_amount, 2) : "";
    // Notify manager who reported the problem
    addNotification($con, 'Manager', $mgr_id, 'Vendor Submitted Quotation', "Vendor $u_name submitted quotation$cost_text on ticket problem $tid.", "ticket_history.php?ticket_id=" . urlencode($tid));
    
    // Notify admins
    $admin_res = mysqli_query($con, "SELECT sno FROM admin WHERE status='0'");
    while ($adm = mysqli_fetch_assoc($admin_res)) {
        addNotification($con, 'Admin', $adm['sno'], 'Vendor Submitted Quotation', "Vendor $u_name submitted quotation$cost_text on ticket problem $tid.", "vendor_problem_request.php");
    }
    log_activity($con, 'Vendor', $u_user_id, 'vendor_problem_quoted', 'ticket_problem', $sno, null, ['ticket_id' => $tid, 'total_amount' => $total_amount]);

    echo "<script>window.location.href='order_request.php';</script>";
    exit;
}

// VENDOR SEND MESSAGE ON PROBLEM
if(isset($_POST['send_problem_msg']))
{
    $problem_id = trim($_POST['problem_id']);
    $msg = trim($_POST['problem_message']);
    if (!empty($msg)) {
        $stmt = $con->prepare("INSERT INTO ticket_problem_chat (problem_id, sender_type, sender_id, message, date_time) VALUES (?, 'Vendor', ?, ?, NOW())");
        $stmt->bind_param("iis", $problem_id, $u_user_id, $msg);
        $stmt->execute();
        $pch_sno = (int)$con->insert_id;
        $stmt->close();
        if ($pch_sno > 0 && function_exists('ensure_entity_arn')) {
            ensure_entity_arn($con, 'ticket_problem_chat', $pch_sno);
        }
        
        // Get manager reporter and ticket ID
        $stmt2 = $con->prepare("SELECT user_id, ticket_id FROM ticket_problem WHERE sno=?");
        $stmt2->bind_param("i", $problem_id);
        $stmt2->execute();
        $prob = $stmt2->get_result()->fetch_assoc();
        $mgr_id = $prob['user_id'];
        $tid = $prob['ticket_id'];
        
        // Notify manager
        addNotification($con, 'Manager', $mgr_id, 'New Message from Vendor', "Vendor " . $u_name . " replied regarding ticket problem $tid.", "ticket_history.php?ticket_id=" . urlencode($tid));
        
        // Notify admins
        $admin_res = mysqli_query($con, "SELECT sno FROM admin WHERE status='0'");
        while ($adm = mysqli_fetch_assoc($admin_res)) {
            addNotification($con, 'Admin', $adm['sno'], 'New Message from Vendor', "Vendor " . $u_name . " replied regarding ticket problem $tid.", "ticket_history.php?ticket_id=" . urlencode($tid));
        }
        log_activity($con, 'Vendor', $u_user_id, 'vendor_problem_chat_sent', 'ticket_problem', $problem_id, null, ['ticket_id' => $tid]);
    }
    echo "<script>window.location.href='order_request.php';</script>";
    exit;
}

// ============================
// FETCH DATA
// ============================
$stmt = $con->prepare("SELECT * FROM ticket_problem WHERE vendor_id = ? ORDER BY sno DESC");
$stmt->bind_param("i", $u_user_id);
$stmt->execute();
$cat = $stmt->get_result();

$vendor_tickets = [];
$vt_q = $con->prepare("SELECT * FROM `vendor_tickets` WHERE vendor_id = ? ORDER BY id DESC");
if ($vt_q) {
    $vt_q->bind_param("i", $u_user_id);
    $vt_q->execute();
    $vt_res = $vt_q->get_result();
    while ($vtr = $vt_res->fetch_assoc()) $vendor_tickets[] = $vtr;
    $vt_q->close();
}
?>

<div class="main-content">
<div class="page-content">
<div class="container-fluid">

<?php if (!empty($_GET['vt_saved'])): ?>
    <div class="alert alert-success alert-dismissible fade show">Vendor ticket status updated.<button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>
<?php endif; ?>

<!-- LINKED VENDOR TICKETS & 6-STAGE FLOW STEPPER -->
<div class="card mb-4">
    <div class="card-header d-flex justify-content-between align-items-center">
        <h5 class="mb-0 fw-bold"><i class="ri-flow-chart me-1 text-primary"></i> Linked Vendor Tickets (6-Stage Repair Flow)</h5>
        <span class="badge bg-primary-subtle text-primary"><?php echo count($vendor_tickets); ?> Ticket(s)</span>
    </div>
    <div class="card-body">
        <?php if (empty($vendor_tickets)): ?>
            <p class="text-muted fs-13 mb-0">No linked vendor repair tickets assigned yet.</p>
        <?php else: foreach ($vendor_tickets as $vt):
            $st_keys = array_keys($vt_flow_steps);
            $curr_idx = array_search($vt['status'], $st_keys, true);
            if ($curr_idx === false) $curr_idx = 0;
        ?>
            <div class="border rounded p-3 mb-3 bg-light-subtle">
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                    <div>
                        <span class="fw-bold fs-14">Vendor Ticket #<?php echo (int)$vt['id']; ?></span>
                        <span class="badge bg-dark-subtle text-dark ms-1">Main Ticket: <?php echo htmlspecialchars($vt['ticket_id'], ENT_QUOTES, 'UTF-8'); ?></span>
                    </div>
                    <span class="badge bg-info fs-12"><?php echo htmlspecialchars($vt_flow_steps[$vt['status']] ?? $vt['status'], ENT_QUOTES, 'UTF-8'); ?></span>
                </div>
                <p class="fs-13 mb-2"><strong>Issue:</strong> <?php echo htmlspecialchars($vt['issue_summary'], ENT_QUOTES, 'UTF-8'); ?></p>

                <!-- Visual 6-Stage Flow Stepper -->
                <div class="d-flex flex-wrap gap-1 mb-3">
                    <?php foreach ($st_keys as $idx => $skey):
                        $cls = $idx < $curr_idx ? 'bg-success text-white' : ($idx === $curr_idx ? 'bg-primary text-white' : 'bg-light text-muted border');
                    ?>
                        <span class="badge <?php echo $cls; ?> fs-11 py-1 px-2"><?php echo htmlspecialchars($vt_flow_steps[$skey], ENT_QUOTES, 'UTF-8'); ?></span>
                    <?php endforeach; ?>
                </div>

                <?php if (in_array($vt['status'], ['assigned', 'diagnosed_quoted'], true)): ?>
                    <form method="POST" enctype="multipart/form-data" class="row g-2 align-items-end">
                        <?php echo csrf_field(); ?>
                        <input type="hidden" name="vt_id" value="<?php echo (int)$vt['id']; ?>">
                        <div class="col-md-4">
                            <label class="form-label fs-11">Issue Diagnosis</label>
                            <input type="text" name="diagnosis_notes" class="form-control form-control-sm" required value="<?php echo htmlspecialchars((string)($vt['diagnosis_notes'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>" placeholder="Fault diagnosis...">
                        </div>
                        <div class="col-md-2">
                            <label class="form-label fs-11">Repair Cost (₹)</label>
                            <input type="number" step="0.01" name="repair_cost" class="form-control form-control-sm" required value="<?php echo htmlspecialchars((string)$vt['repair_cost'], ENT_QUOTES, 'UTF-8'); ?>">
                        </div>
                        <div class="col-md-2">
                            <label class="form-label fs-11">ETA Date</label>
                            <input type="date" name="eta_date" class="form-control form-control-sm" value="<?php echo htmlspecialchars((string)($vt['eta_date'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>">
                        </div>
                        <div class="col-md-2">
                            <label class="form-label fs-11">Quote (Img/PDF)</label>
                            <input type="file" name="quote_file" class="form-control form-control-sm" accept=".jpg,.jpeg,.png,.pdf">
                        </div>
                        <div class="col-md-2">
                            <button type="submit" name="vt_submit_diagnosis_quote" class="btn btn-sm btn-primary w-100">Submit Quote</button>
                        </div>
                    </form>
                    <?php if ($vt['status'] === 'diagnosed_quoted'): ?>
                        <div class="alert alert-warning py-1 px-2 mt-2 mb-0 fs-12"><i class="ri-lock-line me-1"></i> Waiting for Back-Office OK Signal before repair can start.</div>
                    <?php endif; ?>
                <?php elseif ($vt['status'] === 'ok_signal_sent'): ?>
                    <form method="POST" class="d-inline">
                        <?php echo csrf_field(); ?>
                        <input type="hidden" name="vt_id" value="<?php echo (int)$vt['id']; ?>">
                        <button type="submit" name="vt_start_repair" class="btn btn-sm btn-success"><i class="ri-tools-line me-1"></i> OK Signal Received — Start Repair</button>
                    </form>
                <?php elseif ($vt['status'] === 'in_repair'): ?>
                    <form method="POST" class="d-inline">
                        <?php echo csrf_field(); ?>
                        <input type="hidden" name="vt_id" value="<?php echo (int)$vt['id']; ?>">
                        <button type="submit" name="vt_complete_dispatch" class="btn btn-sm btn-info text-white"><i class="ri-truck-line me-1"></i> Repair Completed &amp; Send to Office</button>
                    </form>
                <?php endif; ?>
            </div>
        <?php endforeach; endif; ?>
    </div>
</div>

<h4>Manage Problem Request</h4>

<div class="card">
<div class="card-body">

<table class="table table-bordered dt-responsive nowrap table-striped align-middle" style="width:100%">

<thead>
<tr>
<th>S.No</th>
<th>Ticket ID</th>
<th>Problem</th>
<th>Spare Parts & Cost</th>
<th>Multi-Level Approval</th>
<th>Actions</th>
</tr>
</thead>

<tbody>

<?php
$rows = [];
while ($row = mysqli_fetch_array($cat)) {
    $rows[] = $row;
}

$i = 1;
foreach ($rows as $row) {
    $vendor_status = $row['vendor_status'];
    $admin_status = $row['admin_status'];
    $total_amount = floatval($row['total_amount'] ?? 0);
    $l1_status = intval($row['level1_manager_approval'] ?? 0);
    $l2_status = intval($row['level2_client_approval'] ?? 0);
    $pay_status = $row['payment_status'] ?? 'UNPAID';
?>

<tr>

<td><?php echo $i++; ?></td>

<td><strong><?php echo htmlspecialchars($row['ticket_id']); ?></strong></td>

<td>
    <?php echo htmlspecialchars($row['problem']); ?>
</td>

<td>
    <?php if($total_amount > 0) { ?>
        <div class="fw-bold text-primary fs-14">₹<?php echo number_format($total_amount, 2); ?></div>
        <small class="text-muted d-block">Parts: ₹<?php echo number_format($row['parts_cost'], 2); ?> | Labor: ₹<?php echo number_format($row['labor_cost'], 2); ?></small>
        <?php if(!empty($row['spare_parts_detail'])) { ?>
            <small class="text-dark d-block mt-1"><strong>Parts:</strong> <?php echo htmlspecialchars($row['spare_parts_detail']); ?></small>
        <?php } ?>
    <?php } else { ?>
        <span class="text-muted italic">No quotation submitted</span>
    <?php } ?>
    <?php if(!empty($row['vendor_remark'])) { ?>
        <div class="mt-1 fs-12 p-1 bg-light rounded text-muted"><strong>Remark:</strong> <?php echo htmlspecialchars($row['vendor_remark']); ?></div>
    <?php } ?>
</td>

<td>
    <!-- Level 1: Manager -->
    <div class="mb-1">
        <small class="text-muted fw-semibold">Level 1 (Manager Audit):</small><br>
        <?php if($l1_status == 0) { ?>
            <span class="badge bg-warning-subtle text-warning border border-warning"><i class="ri-time-line me-1"></i>Audit Pending</span>
        <?php } elseif($l1_status == 1) { ?>
            <span class="badge bg-success-subtle text-success border border-success"><i class="ri-checkbox-circle-line me-1"></i>Approved</span>
        <?php } else { ?>
            <span class="badge bg-danger-subtle text-danger border border-danger"><i class="ri-close-circle-line me-1"></i>Rejected</span>
        <?php } ?>
    </div>

    <!-- Level 2: Client -->
    <div>
        <small class="text-muted fw-semibold">Level 2 (Client Acceptance):</small><br>
        <?php if($l2_status == 0) { ?>
            <span class="badge bg-secondary-subtle text-secondary border"><i class="ri-hourglass-line me-1"></i>Awaiting Approval</span>
        <?php } elseif($l2_status == 1) { ?>
            <span class="badge bg-success-subtle text-success border border-success"><i class="ri-shield-check-line me-1"></i>Authorized (<?php echo $pay_status; ?>)</span>
        <?php } else { ?>
            <span class="badge bg-danger-subtle text-danger border border-danger"><i class="ri-close-circle-line me-1"></i>Declined</span>
        <?php } ?>
    </div>
</td>

<td>
    <div class="d-flex flex-column gap-1">
        <?php if($vendor_status == 0 || $l1_status == 2) { ?>
            <!-- OPEN QUOTATION MODAL BUTTON -->
            <button type="button"
                class="btn btn-sm btn-primary"
                data-bs-toggle="modal"
                data-bs-target="#quotationModal<?php echo $row['sno']; ?>">
                <i class="ri-money-dollar-circle-line me-1"></i> Submit Quotation
            </button>
        <?php } else { ?>
            <button type="button"
                class="btn btn-sm btn-soft-secondary"
                data-bs-toggle="modal"
                data-bs-target="#quotationModal<?php echo $row['sno']; ?>">
                <i class="ri-edit-line me-1"></i> Edit Quotation
            </button>
        <?php } ?>
        
        <button type="button"
            class="btn btn-sm btn-outline-info"
            data-bs-toggle="modal"
            data-bs-target="#chatModal<?php echo $row['sno']; ?>">
            <i class="ri-message-3-line align-middle me-1"></i> Chat
        </button>
    </div>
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

<!-- ========================= -->
<!-- MODALS OUTSIDE TABLE -->
<!-- ========================= -->
<?php
foreach ($rows as $row) {
    $vendor_status = $row['vendor_status'];
    $admin_status = $row['admin_status'];
?>
<!-- QUOTATION MODAL -->
<div class="modal fade" id="quotationModal<?php echo $row['sno']; ?>" tabindex="-1">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content">

      <form method="POST">
        <input type="hidden" name="update_remark" value="1">
        <input type="hidden" name="sno" value="<?php echo $row['sno']; ?>">

        <div class="modal-header">
          <h5 class="modal-title"><i class="ri-money-dollar-circle-line me-1 text-primary"></i> Hardware Repair Quotation (Ticket: <?php echo htmlspecialchars($row['ticket_id']); ?>)</h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
        </div>

        <div class="modal-body">
            <div class="mb-3">
                <label class="form-label fw-semibold">Problem Reported</label>
                <div class="p-2 bg-light rounded text-dark fs-13 border-start border-3 border-danger">
                    <?php echo htmlspecialchars($row['problem']); ?>
                </div>
            </div>

            <div class="mb-3">
                <label class="form-label fw-semibold">Required Spare Parts / Items</label>
                <textarea name="spare_parts_detail" class="form-control" rows="2" placeholder="List components to replace (e.g. Display Panel, Ribbon Cable, RAM)..."><?php echo htmlspecialchars($row['spare_parts_detail'] ?? ''); ?></textarea>
            </div>

            <div class="row g-2 mb-3">
                <div class="col-md-4">
                    <label class="form-label fw-semibold">Parts Cost (₹)</label>
                    <input type="number" step="0.01" min="0" name="parts_cost" id="pc_<?php echo $row['sno']; ?>" class="form-control" value="<?php echo htmlspecialchars($row['parts_cost'] ?? 0); ?>" oninput="calcTotal(<?php echo $row['sno']; ?>)">
                </div>
                <div class="col-md-4">
                    <label class="form-label fw-semibold">Labor Charge (₹)</label>
                    <input type="number" step="0.01" min="0" name="labor_cost" id="lc_<?php echo $row['sno']; ?>" class="form-control" value="<?php echo htmlspecialchars($row['labor_cost'] ?? 0); ?>" oninput="calcTotal(<?php echo $row['sno']; ?>)">
                </div>
                <div class="col-md-4">
                    <label class="form-label fw-semibold">Tax / GST (₹)</label>
                    <input type="number" step="0.01" min="0" name="tax_amount" id="tc_<?php echo $row['sno']; ?>" class="form-control" value="<?php echo htmlspecialchars($row['tax_amount'] ?? 0); ?>" oninput="calcTotal(<?php echo $row['sno']; ?>)">
                </div>
            </div>

            <div class="p-2 rounded bg-primary-subtle d-flex justify-content-between align-items-center mb-3">
                <span class="fw-semibold text-primary">Estimated Total Amount:</span>
                <span class="fs-16 fw-bold text-primary">₹<span id="tot_display_<?php echo $row['sno']; ?>"><?php echo number_format($row['total_amount'] ?? 0, 2); ?></span></span>
            </div>

            <div class="mb-3">
                <label class="form-label fw-semibold">Technical Remarks & Diagnosis</label>
                <textarea name="vendor_remark" class="form-control" rows="2" required placeholder="Describe technical issue and resolution approach..."><?php echo htmlspecialchars($row['vendor_remark'] ?? ''); ?></textarea>
            </div>
        </div>

        <div class="modal-footer">
          <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
          <button type="submit" name="update_remark" class="btn btn-primary">
              <i class="ri-check-line me-1"></i> Submit Quotation for Audit
          </button>
        </div>

      </form>

    </div>
  </div>
</div>

<!-- CHAT MODAL -->
<div class="modal fade" id="chatModal<?php echo $row['sno']; ?>" tabindex="-1">
  <div class="modal-dialog modal-dialog-centered">
    <div class="modal-content">

        <div class="modal-header">
          <h5 class="modal-title"><i class="ri-message-3-line"></i> Chat with Manager (Ticket: <?php echo htmlspecialchars($row['ticket_id']); ?>)</h5>
          <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
        </div>

        <div class="modal-body text-start" style="text-align: left;">
            <!-- Problem description for reference -->
            <div class="mb-3">
                <span class="text-muted fw-semibold fs-11 uppercase d-block mb-1">Problem Description:</span>
                <div class="p-3 bg-light rounded text-dark fs-13 border-start border-danger border-3" style="white-space: pre-wrap;">
                    <?php echo htmlspecialchars($row['problem']); ?>
                </div>
            </div>

            <!-- Chat message bubbles -->
            <div class="problem-chat-container p-2 rounded mb-3 border bg-light-subtle" style="max-height: 250px; overflow-y: auto;">
                <?php
                $stmt_chat = $con->prepare("
                    SELECT tpc.*, 
                            m.fname AS m_fname, m.lname AS m_lname,
                            a.name AS v_name
                    FROM ticket_problem_chat tpc
                    LEFT JOIN manager m ON tpc.sender_type = 'Manager' AND tpc.sender_id = m.sno
                    LEFT JOIN admin a ON tpc.sender_type = 'Vendor' AND tpc.sender_id = a.sno
                    WHERE tpc.problem_id = ?
                    ORDER BY tpc.sno ASC
                ");
                $stmt_chat->bind_param("i", $row['sno']);
                $stmt_chat->execute();
                $chat_res = $stmt_chat->get_result();
                if ($chat_res->num_rows > 0) {
                    while ($c_row = mysqli_fetch_array($chat_res)) {
                        $is_me = ($c_row['sender_type'] == 'Vendor' && $c_row['sender_id'] == $u_user_id);
                        $sender_name = $is_me ? 'Me' : ($c_row['sender_type'] == 'Manager' ? $c_row['m_fname'].' '.$c_row['m_lname'] : $c_row['v_name']);
                        $bubble_color = $is_me ? 'bg-primary text-white border-primary' : 'bg-white text-dark border-light-subtle';
                        $badge_color = $is_me ? 'text-white-50' : 'text-primary';
                ?>
                <div class="chat-message-row <?php echo $is_me ? 'justify-content-end' : 'justify-content-start'; ?>">
                    <div class="chat-message-bubble <?php echo $is_me ? 'chat-message-sent' : 'chat-message-received'; ?>">
                        <div class="chat-message-sender"><?php echo htmlspecialchars($sender_name); ?></div>
                        <div class="chat-message-text"><?php echo htmlspecialchars($c_row['message']); ?></div>
                        <div class="chat-message-time"><?php echo date('h:i A, M d', strtotime($c_row['date_time'])); ?></div>
                    </div>
                </div>
                <?php
                    }
                } else {
                    echo '<p class="text-muted fs-12 italic text-center my-3">No messages yet. Send a message to start discussion.</p>';
                }
                ?>
            </div>

            <!-- Send Form -->
            <form method="POST">
                <input type="hidden" name="problem_id" value="<?php echo $row['sno']; ?>">
                <div class="input-group">
                    <input type="text" name="problem_message" class="form-control" placeholder="Type a message to manager..." required autocomplete="off">
                    <button type="submit" name="send_problem_msg" class="btn btn-primary">
                        <i class="ri-send-plane-2-line"></i> Send
                    </button>
                </div>
            </form>
        </div>

    </div>
  </div>
</div>
<?php } ?>

<script>
function calcTotal(sno) {
    var p = parseFloat(document.getElementById('pc_' + sno).value) || 0;
    var l = parseFloat(document.getElementById('lc_' + sno).value) || 0;
    var t = parseFloat(document.getElementById('tc_' + sno).value) || 0;
    var tot = p + l + t;
    var el = document.getElementById('tot_display_' + sno);
    if(el) el.textContent = tot.toFixed(2);
}
</script>

<?php include('footer.php'); ?>