<?php include('header.php'); 

$ticket_id = trim((string)($_GET['ticket_id'] ?? ''));

// IDOR Tenant Guard: Ensure ticket belongs to current user
$tkt_auth_stmt = $con->prepare("SELECT sno, user_id, status, closed_at, hardware_category, device_brand, device_model, device_serial, service_mode FROM ticket WHERE ticket_id = ? AND user_id = ? LIMIT 1");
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

// Time-bound Reopen Ticket (within 7 days of closed_at)
$can_reopen = false;
if (!empty($current_ticket['closed_at'])) {
    $closed_ts = strtotime((string)$current_ticket['closed_at']);
    if ($closed_ts !== false && (time() - $closed_ts) <= 7 * 86400) {
        $can_reopen = true;
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['reopen_ticket']) && $can_reopen) {
    if (!user_verify_csrf($_POST['csrf_token'] ?? '')) {
        die("<script>alert('Invalid security token.');window.location.href='ticket_history_complete.php?ticket_id=" . urlencode($ticket_id) . "';</script>");
    }
    $reopen_reason = trim((string)($_POST['reopen_reason'] ?? 'Issue recurred after resolution.'));
    $max_res = mysqli_query($con, "SELECT COALESCE(MAX(sno), 0) + 1 AS next_sno FROM ticket");
    $next_sno = (int)(mysqli_fetch_assoc($max_res)['next_sno'] ?? 1);
    $new_tid = 'TKT-REOPEN-' . date('Ymd') . '-' . str_pad((string)$next_sno, 4, '0', STR_PAD_LEFT);
    $parent_sno = (int)$current_ticket['sno'];
    $hw_cat = $current_ticket['hardware_category'] ?? 'Laptop';
    $svc_mode = $current_ticket['service_mode'] ?? 'ON_SITE';
    $d_brand = $current_ticket['device_brand'] ?? '';
    $d_model = $current_ticket['device_model'] ?? '';
    $d_serial = $current_ticket['device_serial'] ?? '';
    $now_str = date('Y-m-d H:i:s');

    $ins = $con->prepare("INSERT INTO ticket (ticket_id, date, user_id, status, call_type_id, priority, hardware_category, service_mode, device_brand, device_model, device_serial, parent_ticket_id, updated_at) VALUES (?, ?, ?, 0, 1, 'HIGH', ?, ?, ?, ?, ?, ?, NOW())");
    $ins->bind_param("ssisssssi", $new_tid, $now_str, $u_user_id, $hw_cat, $svc_mode, $d_brand, $d_model, $d_serial, $parent_sno);
    $ins->execute();
    $new_sno = (int)$con->insert_id;
    $ins->close();
    if ($new_sno > 0 && function_exists('ensure_entity_arn')) {
        ensure_entity_arn($con, 'ticket', $new_sno, ['name' => trim($u_fname . ' ' . $u_lname), 'user_id' => $u_user_id]);
    }
    $hmsg = "Reopened from {$ticket_id}: {$reopen_reason}";
    $hs = $con->prepare("INSERT INTO ticket_history (user_type, user_id, ticket_id, message, date_time) VALUES ('User', ?, ?, ?, NOW())");
    $hs->bind_param("iss", $u_user_id, $new_tid, $hmsg);
    $hs->execute();
    $hs->close();

    echo "<script>window.location.href='ticket_history.php?ticket_id=" . urlencode($new_tid) . "';</script>";
    exit;
}

// FETCH CHAT (Prepared)
$c_stmt = $con->prepare("
    SELECT th.*, m.fname AS m_fname, m.lname AS m_lname, u.fname AS u_fname, u.lname AS u_lname
    FROM ticket_history th
    LEFT JOIN manager m ON th.user_type='Manager' AND th.user_id = m.sno
    LEFT JOIN `user` u ON TRIM(th.user_type)='User' AND th.user_id = u.sno
    WHERE th.ticket_id = ?
    ORDER BY th.sno ASC
");
$c_stmt->bind_param("s", $ticket_id);
$c_stmt->execute();
$chat = $c_stmt->get_result();

// FETCH PROBLEMS (Prepared)
$p_stmt = $con->prepare("SELECT * FROM ticket_problem WHERE ticket_id = ? AND admin_status = 1 ORDER BY sno DESC");
$p_stmt->bind_param("s", $ticket_id);
$p_stmt->execute();
$problem = $p_stmt->get_result();

// FETCH LATEST DIAGNOSIS + PHOTOS (Prepared)
$d_stmt = $con->prepare("SELECT d.*, m.fname AS diag_fname, m.lname AS diag_lname FROM diagnosis d LEFT JOIN manager m ON d.diagnosed_by = m.sno WHERE d.ticket_id = ? ORDER BY d.id DESC LIMIT 1");
$d_stmt->bind_param("s", $ticket_id);
$d_stmt->execute();
$latest_diag = $d_stmt->get_result()->fetch_assoc();
$d_stmt->close();
$diag_photos = [];
if ($latest_diag) {
    $dp_stmt = $con->prepare("SELECT * FROM diagnosis_photo WHERE diagnosis_id = ? ORDER BY id ASC");
    $did_int = (int)$latest_diag['id'];
    $dp_stmt->bind_param("i", $did_int);
    $dp_stmt->execute();
    $diag_photos = $dp_stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $dp_stmt->close();
}
$csrf = htmlspecialchars(user_csrf_token(), ENT_QUOTES, 'UTF-8');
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
    <h5 class="mb-0">Ticket Chat (<?php echo htmlspecialchars($ticket_id, ENT_QUOTES, 'UTF-8'); ?>)</h5>
    <div class="d-flex gap-2">
        <a href="gate_pass.php?ticket_id=<?php echo urlencode($ticket_id); ?>" target="_blank" rel="noopener noreferrer" class="btn btn-sm btn-outline-primary">Gate Pass</a>
        <?php if ($can_reopen): ?>
            <form method="POST" style="margin:0;" onsubmit="return confirm('Reopen this issue as a linked follow-up ticket?');">
                <input type="hidden" name="csrf_token" value="<?php echo $csrf; ?>">
                <input type="hidden" name="reopen_reason" value="Issue recurred within 7 days of closure.">
                <button type="submit" name="reopen_ticket" class="btn btn-sm btn-warning">Reopen Ticket</button>
            </form>
        <?php endif; ?>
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

</div>
</div>

<!-- SIDE PANEL -->
<div class="col-md-4">

    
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

    <?php if (!empty($latest_diag)): ?>
    <div class="card mt-3">
        <div class="card-header bg-info-subtle py-2">
            <h6 class="mb-0 fs-13 text-info fw-semibold"><i class="ri-stethoscope-line me-1"></i> Engineer Diagnosis Summary</h6>
        </div>
        <div class="card-body">
            <p class="mb-2 fs-13"><strong>Notes:</strong> <?php echo nl2br(htmlspecialchars((string)$latest_diag['diagnosis_notes'], ENT_QUOTES, 'UTF-8')); ?></p>
            <?php if (!empty($latest_diag['resolution_notes'])): ?>
                <p class="mb-2 fs-13"><strong>Resolution:</strong> <?php echo nl2br(htmlspecialchars((string)$latest_diag['resolution_notes'], ENT_QUOTES, 'UTF-8')); ?></p>
            <?php endif; ?>
            <?php if (!empty($latest_diag['parts_required']) && !empty($latest_diag['parts_description'])): ?>
                <p class="mb-2 fs-13"><strong>Parts Required:</strong> <?php echo htmlspecialchars((string)$latest_diag['parts_description'], ENT_QUOTES, 'UTF-8'); ?></p>
            <?php endif; ?>
            <?php if (!empty($diag_photos)): ?>
                <div class="d-flex flex-wrap gap-2 mt-2">
                    <?php foreach ($diag_photos as $dp): ?>
                        <?php $dp_url = '../img/diagnosis/' . urlencode((string)$dp['file_name']); ?>
                        <a href="<?php echo $dp_url; ?>" target="_blank" rel="noopener noreferrer">
                            <img src="<?php echo $dp_url; ?>" class="rounded border" style="width:60px;height:60px;object-fit:cover;" alt="Evidence">
                        </a>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>
    <?php endif; ?>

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
