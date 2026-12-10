<?php include('header.php'); ?>

<?php
// Auto-generate ticket ID
function generateTicketID($con, $fullName) {
    $result = mysqli_query($con, "SELECT MAX(sno) as max_id FROM ticket");
    $row = mysqli_fetch_assoc($result);
    $next_id = ($row['max_id'] ? $row['max_id'] : 0) + 1;
    $date_part = date('Ymd');
    $clean_name = strtoupper(preg_replace('/[^a-zA-Z0-9]/', '_', trim($fullName)));
    $clean_name = preg_replace('/_+/', '_', $clean_name);
    $clean_name = trim($clean_name, '_');
    if (empty($clean_name)) {
        $clean_name = 'USER';
    }
    return 'TKT-' . $clean_name . '-' . $date_part . '-' . str_pad($next_id, 4, '0', STR_PAD_LEFT);
}

// Handle form submission
if(isset($_POST['add_ticket'])) {
    $ticket_id = mysqli_real_escape_string($con, $_POST['ticket_id']);
    $user_id = mysqli_real_escape_string($con, $u_user_id);
    $message = mysqli_real_escape_string($con, $_POST['message']);
    
    // Insert ticket
    mysqli_query($con, "INSERT INTO ticket (ticket_id, date, user_id, status) VALUES ('$ticket_id', NOW(), '$user_id', '0')");

    $ticket_sno = (int)mysqli_insert_id($con);
    if ($ticket_sno > 0 && function_exists('ensure_entity_arn')) {
        $client_name = trim(($u_fname ?? '') . ' ' . ($u_lname ?? '')) ?: 'client';
        ensure_entity_arn($con, 'ticket', $ticket_sno, ['name' => $client_name, 'user_id' => $user_id]);
    }

    // Insert into history if message or manager assigned
    mysqli_query($con, "INSERT INTO ticket_history (user_type, user_id, ticket_id, message, date_time) VALUES ('User', '$user_id', '$ticket_id', '$message', NOW())");
    $h1_sno = (int)mysqli_insert_id($con);
    if ($h1_sno > 0 && function_exists('ensure_entity_arn')) {
        ensure_entity_arn($con, 'ticket_history', $h1_sno);
    }

    // Notify Admins
    $admin_res = mysqli_query($con, "SELECT sno FROM admin WHERE status='0'");
    while ($adm = mysqli_fetch_assoc($admin_res)) {
        addNotification($con, 'Admin', $adm['sno'], 'New Ticket Registered', "Ticket ID: $ticket_id is pending assignment.", "ticket_request.php");
    }

    echo "<script>window.location.href='ticket_request.php';</script>";
}

$ticket_id = generateTicketID($con, $u_fname . ' ' . $u_lname);
?>

<div class="main-content">
<div class="page-content">
<div class="container-fluid">

    <div class="d-flex align-items-center mb-4">
        <div class="flex-grow-1">
            <h4 class="mb-1" style="font-weight: 700;">Support Tickets</h4>
            <p class="text-muted mb-0 fs-13">Create a support request for our team.</p>
        </div>
    </div>

    <div class="row">
        <div class="col-xxl-9 col-lg-12">
            <div class="card">
                <div class="card-header align-items-center d-flex border-bottom-0 pb-0 pt-4 px-4">
                    <div class="flex-grow-1">
                        <h5 class="card-title mb-1" style="font-weight: 700; background: linear-gradient(135deg, var(--vz-primary), var(--vz-secondary)); -webkit-background-clip: text; -webkit-text-fill-color: transparent;">Create Support Ticket</h5>
                        <p class="text-muted mb-0 fs-13">Describe your concern below, and our support team will assist you shortly.</p>
                    </div>
                </div>
                <div class="card-body p-4">
                    <form method="POST">
                        <div class="row">
                            <!-- Ticket ID -->
                            <div class="col-md-12 mb-3">
                                <label for="ticket_id" class="form-label text-muted text-uppercase fw-semibold" style="font-size: 11px; letter-spacing: 0.6px;">Ticket ID</label>
                                <div class="input-group">
                                    <span class="input-group-text bg-light border-end-0"><i class="ri-ticket-2-line text-primary"></i></span>
                                    <input type="text" name="ticket_id" id="ticket_id" class="form-control" required value="<?php echo $ticket_id; ?>" readonly>
                                </div>
                            </div>
                        </div>

                        <div class="row">
                            <!-- User Concern -->
                            <div class="col-md-12 mb-4">
                                <label for="message" class="form-label text-muted text-uppercase fw-semibold" style="font-size: 11px; letter-spacing: 0.6px;">Enter Your Concern</label>
                                <div class="input-group">
                                    <span class="input-group-text bg-light border-end-0 align-items-start pt-2"><i class="ri-question-answer-line text-primary"></i></span>
                                    <textarea name="message" id="message" class="form-control" rows="5" required placeholder="Type the details of your issue or concern here..."></textarea>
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

<?php include('footer.php'); ?>