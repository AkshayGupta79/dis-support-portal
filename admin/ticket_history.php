<?php include('header.php'); 
require_once __DIR__ . '/../includes/rbac_helper.php';
require_once __DIR__ . '/../includes/activity_helper.php';
core_ensure_schema($con);

$ticket_id = mysqli_real_escape_string($con,$_GET['ticket_id']);

// AMC / NON-AMC CHARGE OVERRIDE & VERIFICATION
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_charge_verification'])) {
    verify_csrf();
    $smode = in_array($_POST['service_mode'] ?? '', ['Online', 'Call', 'On-Site', 'AMC'], true) ? $_POST['service_mode'] : 'Online';
    $non_amc = (float)($_POST['non_amc_charge'] ?? 0);
    $override = ($_POST['charge_override'] ?? '') !== '' ? (float)$_POST['charge_override'] : null;
    $verified = isset($_POST['mark_verified']) ? 1 : 0;
    $admin_id = (int)($u_user_id ?? 1);

    $st = $con->prepare("UPDATE `ticket` SET service_mode=?, non_amc_charge=?, charge_override=?, charge_verified=?, charge_verified_by=?, charge_verified_at=IF(?=1, NOW(), charge_verified_at) WHERE ticket_id=?");
    $st->bind_param("sddiiis", $smode, $non_amc, $override, $verified, $admin_id, $verified, $ticket_id);
    $st->execute();
    $st->close();
    log_activity($con, 'Admin', $admin_id, 'ticket_charge_updated', 'ticket', $ticket_id, null, ['service_mode' => $smode, 'charge_override' => $override, 'verified' => $verified]);
    echo "<script>window.location.href='ticket_history.php?ticket_id=" . urlencode($ticket_id) . "';</script>";
    exit;
}

// ADD STRUCTURED TICKET SUB-QUERY
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_ticket_query'])) {
    verify_csrf();
    $qtype = in_array($_POST['query_type'] ?? '', ['part_purchase', 'service_charge', 'repair_intake', 'courtesy_zero'], true) ? $_POST['query_type'] : 'service_charge';
    $qamt = $qtype === 'courtesy_zero' ? 0.00 : (float)($_POST['query_amount'] ?? 0);
    $qstat = $qtype === 'courtesy_zero' ? 'courtesy_verified' : ($qamt > 0 ? 'pending_payment' : 'pending_quote');
    $qnotes = trim((string)($_POST['query_notes'] ?? ''));
    $admin_id = (int)($u_user_id ?? 1);
    $vby = $qtype === 'courtesy_zero' ? $admin_id : null;
    $raised_by = 'Admin: ' . ($u_name ?? 'Admin');

    $st = $con->prepare("INSERT INTO `ticket_queries` (ticket_id, query_type, amount, status, raised_by, verified_by, notes) VALUES (?, ?, ?, ?, ?, ?, ?)");
    $st->bind_param("ssdssis", $ticket_id, $qtype, $qamt, $qstat, $raised_by, $vby, $qnotes);
    $st->execute();
    $qid = (int)$con->insert_id;
    $st->close();
    log_activity($con, 'Admin', $admin_id, 'ticket_query_created', 'ticket_queries', $qid, null, ['ticket_id' => $ticket_id, 'query_type' => $qtype, 'amount' => $qamt, 'status' => $qstat]);
    echo "<script>window.location.href='ticket_history.php?ticket_id=" . urlencode($ticket_id) . "';</script>";
    exit;
}

// UPDATE / VERIFY TICKET SUB-QUERY
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_ticket_query'])) {
    verify_csrf();
    $qid = (int)($_POST['query_id'] ?? 0);
    $qamt = (float)($_POST['query_amount'] ?? 0);
    $qstat = in_array($_POST['query_status'] ?? '', ['pending_quote', 'pending_payment', 'paid', 'verified', 'courtesy_verified'], true) ? $_POST['query_status'] : 'pending_quote';
    $admin_id = (int)($u_user_id ?? 1);
    $vby = in_array($qstat, ['verified', 'courtesy_verified'], true) ? $admin_id : null;

    if ($qid > 0) {
        $st = $con->prepare("UPDATE `ticket_queries` SET amount=?, status=?, verified_by=COALESCE(?, verified_by) WHERE id=? AND ticket_id=?");
        $st->bind_param("dsiis", $qamt, $qstat, $vby, $qid, $ticket_id);
        $st->execute();
        $st->close();
        log_activity($con, 'Admin', $admin_id, 'ticket_query_updated', 'ticket_queries', $qid, null, ['amount' => $qamt, 'status' => $qstat]);
    }
    echo "<script>window.location.href='ticket_history.php?ticket_id=" . urlencode($ticket_id) . "';</script>";
    exit;
}

$ticket_queries = [];
$tq_stmt = $con->prepare("SELECT * FROM `ticket_queries` WHERE ticket_id = ? ORDER BY id DESC");
if ($tq_stmt) {
    $tq_stmt->bind_param("s", $ticket_id);
    $tq_stmt->execute();
    $tq_res = $tq_stmt->get_result();
    while ($qr = $tq_res->fetch_assoc()) $ticket_queries[] = $qr;
    $tq_stmt->close();
}

// Fetch ticket owner details along with call type and team
$tkt_owner_q = mysqli_query($con, "
    SELECT t.*, u.fname, u.lname, u.email, u.mobile, u.company_name, u.address, u.amc,
           ct.id as call_type_id, ct.name as call_type_name, ct.color as call_type_color, ct.icon as call_type_icon,
           team.name as team_name
    FROM ticket t 
    LEFT JOIN user u ON t.user_id = u.sno 
    LEFT JOIN call_type ct ON t.call_type_id = ct.id
    LEFT JOIN team team ON t.team_id = team.id
    WHERE t.ticket_id='$ticket_id'
");
$tkt_owner = mysqli_fetch_assoc($tkt_owner_q);

// Fetch all active call types for transition dropdown
$all_call_types_q = mysqli_query($con, "SELECT id, name, color, icon, is_terminal FROM `call_type` WHERE status = 1 ORDER BY sort_order ASC");
$all_call_types = [];
while($act = mysqli_fetch_assoc($all_call_types_q)) {
    $all_call_types[] = $act;
}

// Fetch latest diagnosis and photos if available
$diag_q = mysqli_query($con, "
    SELECT d.*, m.fname as diag_fname, m.lname as diag_lname
    FROM `diagnosis` d
    LEFT JOIN `manager` m ON d.diagnosed_by = m.sno
    WHERE d.ticket_id = '$ticket_id'
    ORDER BY d.id DESC LIMIT 1
");
$latest_diagnosis = mysqli_fetch_assoc($diag_q);
$diag_photos = [];
if($latest_diagnosis) {
    $dp_q = mysqli_query($con, "SELECT * FROM `diagnosis_photo` WHERE diagnosis_id = " . intval($latest_diagnosis['id']));
    while($dp = mysqli_fetch_assoc($dp_q)) {
        $diag_photos[] = $dp;
    }
}

// Quick Stage Transition from Admin
if(isset($_POST['change_call_type'])) {
    $new_ct_id = intval($_POST['new_call_type_id']);
    if($new_ct_id > 0) {
        $ct_info = mysqli_fetch_assoc(mysqli_query($con, "SELECT name, is_terminal FROM call_type WHERE id = $new_ct_id"));
        if($ct_info) {
            $macro_st = $ct_info['is_terminal'] ? 2 : 1;
            $closed_at_sql = $ct_info['is_terminal'] ? ", closed_at = NOW()" : "";
            mysqli_query($con, "UPDATE ticket SET call_type_id = $new_ct_id, status = $macro_st $closed_at_sql WHERE ticket_id = '$ticket_id'");

            $stage_name = mysqli_real_escape_string($con, $ct_info['name']);
            mysqli_query($con, "INSERT INTO ticket_history (user_type, user_id, ticket_id, message, date_time) VALUES ('Admin', '$u_user_id', '$ticket_id', 'Stage transitioned to: $stage_name', NOW())");
            $th_sno = (int)mysqli_insert_id($con);
            if ($th_sno > 0 && function_exists('ensure_entity_arn')) {
                ensure_entity_arn($con, 'ticket_history', $th_sno);
            }

            if(!empty($tkt_owner['user_id'])) {
                addNotification($con, 'User', $tkt_owner['user_id'], 'Ticket Stage Updated', "Your ticket $ticket_id stage changed to $stage_name.", "ticket_history.php?ticket_id=" . urlencode($ticket_id));
            }
            if(!empty($tkt_owner['assigned_id']) && $tkt_owner['assigned_id'] > 0) {
                addNotification($con, 'Manager', $tkt_owner['assigned_id'], 'Ticket Stage Updated', "Ticket $ticket_id stage transitioned to $stage_name by Admin.", "ticket_history.php?ticket_id=" . urlencode($ticket_id));
            }

            echo "<script>window.location.href='ticket_history.php?ticket_id=" . urlencode($ticket_id) . "';</script>";
            exit;
        }
    }
}

// FETCH CHAT
$chat = mysqli_query($con,"
SELECT th.*, 
       m.fname AS m_fname, m.lname AS m_lname,
       u.fname AS u_fname, u.lname AS u_lname
FROM ticket_history th
LEFT JOIN manager m ON th.user_type='Manager' AND th.user_id = m.sno
LEFT JOIN user u ON TRIM(th.user_type)='User' AND th.user_id = u.sno
WHERE th.ticket_id='$ticket_id'
ORDER BY th.sno ASC
");

// FETCH PROBLEMS (ONLY ADMIN APPROVED)
$problem = mysqli_query($con,"
SELECT * FROM ticket_problem 
WHERE ticket_id='$ticket_id' AND admin_status=1
ORDER BY sno DESC
");

// CHAT CLOSED
if(isset($_POST['close_chat'])) {
    // Get ticket owner & assigned manager
    $tick_close = mysqli_fetch_array(mysqli_query($con, "SELECT user_id, assigned_id FROM ticket WHERE ticket_id='$ticket_id'"));
    $close_client_id = $tick_close['user_id'];
    $close_mgr_id = $tick_close['assigned_id'];

    // Update ticket status to 2 (closed) and call_type_id to 8 (Closed Call)
    mysqli_query($con,"UPDATE ticket SET status='2', call_type_id='8', closed_at=NOW() WHERE ticket_id='$ticket_id'");
    $amc_res = amc_deduct_call_on_close($con, (int)$close_client_id, $ticket_id);
    log_activity($con, 'Admin', (int)($u_user_id ?? 1), 'ticket_closed', 'ticket', $ticket_id, null, ['amc_deduction' => $amc_res]);

    // Add activity log
    mysqli_query($con, "INSERT INTO ticket_history (user_type, user_id, ticket_id, message, date_time) VALUES ('Admin', '$u_user_id', '$ticket_id', 'Ticket marked as Closed and Resolved by Admin.', NOW())");

    // Notify client that ticket was closed
    addNotification($con, 'User', $close_client_id, 'Ticket Closed', "Your ticket $ticket_id has been marked as resolved and closed by admin.", "ticket.php");
    // Notify assigned manager
    if ($close_mgr_id > 0) {
        addNotification($con, 'Manager', $close_mgr_id, 'Ticket Closed by Admin', "Admin closed ticket $ticket_id.", "ticket.php");
    }

    // Redirect to tickets page
    echo "<script>window.location.href='ticket.php';</script>";
    exit;
}

// INSERT MESSAGE
if(isset($_POST['send_msg']))
{
    $message = isset($_POST['message']) ? trim($_POST['message']) : '';
    $attachment_html = '';
    
    // Process Photo Attachment
    if(!empty($_POST['image_base64'])) {
        $saved_img = compress_and_save_chat_image($_POST['image_base64'], '../img/');
        if ($saved_img) {
            $attachment_html .= format_chat_attachment_html($saved_img, 'image', '', '../img/');
        }
    }

    // Process PDF Attachment
    if(!empty($_POST['pdf_base64'])) {
        $pdf_name = !empty($_POST['pdf_name']) ? $_POST['pdf_name'] : 'Document.pdf';
        $saved_pdf = save_chat_pdf_document($_POST['pdf_base64'], $pdf_name, '../img/');
        if ($saved_pdf && !empty($saved_pdf['filename'])) {
            $attachment_html .= format_chat_attachment_html($saved_pdf['filename'], 'pdf', $saved_pdf['original_name'], '../img/');
        }
    }

    // Process Live Location
    if (isset($_POST['location_lat'], $_POST['location_lng']) && $_POST['location_lat'] !== '' && $_POST['location_lng'] !== '') {
        $attachment_html .= format_chat_location_html($_POST['location_lat'], $_POST['location_lng']);
    }

    if (!empty($attachment_html)) {
        if (!empty($message)) {
            $message .= "<br/>" . $attachment_html;
        } else {
            $message = $attachment_html;
        }
    }

    $message = mysqli_real_escape_string($con, $message);
    $user_id = $u_user_id;
    $user_type_val = $user_type;

    if (!empty($message)) {
        mysqli_query($con,"INSERT INTO ticket_history
        (user_type,user_id,ticket_id,message,date_time)
        VALUES ('$user_type_val','$user_id','$ticket_id','$message',NOW())");
        $chat_sno = (int)mysqli_insert_id($con);
        if ($chat_sno > 0 && function_exists('ensure_entity_arn')) {
            ensure_entity_arn($con, 'ticket_history', $chat_sno);
        }

        // Get ticket owner & assigned manager
        $tick = mysqli_fetch_array(mysqli_query($con, "SELECT user_id, assigned_id FROM ticket WHERE ticket_id='$ticket_id'"));
        $client_id = $tick['user_id'];
        $assigned_mgr_id = $tick['assigned_id'];

        // Notify client
        addNotification($con, 'User', $client_id, 'New Message on Ticket', "Admin " . $u_name . " sent a message on ticket $ticket_id.", "ticket_history.php?ticket_id=" . urlencode($ticket_id));
        
        // Notify assigned manager
        if ($assigned_mgr_id > 0) {
            addNotification($con, 'Manager', $assigned_mgr_id, 'New Message on Ticket', "Admin " . $u_name . " sent a message on ticket $ticket_id.", "ticket_history.php?ticket_id=" . urlencode($ticket_id));
        }
    }

    echo "<script>window.location.href='ticket_history.php?ticket_id=$ticket_id';</script>";
}
?>

<div class="main-content">
<div class="page-content">
<div class="container-fluid">

<div class="row">

<!-- CHAT SECTION -->
<div class="col-md-8">
<div class="card">
<div class="card-header">
<div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
    <div>
        <div class="d-flex align-items-center gap-2 mb-1">
            <h5 class="mb-0">Ticket Chat (<?php echo htmlspecialchars($ticket_id); ?>)</h5>
            <span class="badge fs-12 px-2 py-1" style="background-color: <?php echo htmlspecialchars($tkt_owner['call_type_color'] ?? '#0d6efd'); ?>; color: #fff;">
                <i class="<?php echo htmlspecialchars($tkt_owner['call_type_icon'] ?? 'ri-phone-line'); ?> me-1"></i><?php echo htmlspecialchars($tkt_owner['call_type_name'] ?? 'Fresh Call'); ?>
            </span>
            <?php if(!empty($tkt_owner['team_name'])) { ?>
                <span class="badge bg-light text-muted border fs-11"><i class="ri-group-line me-1"></i><?php echo htmlspecialchars($tkt_owner['team_name']); ?></span>
            <?php } ?>
        </div>
        <?php if (!empty($tkt_owner)) { 
            $is_amc = !empty($tkt_owner['amc']) && strcasecmp(trim($tkt_owner['amc']), 'none') !== 0 && $tkt_owner['amc'] !== '0';
        ?>
            <small class="text-muted" style="font-size: 12px;">
                Client: <strong class="text-dark"><?php echo htmlspecialchars(($tkt_owner['fname'] ?? '') . ' ' . ($tkt_owner['lname'] ?? '')); ?></strong>
                <?php if (!empty($tkt_owner['company_name'])) { echo ' (' . htmlspecialchars($tkt_owner['company_name']) . ')'; } ?>
                <?php if ($is_amc) { ?>
                    <span class="badge bg-success-subtle text-success border border-success-subtle ms-1" title="Active Annual Maintenance Contract">
                        <i class="ri-shield-check-fill me-1"></i>AMC Active (<?php echo htmlspecialchars($tkt_owner['amc']); ?>)
                    </span>
                <?php } else { ?>
                    <span class="badge bg-light text-muted border ms-1" title="Standard Non-AMC Customer">
                        Non-AMC
                    </span>
                <?php } ?>
            </small>
        <?php } ?>
    </div>
    
    <div class="d-flex align-items-center gap-2">
        <!-- Quick Stage Transition Dropdown -->
        <div class="dropdown">
            <button class="btn btn-sm btn-light border dropdown-toggle" type="button" data-bs-toggle="dropdown" aria-expanded="false">
                <i class="ri-git-branch-line me-1"></i> Stage
            </button>
            <ul class="dropdown-menu dropdown-menu-end shadow-sm">
                <li class="dropdown-header text-uppercase fs-11 text-muted">Move Call To:</li>
                <?php foreach($all_call_types as $act) { 
                    $is_curr = ($act['id'] == ($tkt_owner['call_type_id'] ?? 1));
                ?>
                    <li>
                        <form method="POST" class="m-0">
                            <input type="hidden" name="new_call_type_id" value="<?php echo $act['id']; ?>">
                            <button type="submit" name="change_call_type" class="dropdown-item py-1 fs-12 d-flex align-items-center <?php echo $is_curr ? 'active fw-bold' : ''; ?>">
                                <span class="badge me-2" style="background-color: <?php echo $act['color']; ?>; width: 10px; height: 10px; padding:0; border-radius:50%;"> </span>
                                <?php echo htmlspecialchars($act['name']); ?>
                            </button>
                        </form>
                    </li>
                <?php } ?>
            </ul>
        </div>

        <a href="gate_pass.php?ticket_id=<?php echo urlencode($ticket_id); ?>" target="_blank" class="btn btn-sm btn-outline-primary" title="Print Material Gate Pass & Service Challan">
            <i class="ri-printer-line me-1"></i> Gate Pass
        </a>

        <form method="POST" style="margin:0;" onsubmit="return confirm('Are you sure you want to mark this ticket as Closed?');">
            <button type="submit" name="close_chat" class="btn btn-sm btn-danger">
                <i class="ri-close-circle-line me-1"></i> Close Chat
            </button>
        </form>
    </div>
</div>
</div>

<div class="card-body chat-conversation-box" style="height:450px; overflow-y:auto;">

<?php while($c=mysqli_fetch_array($chat)) { 

    if($c['user_type']=='Manager' && !empty($c['m_fname'])){
        $name = $c['m_fname']." ".$c['m_lname'];
    } else if($c['user_type']=='User' && !empty($c['u_fname'])){
        $name = $c['u_fname']." ".$c['u_lname'];
    } else {
        $name = $c['user_type']; // fallback
    }

    // Check if this is current user AND same user_type
    $is_me = ($c['user_id'] == $u_user_id && $c['user_type'] == $user_type);
?>

<div class="chat-message-row <?php echo $is_me ? 'justify-content-end' : 'justify-content-start'; ?>">
    <div class="chat-message-bubble <?php echo $is_me ? 'chat-message-sent' : 'chat-message-received'; ?>">
        <div class="chat-message-sender">
            <?php echo $name; ?> 
            <span class="badge bg-soft-light text-muted ms-1" style="font-size: 9px;"><?php echo $c['user_type']; ?></span>
        </div>
        <div class="chat-message-text"><?php echo $c['message']; ?></div>
        <div class="chat-message-time"><?php echo date('h:i A | d-M', strtotime($c['date_time'])); ?></div>
    </div>
</div>

<?php } ?>

</div>

<div class="card-footer chat-input-footer">
<form method="POST" id="chat_form">
<!-- Hidden inputs for attachments -->
<input type="hidden" name="image_base64" id="image_base64">
<input type="hidden" name="pdf_base64" id="pdf_base64">
<input type="hidden" name="pdf_name" id="pdf_name">

<!-- Image Preview Container -->
<div id="image_preview_container" class="align-items-center mb-2 p-2 border rounded bg-light" style="display:none; position: relative;">
    <img id="image_preview" src="" style="max-height: 70px; border-radius: 6px; border: 1px solid #ddd;" class="me-2">
    <span class="badge bg-success me-2" id="image_size_badge">Photo Ready</span>
    <button type="button" id="remove_image_btn" class="btn btn-sm btn-danger btn-icon ms-auto rounded-circle">
        <i class="ri-close-line"></i>
    </button>
</div>

<!-- PDF Preview Container -->
<div id="pdf_preview_container" class="align-items-center mb-2 p-2 border rounded bg-light" style="display:none; position: relative;">
    <i class="ri-file-pdf-2-fill text-danger fs-28 me-2"></i>
    <div class="flex-grow-1 overflow-hidden me-2" style="min-width:0;">
        <div id="pdf_preview_filename" class="fw-bold text-truncate" style="font-size:13px;">document.pdf</div>
        <small id="pdf_preview_size" class="text-muted" style="font-size:11px;">PDF Attachment</small>
    </div>
    <button type="button" id="remove_pdf_btn" class="btn btn-sm btn-danger btn-icon rounded-circle">
        <i class="ri-close-line"></i>
    </button>
</div>

<!-- Live Location Preview Container -->
<input type="hidden" name="location_lat" id="location_lat">
<input type="hidden" name="location_lng" id="location_lng">
<div id="location_preview_container" class="align-items-center mb-2 p-2 border rounded bg-light" style="display:none; position: relative;">
    <i class="ri-map-pin-2-fill text-success fs-24 me-2"></i>
    <div class="flex-grow-1 overflow-hidden me-2" style="min-width:0;">
        <div class="fw-bold text-truncate" style="font-size:13px;">Live Location Ready</div>
        <small id="location_preview_coords" class="text-muted tabular-nums" style="font-size:11px;"></small>
    </div>
    <button type="button" id="remove_location_btn" class="btn btn-sm btn-danger btn-icon rounded-circle">
        <i class="ri-close-line"></i>
    </button>
</div>

<div class="d-flex align-items-center gap-1 flex-wrap">
<!-- Photo input (Mobile gallery / camera) -->
<input type="file" id="chat_image_input" accept="image/*" style="display:none;">
<button type="button" class="btn btn-soft-primary rounded-pill px-3 py-2 d-inline-flex align-items-center gap-1 me-1 chat-attach-btn" id="capture_image_btn" title="Photo Gallery / Camera" style="background: rgba(59, 130, 246, 0.12); color: #2563eb; border: 1px solid rgba(59, 130, 246, 0.25); font-size: 13px; font-weight: 500; transition: all 0.2s ease;">
    <i class="ri-image-add-fill fs-16"></i>
    <span>Photo</span>
</button>

<!-- PDF Document input -->
<input type="file" id="chat_pdf_input" accept="application/pdf,.pdf" style="display:none;">
<button type="button" class="btn btn-soft-danger rounded-pill px-3 py-2 d-inline-flex align-items-center gap-1 me-1 chat-attach-btn" id="attach_pdf_btn" title="Attach PDF Document" style="background: rgba(239, 68, 68, 0.12); color: #dc2626; border: 1px solid rgba(239, 68, 68, 0.25); font-size: 13px; font-weight: 500; transition: all 0.2s ease;">
    <i class="ri-file-pdf-2-fill fs-16"></i>
    <span>PDF</span>
</button>

<!-- Live Location button -->
<button type="button" class="btn btn-soft-success rounded-pill px-3 py-2 d-inline-flex align-items-center gap-1 me-2 chat-attach-btn" id="share_location_btn" title="Share Live Location" style="background: rgba(16, 185, 129, 0.12); color: #059669; border: 1px solid rgba(16, 185, 129, 0.25); font-size: 13px; font-weight: 500; transition: all 0.2s ease;">
    <i class="ri-map-pin-line fs-16"></i>
    <span>Location</span>
</button>

<textarea name="message" id="chat_message_input" class="form-control flex-grow-1" rows="2" placeholder="Type a message... (Shift + Enter for new line)" required autocomplete="off" style="border-radius: 10px;"></textarea>
<button type="submit" class="btn btn-primary rounded-circle p-0 d-inline-flex align-items-center justify-content-center ms-2" name="send_msg" style="width: 42px; height: 42px; min-width: 42px; box-shadow: 0 3px 8px rgba(13, 110, 253, 0.3);">
    <i class="ri-send-plane-2-line fs-18"></i>
</button>
</div>
</form>
</div>

</div>
</div>

<!-- SIDE PANEL -->
<div class="col-md-4">

    <!-- FIELD DIAGNOSIS -->
    <div class="card">
        <div class="card-header d-flex justify-content-between align-items-center py-3 bg-light-subtle">
            <h5 class="mb-0 fs-14 fw-bold"><i class="ri-stethoscope-line me-1 text-primary"></i> Field Diagnosis</h5>
            <?php if($latest_diagnosis) { ?>
                <span class="badge <?php echo ($latest_diagnosis['parts_required']) ? 'bg-warning' : 'bg-success'; ?> fs-11">
                    <?php echo ($latest_diagnosis['parts_required']) ? 'Parts Needed' : 'Resolved'; ?>
                </span>
            <?php } else { ?>
                <span class="badge bg-secondary-subtle text-secondary fs-11">Not Diagnosed</span>
            <?php } ?>
        </div>
        <div class="card-body">
            <?php if($latest_diagnosis) { ?>
                <div class="mb-2">
                    <small class="text-muted fs-11 text-uppercase fw-semibold">Engineer</small>
                    <div class="fw-semibold fs-13"><?php echo htmlspecialchars(($latest_diagnosis['diag_fname'] ?? '') . ' ' . ($latest_diagnosis['diag_lname'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></div>
                    <small class="text-muted fs-11"><?php echo date('d-M-Y h:i A', strtotime($latest_diagnosis['diagnosed_at'])); ?></small>
                </div>
                <?php if(!empty($latest_diagnosis['error_description'])) { ?>
                    <div class="mb-2">
                        <small class="text-muted fs-11 text-uppercase fw-semibold">Reported Symptoms</small>
                        <div class="fs-12 p-2 bg-light rounded"><?php echo htmlspecialchars($latest_diagnosis['error_description'], ENT_QUOTES, 'UTF-8'); ?></div>
                    </div>
                <?php } ?>
                <div class="mb-2">
                    <small class="text-muted fs-11 text-uppercase fw-semibold">Findings / Cause</small>
                    <div class="fs-12 p-2 bg-light rounded"><?php echo nl2br(htmlspecialchars($latest_diagnosis['diagnosis_notes'], ENT_QUOTES, 'UTF-8')); ?></div>
                </div>
                <?php if($latest_diagnosis['parts_required']) { ?>
                    <div class="p-2 border rounded bg-warning-subtle border-warning fs-12 mb-2">
                        <strong>Parts Required:</strong> <?php echo htmlspecialchars($latest_diagnosis['parts_description'], ENT_QUOTES, 'UTF-8'); ?>
                        <?php if($latest_diagnosis['estimated_cost'] > 0) { ?>
                            <div class="fw-bold text-primary mt-1">Est. Cost: ₹<?php echo number_format((float)$latest_diagnosis['estimated_cost'], 2); ?></div>
                        <?php } ?>
                    </div>
                <?php } ?>
                <?php if(!empty($latest_diagnosis['resolution_notes'])) { ?>
                    <div class="mb-2">
                        <small class="text-muted fs-11 text-uppercase fw-semibold text-success">Resolution</small>
                        <div class="fs-12 p-2 bg-success-subtle text-success rounded"><?php echo nl2br(htmlspecialchars($latest_diagnosis['resolution_notes'], ENT_QUOTES, 'UTF-8')); ?></div>
                    </div>
                <?php } ?>

                <!-- Diagnosis Evidence Photos -->
                <?php if(!empty($diag_photos)) { ?>
                    <div class="mt-3">
                        <small class="text-muted fs-11 text-uppercase fw-semibold d-block mb-1">Attached Evidence (<?php echo count($diag_photos); ?>)</small>
                        <div class="d-flex flex-wrap gap-2">
                            <?php foreach($diag_photos as $dp) { 
                                $file_path = '../img/diagnosis/' . $dp['file_name'];
                                if($dp['file_type'] === 'pdf') {
                            ?>
                                <a href="<?php echo htmlspecialchars($file_path, ENT_QUOTES, 'UTF-8'); ?>" target="_blank" class="p-2 border rounded bg-light text-danger d-inline-flex align-items-center gap-1 fs-11" title="<?php echo htmlspecialchars($dp['original_name'], ENT_QUOTES, 'UTF-8'); ?>">
                                    <i class="ri-file-pdf-2-line fs-16"></i> PDF
                                </a>
                            <?php } else { ?>
                                <a href="<?php echo htmlspecialchars($file_path, ENT_QUOTES, 'UTF-8'); ?>" target="_blank">
                                    <img src="<?php echo htmlspecialchars($file_path, ENT_QUOTES, 'UTF-8'); ?>" style="width: 55px; height: 55px; object-fit: cover; border-radius: 6px; border: 1px solid #ddd;" title="<?php echo htmlspecialchars($dp['original_name'], ENT_QUOTES, 'UTF-8'); ?>">
                                </a>
                            <?php } } ?>
                        </div>
                    </div>
                <?php } ?>
            <?php } else { ?>
                <div class="text-center py-4">
                    <i class="ri-stethoscope-line fs-36 text-muted mb-2 d-block"></i>
                    <p class="text-muted fs-13 mb-0">No field diagnosis submitted yet by technician.</p>
                </div>
            <?php } ?>
        </div>
    </div>
    
    <!-- AMC / PAY-PER-CALL CHARGE VERIFICATION -->
    <div class="card mt-3">
        <div class="card-header d-flex justify-content-between align-items-center">
            <h5 class="mb-0 fs-14">AMC / Pay-Per-Call Charge</h5>
            <?php if (!empty($tkt_owner['charge_verified'])): ?>
                <span class="badge bg-success">Verified</span>
            <?php else: ?>
                <span class="badge bg-warning text-dark">Pending Verify</span>
            <?php endif; ?>
        </div>
        <div class="card-body">
            <form method="POST" class="row g-2">
                <?php echo csrf_field(); ?>
                <div class="col-6">
                    <label class="form-label fs-11">Mode</label>
                    <select name="service_mode" class="form-select form-select-sm">
                        <?php foreach (['Online', 'Call', 'On-Site', 'AMC'] as $sm): ?>
                            <option value="<?php echo $sm; ?>" <?php echo ($tkt_owner['service_mode'] ?? 'Online') === $sm ? 'selected' : ''; ?>><?php echo $sm; ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-6">
                    <label class="form-label fs-11">Charge (₹)</label>
                    <input type="number" step="0.01" name="non_amc_charge" class="form-control form-control-sm" value="<?php echo htmlspecialchars((string)($tkt_owner['non_amc_charge'] ?? '0'), ENT_QUOTES, 'UTF-8'); ?>">
                </div>
                <div class="col-12">
                    <label class="form-label fs-11">Admin Override (₹, optional)</label>
                    <input type="number" step="0.01" name="charge_override" class="form-control form-control-sm" value="<?php echo htmlspecialchars((string)($tkt_owner['charge_override'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>" placeholder="Leave blank for standard">
                </div>
                <div class="col-12 d-flex justify-content-between align-items-center mt-2">
                    <div class="form-check">
                        <input class="form-check-input" type="checkbox" name="mark_verified" id="mark_verified" value="1" <?php echo !empty($tkt_owner['charge_verified']) ? 'checked' : ''; ?>>
                        <label class="form-check-label fs-12" for="mark_verified">Mark Charge Verified</label>
                    </div>
                    <button type="submit" name="save_charge_verification" class="btn btn-sm btn-primary">Save</button>
                </div>
            </form>
        </div>
    </div>

    <!-- STRUCTURED TICKET SUB-QUERIES -->
    <div class="card mt-3">
        <div class="card-header">
            <h5 class="mb-0 fs-14">Ticket Sub-Queries &amp; Back-Office Verify</h5>
        </div>
        <div class="card-body">
            <form method="POST" class="row g-2 mb-3 pb-2 border-bottom">
                <?php echo csrf_field(); ?>
                <div class="col-7">
                    <select name="query_type" class="form-select form-select-sm">
                        <option value="part_purchase">Part Purchase</option>
                        <option value="service_charge">Service Charge</option>
                        <option value="repair_intake">Repair Intake</option>
                        <option value="courtesy_zero">₹0 Courtesy</option>
                    </select>
                </div>
                <div class="col-5">
                    <input type="number" step="0.01" name="query_amount" class="form-control form-control-sm" placeholder="₹ Amount" value="0">
                </div>
                <div class="col-9">
                    <input type="text" name="query_notes" class="form-control form-control-sm" placeholder="Notes / part details...">
                </div>
                <div class="col-3">
                    <button type="submit" name="add_ticket_query" class="btn btn-sm btn-success w-100">Add</button>
                </div>
            </form>

            <?php if (empty($ticket_queries)): ?>
                <p class="text-muted fs-12 mb-0">No sub-queries logged yet.</p>
            <?php else: foreach ($ticket_queries as $tq): ?>
                <form method="POST" class="border rounded p-2 mb-2 bg-light-subtle fs-12">
                    <?php echo csrf_field(); ?>
                    <input type="hidden" name="query_id" value="<?php echo (int)$tq['id']; ?>">
                    <div class="d-flex justify-content-between mb-1">
                        <strong><?php echo htmlspecialchars($tq['query_type'], ENT_QUOTES, 'UTF-8'); ?></strong>
                        <span class="badge bg-secondary-subtle text-dark"><?php echo htmlspecialchars($tq['status'], ENT_QUOTES, 'UTF-8'); ?></span>
                    </div>
                    <?php if (!empty($tq['notes'])): ?>
                        <div class="text-muted fs-11 mb-1"><?php echo htmlspecialchars($tq['notes'], ENT_QUOTES, 'UTF-8'); ?></div>
                    <?php endif; ?>
                    <div class="row g-1 align-items-center">
                        <div class="col-4">
                            <input type="number" step="0.01" name="query_amount" class="form-control form-control-sm" value="<?php echo htmlspecialchars((string)$tq['amount'], ENT_QUOTES, 'UTF-8'); ?>">
                        </div>
                        <div class="col-5">
                            <select name="query_status" class="form-select form-select-sm">
                                <?php foreach (['pending_quote', 'pending_payment', 'paid', 'verified', 'courtesy_verified'] as $st_opt): ?>
                                    <option value="<?php echo $st_opt; ?>" <?php echo $tq['status'] === $st_opt ? 'selected' : ''; ?>><?php echo $st_opt; ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-3">
                            <button type="submit" name="update_ticket_query" class="btn btn-sm btn-primary w-100">Save</button>
                        </div>
                    </div>
                </form>
            <?php endforeach; endif; ?>
        </div>
    </div>

    <!-- PROBLEMS (ACCORDION) -->
    <div class="card mt-3">
        <div class="card-header">
        <h5 class="mb-0">Ticket Problems</h5>
        </div>
    
        <div class="card-body">
        <?php
        if(mysqli_num_rows($problem) > 0)
        {
            $i=0;
            echo '<div class="accordion" id="problemAccordion">';
        
            while($pr=mysqli_fetch_array($problem))
            {
                $i++;
                $cid = "c".$i;
        ?>
        
        <div class="accordion-item mb-2 border rounded">
        
            <h2 class="accordion-header">
                <button class="accordion-button collapsed" data-bs-toggle="collapse" data-bs-target="#<?php echo $cid; ?>">
                    <div class="d-flex justify-content-between w-100">
                        <b><?php echo $pr['vendor_name']; ?></b>
                        <small class="text-muted"><?php echo $pr['date_time']; ?></small>
                    </div>
                </button>
            </h2>
        
            <div id="<?php echo $cid; ?>" class="accordion-collapse collapse" data-bs-parent="#problemAccordion">
                <div class="accordion-body">
        
                    <span class="badge bg-<?php echo ($pr['vendor_status']==1?'success':'secondary'); ?>">
                        <?php echo ($pr['vendor_status']==1?'Active':'Inactive'); ?>
                    </span>
        
                    <p class="mt-2 mb-0"><?php echo nl2br($pr['vendor_remark']); ?></p>
        
                </div>
            </div>
        
        </div>
        
        <?php } echo '</div>'; }
        else {
            echo "<p class='text-muted'>No problems found</p>";
        }
        ?>
        
        </div>
    </div>

</div>

</div>

</div>
</div>
</div>


<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
function toggleInfo()
{
    var x = document.getElementById("infoBox");
    x.style.display = (x.style.display === "none") ? "block" : "none";
}
</script>

<script>
setInterval(function(){
    var textarea = document.getElementsByName('message')[0];
    if (textarea && textarea.value.trim() !== '') {
        return; // Skip reload if user is typing
    }
    if ((document.getElementById('image_base64') && document.getElementById('image_base64').value !== '') ||
        (document.getElementById('pdf_base64') && document.getElementById('pdf_base64').value !== '')) {
        return;
    }
    location.reload();
}, 20000);

// Image Pick (Gallery/Camera), Lossless/High-Fidelity Compression, PDF Attachment and Preview script
document.addEventListener('DOMContentLoaded', function() {
    var captureBtn = document.getElementById('capture_image_btn');
    var imageInput = document.getElementById('chat_image_input');
    var attachPdfBtn = document.getElementById('attach_pdf_btn');
    var pdfInput = document.getElementById('chat_pdf_input');
    var msgInput = document.getElementById('chat_message_input');
    
    // Image Preview Elements
    var imgPreviewContainer = document.getElementById('image_preview_container');
    var previewImg = document.getElementById('image_preview');
    var removeImgBtn = document.getElementById('remove_image_btn');
    var base64ImgInput = document.getElementById('image_base64');
    var imgSizeBadge = document.getElementById('image_size_badge');

    // PDF Preview Elements
    var pdfPreviewContainer = document.getElementById('pdf_preview_container');
    var pdfFilenameDiv = document.getElementById('pdf_preview_filename');
    var pdfSizeSmall = document.getElementById('pdf_preview_size');
    var removePdfBtn = document.getElementById('remove_pdf_btn');
    var base64PdfInput = document.getElementById('pdf_base64');
    var pdfNameInput = document.getElementById('pdf_name');

    function updateRequiredState() {
        if ((base64ImgInput && base64ImgInput.value !== '') || 
            (base64PdfInput && base64PdfInput.value !== '') || 
            (msgInput && msgInput.value.trim() !== '')) {
            msgInput.required = false;
        } else {
            msgInput.required = true;
        }
    }

    // 1. Photo Picker & High-Fidelity Canvas Compression
    if (captureBtn && imageInput) {
        captureBtn.addEventListener('click', function() {
            imageInput.click();
        });

        imageInput.addEventListener('change', function(e) {
            var file = e.target.files[0];
            if (!file) return;

            if (!file.type.match('image.*')) {
                alert('Please select a valid photo or image file.');
                return;
            }

            var reader = new FileReader();
            reader.onload = function(event) {
                var img = new Image();
                img.onload = function() {
                    var canvas = document.createElement('canvas');
                    var max_dim = 1920;
                    var width = img.width;
                    var height = img.height;

                    if (width > max_dim || height > max_dim) {
                        if (width >= height) {
                            height = Math.round((height * max_dim) / width);
                            width = max_dim;
                        } else {
                            width = Math.round((width * max_dim) / height);
                            height = max_dim;
                        }
                    }

                    canvas.width = width;
                    canvas.height = height;

                    var ctx = canvas.getContext('2d');
                    ctx.drawImage(img, 0, 0, width, height);

                    // Lossless/high-fidelity JPEG compression (0.82 quality)
                    var compressedBase64 = canvas.toDataURL('image/jpeg', 0.82);

                    previewImg.src = compressedBase64;
                    imgPreviewContainer.style.display = 'flex';
                    base64ImgInput.value = compressedBase64;

                    var compKb = Math.round((compressedBase64.length * 3 / 4) / 1024);
                    if (imgSizeBadge) {
                        imgSizeBadge.textContent = 'Compressed (' + compKb + ' KB)';
                    }

                    updateRequiredState();
                };
                img.src = event.target.result;
            };
            reader.readAsDataURL(file);
        });
    }

    // Remove Photo
    if (removeImgBtn) {
        removeImgBtn.addEventListener('click', function() {
            if (imageInput) imageInput.value = '';
            if (base64ImgInput) base64ImgInput.value = '';
            if (previewImg) previewImg.src = '';
            if (imgPreviewContainer) imgPreviewContainer.style.display = 'none';
            updateRequiredState();
        });
    }

    // 2. PDF Document Picker & Base64 Converter
    if (attachPdfBtn && pdfInput) {
        attachPdfBtn.addEventListener('click', function() {
            pdfInput.click();
        });

        pdfInput.addEventListener('change', function(e) {
            var file = e.target.files[0];
            if (!file) return;

            if (file.type !== 'application/pdf' && !file.name.toLowerCase().endsWith('.pdf')) {
                alert('Only PDF documents are allowed.');
                pdfInput.value = '';
                return;
            }

            if (file.size > 10 * 1024 * 1024) {
                alert('PDF file size cannot exceed 10 MB.');
                pdfInput.value = '';
                return;
            }

            var reader = new FileReader();
            reader.onload = function(event) {
                var base64Pdf = event.target.result;
                base64PdfInput.value = base64Pdf;
                pdfNameInput.value = file.name;

                pdfFilenameDiv.textContent = file.name;
                var pdfKb = Math.round(file.size / 1024);
                pdfSizeSmall.textContent = 'PDF Document (' + (pdfKb > 1024 ? (pdfKb/1024).toFixed(1) + ' MB' : pdfKb + ' KB') + ')';
                pdfPreviewContainer.style.display = 'flex';

                updateRequiredState();
            };
            reader.readAsDataURL(file);
        });
    }

    // Remove PDF
    if (removePdfBtn) {
        removePdfBtn.addEventListener('click', function() {
            if (pdfInput) pdfInput.value = '';
            if (base64PdfInput) base64PdfInput.value = '';
            if (pdfNameInput) pdfNameInput.value = '';
            if (pdfPreviewContainer) pdfPreviewContainer.style.display = 'none';
            updateRequiredState();
        });
    }

    if (msgInput) {
        msgInput.addEventListener('input', updateRequiredState);
    }
});
</script>
<script src="../assets/js/chat-location.js?v=1"></script>