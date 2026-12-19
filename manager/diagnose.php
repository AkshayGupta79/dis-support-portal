<?php include('header.php');
require_perm('diagnosis', 'view'); 
require_once __DIR__ . '/../includes/activity_helper.php';
core_ensure_schema($con);

$ticket_id = isset($_GET['ticket_id']) ? trim($_GET['ticket_id']) : '';
if(empty($ticket_id)) {
    echo "<script>alert('No ticket specified.');window.location.href='ticket_request.php';</script>";
    exit;
}

// Fetch ticket details along with client and current call type
$t_stmt = $con->prepare("
    SELECT t.*, 
           u.fname as u_fname, u.lname as u_lname, u.email as u_email, u.mobile as u_mobile, u.company_name, u.address as u_address,
           ct.name as call_type_name, ct.color as call_type_color, ct.icon as call_type_icon
    FROM `ticket` t
    LEFT JOIN `user` u ON t.user_id = u.sno
    LEFT JOIN `call_type` ct ON t.call_type_id = ct.id
    WHERE t.ticket_id = ?
    LIMIT 1
");
$t_stmt->bind_param("s", $ticket_id);
$t_stmt->execute();
$ticket = $t_stmt->get_result()->fetch_assoc();
$t_stmt->close();

if(!$ticket) {
    echo "<script>alert('Ticket not found.');window.location.href='ticket_request.php';</script>";
    exit;
}

// Permission check: logged-in manager must have diagnosis create/edit permission or be assigned to this ticket
if(!has_perm('diagnosis', 'create') && !has_perm('diagnosis', 'edit') && (int)$ticket['assigned_id'] !== $u_user_id && (int)$ticket['engineer_id'] !== $u_user_id) {
    echo "<div class='main-content'><div class='page-content'><div class='container-fluid'><div class='alert alert-danger'>Access Denied: You do not have field diagnostic permissions for this call.</div></div></div></div>";
    include('footer.php');
    exit;
}

// Fetch Active Vendors for parts escalation
$vendors_q = mysqli_query($con, "SELECT sno, name, email, mobile, cemail FROM `admin` WHERE status = '1' ORDER BY name ASC");

// Fetch existing diagnoses for this ticket if any
$prev_diag_stmt = $con->prepare("
    SELECT d.*, m.fname as diag_fname, m.lname as diag_lname
    FROM `diagnosis` d
    LEFT JOIN `manager` m ON d.diagnosed_by = m.sno
    WHERE d.ticket_id = ?
    ORDER BY d.id DESC
");
$prev_diag_stmt->bind_param("s", $ticket_id);
$prev_diag_stmt->execute();
$prev_diagnoses = $prev_diag_stmt->get_result();
$prev_diag_stmt->close();

// HANDLE DIAGNOSIS SUBMISSION
$error_msg = '';
$success_msg = '';

if(isset($_POST['submit_diagnosis']))
{
    $diagnosis_notes    = trim($_POST['diagnosis_notes'] ?? '');
    $error_description  = trim($_POST['error_description'] ?? '');
    $resolution_notes   = trim($_POST['resolution_notes'] ?? '');
    $outcome            = trim($_POST['outcome'] ?? 'resolved'); // 'resolved' or 'parts_required'
    $hardware_category  = trim((string)($_POST['hardware_category'] ?? 'Other'));
    $parts_description  = trim($_POST['parts_description'] ?? '');
    $estimated_cost     = floatval($_POST['estimated_cost'] ?? 0.00);
    $selected_vendor_id = intval($_POST['vendor_id'] ?? 0);

    if(empty($diagnosis_notes)) {
        $error_msg = "Please provide detailed diagnosis findings.";
    } else {
        $parts_required = ($outcome === 'parts_required') ? 1 : 0;
        $diag_status    = ($outcome === 'parts_required') ? 'escalated' : 'resolved';

        // 1. Insert Diagnosis Record
        $d_stmt = $con->prepare("
            INSERT INTO `diagnosis` 
            (ticket_id, diagnosed_by, hardware_category, diagnosis_notes, error_description, resolution_notes, parts_required, parts_description, estimated_cost, status, diagnosed_at)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, NOW())
        ");
        $d_stmt->bind_param("sissssisds", $ticket_id, $u_user_id, $hardware_category, $diagnosis_notes, $error_description, $resolution_notes, $parts_required, $parts_description, $estimated_cost, $diag_status);
        $d_stmt->execute();
        $new_diag_id = (int)$con->insert_id;
        $d_stmt->close();

        // Award reward points (+10 for diagnosis) & log activity
        $rw = $con->prepare("INSERT INTO `manager_rewards_log` (manager_id, ticket_id, event_type, points, notes) VALUES (?, ?, 'diagnosis_submitted', 10, ?)");
        $rw_note = "Diagnosis (" . $hardware_category . ") for " . $ticket_id;
        $rw->bind_param("iss", $u_user_id, $ticket_id, $rw_note);
        $rw->execute();
        $rw->close();
        log_activity($con, 'Manager', $u_user_id, 'diagnosis_submitted', 'diagnosis', $new_diag_id, null, ['ticket_id' => $ticket_id, 'hardware_category' => $hardware_category, 'outcome' => $outcome]);

        if($new_diag_id > 0 && function_exists('ensure_entity_arn')) {
            ensure_entity_arn($con, 'diagnosis', $new_diag_id, ['ticket_id' => $ticket_id]);
        }

        // 2. Handle Multi-Evidence Uploads (Photos & PDFs)
        if(isset($_FILES['evidence_files']) && !empty($_FILES['evidence_files']['name'][0])) {
            $total_files = count($_FILES['evidence_files']['name']);
            for($f = 0; $f < $total_files; $f++) {
                if($_FILES['evidence_files']['error'][$f] === UPLOAD_ERR_OK) {
                    $single_file = [
                        'name'     => $_FILES['evidence_files']['name'][$f],
                        'type'     => $_FILES['evidence_files']['type'][$f],
                        'tmp_name' => $_FILES['evidence_files']['tmp_name'][$f],
                        'error'    => $_FILES['evidence_files']['error'][$f],
                        'size'     => $_FILES['evidence_files']['size'][$f]
                    ];
                    $upload = upload_diagnosis_evidence($single_file, '../img/diagnosis/');
                    if(!isset($upload['error'])) {
                        $p_stmt = $con->prepare("INSERT INTO `diagnosis_photo` (diagnosis_id, file_name, original_name, file_type, uploaded_at) VALUES (?, ?, ?, ?, NOW())");
                        $p_stmt->bind_param("isss", $new_diag_id, $upload['filename'], $upload['original_name'], $upload['file_type']);
                        $p_stmt->execute();
                        $new_pid = (int)$con->insert_id;
                        $p_stmt->close();

                        if($new_pid > 0 && function_exists('ensure_entity_arn')) {
                            ensure_entity_arn($con, 'diagnosis_photo', $new_pid);
                        }
                    }
                }
            }
        }

        // 3. Process Ticket State Transitions Based on Outcome
        if($outcome === 'resolved') {
            // Mark Ticket as Closed Call (Stage 8, Status 2)
            $u_tkt = $con->prepare("UPDATE `ticket` SET call_type_id = 8, status = 2, engineer_id = ?, diagnosed_at = NOW(), closed_at = NOW() WHERE ticket_id = ?");
            $u_tkt->bind_param("is", $u_user_id, $ticket_id);
            $u_tkt->execute();
            $u_tkt->close();

            // Insert Ticket History Log
            $log_msg = "Field Diagnosis Completed & Resolved On-Site by Engineer $u_name. Resolution: $resolution_notes";
            $h_stmt = $con->prepare("INSERT INTO `ticket_history` (user_type, user_id, ticket_id, message, date_time) VALUES ('Manager', ?, ?, ?, NOW())");
            $h_stmt->bind_param("iss", $u_user_id, $ticket_id, $log_msg);
            $h_stmt->execute();
            $h_id = (int)$con->insert_id;
            $h_stmt->close();
            if($h_id > 0 && function_exists('ensure_entity_arn')) {
                ensure_entity_arn($con, 'ticket_history', $h_id);
            }

            // Notify Client & Admin
            addNotification($con, 'User', $ticket['user_id'], 'Call Resolved On-Site', "Engineer $u_name has inspected and resolved your ticket $ticket_id.", "ticket_history.php?ticket_id=" . urlencode($ticket_id));
            $adm_q = mysqli_query($con, "SELECT sno FROM admin WHERE status='0'");
            while($adm = mysqli_fetch_assoc($adm_q)) {
                addNotification($con, 'Admin', $adm['sno'], 'Call Resolved by Field Engineer', "Ticket $ticket_id was resolved on-site by $u_name.", "ticket_history.php?ticket_id=" . urlencode($ticket_id));
            }

            echo "<script>alert('Call successfully resolved and closed on-site!');window.location.href='ticket_history.php?ticket_id=" . urlencode($ticket_id) . "';</script>";
            exit;
        } 
        else 
        {
            // Parts Required -> Move to Stage 5: Pending from Vendor Side (Status 1)
            $u_tkt = $con->prepare("UPDATE `ticket` SET call_type_id = 5, status = 1, engineer_id = ?, diagnosed_at = NOW() WHERE ticket_id = ?");
            $u_tkt->bind_param("is", $u_user_id, $ticket_id);
            $u_tkt->execute();
            $u_tkt->close();

            // Fetch Vendor Name
            $v_name = 'Vendor';
            if($selected_vendor_id > 0) {
                $vq = mysqli_query($con, "SELECT name FROM admin WHERE sno = $selected_vendor_id AND status = '1'");
                if($vr = mysqli_fetch_assoc($vq)) {
                    $v_name = $vr['name'];
                }
            }

            // Create Ticket Problem / Parts Request
            $prob_text = "Parts Required: $parts_description (Estimated: Rs. $estimated_cost). Diagnosis by $u_name: $diagnosis_notes";
            $p_stmt = $con->prepare("
                INSERT INTO `ticket_problem` 
                (user_type, user_id, ticket_id, problem, vendor_id, vendor_name, vendor_status, admin_status, parts_cost, total_amount, spare_parts_detail, date_time)
                VALUES ('Manager', ?, ?, ?, ?, ?, 0, 0, ?, ?, ?, NOW())
            ");
            $p_stmt->bind_param("issisdds", $u_user_id, $ticket_id, $prob_text, $selected_vendor_id, $v_name, $estimated_cost, $estimated_cost, $parts_description);
            $p_stmt->execute();
            $new_prob_id = (int)$con->insert_id;
            $p_stmt->close();

            if($new_prob_id > 0 && function_exists('ensure_entity_arn')) {
                ensure_entity_arn($con, 'ticket_problem', $new_prob_id, ['vendor_name' => $v_name]);
            }

            // Insert Ticket History Log
            $log_msg = "Field Diagnosis: Parts Required. Escalated to vendor $v_name. Required: $parts_description (Est. Cost: Rs. $estimated_cost).";
            $h_stmt = $con->prepare("INSERT INTO `ticket_history` (user_type, user_id, ticket_id, message, date_time) VALUES ('Manager', ?, ?, ?, NOW())");
            $h_stmt->bind_param("iss", $u_user_id, $ticket_id, $log_msg);
            $h_stmt->execute();
            $h_id = (int)$con->insert_id;
            $h_stmt->close();
            if($h_id > 0 && function_exists('ensure_entity_arn')) {
                ensure_entity_arn($con, 'ticket_history', $h_id);
            }

            // Notify Vendor, Client, and Admin
            if($selected_vendor_id > 0) {
                addNotification($con, 'Vendor', $selected_vendor_id, 'New Hardware Parts Request', "Engineer $u_name requested parts ($parts_description) for ticket $ticket_id.", "order_request.php");
            }
            addNotification($con, 'User', $ticket['user_id'], 'Diagnostic Update: Parts Required', "Our technician has diagnosed your machine. Hardware parts ($parts_description) are required. A quotation is being prepared.", "ticket_history.php?ticket_id=" . urlencode($ticket_id));

            echo "<script>alert('Diagnosis recorded: Call escalated to vendor for parts quotation!');window.location.href='ticket_history.php?ticket_id=" . urlencode($ticket_id) . "';</script>";
            exit;
        }
    }
}
?>

<div class="main-content">
<div class="page-content">
<div class="container-fluid">

    <div class="d-flex align-items-center justify-content-between mb-4">
        <div>
            <div class="d-flex align-items-center gap-2">
                <a href="ticket_history.php?ticket_id=<?php echo urlencode($ticket_id); ?>" class="btn btn-sm btn-light border"><i class="ri-arrow-left-line"></i> Back to Ticket</a>
                <h4 class="mb-0" style="font-weight: 700;">Field Diagnosis & Inspection</h4>
                <span class="badge" style="background-color: <?php echo htmlspecialchars($ticket['call_type_color'] ?? '#0d6efd', ENT_QUOTES, 'UTF-8'); ?>; color:#fff;">
                    <i class="<?php echo htmlspecialchars($ticket['call_type_icon'] ?? 'ri-phone-line', ENT_QUOTES, 'UTF-8'); ?> me-1"></i><?php echo htmlspecialchars($ticket['call_type_name'] ?? 'Fresh Call', ENT_QUOTES, 'UTF-8'); ?>
                </span>
            </div>
            <p class="text-muted mb-0 mt-1 fs-13">Capture on-site hardware examination, error evidence, and determine resolution or vendor parts escalation.</p>
        </div>
    </div>

    <?php if(!empty($error_msg)) { ?>
        <div class="alert alert-danger"><?php echo htmlspecialchars($error_msg, ENT_QUOTES, 'UTF-8'); ?></div>
    <?php } ?>

    <div class="row">
        <!-- LEFT: TICKET & HARDWARE SPECIFICATIONS -->
        <div class="col-lg-4">
            <div class="card">
                <div class="card-header bg-light-subtle py-3">
                    <h5 class="card-title mb-0 fs-14 fw-bold"><i class="ri-computer-line me-1 text-primary"></i> Machine & Client Details</h5>
                </div>
                <div class="card-body">
                    <div class="mb-3">
                        <label class="text-muted fs-11 text-uppercase fw-semibold">Ticket ID</label>
                        <div class="fw-bold fs-15 text-primary"><?php echo htmlspecialchars($ticket['ticket_id'], ENT_QUOTES, 'UTF-8'); ?></div>
                    </div>
                    <div class="mb-3">
                        <label class="text-muted fs-11 text-uppercase fw-semibold">Client Name & Company</label>
                        <div class="fw-semibold"><?php echo htmlspecialchars($ticket['u_fname'] . ' ' . $ticket['u_lname'], ENT_QUOTES, 'UTF-8'); ?></div>
                        <div class="text-muted fs-12"><?php echo htmlspecialchars($ticket['company_name'] ?: 'Individual Client', ENT_QUOTES, 'UTF-8'); ?></div>
                    </div>
                    <div class="mb-3">
                        <label class="text-muted fs-11 text-uppercase fw-semibold">Contact & Location</label>
                        <div class="fs-13"><i class="ri-phone-line me-1 text-muted"></i><?php echo htmlspecialchars($ticket['u_mobile'], ENT_QUOTES, 'UTF-8'); ?></div>
                        <div class="fs-12 text-muted mt-1"><i class="ri-map-pin-line me-1 text-muted"></i><?php echo htmlspecialchars($ticket['u_address'] ?: 'No address registered', ENT_QUOTES, 'UTF-8'); ?></div>
                    </div>
                    <hr>
                    <div class="mb-2">
                        <label class="text-muted fs-11 text-uppercase fw-semibold">Device Hardware Info</label>
                        <div class="row g-2 mt-1">
                            <div class="col-6">
                                <div class="p-2 border rounded bg-light">
                                    <span class="fs-11 text-muted d-block">Brand</span>
                                    <strong><?php echo htmlspecialchars($ticket['device_brand'] ?: 'Not Specified', ENT_QUOTES, 'UTF-8'); ?></strong>
                                </div>
                            </div>
                            <div class="col-6">
                                <div class="p-2 border rounded bg-light">
                                    <span class="fs-11 text-muted d-block">Model</span>
                                    <strong><?php echo htmlspecialchars($ticket['device_model'] ?: 'Not Specified', ENT_QUOTES, 'UTF-8'); ?></strong>
                                </div>
                            </div>
                            <div class="col-12">
                                <div class="p-2 border rounded bg-light">
                                    <span class="fs-11 text-muted d-block">Serial Number</span>
                                    <code><?php echo htmlspecialchars($ticket['device_serial'] ?: 'N/A', ENT_QUOTES, 'UTF-8'); ?></code>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- PREVIOUS DIAGNOSES HISTORY -->
            <?php if($prev_diagnoses->num_rows > 0) { ?>
            <div class="card">
                <div class="card-header bg-light-subtle py-3">
                    <h5 class="card-title mb-0 fs-14 fw-bold"><i class="ri-history-line me-1 text-info"></i> Previous Diagnostic History</h5>
                </div>
                <div class="card-body p-0">
                    <div class="list-group list-group-flush">
                        <?php while($pd = $prev_diagnoses->fetch_assoc()) { 
                            $outcome_badge = ($pd['parts_required']) ? 'bg-warning-subtle text-warning' : 'bg-success-subtle text-success';
                            $outcome_text  = ($pd['parts_required']) ? 'Parts Required' : 'Resolved On-Site';
                        ?>
                            <div class="list-group-item p-3">
                                <div class="d-flex justify-content-between align-items-center mb-1">
                                    <strong class="fs-13"><?php echo htmlspecialchars($pd['diag_fname'] . ' ' . $pd['diag_lname'], ENT_QUOTES, 'UTF-8'); ?></strong>
                                    <span class="badge <?php echo $outcome_badge; ?> fs-11"><?php echo $outcome_text; ?></span>
                                </div>
                                <p class="fs-12 text-muted mb-2"><?php echo htmlspecialchars($pd['diagnosis_notes'], ENT_QUOTES, 'UTF-8'); ?></p>
                                <?php if($pd['parts_required']) { ?>
                                    <div class="p-2 border rounded bg-light fs-12 mb-2">
                                        <strong>Parts:</strong> <?php echo htmlspecialchars($pd['parts_description'], ENT_QUOTES, 'UTF-8'); ?>
                                        <span class="text-primary float-end fw-bold">Est: Rs. <?php echo number_format((float)$pd['estimated_cost'], 2); ?></span>
                                    </div>
                                <?php } ?>
                                <span class="fs-11 text-muted"><i class="ri-time-line me-1"></i><?php echo date('d-M-Y H:i', strtotime($pd['diagnosed_at'])); ?></span>
                            </div>
                        <?php } ?>
                    </div>
                </div>
            </div>
            <?php } ?>
        </div>

        <!-- RIGHT: ON-SITE DIAGNOSIS FORM -->
        <div class="col-lg-8">
            <div class="card">
                <div class="card-header bg-light-subtle py-3">
                    <h5 class="card-title mb-0 fs-15 fw-bold"><i class="ri-stethoscope-line me-1 text-primary"></i> New Field Diagnosis Report</h5>
                </div>
                <div class="card-body p-4">
                    <form method="POST" enctype="multipart/form-data">
                        
                        <!-- Hardware Category -->
                        <div class="mb-3">
                            <label for="hardware_category" class="form-label fw-semibold">Hardware Category</label>
                            <select name="hardware_category" id="hardware_category" class="form-select">
                                <?php foreach (['RAM', 'SSD', 'CCTV', 'Laptop', 'Keyboard', 'Mouse', 'Stand', 'Other'] as $hc): ?>
                                    <option value="<?php echo $hc; ?>"><?php echo $hc; ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <!-- Symptoms / Initial Error -->
                        <div class="mb-3">
                            <label for="error_description" class="form-label fw-semibold">Symptoms Observed / Error Codes</label>
                            <input type="text" class="form-control" id="error_description" name="error_description" placeholder="e.g. BSOD 0x0000007E, No display, continuous 3 beeps on power on">
                            <div class="fs-12 text-muted mt-1">What error code or symptom did the client report and what did you see on power-on?</div>
                        </div>

                        <!-- Diagnosis Findings -->
                        <div class="mb-3">
                            <label for="diagnosis_notes" class="form-label fw-semibold">Root Cause / Technical Findings <span class="text-danger">*</span></label>
                            <textarea class="form-control" id="diagnosis_notes" name="diagnosis_notes" rows="3" required placeholder="Describe in detail what is causing the failure (e.g. RAM bank 1 corrupted, thermal paste dry, HDD bad sectors)"></textarea>
                        </div>

                        <!-- Action Path Selector -->
                        <div class="mb-4">
                            <label class="form-label fw-semibold">Diagnostic Decision & Next Action</label>
                            <div class="row g-3">
                                <div class="col-md-6">
                                    <div class="border rounded p-3 h-100 option-box" id="box_resolved" style="cursor: pointer;" onclick="selectOutcome('resolved')">
                                        <div class="form-check">
                                            <input class="form-check-input" type="radio" name="outcome" id="radio_resolved" value="resolved" checked onchange="toggleOutcomeUI()">
                                            <label class="form-check-label fw-bold text-success fs-14" for="radio_resolved">
                                                <i class="ri-checkbox-circle-line me-1"></i> Resolved On-Site
                                            </label>
                                        </div>
                                        <p class="fs-12 text-muted mb-0 mt-2">Issue fixed without replacing parts (cable reconnection, driver reinstallation, cleaning, config fix). Closes the call.</p>
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <div class="border rounded p-3 h-100 option-box" id="box_parts" style="cursor: pointer;" onclick="selectOutcome('parts_required')">
                                        <div class="form-check">
                                            <input class="form-check-input" type="radio" name="outcome" id="radio_parts" value="parts_required" onchange="toggleOutcomeUI()">
                                            <label class="form-check-label fw-bold text-warning fs-14" for="radio_parts">
                                                <i class="ri-tools-line me-1"></i> Parts / Repair Required
                                            </label>
                                        </div>
                                        <p class="fs-12 text-muted mb-0 mt-2">Hardware replacement needed (RAM, SSD, screen, fan). Call moves to Vendor Quotation & Customer Approval pipeline.</p>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- CONDITIONAL UI 1: RESOLUTION NOTES -->
                        <div id="section_resolved" class="mb-3 p-3 border rounded bg-success-subtle border-success">
                            <label for="resolution_notes" class="form-label fw-semibold text-success">Resolution Summary / Work Performed</label>
                            <textarea class="form-control" id="resolution_notes" name="resolution_notes" rows="2" placeholder="e.g. Cleaned RAM slots, reapplied thermal paste, updated BIOS. System stress tested for 30 minutes OK."></textarea>
                        </div>

                        <!-- CONDITIONAL UI 2: PARTS REQUIRED & VENDOR ESCALATION -->
                        <div id="section_parts" class="mb-3 p-3 border rounded bg-warning-subtle border-warning" style="display: none;">
                            <h6 class="fw-bold text-warning-emphasis mb-3"><i class="ri-store-2-line me-1"></i> Hardware Parts Escalation</h6>
                            
                            <div class="mb-3">
                                <label for="parts_description" class="form-label fw-semibold">Parts Description & Specification <span class="text-danger">*</span></label>
                                <input type="text" class="form-control" id="parts_description" name="parts_description" placeholder="e.g. 16GB DDR4 3200MHz Laptop RAM (Crucial/Samsung) OR 512GB NVMe SSD">
                            </div>

                            <div class="row">
                                <div class="col-md-6 mb-3">
                                    <label for="estimated_cost" class="form-label fw-semibold">Estimated Parts Cost (₹ INR)</label>
                                    <div class="input-group">
                                        <span class="input-group-text">₹</span>
                                        <input type="number" step="0.01" class="form-control" id="estimated_cost" name="estimated_cost" placeholder="0.00">
                                    </div>
                                </div>
                                <div class="col-md-6 mb-3">
                                    <label for="vendor_id" class="form-label fw-semibold">Assign to Parts Vendor</label>
                                    <select class="form-select" id="vendor_id" name="vendor_id">
                                        <option value="0">-- Select Vendor (e.g. Ankush ji) --</option>
                                        <?php while($v = mysqli_fetch_assoc($vendors_q)) { ?>
                                            <option value="<?php echo $v['sno']; ?>"><?php echo htmlspecialchars($v['name'] . ' (' . ($v['cemail'] ?: $v['email']) . ')', ENT_QUOTES, 'UTF-8'); ?></option>
                                        <?php } ?>
                                    </select>
                                </div>
                            </div>
                        </div>

                        <!-- MULTI-PHOTO EVIDENCE UPLOAD -->
                        <div class="mb-4">
                            <label for="evidence_files" class="form-label fw-semibold">Upload Photo / PDF Evidence</label>
                            <input type="file" class="form-control" id="evidence_files" name="evidence_files[]" multiple accept=".jpg,.jpeg,.png,.webp,.pdf">
                            <div class="fs-12 text-muted mt-1">Upload clear photos of the opened device, serial number sticker, damaged chip, or multimeter/diagnostic test report. Max 5MB per file.</div>
                        </div>

                        <div class="d-flex justify-content-between align-items-center pt-3 border-top">
                            <a href="ticket_history.php?ticket_id=<?php echo urlencode($ticket_id); ?>" class="btn btn-light">Cancel</a>
                            <button type="submit" name="submit_diagnosis" class="btn btn-primary px-4 py-2 fw-semibold">
                                <i class="ri-check-line align-bottom me-1"></i> Submit Diagnostic Report
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>

</div>
</div>
</div>

<script>
function selectOutcome(val) {
    if(val === 'resolved') {
        document.getElementById('radio_resolved').checked = true;
    } else {
        document.getElementById('radio_parts').checked = true;
    }
    toggleOutcomeUI();
}

function toggleOutcomeUI() {
    var isResolved = document.getElementById('radio_resolved').checked;
    if(isResolved) {
        document.getElementById('section_resolved').style.display = 'block';
        document.getElementById('section_parts').style.display = 'none';
        document.getElementById('box_resolved').classList.add('border-success', 'bg-success-subtle');
        document.getElementById('box_parts').classList.remove('border-warning', 'bg-warning-subtle');
    } else {
        document.getElementById('section_resolved').style.display = 'none';
        document.getElementById('section_parts').style.display = 'block';
        document.getElementById('box_parts').classList.add('border-warning', 'bg-warning-subtle');
        document.getElementById('box_resolved').classList.remove('border-success', 'bg-success-subtle');
    }
}
// Init on page load
toggleOutcomeUI();
</script>

<?php include('footer.php'); ?>
