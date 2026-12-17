<?php include('header.php'); ?>

<?php
// DELETE (POST + CSRF + Ownership + Pending Status Check)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_ticket_sno'])) {
    if (!user_verify_csrf($_POST['csrf_token'] ?? '')) {
        die("<script>alert('Invalid security token.');window.location.href='ticket_request.php';</script>");
    }
    $did = (int)$_POST['delete_ticket_sno'];
    if ($did > 0) {
        $del_stmt = $con->prepare("DELETE FROM ticket WHERE sno = ? AND user_id = ? AND status = 0");
        $del_stmt->bind_param("ii", $did, $u_user_id);
        $del_stmt->execute();
        $del_stmt->close();
    }
    echo "<script>window.location.href='ticket_request.php';</script>";
    exit;
}

// FETCH active tickets + manager name + call_type (Prepared Statement)
$t_stmt = $con->prepare("
    SELECT t.*, m.fname, m.lname,
           ct.id AS call_type_id, ct.name AS call_type_name, ct.color AS call_type_color, ct.icon AS call_type_icon
    FROM ticket t
    LEFT JOIN manager m ON t.assigned_id = m.sno
    LEFT JOIN call_type ct ON t.call_type_id = ct.id
    WHERE t.status != '2' AND t.user_id = ?
    ORDER BY t.sno DESC
");
$t_stmt->bind_param("i", $u_user_id);
$t_stmt->execute();
$cat = $t_stmt->get_result();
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
<th>Hardware</th>
<th>Date</th>
<th>Status</th>
</tr>
</thead>

<tbody>
<?php
$i=1;
$csrf = htmlspecialchars(user_csrf_token(), ENT_QUOTES, 'UTF-8');
while($row = $cat->fetch_assoc())
{
    $t_id_enc = urlencode((string)$row['ticket_id']);
    $t_id_esc = htmlspecialchars((string)$row['ticket_id'], ENT_QUOTES, 'UTF-8');
    $hw_label = trim(($row['hardware_category'] ?? '') . ' ' . ($row['device_brand'] ?? '') . ' ' . ($row['device_model'] ?? ''));
?>
<tr>

<td>
<div class="d-flex flex-wrap gap-1">
<a class="btn btn-sm btn-warning" href="ticket_history.php?ticket_id=<?php echo $t_id_enc; ?>">
Chat &amp; History
</a>
<a class="btn btn-sm btn-info text-white" href="../track.php?ticket_id=<?php echo $t_id_enc; ?>" target="_blank" rel="noopener noreferrer">
Track
</a>
<a class="btn btn-sm btn-outline-primary" href="gate_pass.php?ticket_id=<?php echo $t_id_enc; ?>" target="_blank" rel="noopener noreferrer">
Gate Pass
</a>
<?php if ((int)$row['status'] === 0): ?>
<form method="POST" action="ticket_request.php" style="display:inline;" onsubmit="return confirm('Delete this pending ticket?');">
    <input type="hidden" name="csrf_token" value="<?php echo $csrf; ?>">
    <input type="hidden" name="delete_ticket_sno" value="<?php echo (int)$row['sno']; ?>">
    <button type="submit" class="btn btn-sm btn-danger">Delete</button>
</form>
<?php endif; ?>
</div>
</td>

<td><?php echo $i++; ?></td>
<td>
    <strong><?php echo $t_id_esc; ?></strong>
    <?php if (!empty($row['priority']) && $row['priority'] !== 'NORMAL'): ?>
        <br><span class="badge bg-warning-subtle text-warning"><?php echo htmlspecialchars((string)$row['priority'], ENT_QUOTES, 'UTF-8'); ?></span>
    <?php endif; ?>
</td>
<td><?php echo $hw_label !== '' ? htmlspecialchars($hw_label, ENT_QUOTES, 'UTF-8') : '<span class="text-muted">General</span>'; ?></td>
<td><?php echo htmlspecialchars((string)$row['date'], ENT_QUOTES, 'UTF-8'); ?></td>

<td>
<?php 
if(!empty($row['call_type_name'])) {
    echo "<span class='badge mb-1' style='background-color:".htmlspecialchars((string)$row['call_type_color'], ENT_QUOTES, 'UTF-8')."; color:#fff;'><i class='".htmlspecialchars((string)$row['call_type_icon'], ENT_QUOTES, 'UTF-8')." me-1'></i>".htmlspecialchars((string)$row['call_type_name'], ENT_QUOTES, 'UTF-8')."</span><br>";
}

if((int)$row['status'] === 0) 
{
    echo "<span class='badge bg-danger-subtle text-danger'>Pending</span>";
}
else 
{
    echo "<span class='badge bg-success-subtle text-success'>Assigned to: ".htmlspecialchars(trim(($row['fname'] ?? '').' '.($row['lname'] ?? '')), ENT_QUOTES, 'UTF-8')."</span>";
}
?>
</td>

</tr>
<?php } $t_stmt->close(); ?>
</tbody>

</table>

</div>
</div>

</div>
</div>
</div>

<?php include('footer.php'); ?>