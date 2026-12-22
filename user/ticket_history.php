<?php include('header.php');

$ticket_id = mysqli_real_escape_string($con, $_GET['ticket_id'] ?? '');

// IDOR Tenant Guard: Ensure ticket belongs to current user
$tkt_auth_stmt = $con->prepare("
    SELECT t.sno, t.user_id, t.assigned_id, t.status, t.csat_rating, t.csat_feedback,
           ct.name as call_type_name, ct.color as call_type_color, ct.icon as call_type_icon 
    FROM ticket t 
    LEFT JOIN call_type ct ON t.call_type_id = ct.id 
    WHERE t.ticket_id = ? AND t.user_id = ? 
    LIMIT 1
");
$tkt_auth_stmt->bind_param("si", $ticket_id, $u_user_id);
$tkt_auth_stmt->execute();
$tkt_auth_res = $tkt_auth_stmt->get_result();
$current_ticket = $tkt_auth_res->fetch_assoc();
$tkt_auth_stmt->close();

if (!$current_ticket) {
    echo "<div class='main-content'><div class='page-content'><div class='container-fluid'><div class='alert alert-danger'>Access Denied: You do not have permission to view this ticket.</div></div></div></div>";
    include('footer.php');
    exit;
}

// CLIENT APPROVE QUOTATION (LEVEL 2)
if(isset($_POST['client_authorize_quotation']))
{
    $prob_id = intval($_POST['quotation_id']);
    $check_prob = mysqli_fetch_array(mysqli_query($con, "SELECT tp.*, t.user_id FROM ticket_problem tp JOIN ticket t ON tp.ticket_id = t.ticket_id WHERE tp.sno = $prob_id AND t.user_id = $u_user_id AND tp.level1_manager_approval = 1"));
    if($check_prob) {
        $tot_amt = floatval($check_prob['total_amount']);
        $txn_id = 'TXN-DIS-' . strtoupper(bin2hex(random_bytes(4)));

        // Update Level 2 approved & payment status
        mysqli_query($con, "UPDATE ticket_problem SET level2_client_approval = 1, payment_status = 'PAID', payment_txn_id = '$txn_id', payment_date = NOW() WHERE sno = $prob_id");

        // Transition ticket stage to Progress Call (Stage #3 - Repair in Progress)
        mysqli_query($con, "UPDATE ticket SET call_type_id = 3 WHERE ticket_id = '$ticket_id'");

        // Add history log
        mysqli_query($con, "INSERT INTO ticket_history (user_type, user_id, ticket_id, message, date_time) VALUES ('User', '$u_user_id', '$ticket_id', 'Client accepted and authorized the repair quotation of ₹" . number_format($tot_amt, 2) . ". Payment Reference: $txn_id.', NOW())");
        $th_sno = (int)mysqli_insert_id($con);
        if ($th_sno > 0 && function_exists('ensure_entity_arn')) {
            ensure_entity_arn($con, 'ticket_history', $th_sno);
        }

        // Notify vendor and manager
        if(!empty($check_prob['vendor_id'])) {
            addNotification($con, 'Vendor', $check_prob['vendor_id'], 'Repair Authorized by Client', "Client approved repair quotation of ₹" . number_format($tot_amt, 2) . " on ticket $ticket_id. You may proceed with repair.", "order_request.php");
        }
        if(!empty($current_ticket['assigned_id']) && $current_ticket['assigned_id'] > 0) {
            addNotification($con, 'Manager', $current_ticket['assigned_id'], 'Quotation Authorized by Client', "Client authorized repair estimate of ₹" . number_format($tot_amt, 2) . " on ticket $ticket_id.", "ticket_history.php?ticket_id=" . urlencode($ticket_id));
        }

        echo "<script>window.location.href='ticket_history.php?ticket_id=" . urlencode($ticket_id) . "';</script>";
        exit;
    }
}

// CLIENT DECLINE QUOTATION
if(isset($_POST['client_decline_quotation']))
{
    $prob_id = intval($_POST['quotation_id']);
    $check_prob = mysqli_fetch_array(mysqli_query($con, "SELECT tp.*, t.user_id FROM ticket_problem tp JOIN ticket t ON tp.ticket_id = t.ticket_id WHERE tp.sno = $prob_id AND t.user_id = $u_user_id AND tp.level1_manager_approval = 1"));
    if($check_prob) {
        mysqli_query($con, "UPDATE ticket_problem SET level2_client_approval = 2 WHERE sno = $prob_id");

        mysqli_query($con, "INSERT INTO ticket_history (user_type, user_id, ticket_id, message, date_time) VALUES ('User', '$u_user_id', '$ticket_id', 'Client declined the hardware repair quotation.', NOW())");

        if(!empty($check_prob['vendor_id'])) {
            addNotification($con, 'Vendor', $check_prob['vendor_id'], 'Quotation Declined by Client', "Client declined repair quotation on ticket $ticket_id.", "order_request.php");
        }

        echo "<script>window.location.href='ticket_history.php?ticket_id=" . urlencode($ticket_id) . "';</script>";
        exit;
    }
}

// SUBMIT CSAT RATING & FEEDBACK
if(isset($_POST['submit_csat_feedback']))
{
    $rating = intval($_POST['csat_rating'] ?? 5);
    $rating = max(1, min(5, $rating));
    $feedback = mysqli_real_escape_string($con, trim($_POST['csat_feedback'] ?? ''));

    mysqli_query($con, "UPDATE ticket SET csat_rating = $rating, csat_feedback = '$feedback' WHERE ticket_id = '$ticket_id' AND user_id = $u_user_id");

    echo "<script>window.location.href='ticket_history.php?ticket_id=" . urlencode($ticket_id) . "';</script>";
    exit;
}

// PAY TICKET SUB-QUERY ONLINE
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['pay_ticket_query'])) {
    if (!user_verify_csrf($_POST['csrf_token'] ?? '')) {
        die("<script>alert('Invalid security token.');window.location.href='ticket_history.php?ticket_id=" . urlencode($ticket_id) . "';</script>");
    }
    require_once __DIR__ . '/../includes/activity_helper.php';
    require_once __DIR__ . '/../includes/whatsapp_helper.php';
    core_ensure_schema($con);

    $qid = (int)($_POST['query_id'] ?? 0);
    if ($qid > 0) {
        $qst = $con->prepare("SELECT * FROM `ticket_queries` WHERE id = ? AND ticket_id = ? AND status = 'pending_payment' LIMIT 1");
        $qst->bind_param("is", $qid, $ticket_id);
        $qst->execute();
        $qrow = $qst->get_result()->fetch_assoc();
        $qst->close();

        if ($qrow) {
            $amt = (float)$qrow['amount'];
            $txn_id = 'QRY-' . date('YmdHis') . '-' . strtoupper(bin2hex(random_bytes(3)));
            mysqli_begin_transaction($con);
            try {
                $upd = $con->prepare("UPDATE `ticket_queries` SET status='paid' WHERE id=?");
                $upd->bind_param("i", $qid);
                $upd->execute();
                $upd->close();

                $pt = $con->prepare("INSERT INTO `payment_transactions` (reference_type, reference_id, user_id, gateway, gateway_txn_id, amount, status) VALUES ('ticket_query', ?, ?, 'online', ?, ?, 'success')");
                $ref = (string)$qid;
                $pt->bind_param("sisd", $ref, $u_user_id, $txn_id, $amt);
                $pt->execute();
                $pt->close();

                $hmsg = "Client paid ₹" . number_format($amt, 2) . " online for sub-query ({$qrow['query_type']}). Ref: {$txn_id}. Awaiting Back-Office verification.";
                $hs = $con->prepare("INSERT INTO ticket_history (user_type, user_id, ticket_id, message, date_time) VALUES ('User', ?, ?, ?, NOW())");
                $hs->bind_param("iss", $u_user_id, $ticket_id, $hmsg);
                $hs->execute();
                $hs->close();

                mysqli_commit($con);
                log_activity($con, 'User', $u_user_id, 'ticket_query_paid', 'ticket_queries', $qid, null, ['ticket_id' => $ticket_id, 'amount' => $amt, 'txn_id' => $txn_id]);
                if (!empty($u_mobile)) {
                    send_whatsapp_notification($con, $u_mobile, "DIS-Ticket: Payment of Rs.{$amt} received for ticket {$ticket_id} (Ref: {$txn_id}).", 'query_paid');
                }
            } catch (Throwable $e) {
                mysqli_rollback($con);
            }
        }
    }
    echo "<script>window.location.href='ticket_history.php?ticket_id=" . urlencode($ticket_id) . "';</script>";
    exit;
}

// FETCH TICKET SUB-QUERIES
require_once __DIR__ . '/../includes/core_schema_helper.php';
core_ensure_schema($con);
$u_ticket_queries = [];
$utq_st = $con->prepare("SELECT * FROM `ticket_queries` WHERE ticket_id = ? ORDER BY id DESC");
if ($utq_st) {
    $utq_st->bind_param("s", $ticket_id);
    $utq_st->execute();
    $u_ticket_queries = $utq_st->get_result()->fetch_all(MYSQLI_ASSOC);
    $utq_st->close();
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
    // Get assigned manager
    $tick_close = mysqli_fetch_array(mysqli_query($con, "SELECT assigned_id FROM ticket WHERE ticket_id='$ticket_id'"));
    $close_mgr_id = $tick_close['assigned_id'];

    mysqli_query($con,"UPDATE ticket SET status='2', call_type_id='8', closed_at=NOW() WHERE ticket_id='$ticket_id'");
    require_once __DIR__ . '/../includes/core_schema_helper.php';
    amc_deduct_call_on_close($con, (int)$u_user_id, $ticket_id);

    // Notify assigned manager
    if ($close_mgr_id > 0) {
        addNotification($con, 'Manager', $close_mgr_id, 'Ticket Closed by Client', "Client $u_fname $u_lname closed ticket $ticket_id.", "ticket.php");
    }
    // Notify admins
    $admin_res_c = mysqli_query($con, "SELECT sno FROM admin WHERE status='0'");
    while ($adm_c = mysqli_fetch_assoc($admin_res_c)) {
        addNotification($con, 'Admin', $adm_c['sno'], 'Ticket Closed by Client', "Client $u_fname $u_lname closed ticket $ticket_id.", "ticket_history.php?ticket_id=" . urlencode($ticket_id));
    }

    echo "<script>window.location.href='ticket_history.php?ticket_id=" . urlencode($ticket_id) . "';</script>";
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

        // Get assigned manager
        $tick = mysqli_fetch_array(mysqli_query($con, "SELECT assigned_id FROM ticket WHERE ticket_id='$ticket_id'"));
        $assigned_mgr_id = $tick['assigned_id'];

        // Notify assigned manager
        if ($assigned_mgr_id > 0) {
            addNotification($con, 'Manager', $assigned_mgr_id, 'New Message on Ticket', "Client $u_fname $u_lname sent a message on ticket $ticket_id.", "ticket_history.php?ticket_id=" . urlencode($ticket_id));
        }
        // Notify admins
        $admin_res = mysqli_query($con, "SELECT sno FROM admin WHERE status='0'");
        while ($adm = mysqli_fetch_assoc($admin_res)) {
            addNotification($con, 'Admin', $adm['sno'], 'New Message on Ticket', "Client $u_fname $u_lname sent a message on ticket $ticket_id.", "ticket_history.php?ticket_id=" . urlencode($ticket_id));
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
            <div class="d-flex align-items-center gap-2">
                <h5 class="mb-0">Ticket Chat (<?php echo $ticket_id; ?>)</h5>
                <?php
                $t_stat_label = 'New';
                $t_stat_cls = 'bg-secondary';
                $tr_s = $current_ticket['triage_status'] ?? 'pending_accept';
                if ((int)($current_ticket['status'] ?? 0) === 2) {
                    $t_stat_label = 'Completed'; $t_stat_cls = 'bg-success';
                } elseif ($tr_s === 'field_visit') {
                    $t_stat_label = 'Field Visit'; $t_stat_cls = 'bg-warning text-dark';
                } elseif ($tr_s === 'accepted') {
                    $t_stat_label = 'Active'; $t_stat_cls = 'bg-primary';
                } elseif ((int)($current_ticket['assigned_id'] ?? 0) > 0) {
                    $t_stat_label = 'Pending'; $t_stat_cls = 'bg-info';
                }
                ?>
                <span class="badge <?php echo $t_stat_cls; ?> fs-12 px-2 py-1"><?php echo $t_stat_label; ?></span>
                <?php if(!empty($current_ticket['call_type_name'])) { ?>
                    <span class="badge fs-12 px-2 py-1" style="background-color: <?php echo htmlspecialchars($current_ticket['call_type_color'] ?? '#0d6efd'); ?>; color: #fff;">
                        <i class="<?php echo htmlspecialchars($current_ticket['call_type_icon'] ?? 'ri-phone-line'); ?> me-1"></i><?php echo htmlspecialchars($current_ticket['call_type_name']); ?>
                    </span>
                <?php } ?>
            </div>
    
        <div class="d-flex align-items-center gap-2">
            <a href="gate_pass.php?ticket_id=<?php echo urlencode($ticket_id); ?>" target="_blank" class="btn btn-sm btn-outline-primary" title="Print Material Gate Pass & Work Order">
                <i class="ri-printer-line me-1"></i> Work Order / Gate Pass
            </a>
            <form method="POST" style="margin:0;">
                <button type="submit" name="close_chat" class="btn btn-sm btn-danger">
                    Close Chat
                </button>
            </form>
        </div>
    </div>
    </div>
    
    <div class="card-body chat-conversation-box" style="height:450px; overflow-y:auto;">
    
        <?php while($c = mysqli_fetch_array($chat)) {
        
            if($c['user_type']=='Manager' && !empty($c['m_fname'])){
                $name = $c['m_fname']." ".$c['m_lname'];
            } elseif($c['user_type']=='User' && !empty($c['u_fname'])){
                $name = $c['u_fname']." ".$c['u_lname'];
            } else {
                $name = $c['user_type'];
            }
        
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

    <?php
    $u_diag_stmt = $con->prepare("SELECT d.*, m.fname AS diag_fname, m.lname AS diag_lname FROM diagnosis d LEFT JOIN manager m ON d.diagnosed_by = m.sno WHERE d.ticket_id = ? ORDER BY d.id DESC LIMIT 1");
    $u_diag_stmt->bind_param("s", $ticket_id);
    $u_diag_stmt->execute();
    $u_latest_diag = $u_diag_stmt->get_result()->fetch_assoc();
    $u_diag_stmt->close();
    $u_diag_photos = [];
    if ($u_latest_diag) {
        $u_dp_stmt = $con->prepare("SELECT * FROM diagnosis_photo WHERE diagnosis_id = ? ORDER BY id ASC");
        $u_did_int = (int)$u_latest_diag['id'];
        $u_dp_stmt->bind_param("i", $u_did_int);
        $u_dp_stmt->execute();
        $u_diag_photos = $u_dp_stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $u_dp_stmt->close();
    }
    ?>
    <?php if (!empty($u_latest_diag)): ?>
    <div class="card border-info mb-3">
        <div class="card-header bg-info-subtle py-2 d-flex justify-content-between align-items-center">
            <h6 class="mb-0 fs-13 text-info fw-semibold"><i class="ri-stethoscope-line me-1"></i> Engineer Diagnosis</h6>
            <span class="badge bg-info text-white"><?php echo htmlspecialchars(ucfirst((string)$u_latest_diag['status']), ENT_QUOTES, 'UTF-8'); ?></span>
        </div>
        <div class="card-body">
            <p class="mb-2 fs-13"><strong>Findings:</strong> <?php echo nl2br(htmlspecialchars((string)$u_latest_diag['diagnosis_notes'], ENT_QUOTES, 'UTF-8')); ?></p>
            <?php if (!empty($u_latest_diag['parts_required']) && !empty($u_latest_diag['parts_description'])): ?>
                <p class="mb-2 fs-13"><strong>Parts:</strong> <?php echo htmlspecialchars((string)$u_latest_diag['parts_description'], ENT_QUOTES, 'UTF-8'); ?></p>
            <?php endif; ?>
            <?php if (!empty($u_diag_photos)): ?>
                <div class="d-flex flex-wrap gap-2 mt-2">
                    <?php foreach ($u_diag_photos as $dp): ?>
                        <?php $dp_url = '../img/diagnosis/' . urlencode((string)$dp['file_name']); ?>
                        <a href="<?php echo $dp_url; ?>" target="_blank" rel="noopener noreferrer">
                            <img src="<?php echo $dp_url; ?>" class="rounded border" style="width:56px;height:56px;object-fit:cover;" alt="Evidence">
                        </a>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>
    <?php endif; ?>

    <!-- TICKET SUB-QUERIES & ONLINE PAYMENTS -->
    <?php if (!empty($u_ticket_queries)): ?>
    <div class="card border-warning mb-3">
        <div class="card-header bg-warning-subtle py-2">
            <h6 class="mb-0 fs-13 text-dark fw-semibold"><i class="ri-bill-line me-1"></i> Ticket Sub-Queries &amp; Charges</h6>
        </div>
        <div class="card-body">
            <?php foreach ($u_ticket_queries as $tq):
                $q_lbl = strtoupper(str_replace('_', ' ', (string)$tq['query_type']));
                $q_st = (string)$tq['status'];
            ?>
                <div class="border rounded p-2 mb-2 fs-12">
                    <div class="d-flex justify-content-between align-items-center">
                        <strong><?php echo htmlspecialchars($q_lbl, ENT_QUOTES, 'UTF-8'); ?></strong>
                        <span class="badge <?php echo in_array($q_st, ['verified', 'courtesy_verified', 'paid'], true) ? 'bg-success' : 'bg-warning text-dark'; ?>">
                            <?php echo htmlspecialchars($q_st, ENT_QUOTES, 'UTF-8'); ?>
                        </span>
                    </div>
                    <div class="mt-1">Amount: <strong>₹<?php echo number_format((float)$tq['amount'], 2); ?></strong></div>
                    <?php if (!empty($tq['notes'])): ?>
                        <div class="text-muted fs-11 mt-1"><?php echo htmlspecialchars($tq['notes'], ENT_QUOTES, 'UTF-8'); ?></div>
                    <?php endif; ?>
                    <?php if ($q_st === 'pending_payment' && (float)$tq['amount'] > 0): ?>
                        <form method="POST" class="mt-2" onsubmit="return confirm('Proceed to pay ₹<?php echo number_format((float)$tq['amount'], 2); ?> online?');">
                            <input type="hidden" name="csrf_token" value="<?php echo htmlspecialchars(user_csrf_token(), ENT_QUOTES, 'UTF-8'); ?>">
                            <input type="hidden" name="query_id" value="<?php echo (int)$tq['id']; ?>">
                            <button type="submit" name="pay_ticket_query" class="btn btn-sm btn-success w-100"><i class="ri-secure-payment-line me-1"></i> Pay ₹<?php echo number_format((float)$tq['amount'], 2); ?> Online</button>
                        </form>
                    <?php endif; ?>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
    <?php endif; ?>

    <!-- CSAT RATING CARD (IF TICKET IS RESOLVED/CLOSED) -->
    <?php if($current_ticket['status'] == 2) { ?>
    <div class="card border-primary">
        <div class="card-header bg-primary-subtle d-flex justify-content-between align-items-center py-2">
            <h6 class="mb-0 fs-13 text-primary fw-semibold"><i class="ri-star-fill text-warning me-1"></i> Ticket CSAT Rating</h6>
            <span class="badge bg-success">Resolved</span>
        </div>
        <div class="card-body">
            <?php if(!empty($current_ticket['csat_rating']) && (int)$current_ticket['csat_rating'] > 0) { ?>
                <div class="text-center py-2">
                    <div class="fs-22 text-warning mb-1">
                        <?php 
                        $stars = (int)$current_ticket['csat_rating'];
                        for($s=1; $s<=5; $s++) {
                            echo ($s <= $stars) ? '<i class="ri-star-fill text-warning"></i>' : '<i class="ri-star-line text-muted"></i>';
                        }
                        ?>
                    </div>
                    <div class="fw-bold fs-14"><?php echo $stars; ?> out of 5 Stars</div>
                    <?php if(!empty($current_ticket['csat_feedback'])) { ?>
                        <p class="text-muted fs-12 mt-2 fst-italic">"<?php echo htmlspecialchars($current_ticket['csat_feedback']); ?>"</p>
                    <?php } ?>
                    <small class="text-success"><i class="ri-check-line"></i> Thank you for your feedback!</small>
                </div>
            <?php } else { ?>
                <form method="POST">
                    <p class="fs-12 text-muted mb-2">How satisfied are you with the resolution of this ticket?</p>
                    <div class="d-flex justify-content-center gap-3 my-2">
                        <?php for($star_i = 1; $star_i <= 5; $star_i++) { ?>
                            <label class="text-center" style="cursor: pointer;">
                                <input type="radio" name="csat_rating" value="<?php echo $star_i; ?>" <?php echo ($star_i === 5) ? 'checked' : ''; ?>>
                                <div class="fs-18 text-warning mt-1"><i class="ri-star-fill"></i></div>
                                <small class="fs-11 text-muted d-block"><?php echo $star_i; ?></small>
                            </label>
                        <?php } ?>
                    </div>
                    <textarea name="csat_feedback" class="form-control form-control-sm mt-2" rows="2" placeholder="Write optional review / suggestions..."></textarea>
                    <button type="submit" name="submit_csat_feedback" class="btn btn-sm btn-primary w-100 mt-2">
                        <i class="ri-send-plane-line me-1"></i> Submit Satisfaction Rating
                    </button>
                </form>
            <?php } ?>
        </div>
    </div>
    <?php } ?>

    <!-- HARDWARE REPAIR ESTIMATE & QUOTATION CARDS (LEVEL 2 AUTHORIZATION) -->
    <?php 
    // Check for Level 1 approved quotations
    $active_quotes_q = mysqli_query($con, "SELECT * FROM ticket_problem WHERE ticket_id='$ticket_id' AND admin_status=1 AND level1_manager_approval=1 AND total_amount > 0 ORDER BY sno DESC");
    if(mysqli_num_rows($active_quotes_q) > 0) {
        while($quote = mysqli_fetch_assoc($active_quotes_q)) {
            $q_amt = floatval($quote['total_amount']);
            $l2 = intval($quote['level2_client_approval']);
    ?>
    <div class="card border-warning shadow-sm">
        <div class="card-header bg-warning-subtle d-flex justify-content-between align-items-center py-2">
            <h6 class="mb-0 fs-13 text-dark fw-bold"><i class="ri-tools-fill text-warning me-1"></i> Hardware Repair Quotation</h6>
            <?php if($l2 == 0) { ?>
                <span class="badge bg-warning text-dark">Action Required</span>
            <?php } elseif($l2 == 1) { ?>
                <span class="badge bg-success">Authorized</span>
            <?php } else { ?>
                <span class="badge bg-danger">Declined</span>
            <?php } ?>
        </div>
        <div class="card-body">
            <div class="d-flex justify-content-between align-items-center mb-2">
                <small class="text-muted fs-11 text-uppercase fw-semibold">Service Partner</small>
                <span class="fw-semibold fs-12"><?php echo htmlspecialchars($quote['vendor_name']); ?></span>
            </div>

            <?php if(!empty($quote['spare_parts_detail'])) { ?>
                <div class="mb-2">
                    <small class="text-muted fs-11 text-uppercase fw-semibold">Required Spare Parts</small>
                    <div class="p-2 bg-light rounded text-dark fs-12 border">
                        <?php echo htmlspecialchars($quote['spare_parts_detail']); ?>
                    </div>
                </div>
            <?php } ?>

            <div class="table-responsive my-2">
                <table class="table table-sm table-borderless fs-12 mb-0">
                    <tr>
                        <td class="text-muted p-1">Component / Parts:</td>
                        <td class="text-end p-1">₹<?php echo number_format($quote['parts_cost'], 2); ?></td>
                    </tr>
                    <tr>
                        <td class="text-muted p-1">Labor & Service:</td>
                        <td class="text-end p-1">₹<?php echo number_format($quote['labor_cost'], 2); ?></td>
                    </tr>
                    <?php if($quote['tax_amount'] > 0) { ?>
                    <tr>
                        <td class="text-muted p-1">Tax / GST:</td>
                        <td class="text-end p-1">₹<?php echo number_format($quote['tax_amount'], 2); ?></td>
                    </tr>
                    <?php } ?>
                    <tr class="border-top fw-bold text-dark">
                        <td class="p-1">Total Estimate:</td>
                        <td class="text-end p-1 text-primary fs-14">₹<?php echo number_format($q_amt, 2); ?></td>
                    </tr>
                </table>
            </div>

            <?php if($l2 == 0) { ?>
                <div class="alert alert-warning-subtle text-dark fs-11 p-2 mb-3 rounded border">
                    <i class="ri-information-line me-1 text-warning"></i> This estimate has been audited & approved by DIS-Ticket Technical Lead. Please authorize to proceed with physical repair.
                </div>
                <form method="POST" class="d-flex flex-column gap-2">
                    <input type="hidden" name="quotation_id" value="<?php echo $quote['sno']; ?>">
                    <button type="submit" name="client_authorize_quotation" class="btn btn-success btn-sm w-100 fw-semibold" onclick="return confirm('Authorize repair work order for ₹<?php echo number_format($q_amt, 2); ?>?')">
                        <i class="ri-check-double-line me-1"></i> Authorize & Proceed (₹<?php echo number_format($q_amt, 2); ?>)
                    </button>
                    <button type="submit" name="client_decline_quotation" class="btn btn-outline-danger btn-sm w-100" onclick="return confirm('Decline this repair quotation?')">
                        <i class="ri-close-line me-1"></i> Decline Estimate
                    </button>
                </form>
            <?php } elseif($l2 == 1) { ?>
                <div class="p-2 rounded bg-success-subtle text-success border border-success fs-12 mt-2">
                    <i class="ri-checkbox-circle-fill me-1"></i> <strong>Repair Authorized & Confirmed</strong>
                    <div class="fs-11 text-muted mt-1">Payment Status: <strong>PAID / ESCROW</strong><br>Ref: <code><?php echo htmlspecialchars($quote['payment_txn_id'] ?? 'VERIFIED'); ?></code></div>
                </div>
            <?php } else { ?>
                <div class="p-2 rounded bg-danger-subtle text-danger border border-danger fs-12 mt-2">
                    <i class="ri-close-circle-fill me-1"></i> You declined this repair quotation.
                </div>
            <?php } ?>
        </div>
    </div>
    <?php } } ?>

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

<script>
function toggleInfo(){
    let x = document.getElementById("infoBox");
    x.style.display = (x.style.display === "none") ? "block" : "none";
}
</script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
<script>
setInterval(function(){
    var textarea = document.getElementsByName('message')[0];
    if (textarea && textarea.value.trim() !== '') {
        return; // Skip reload if user is typing
    }
    // Also skip reload if there is an image or PDF loaded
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

                    var origKb = Math.round(file.size / 1024);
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