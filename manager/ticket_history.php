<?php include('header.php'); 

$ticket_id = mysqli_real_escape_string($con,$_GET['ticket_id']);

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

// FETCH PROBLEMS FOR MANAGER TRACKING
$problem = mysqli_query($con,"
SELECT * FROM ticket_problem 
WHERE ticket_id='$ticket_id'
ORDER BY sno DESC
");

// HANDLE QUICK CALL TYPE TRANSITION
if(isset($_POST['change_call_type'])) {
    $new_ct_id = intval($_POST['new_call_type_id']);
    if($new_ct_id > 0) {
        $ct_info = mysqli_fetch_assoc(mysqli_query($con, "SELECT name, is_terminal FROM call_type WHERE id = $new_ct_id"));
        if($ct_info) {
            $macro_st = $ct_info['is_terminal'] ? 2 : 1;
            $closed_at_sql = $ct_info['is_terminal'] ? ", closed_at = NOW()" : "";
            mysqli_query($con, "UPDATE ticket SET call_type_id = $new_ct_id, status = $macro_st $closed_at_sql WHERE ticket_id = '$ticket_id'");
            
            // Add ticket history log
            $ct_log = "Call workflow transitioned to: " . $ct_info['name'] . " by $u_name";
            $h_stmt = $con->prepare("INSERT INTO ticket_history (user_type, user_id, ticket_id, message, date_time) VALUES ('Manager', ?, ?, ?, NOW())");
            $h_stmt->bind_param("iss", $u_user_id, $ticket_id, $ct_log);
            $h_stmt->execute();
            $new_hid = (int)$con->insert_id;
            $h_stmt->close();
            if($new_hid > 0 && function_exists('ensure_entity_arn')) {
                ensure_entity_arn($con, 'ticket_history', $new_hid);
            }

            if(!empty($tkt_owner['user_id'])) {
                addNotification($con, 'User', $tkt_owner['user_id'], 'Call Stage Updated', "Your ticket $ticket_id is now in stage: " . $ct_info['name'], "ticket_history.php?ticket_id=" . urlencode($ticket_id));
            }
        }
    }
    echo "<script>window.location.href='ticket_history.php?ticket_id=$ticket_id';</script>";
    exit;
}

// CHAT CLOSED
if(isset($_POST['close_chat'])) {
    // Get ticket owner
    $tick_close = mysqli_fetch_array(mysqli_query($con, "SELECT user_id FROM ticket WHERE ticket_id='$ticket_id'"));
    $close_client_id = $tick_close['user_id'];

    // Update ticket status to 2 (closed) and call_type_id to 8 (Closed Call)
    mysqli_query($con,"UPDATE ticket SET status='2', call_type_id='8', closed_at=NOW() WHERE ticket_id='$ticket_id'");

    // Notify client that ticket was closed
    addNotification($con, 'User', $close_client_id, 'Ticket Closed', "Your ticket $ticket_id has been marked as resolved and closed.", "ticket.php");
    // Notify admins
    $admin_res_c = mysqli_query($con, "SELECT sno FROM admin WHERE status='0'");
    while ($adm_c = mysqli_fetch_assoc($admin_res_c)) {
        addNotification($con, 'Admin', $adm_c['sno'], 'Ticket Closed', "Manager $u_name closed ticket $ticket_id.", "ticket_history.php?ticket_id=" . urlencode($ticket_id));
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
        addNotification($con, 'User', $client_id, 'New Message on Ticket', "Manager " . $u_name . " sent a message on ticket $ticket_id.", "ticket_history.php?ticket_id=" . urlencode($ticket_id));
        
        // Notify admins
        $admin_res = mysqli_query($con, "SELECT sno FROM admin WHERE status='0'");
        while ($adm = mysqli_fetch_assoc($admin_res)) {
            addNotification($con, 'Admin', $adm['sno'], 'New Message on Ticket', "Manager " . $u_name . " sent a message on ticket $ticket_id.", "ticket_history.php?ticket_id=" . urlencode($ticket_id));
        }
    }

    echo "<script>window.location.href='ticket_history.php?ticket_id=$ticket_id';</script>";
}

// SEND MESSAGE TO VENDOR ON PROBLEM
if(isset($_POST['send_problem_msg']))
{
    $problem_id = mysqli_real_escape_string($con, $_POST['problem_id']);
    $msg = mysqli_real_escape_string($con, $_POST['problem_message']);
    if (!empty($msg)) {
        mysqli_query($con, "INSERT INTO ticket_problem_chat (problem_id, sender_type, sender_id, message, date_time) VALUES ('$problem_id', 'Manager', '$u_user_id', '$msg', NOW())");
        $pch_sno = (int)mysqli_insert_id($con);
        if ($pch_sno > 0 && function_exists('ensure_entity_arn')) {
            ensure_entity_arn($con, 'ticket_problem_chat', $pch_sno);
        }
        
        // Get vendor and ticket ID
        $prob = mysqli_fetch_array(mysqli_query($con, "SELECT vendor_id, ticket_id FROM ticket_problem WHERE sno='$problem_id'"));
        $v_id = $prob['vendor_id'];
        $tid = $prob['ticket_id'];
        
        // Notify vendor
        addNotification($con, 'Vendor', $v_id, 'New Message on Problem Request', "Manager " . $u_name . " sent a message regarding ticket problem $tid.", "order_request.php");
    }
    echo "<script>window.location.href='ticket_history.php?ticket_id=$ticket_id';</script>";
    exit;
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
                Client: <strong class="text-dark"><?php echo htmlspecialchars($tkt_owner['fname'] . ' ' . $tkt_owner['lname']); ?></strong>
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
                &nbsp;|&nbsp;
                <a href="javascript:void(0);" onclick="openClientModal()" class="text-primary fw-semibold"><i class="ri-information-line align-middle"></i> View Info</a>
            </small>
        <?php } ?>
    </div>
    
    <div class="d-flex align-items-center gap-2">
        <!-- Diagnose Call Action -->
        <?php if(!empty($my_permissions['can_diagnose']) || (int)$ticket['assigned_id'] === $u_user_id || (int)$ticket['engineer_id'] === $u_user_id) { ?>
            <a href="diagnose.php?ticket_id=<?php echo urlencode($ticket_id); ?>" class="btn btn-sm btn-primary">
                <i class="ri-stethoscope-line me-1"></i> Diagnose Call
            </a>
        <?php } ?>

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

        <form method="POST" style="margin:0;">
            <button type="submit" name="close_chat" class="btn btn-sm btn-outline-danger" onclick="return confirm('Close and mark ticket as resolved?');">
                Close Call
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

<div class="d-flex align-items-center gap-1">
<!-- Photo input (Mobile gallery / camera) -->
<input type="file" id="chat_image_input" accept="image/*" style="display:none;">
<button type="button" class="btn btn-soft-primary rounded-pill px-3 py-2 d-inline-flex align-items-center gap-1 me-1 chat-attach-btn" id="capture_image_btn" title="Photo Gallery / Camera" style="background: rgba(59, 130, 246, 0.12); color: #2563eb; border: 1px solid rgba(59, 130, 246, 0.25); font-size: 13px; font-weight: 500; transition: all 0.2s ease;">
    <i class="ri-image-add-fill fs-16"></i>
    <span>Photo</span>
</button>

<!-- PDF Document input -->
<input type="file" id="chat_pdf_input" accept="application/pdf,.pdf" style="display:none;">
<button type="button" class="btn btn-soft-danger rounded-pill px-3 py-2 d-inline-flex align-items-center gap-1 me-2 chat-attach-btn" id="attach_pdf_btn" title="Attach PDF Document" style="background: rgba(239, 68, 68, 0.12); color: #dc2626; border: 1px solid rgba(239, 68, 68, 0.25); font-size: 13px; font-weight: 500; transition: all 0.2s ease;">
    <i class="ri-file-pdf-2-fill fs-16"></i>
    <span>PDF</span>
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

    <!-- FIELD DIAGNOSIS & EVIDENCE CARD -->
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
                    <div class="fw-semibold fs-13"><?php echo htmlspecialchars($latest_diagnosis['diag_fname'] . ' ' . $latest_diagnosis['diag_lname'], ENT_QUOTES, 'UTF-8'); ?></div>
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

                <div class="mt-3 pt-2 border-top">
                    <a href="diagnose.php?ticket_id=<?php echo urlencode($ticket_id); ?>" class="btn btn-sm btn-outline-primary w-100">
                        <i class="ri-edit-line me-1"></i> Update Diagnostic Findings
                    </a>
                </div>

            <?php } else { ?>
                <div class="text-center py-3">
                    <i class="ri-stethoscope-line fs-1 text-muted d-block mb-2"></i>
                    <p class="fs-12 text-muted mb-3">No field diagnostic report has been filed yet for this call.</p>
                    <?php if(!empty($my_permissions['can_diagnose']) || (int)$ticket['assigned_id'] === $u_user_id || (int)$ticket['engineer_id'] === $u_user_id) { ?>
                        <a href="diagnose.php?ticket_id=<?php echo urlencode($ticket_id); ?>" class="btn btn-sm btn-primary">
                            <i class="ri-stethoscope-line me-1"></i> Record Diagnosis Now
                        </a>
                    <?php } ?>
                </div>
            <?php } ?>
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
                
                // Determine Status Badge & Text
                if ($pr['vendor_status'] == 0) {
                    $badge_class = 'bg-warning-subtle text-warning';
                    $status_text = 'Pending Vendor Reply';
                } elseif ($pr['admin_status'] == 0) {
                    $badge_class = 'bg-info-subtle text-info';
                    $status_text = 'Pending Admin Approval';
                } else {
                    $badge_class = 'bg-success-subtle text-success';
                    $status_text = 'Approved & Resolved';
                }
        ?>
        
        <div class="accordion-item mb-2 border rounded">
        
            <h2 class="accordion-header">
                <button class="accordion-button collapsed" data-bs-toggle="collapse" data-bs-target="#<?php echo $cid; ?>">
                    <div class="d-flex justify-content-between align-items-center w-100 pe-3">
                        <div>
                            <span class="badge <?php echo $badge_class; ?> me-2"><?php echo $status_text; ?></span>
                            <b class="text-dark"><?php echo htmlspecialchars($pr['vendor_name']); ?></b>
                        </div>
                        <small class="text-muted"><?php echo $pr['date_time']; ?></small>
                    </div>
                </button>
            </h2>
        
            <div id="<?php echo $cid; ?>" class="accordion-collapse collapse" data-bs-parent="#problemAccordion">
                <div class="accordion-body">
                    
                    <div class="mb-3">
                        <span class="text-muted fw-semibold fs-12 uppercase d-block mb-1">Problem Description:</span>
                        <div class="p-3 bg-light rounded text-dark fs-14 border-start border-danger border-3">
                            <?php echo nl2br(htmlspecialchars($pr['problem'])); ?>
                        </div>
                    </div>
                    
                    <div>
                        <span class="text-muted fw-semibold fs-12 uppercase d-block mb-1">Vendor Remedy / Remark:</span>
                        <?php if ($pr['vendor_status'] == 1) { ?>
                            <div class="p-3 bg-light rounded text-dark fs-14 border-start border-success border-3">
                                <?php echo nl2br(htmlspecialchars($pr['vendor_remark'])); ?>
                            </div>
                        <?php } else { ?>
                            <div class="p-3 bg-light rounded text-muted fs-13 italic">
                                <i class="ri-time-line align-middle me-1"></i> Waiting for vendor to provide remark...
                            </div>
                        <?php } ?>
                    </div>

                    <div class="mt-4 border-top pt-3">
                        <span class="text-muted fw-semibold fs-12 uppercase d-block mb-2"><i class="ri-message-3-line"></i> Discussion with Vendor:</span>
                        
                        <!-- Chat Box Container -->
                        <div class="problem-chat-container p-2 rounded mb-3 border bg-light-subtle" style="max-height: 250px; overflow-y: auto;">
                            <?php
                            $chat_res = mysqli_query($con, "
                                SELECT tpc.*, 
                                       m.fname AS m_fname, m.lname AS m_lname,
                                       a.name AS v_name
                                FROM ticket_problem_chat tpc
                                LEFT JOIN manager m ON tpc.sender_type = 'Manager' AND tpc.sender_id = m.sno
                                LEFT JOIN admin a ON tpc.sender_type = 'Vendor' AND tpc.sender_id = a.sno
                                WHERE tpc.problem_id = '".$pr['sno']."'
                                ORDER BY tpc.sno ASC
                            ");
                            if (mysqli_num_rows($chat_res) > 0) {
                                while ($c_row = mysqli_fetch_array($chat_res)) {
                                    $is_me = ($c_row['sender_type'] == 'Manager' && $c_row['sender_id'] == $u_user_id);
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

                        <!-- Chat Send Form -->
                        <form method="POST" class="mt-2">
                            <input type="hidden" name="problem_id" value="<?php echo $pr['sno']; ?>">
                            <div class="input-group">
                                <input type="text" name="problem_message" class="form-control form-control-sm" placeholder="Type a message to vendor..." required autocomplete="off">
                                <button type="submit" name="send_problem_msg" class="btn btn-sm btn-primary">
                                    <i class="ri-send-plane-2-line"></i> Send
                                </button>
                            </div>
                        </form>
                    </div>
        
                </div>
            </div>
        
        </div>
        
        <?php } echo '</div>'; }
        else {
            echo "<p class='text-muted m-0'>No problems reported on this ticket.</p>";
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

function openClientModal() {
    var modalEl = document.getElementById('ClientDetailsModal');
    document.body.appendChild(modalEl); // Move to body to prevent backdrop/blur issues
    var modal = new bootstrap.Modal(modalEl);
    modal.show();
}
</script>

<script>
setInterval(function(){
    var textarea = document.getElementsByName('message')[0];
    if (textarea && textarea.value.trim() !== '') {
        return; // Skip reload if user is typing
    }
    // Also skip reload if there is an image loaded
    if (document.getElementById('image_base64') && document.getElementById('image_base64').value !== '') {
        return;
    }
    location.reload();
}, 20000); // 20000 ms = 20 sec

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

    }
});
</script>

<!-- CLIENT DETAILS MODAL -->
<div class="modal fade" id="ClientDetailsModal">
<div class="modal-dialog">
<div class="modal-content">
    <div class="modal-header">
        <h5 class="modal-title"><i class="ri-user-search-line align-middle me-1"></i> Client Details</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
    </div>
    <div class="modal-body p-4">
        <?php if (!empty($tkt_owner)) { ?>
            <table class="table table-sm table-borderless mb-0">
                <tbody>
                    <tr style="border-bottom: 1px solid rgba(226, 232, 240, 0.5);">
                        <td class="fw-semibold text-muted text-uppercase py-2" style="font-size: 11px; width: 35%;">Client Name:</td>
                        <td class="fw-bold text-dark py-2"><?php echo htmlspecialchars($tkt_owner['fname'] . ' ' . $tkt_owner['lname']); ?></td>
                    </tr>
                    <tr style="border-bottom: 1px solid rgba(226, 232, 240, 0.5);">
                        <td class="fw-semibold text-muted text-uppercase py-2" style="font-size: 11px;">Company:</td>
                        <td class="py-2"><?php echo htmlspecialchars($tkt_owner['company_name'] ?: 'N/A'); ?></td>
                    </tr>
                    <tr style="border-bottom: 1px solid rgba(226, 232, 240, 0.5);">
                        <td class="fw-semibold text-muted text-uppercase py-2" style="font-size: 11px;">Email Address:</td>
                        <td class="py-2"><?php echo htmlspecialchars($tkt_owner['email'] ?: 'N/A'); ?></td>
                    </tr>
                    <tr style="border-bottom: 1px solid rgba(226, 232, 240, 0.5);">
                        <td class="fw-semibold text-muted text-uppercase py-2" style="font-size: 11px;">Mobile:</td>
                        <td class="py-2"><?php echo htmlspecialchars($tkt_owner['mobile'] ?: 'N/A'); ?></td>
                    </tr>
                    <tr>
                        <td class="fw-semibold text-muted text-uppercase py-2" style="font-size: 11px;">Address:</td>
                        <td class="py-2"><?php echo htmlspecialchars($tkt_owner['address'] ?: 'N/A'); ?></td>
                    </tr>
                </tbody>
            </table>
        <?php } else { ?>
            <p class="text-muted mb-0">No client details associated with this ticket.</p>
        <?php } ?>
    </div>
    <div class="modal-footer">
        <button type="button" class="btn btn-light" data-bs-dismiss="modal">Close</button>
    </div>
</div>
</div>
</div>
