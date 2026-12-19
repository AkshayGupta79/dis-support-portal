<?php include('header.php');
require_perm('tickets', 'view'); 

$ticket_id = mysqli_real_escape_string($con,$_GET['ticket_id']);

// Fetch ticket owner details
$tkt_owner_q = mysqli_query($con, "
    SELECT t.*, u.fname, u.lname, u.email, u.mobile, u.company_name, u.address 
    FROM ticket t 
    LEFT JOIN user u ON t.user_id = u.sno 
    WHERE t.ticket_id='$ticket_id'
");
$tkt_owner = mysqli_fetch_assoc($tkt_owner_q);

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


// SEND MESSAGE TO VENDOR ON PROBLEM
if(isset($_POST['send_problem_msg']))
{
    $problem_id = mysqli_real_escape_string($con, $_POST['problem_id']);
    $msg = mysqli_real_escape_string($con, $_POST['problem_message']);
    if (!empty($msg)) {
        mysqli_query($con, "INSERT INTO ticket_problem_chat (problem_id, sender_type, sender_id, message, date_time) VALUES ('$problem_id', 'Manager', '$u_user_id', '$msg', NOW())");
    }
    echo "<script>window.location.href='ticket_history_complete.php?ticket_id=$ticket_id';</script>";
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
<div class="d-flex justify-content-between align-items-center">
    <div>
        <h5 class="mb-0">Ticket Chat (<?php echo htmlspecialchars($ticket_id); ?>)</h5>
        <?php if (!empty($tkt_owner)) { ?>
            <small class="text-muted" style="font-size: 12px;">
                Client: <strong class="text-dark"><?php echo htmlspecialchars($tkt_owner['fname'] . ' ' . $tkt_owner['lname']); ?></strong>
                <?php if (!empty($tkt_owner['company_name'])) { echo ' (' . htmlspecialchars($tkt_owner['company_name']) . ')'; } ?>
                &nbsp;|&nbsp;
                <a href="javascript:void(0);" onclick="openClientModal()" class="text-primary fw-semibold"><i class="ri-information-line align-middle"></i> View Info</a>
            </small>
        <?php } ?>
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
