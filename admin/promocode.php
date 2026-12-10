<?php include('header.php'); 

// Fetch Data
$cat = mysqli_query($con,"SELECT * FROM `promocode` ORDER BY sno DESC");

// Status Update
if(isset($_GET['status']))
{
    $id = $_GET['id'];
    $status = $_GET['status'];

    $stmt = $con->prepare("UPDATE `promocode` SET status=? WHERE sno=?");
    $stmt->bind_param("si", $status, $id);
    $stmt->execute();
    echo "<script>window.location.href='$url_file_name';</script>";
}

// Delete
if(isset($_GET['did']))
{
    $did = $_GET['did'];
    $stmt = $con->prepare("DELETE FROM `promocode` WHERE sno=?");
    $stmt->bind_param("i", $did);
    $stmt->execute();
    echo "<script>window.location.href='$url_file_name';</script>";
}

// Insert Promocode
if(isset($_POST['add']))
{
    $code = strtoupper(trim($_POST['code']));
    $discount = trim($_POST['discount']);

    $stmt = $con->prepare("INSERT INTO `promocode` (code, discount_amount, status) VALUES (?, ?, '1')");
    $stmt->bind_param("ss", $code, $discount);
    $stmt->execute();

    echo "<script>window.location.href='$url_file_name';</script>";
}
?>

<div class="main-content">
<div class="page-content">
<div class="container-fluid">

<div class="row">
    <div class="col-12">
        <h4 class="mb-3">Manage Promocode</h4>
    </div>
</div>

<!-- Add Button -->
<button class="btn btn-primary mb-3" data-bs-toggle="modal" data-bs-target="#addModal">
    Add Promocode
</button>

<div class="row">
<div class="col-lg-12">
<div class="card">
<div class="card-body">

<table id="example" class="table table-bordered table-striped">
<thead>
<tr>
    <th>Action</th>
    <th>S.No</th>
    <th>Code</th>
    <th>Discount</th>
    <th>Status</th>
</tr>
</thead>

<tbody>
<?php 
$i=1;
while($row=mysqli_fetch_array($cat)) { 
$status=$row['status'];
?>
<tr>
    <td>
        <?php if($status=='1') { ?>
            <a class="btn btn-sm btn-warning" href="?status=0&id=<?php echo $row['sno']; ?>">Deactivate</a>
        <?php } else { ?>
            <a class="btn btn-sm btn-success" href="?status=1&id=<?php echo $row['sno']; ?>">Activate</a>
        <?php } ?>

        <a class="btn btn-sm btn-danger" 
           onclick="return confirm('Are you sure?')" 
           href="?did=<?php echo $row['sno']; ?>">Delete</a>
    </td>

    <td><?php echo $i; ?></td>
    <td><?php echo $row['code']; ?></td>
    <td>₹<?php echo $row['discount_amount']; ?></td>
    <td>
        <?php echo ($status=='1') ? "<span class='text-success'>Active</span>" : "<span class='text-danger'>Inactive</span>"; ?>
    </td>
</tr>
<?php $i++; } ?>
</tbody>

</table>

</div>
</div>
</div>
</div>

</div>
</div>
</div>

<!-- ADD MODAL -->
<div class="modal fade" id="addModal">
  <div class="modal-dialog">
    <form method="POST">
        <div class="modal-content">
            
            <div class="modal-header">
                <h5 class="modal-title">Add Promocode</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>

            <div class="modal-body">
                <label>Promocode</label>
                <input type="text" name="code" class="form-control" required>

                <label class="mt-2">Discount Amount</label>
                <input type="number" name="discount" class="form-control" required>
            </div>

            <div class="modal-footer">
                <button type="submit" name="add" class="btn btn-success">Save</button>
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
            </div>

        </div>
    </form>
  </div>
</div>

<?php include('footer.php'); ?>