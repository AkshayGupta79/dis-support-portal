<?php include('header.php'); ?>
<?php
// Get next ticket ID serial number
$result = mysqli_query($con, "SELECT MAX(sno) as max_id FROM ticket");
$row = mysqli_fetch_assoc($result);
$next_id = ($row['max_id'] ? $row['max_id'] : 0) + 1;
// Handle form submission
if(isset($_POST['add_ticket'])) {
    $ticket_id = mysqli_real_escape_string($con, $_POST['ticket_id']);
    $client_user_id = mysqli_real_escape_string($con, $_POST['client_user_id']);
    $message = mysqli_real_escape_string($con, $_POST['message']);
    $assigned_id = $u_user_id; // Assigned to the creating manager by default
    // Insert ticket (status '1' means Assigned/Open)
    mysqli_query($con, "INSERT INTO ticket (ticket_id, date, user_id, assigned_id, status) VALUES ('$ticket_id', NOW(), '$client_user_id', '$assigned_id', '1')");
    $ticket_sno = (int)mysqli_insert_id($con);
    if ($ticket_sno > 0 && function_exists('ensure_entity_arn')) {
        $u_res = mysqli_query($con, "SELECT fname, lname FROM user WHERE sno = '$client_user_id'");
        $u_row = $u_res ? mysqli_fetch_assoc($u_res) : null;
        $client_name = $u_row ? trim($u_row['fname'] . ' ' . $u_row['lname']) : 'client';
        ensure_entity_arn($con, 'ticket', $ticket_sno, ['name' => $client_name, 'user_id' => $client_user_id]);
    }

    // Insert message into ticket history as a Manager entry
    mysqli_query($con, "INSERT INTO ticket_history (user_type, user_id, ticket_id, message, date_time) VALUES ('Manager', '$u_user_id', '$ticket_id', '$message', NOW())");
    $h1_sno = (int)mysqli_insert_id($con);
    if ($h1_sno > 0 && function_exists('ensure_entity_arn')) {
        ensure_entity_arn($con, 'ticket_history', $h1_sno);
    }

    // Notify the Client/User
    addNotification($con, 'User', $client_user_id, 'New Ticket Created by Manager', "Manager " . $u_name . " has created a support ticket ($ticket_id) for you.", "ticket_request.php");
    // Notify Admins
    $admin_res = mysqli_query($con, "SELECT sno FROM admin WHERE status='0'");
    while ($adm = mysqli_fetch_assoc($admin_res)) {
        addNotification($con, 'Admin', $adm['sno'], 'New Manager Ticket Created', "Manager " . $u_name . " created ticket $ticket_id.", "ticket_history.php?ticket_id=" . urlencode($ticket_id));
    }
    echo "<script>window.location.href='ticket_request.php';</script>";
}
// Fetch all active clients/users
$clients_q = mysqli_query($con, "SELECT sno, fname, lname, company_name FROM user WHERE status='1' ORDER BY fname ASC");
?>
<div class="main-content">
<div class="page-content">
<div class="container-fluid">
    <div class="d-flex align-items-center mb-4">
        <div class="flex-grow-1">
            <h4 class="mb-1" style="font-weight: 700;">Support Tickets</h4>
            <p class="text-muted mb-0 fs-13">Create support requests on behalf of clients.</p>
        </div>
    </div>
    <div class="row">
        <div class="col-xxl-9 col-lg-12">
            <div class="card">
                <div class="card-header align-items-center d-flex border-bottom-0 pb-0 pt-4 px-4">
                    <div class="flex-grow-1">
                        <h5 class="card-title mb-1" style="font-weight: 700; background: linear-gradient(135deg, var(--vz-primary), var(--vz-secondary)); -webkit-background-clip: text; -webkit-text-fill-color: transparent;">Create Support Ticket</h5>
                        <p class="text-muted mb-0 fs-13">Assign support requests to yourself on behalf of a registered client.</p>
                    </div>
                </div>
                <div class="card-body p-4">
                    <form method="POST">
                        <div class="row">
                            <!-- Select Client/User -->
                            <div class="col-md-6 mb-3">
                                <label for="client_user_id" class="form-label text-muted text-uppercase fw-semibold" style="font-size: 11px; letter-spacing: 0.6px;">Select Client / User</label>
                                <div class="input-group">
                                    <span class="input-group-text bg-light border-end-0"><i class="ri-user-line text-primary"></i></span>
                                    <select name="client_user_id" id="client_user_id" class="form-select" required onchange="updateTicketId()">
                                        <option value="" disabled selected>-- Select Client --</option>
                                        <?php while ($client = mysqli_fetch_assoc($clients_q)) { 
                                            $client_fullname = $client['fname'] . ' ' . $client['lname'];
                                            $company_part = $client['company_name'] ? " (" . $client['company_name'] . ")" : "";
                                        ?>
                                            <option value="<?php echo $client['sno']; ?>" data-name="<?php echo htmlspecialchars($client_fullname, ENT_QUOTES); ?>">
                                                <?php echo htmlspecialchars($client_fullname . $company_part); ?>
                                            </option>
                                        <?php } ?>
                                    </select>
                                </div>
                            </div>
                            <!-- Ticket ID -->
                            <div class="col-md-6 mb-3">
                                <label for="ticket_id" class="form-label text-muted text-uppercase fw-semibold" style="font-size: 11px; letter-spacing: 0.6px;">Ticket ID</label>
                                <div class="input-group">
                                    <span class="input-group-text bg-light border-end-0"><i class="ri-ticket-2-line text-primary"></i></span>
                                    <input type="text" name="ticket_id" id="ticket_id" class="form-control" required value="TKT-USER-<?php echo date('Ymd'); ?>-<?php echo str_pad($next_id, 4, '0', STR_PAD_LEFT); ?>" readonly>
                                </div>
                            </div>
                        </div>
                        <div class="row">
                            <!-- Ticket Details / Concern -->
                            <div class="col-md-12 mb-4">
                                <label for="message" class="form-label text-muted text-uppercase fw-semibold" style="font-size: 11px; letter-spacing: 0.6px;">Enter Ticket Details / Concern</label>
                                <div class="input-group">
                                    <span class="input-group-text bg-light border-end-0 align-items-start pt-2"><i class="ri-question-answer-line text-primary"></i></span>
                                    <textarea name="message" id="message" class="form-control" rows="5" required placeholder="Type the details of the client issue or concern here..."></textarea>
                                </div>
                            </div>
                        </div>
                        <div class="row">
                            <div class="col-md-12">
                                <button type="submit" name="add_ticket" class="btn btn-primary px-4 py-2" style="border-radius: 8px;">
                                    <i class="ri-add-circle-line align-middle me-1 fs-16"></i> Create Ticket
                                </button>
                            </div>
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
function updateTicketId() {
    var select = document.getElementById('client_user_id');
    var selectedOption = select.options[select.selectedIndex];
    var clientName = selectedOption.getAttribute('data-name') || 'USER';
    
    // Clean name for ticket prefix
    var cleanName = clientName.toUpperCase().replace(/[^A-Z0-9]/g, '_').replace(/_+/g, '_').replace(/^_+|_+$/g, '');
    if (!cleanName) {
        cleanName = 'USER';
    }
    
    var nextId = "<?php echo $next_id; ?>";
    var datePart = "<?php echo date('Ymd'); ?>";
    
    // pad nextId to 4 digits
    var paddedId = String(nextId).padStart(4, '0');
    
    document.getElementById('ticket_id').value = 'TKT-' + cleanName + '-' + datePart + '-' + paddedId;
}
</script>
<?php include('footer.php'); ?>
