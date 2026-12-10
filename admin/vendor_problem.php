<?php include('header.php');

// FETCH TICKETS
$cat = mysqli_query($con,"
SELECT tp.*, m.fname, m.lname 
FROM ticket_problem tp
LEFT JOIN manager m ON tp.user_id = m.sno
WHERE tp.admin_status = 1
ORDER BY tp.sno DESC
");

// APPROVE TICKET
if(isset($_GET['approve_id']))
{
    $aid = $_GET['approve_id'];
    $stmt = $con->prepare("UPDATE ticket_problem SET admin_status='1' WHERE sno=?");
    $stmt->bind_param("i", $aid);
    $stmt->execute();
    
    // Get reporter manager, ticket ID, and vendor name
    $stmt = $con->prepare("SELECT user_id, ticket_id, vendor_name FROM ticket_problem WHERE sno=?");
    $stmt->bind_param("i", $aid);
    $stmt->execute();
    $prob = $stmt->get_result()->fetch_assoc();
    $mgr_id = $prob['user_id'];
    $tid = $prob['ticket_id'];
    $v_name = $prob['vendor_name'];
    
    // Get ticket owner (client)
    $stmt = $con->prepare("SELECT user_id FROM ticket WHERE ticket_id=?");
    $stmt->bind_param("s", $tid);
    $stmt->execute();
    $tick = $stmt->get_result()->fetch_assoc();
    $client_id = $tick['user_id'];
    
    // Notify manager
    addNotification($con, 'Manager', $mgr_id, 'Problem Report Approved', "Admin approved problem reported to vendor $v_name on ticket $tid.", "ticket_history.php?ticket_id=" . urlencode($tid));
    // Notify ticket owner (client)
    addNotification($con, 'User', $client_id, 'Ticket Problem Logged', "A vendor concern has been approved and logged on ticket $tid.", "ticket_history.php?ticket_id=" . urlencode($tid));
    
    echo "<script>window.location.href='$url_file_name';</script>";
}

// DELETE (optional)
if(isset($_GET['did']))
{
    $did = $_GET['did'];
    $stmt = $con->prepare("DELETE FROM ticket_problem WHERE sno=?");
    $stmt->bind_param("i", $did);
    $stmt->execute();
    echo "<script>window.location.href='$url_file_name';</script>";
}
?>

<div class="main-content">
<div class="page-content">
<div class="container-fluid">

<div class="row">
<div class="col-12">
<div class="page-title-box">
<h4 class="mb-sm-0">Manage Ticket Problems</h4>
</div>
</div>
</div>

<div class="row">
<div class="col-lg-12">
<div class="card">
<div class="card-body">

<table id="example" class="table table-bordered table-striped">
<thead>
<tr>
<th>S.No</th>
<th>Manager Name</th>
<th>Ticket ID</th>
<th>Problem</th>
<th>Vendor Reply</th>
<th>Vendor Name</th>
<th>Action</th>
</tr>
</thead>

<tbody>
<?php
$i=1;
while($row=mysqli_fetch_array($cat))
{
?>
<tr>

<td><?php echo $i++; ?></td>

<td>
<?php echo $row['fname'].' '.$row['lname']; ?>
</td>

<td><?php echo $row['ticket_id']; ?></td>

<td><?php echo $row['problem']; ?></td>

<td><?php echo $row['vendor_remark']; ?></td>
<td><?php echo $row['vendor_name']; ?></td>

<td>

<?php if($row['admin_status']==0){ ?>
<a href="?approve_id=<?php echo $row['sno']; ?>" 
class="btn btn-sm btn-success"
onclick="return confirm('Approve this ticket?')">
Approve
</a>
<?php } ?>

<a href="?did=<?php echo $row['sno']; ?>" 
class="btn btn-sm btn-danger"
onclick="return confirm('Delete this ticket?')">
Delete
</a>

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