<?php include('header.php'); 

// FETCH adminS
$cat = mysqli_query($con,"SELECT * FROM `admin` WHERE sno!='1' AND status!='0' ORDER BY sno DESC");

// INSERT + UPDATE
if(isset($_POST['save_admin']))
{
    $id = trim($_POST['admin_id']);
    $name = trim($_POST['name']);
    $email = trim($_POST['email']);
    $raw_mobile = trim($_POST['mobile']);
    $mobile = sanitize_and_validate_mobile($raw_mobile);
    if(!$mobile) {
        die("<script>alert('Invalid mobile number format.');window.location.href='$url_file_name';</script>");
    }
    $password = trim($_POST['password']);
    $company = trim($_POST['company']);
    $address = trim($_POST['address']);

    if($id == '') 
    {
        $hashed_pwd = password_hash($password, PASSWORD_DEFAULT);
        $stmt = $con->prepare("INSERT INTO admin (name, email, mobile, password, cemail, address, status, date) VALUES (?, ?, ?, ?, ?, ?, '1', NOW())");
        $stmt->bind_param("ssssss", $name, $email, $mobile, $hashed_pwd, $company, $address);
        $stmt->execute();
        $new_vid = (int)$con->insert_id;
        if ($new_vid > 0 && function_exists('ensure_entity_arn')) {
            ensure_entity_arn($con, 'admin', $new_vid, ['name' => $name, 'status' => 1]);
        }
    } 
    else 
    {
        if(!empty($password)) {
            $hashed_pwd = password_hash($password, PASSWORD_DEFAULT);
            $stmt = $con->prepare("UPDATE admin SET name=?, email=?, mobile=?, password=?, cemail=?, address=? WHERE sno=?");
            $stmt->bind_param("ssssssi", $name, $email, $mobile, $hashed_pwd, $company, $address, $id);
        } else {
            $stmt = $con->prepare("UPDATE admin SET name=?, email=?, mobile=?, cemail=?, address=? WHERE sno=?");
            $stmt->bind_param("sssssi", $name, $email, $mobile, $company, $address, $id);
        }
        $stmt->execute();
    }

    echo "<script>window.location.href='$url_file_name';</script>";
}

// BLOCK / UNBLOCK
if(isset($_GET['b_status']))
{
    $id = $_GET['id'];
    $b_status = $_GET['b_status'];
    
    $stmt = $con->prepare("UPDATE `admin` SET status=? WHERE sno=?");
    $stmt->bind_param("si", $b_status, $id);
    $stmt->execute();
    echo "<script>window.location.href='$url_file_name';</script>";
}

// DELETE
if(isset($_GET['did']))
{
    $did = $_GET['did'];
    $stmt = $con->prepare("DELETE FROM `admin` WHERE sno=?");
    $stmt->bind_param("i", $did);
    $stmt->execute();
    echo "<script>window.location.href='$url_file_name';</script>";
}
?>

<div class="main-content">
<div class="page-content">
<div class="container-fluid">

<div class="d-flex align-items-center justify-content-between flex-wrap gap-2 mb-3">
    <h4 class="mb-0">Manage Vendor</h4>
    <!-- ADD BUTTON -->
    <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#adminModal" onclick="openAddModal()">
        <i class="ri-add-line me-1 align-middle"></i> Add Vendor
    </button>
</div>

<div class="card shadow-sm border-0" style="border-radius: 14px;">
<div class="card-body p-4">

<div class="table-responsive" style="overflow-x: auto; width: 100%; -webkit-overflow-scrolling: touch;">
<table id="adminVendorTable" class="table table-bordered align-middle table-nowrap mb-0" style="width:100%">
<thead>
<tr>
<th>Action</th>
<th>S.No</th>
<th>Name</th>
<th>Email</th>
<th>Mobile</th>
<th>Password</th>
<th>Company Name</th>
<th>Address</th>
<th>Date</th>
</tr>
</thead>

<tbody>
<?php
$i=1;
while($row=mysqli_fetch_array($cat))
{
$status=$row['status'];
?>
<tr>

<td>
<!-- EDIT -->
<a class='btn btn-sm btn-info' href='javascript:void(0);' 
onclick="openEditModal('<?php echo $row['sno']; ?>','<?php echo h($row['name']); ?>','<?php echo h($row['email']); ?>','<?php echo h($row['mobile']); ?>','<?php echo h($row['cemail']); ?>','<?php echo h($row['address']); ?>')">Edit</a>

<!-- BLOCK -->
<?php if($status=='1') { ?>
<a class='btn btn-sm btn-warning' href='<?php echo $url_file_name ?>?b_status=2&id=<?php echo $row['sno']; ?>'>Block</a>
<?php } else { ?>
<a class='btn btn-sm btn-success' href='<?php echo $url_file_name ?>?b_status=1&id=<?php echo $row['sno']; ?>'>Unblock</a>
<?php } ?>

<!-- DELETE -->
<a class='btn btn-sm btn-danger' href='<?php echo $url_file_name ?>?did=<?php echo $row['sno']; ?>'>Delete</a>
</td>

<td><?php echo $i++; ?></td>
<td><?php echo $row['name'];?></td>
<td><?php echo $row['email'];?></td>
<td><?php echo $row['mobile'];?></td>
<td><?php echo $row['password'];?></td>
<td><?php echo $row['cemail'];?></td>
<td>
    <?php if(!empty($row['address'])) { ?>
        <a href="https://www.google.com/maps/search/?api=1&query=<?php echo urlencode($row['address']); ?>" target="_blank" class="text-primary">
            <?php echo htmlspecialchars($row['address']); ?> <i class="ri-map-pin-line align-middle ms-1"></i>
        </a>
    <?php } else { echo '-'; } ?>
</td>
<td><?php echo $row['date'];?></td>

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

<!-- MODAL -->
<div class="modal fade" id="adminModal" tabindex="-1">
<div class="modal-dialog">
<form method="POST">
<div class="modal-content">

<div class="modal-header">
<h5 class="modal-title" id="modalTitle">Add Vendor</h5>
<button type="button" class="btn-close" data-bs-dismiss="modal"></button>
</div>

<div class="modal-body">

<input type="hidden" name="admin_id" id="admin_id">

<input type="text" name="name" id="name" class="form-control mb-2" placeholder="Name *" required>
<input type="email" name="email" id="email" class="form-control mb-2" placeholder="Email *" required>
<div class="input-group mb-2">
    <input type="tel" name="mobile" id="mobile" class="form-control" placeholder="Mobile *" data-contact-picker="true" autocomplete="tel" required>
    <button type="button" class="btn btn-primary btn-contact-picker" title="Select from Phone Contacts">
        <i class="ri-contacts-book-2-line me-1"></i> Contacts
    </button>
</div>
<input type="password" name="password" id="password" class="form-control mb-2" placeholder="Password (Optional)">
<input type="text" name="company" id="company" class="form-control mb-2" placeholder="Company Name (Optional)">
<textarea name="address" id="address" class="form-control mb-2" placeholder="Address *" rows="3" required></textarea>

</div>

<div class="modal-footer">
<button type="submit" name="save_admin" class="btn btn-success">Save</button>
</div>

</div>
</form>
</div>
</div>

<!-- JS -->
<script>
function openAddModal()
{
document.getElementById('modalTitle').innerText = "Add Vendor";
document.getElementById('admin_id').value = '';
document.getElementById('name').value = '';
document.getElementById('email').value = '';
document.getElementById('mobile').value = '';
document.getElementById('password').value = '';
document.getElementById('company').value = '';
document.getElementById('address').value = '';
}

function openEditModal(id,name,email,mobile,company,address)
{
document.getElementById('modalTitle').innerText = "Edit Vendor";
document.getElementById('admin_id').value = id;
document.getElementById('name').value = name;
document.getElementById('email').value = email;
document.getElementById('mobile').value = mobile;
document.getElementById('password').value = '';
document.getElementById('company').value = company || '';
document.getElementById('address').value = address || '';

var myModal = new bootstrap.Modal(document.getElementById('adminModal'));
myModal.show();
}
</script>

<script src="../assets/js/contact-picker.js"></script>
<?php include('footer.php'); ?>

<script>
$(document).ready(function() {
    if ($.fn.DataTable) {
        $('#adminVendorTable').DataTable({
            responsive: false,
            scrollX: true,
            language: {
                searchPlaceholder: "Search vendors...",
                search: ""
            }
        });
    }
});
</script>
