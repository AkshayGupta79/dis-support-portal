<?php include('header.php'); ?>

<?php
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
?>

<div class="main-content">
<div class="page-content">
<div class="container-fluid">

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