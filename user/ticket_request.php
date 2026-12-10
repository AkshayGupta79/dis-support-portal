<?php include('header.php'); ?>

<?php
// FETCH tickets + manager name
$cat = mysqli_query($con,"
SELECT t.*, m.fname, m.lname,
       ct.id as call_type_id, ct.name as call_type_name, ct.color as call_type_color, ct.icon as call_type_icon
FROM ticket t 
LEFT JOIN manager m ON t.assigned_id = m.sno
LEFT JOIN call_type ct ON t.call_type_id = ct.id
WHERE t.status!='2' AND t.user_id='$u_user_id' 
ORDER BY t.sno DESC
");

// DELETE
if(isset($_GET['did']))
{
    $did = mysqli_real_escape_string($con,$_GET['did']);
    mysqli_query($con,"DELETE FROM ticket WHERE sno='$did'");
    echo "<script>window.location.href='$url_file_name';</script>";
}
?>

<div class="main-content">
<div class="page-content">
<div class="container-fluid">

<h4>Manage Tickets</h4>

<div class="card">
<div class="card-body">

<table id="example" class="table table-bordered dt-responsive nowrap table-striped align-middle" style="width:100%">
<thead>
<tr>
<th>Action</th>
<th>S.No</th>
<th>Ticket ID</th>
<th>Date</th>
<th>Status</th>
</tr>
</thead>

<tbody>
<?php
$i=1;
while($row=mysqli_fetch_array($cat))
{
?>
<tr>

<td>
    
<a class="btn btn-sm btn-warning" href="ticket_history.php?ticket_id=<?php echo $row["ticket_id"]; ?>">
Chat & History
</a>

</br>
</br>
<!-- Delete -->
<a class="btn btn-sm btn-danger" 
href="<?php echo $url_file_name ?>?did=<?php echo $row['sno']; ?>">
Delete
</a>
</td>

<td><?php echo $i++; ?></td>
<td><?php echo $row['ticket_id']; ?></td>
<td><?php echo $row['date']; ?></td>

<td>
<?php 
if(!empty($row['call_type_name'])) {
    echo "<span class='badge mb-1' style='background-color:".htmlspecialchars($row['call_type_color'])."; color:#fff;'><i class='".htmlspecialchars($row['call_type_icon'])." me-1'></i>".htmlspecialchars($row['call_type_name'])."</span><br>";
}

if($row['status']==0) 
{
    echo "<span class='badge bg-danger-subtle text-danger'>Pending</span>";
}
else 
{
    echo "<span class='badge bg-success-subtle text-success'>Assigned to: ".$row['fname']." ".$row['lname']."</span>";
}
?>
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

<?php include('footer.php'); ?>