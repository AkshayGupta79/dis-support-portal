<?php include('header.php');

// FETCH TICKETS
$cat = mysqli_query($con,"
SELECT tp.*, m.fname, m.lname 
FROM ticket_problem tp
LEFT JOIN manager m ON tp.user_id = m.sno
WHERE tp.admin_status = 0 AND  tp.vendor_status = 1
ORDER BY tp.sno DESC
");

// APPROVE TICKET QUOTATION (LEVEL 1)
if(isset($_GET['approve_id']))
{
    $aid = intval($_GET['approve_id']);
    
    // Get reporter manager, ticket ID, and vendor name
    $prob = mysqli_fetch_array(mysqli_query($con, "SELECT user_id, ticket_id, vendor_name, total_amount FROM ticket_problem WHERE sno='$aid'"));
    $mgr_id = $prob['user_id'];
    $tid = $prob['ticket_id'];
    $v_name = $prob['vendor_name'];
    $total_amt = floatval($prob['total_amount'] ?? 0);

    // Update level1_manager_approval = 1, admin_status = 1
    mysqli_query($con, "UPDATE ticket_problem SET admin_status='1', level1_manager_approval='1' WHERE sno='$aid'");

    // If quotation has an amount, advance ticket stage to Stage #6 (Pending Customer Approval)
    if($total_amt > 0) {
        mysqli_query($con, "UPDATE ticket SET call_type_id = 6 WHERE ticket_id = '$tid'");
        $log_msg = "Level 1 Audit Approved: Hardware repair quotation of ₹" . number_format($total_amt, 2) . " approved by Admin. Sent to customer for authorization.";
    } else {
        $log_msg = "Vendor remark/report approved by Admin.";
    }

    mysqli_query($con, "INSERT INTO ticket_history (user_type, user_id, ticket_id, message, date_time) VALUES ('Admin', '$u_user_id', '$tid', '$log_msg', NOW())");
    $th_sno = (int)mysqli_insert_id($con);
    if ($th_sno > 0 && function_exists('ensure_entity_arn')) {
        ensure_entity_arn($con, 'ticket_history', $th_sno);
    }
    
    // Get ticket owner (client)
    $tick = mysqli_fetch_array(mysqli_query($con, "SELECT user_id FROM ticket WHERE ticket_id='$tid'"));
    $client_id = $tick['user_id'];
    
    // Notify manager
    addNotification($con, 'Manager', $mgr_id, 'Quotation Approved (L1)', "Admin approved quotation from vendor $v_name on ticket $tid.", "ticket_history.php?ticket_id=" . urlencode($tid));
    // Notify ticket owner (client)
    if (!empty($client_id)) {
        addNotification($con, 'User', $client_id, 'Hardware Repair Estimate Ready', "A repair estimate of ₹" . number_format($total_amt, 2) . " is ready for your authorization on ticket $tid.", "ticket_history.php?ticket_id=" . urlencode($tid));
    }
    
    echo "<script>window.location.href='$url_file_name';</script>";
    exit;
}

// REJECT TICKET QUOTATION (LEVEL 1)
if(isset($_GET['reject_id']))
{
    $rid = intval($_GET['reject_id']);
    $prob = mysqli_fetch_array(mysqli_query($con, "SELECT user_id, ticket_id, vendor_id, vendor_name FROM ticket_problem WHERE sno='$rid'"));
    $mgr_id = $prob['user_id'];
    $tid = $prob['ticket_id'];
    $vnd_id = $prob['vendor_id'];

    mysqli_query($con, "UPDATE ticket_problem SET admin_status='2', level1_manager_approval='2', vendor_status='0' WHERE sno='$rid'");

    mysqli_query($con, "INSERT INTO ticket_history (user_type, user_id, ticket_id, message, date_time) VALUES ('Admin', '$u_user_id', '$tid', 'Level 1 Audit: Quotation rejected by Admin and returned to vendor for revision.', NOW())");

    addNotification($con, 'Vendor', $vnd_id, 'Quotation Revision Needed', "Your quotation for ticket $tid was rejected and returned for revision by Admin.", "order_request.php");
    addNotification($con, 'Manager', $mgr_id, 'Quotation Rejected (L1)', "Admin rejected quotation for ticket $tid.", "ticket_history.php?ticket_id=" . urlencode($tid));

    echo "<script>window.location.href='$url_file_name';</script>";
    exit;
}

// DELETE (optional)
if(isset($_GET['did']))
{
    $did = intval($_GET['did']);
    mysqli_query($con,"DELETE FROM ticket_problem WHERE sno='$did'");
    echo "<script>window.location.href='$url_file_name';</script>";
    exit;
}
?>

<div class="main-content">
<div class="page-content">
<div class="container-fluid">

<div class="row">
<div class="col-12">
<div class="page-title-box">
<h4 class="mb-sm-0">Manage Ticket Problems & Quotations (Level 1 Audit)</h4>
</div>
</div>
</div>

<div class="row">
<div class="col-lg-12">
<div class="card">
<div class="card-body">

<table id="example" class="table table-bordered table-striped align-middle">
<thead>
<tr>
<th>S.No</th>
<th>Ticket ID</th>
<th>Manager</th>
<th>Problem</th>
<th>Vendor & Remark</th>
<th>Quotation & Parts Estimate</th>
<th>Level 1 Audit Action</th>
</tr>
</thead>

<tbody>
<?php
$i=1;
while($row=mysqli_fetch_array($cat))
{
    $total_amount = floatval($row['total_amount'] ?? 0);
?>
<tr>

<td><?php echo $i++; ?></td>

<td>
    <strong><?php echo htmlspecialchars($row['ticket_id']); ?></strong>
    <br>
    <a href="ticket_history.php?ticket_id=<?php echo urlencode($row['ticket_id']); ?>" class="btn btn-sm btn-link p-0 text-primary fs-12">
        <i class="ri-external-link-line"></i> View Ticket
    </a>
</td>

<td>
    <?php echo htmlspecialchars(($row['fname'] ?? '') . ' ' . ($row['lname'] ?? '')); ?>
</td>

<td>
    <?php echo htmlspecialchars($row['problem']); ?>
</td>

<td>
    <strong><?php echo htmlspecialchars($row['vendor_name']); ?></strong>
    <?php if(!empty($row['vendor_remark'])) { ?>
        <div class="mt-1 fs-12 p-2 bg-light rounded text-muted"><?php echo nl2br(htmlspecialchars($row['vendor_remark'])); ?></div>
    <?php } ?>
</td>

<td>
    <?php if($total_amount > 0) { ?>
        <div class="fw-bold text-success fs-14">₹<?php echo number_format($total_amount, 2); ?></div>
        <small class="text-muted d-block">Parts: ₹<?php echo number_format($row['parts_cost'], 2); ?> | Labor: ₹<?php echo number_format($row['labor_cost'], 2); ?></small>
        <?php if(!empty($row['tax_amount']) && $row['tax_amount'] > 0) { ?>
            <small class="text-muted d-block">Tax: ₹<?php echo number_format($row['tax_amount'], 2); ?></small>
        <?php } ?>
        <?php if(!empty($row['spare_parts_detail'])) { ?>
            <div class="mt-1 fs-11 p-1 bg-white border rounded"><strong>Parts:</strong> <?php echo htmlspecialchars($row['spare_parts_detail']); ?></div>
        <?php } ?>
    <?php } else { ?>
        <span class="badge bg-secondary-subtle text-secondary">Remark Only (₹0.00)</span>
    <?php } ?>
</td>

<td>
    <div class="d-flex flex-column gap-1">
        <?php if($row['admin_status'] == 0){ ?>
            <a href="?approve_id=<?php echo $row['sno']; ?>" 
                class="btn btn-sm btn-success"
                onclick="return confirm('Approve this quotation (Pass Level 1 Audit)?')">
                <i class="ri-check-line me-1"></i> Approve (L1)
            </a>
            <a href="?reject_id=<?php echo $row['sno']; ?>" 
                class="btn btn-sm btn-outline-warning"
                onclick="return confirm('Reject this quotation and return to vendor for revision?')">
                <i class="ri-close-line me-1"></i> Reject / Revise
            </a>
        <?php } ?>

        <a href="?did=<?php echo $row['sno']; ?>" 
            class="btn btn-sm btn-soft-danger"
            onclick="return confirm('Delete this record?')">
            <i class="ri-delete-bin-line"></i> Delete
        </a>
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
</div>
</div>

<?php include('footer.php'); ?>