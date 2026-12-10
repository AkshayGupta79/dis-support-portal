<?php include('header.php'); 

// FETCH Managers
$cat = mysqli_query($con,"SELECT * FROM `manager` WHERE status!='0' ORDER BY sno DESC");

// INSERT + UPDATE
if(isset($_POST['save_manager']))
{
    $id = trim($_POST['manager_id']);
    $fname = trim($_POST['fname']);
    $lname = trim($_POST['lname']);
    $email = trim($_POST['email']);
    $raw_mobile = trim($_POST['mobile']);
    $mobile = sanitize_and_validate_mobile($raw_mobile);
    if(!$mobile) {
        die("<script>alert('Invalid mobile number format.');window.location.href='$url_file_name';</script>");
    }
    $password = trim($_POST['password']);
    $can_manage_teams = isset($_POST['can_manage_teams']) ? 1 : 0;

    if($id == '') 
    {
        $hashed_pwd = password_hash($password, PASSWORD_DEFAULT);
        $stmt = $con->prepare("INSERT INTO manager (fname, lname, email, mobile, password, can_manage_teams, status, date) VALUES (?, ?, ?, ?, ?, ?, '1', NOW())");
        $stmt->bind_param("sssssi", $fname, $lname, $email, $mobile, $hashed_pwd, $can_manage_teams);
        $stmt->execute();
        $new_mid = (int)$con->insert_id;
        if ($new_mid > 0 && function_exists('ensure_entity_arn')) {
            $full_name = trim($fname . ' ' . $lname);
            ensure_entity_arn($con, 'manager', $new_mid, ['name' => $full_name]);
        }
    } 
    else 
    {
        if(!empty($password)) {
            $hashed_pwd = password_hash($password, PASSWORD_DEFAULT);
            $stmt = $con->prepare("UPDATE manager SET fname=?, lname=?, email=?, mobile=?, password=?, can_manage_teams=? WHERE sno=?");
            $stmt->bind_param("sssssii", $fname, $lname, $email, $mobile, $hashed_pwd, $can_manage_teams, $id);
        } else {
            $stmt = $con->prepare("UPDATE manager SET fname=?, lname=?, email=?, mobile=?, can_manage_teams=? WHERE sno=?");
            $stmt->bind_param("ssssii", $fname, $lname, $email, $mobile, $can_manage_teams, $id);
        }
        $stmt->execute();
    }

    echo "<script>window.location.href='$url_file_name';</script>";
}

// TOGGLE TEAM ADMIN PRIVILEGE
if(isset($_GET['toggle_team_admin']) && isset($_GET['id']))
{
    $id = intval($_GET['id']);
    $new_st = intval($_GET['toggle_team_admin']);
    $stmt = $con->prepare("UPDATE `manager` SET can_manage_teams=? WHERE sno=?");
    $stmt->bind_param("ii", $new_st, $id);
    $stmt->execute();
    echo "<script>window.location.href='$url_file_name';</script>";
    exit;
}

// BLOCK / UNBLOCK
if(isset($_GET['b_status']))
{
    $id = $_GET['id'];
    $b_status = $_GET['b_status'];
    
    $stmt = $con->prepare("UPDATE `manager` SET status=? WHERE sno=?");
    $stmt->bind_param("si", $b_status, $id);
    $stmt->execute();
    echo "<script>window.location.href='$url_file_name';</script>";
}

// DELETE
if(isset($_GET['did']))
{
    $did = $_GET['did'];
    $stmt = $con->prepare("DELETE FROM `manager` WHERE sno=?");
    $stmt->bind_param("i", $did);
    $stmt->execute();
    echo "<script>window.location.href='$url_file_name';</script>";
}
?>

<div class="main-content">
<div class="page-content">
<div class="container-fluid">

<h4>Manage Managers</h4>

<!-- ADD BUTTON -->
<button class="btn btn-primary mb-3" data-bs-toggle="modal" data-bs-target="#managerModal" onclick="openAddModal()">Add Manager</button>

<div class="card">
<div class="card-body">

<table id="example" class="table table-bordered dt-responsive nowrap table-striped align-middle" style="width:100%">
<thead>
<tr>
<th>Action</th>
<th>S.No</th>
<th>First Name</th>
<th>Last Name</th>
<th>Email</th>
<th>Mobile</th>
<th>Team Admin?</th>
<th>Password</th>
<th>Date</th>
</tr>
</thead>

<tbody>
<?php
$i=1;
while($row=mysqli_fetch_array($cat))
{
$status=$row['status'];
$is_team_admin = ((int)($row['can_manage_teams'] ?? 0) === 1);
?>
<tr>

<td>
<!-- EDIT -->
<a class='btn btn-sm btn-info' href='javascript:void(0);' 
onclick="openEditModal('<?php echo $row['sno']; ?>','<?php echo addslashes($row['fname']); ?>','<?php echo addslashes($row['lname']); ?>','<?php echo addslashes($row['email']); ?>','<?php echo addslashes($row['mobile']); ?>', <?php echo $is_team_admin ? 1 : 0; ?>)">Edit</a>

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
<td><?php echo htmlspecialchars($row['fname'], ENT_QUOTES, 'UTF-8');?></td>
<td><?php echo htmlspecialchars($row['lname'], ENT_QUOTES, 'UTF-8');?></td>
<td><?php echo htmlspecialchars($row['email'], ENT_QUOTES, 'UTF-8');?></td>
<td><?php echo htmlspecialchars($row['mobile'], ENT_QUOTES, 'UTF-8');?></td>
<td style="text-align: center;">
    <?php if($is_team_admin) { ?>
        <a href="<?php echo $url_file_name ?>?toggle_team_admin=0&id=<?php echo $row['sno']; ?>" class="badge bg-danger-subtle text-danger fs-12 px-2 py-1" title="Click to Revoke Team Admin Privilege">
            <i class="ri-shield-user-line me-1"></i>Yes (Admin)
        </a>
    <?php } else { ?>
        <a href="<?php echo $url_file_name ?>?toggle_team_admin=1&id=<?php echo $row['sno']; ?>" class="badge bg-light text-muted border fs-12 px-2 py-1" title="Click to Grant Team Admin Privilege">
            No
        </a>
    <?php } ?>
</td>
<td><?php echo htmlspecialchars($row['password'], ENT_QUOTES, 'UTF-8');?></td>
<td><?php echo htmlspecialchars($row['date'], ENT_QUOTES, 'UTF-8');?></td>

</tr>
<?php } ?>
</tbody>

</table>

</div>
</div>

</div>
</div>
</div>

<!-- MODAL -->
<div class="modal fade" id="managerModal" tabindex="-1">
<div class="modal-dialog">
<form method="POST">
<div class="modal-content">

<div class="modal-header">
<h5 class="modal-title" id="modalTitle">Add Manager</h5>
<button type="button" class="btn-close" data-bs-dismiss="modal"></button>
</div>

<div class="modal-body">

<input type="hidden" name="manager_id" id="manager_id">

<input type="text" name="fname" id="fname" class="form-control mb-2" placeholder="First Name *" required>
<input type="text" name="lname" id="lname" class="form-control mb-2" placeholder="Last Name *" required>
<input type="email" name="email" id="email" class="form-control mb-2" placeholder="Email *" required>
<div class="input-group mb-2">
    <input type="tel" name="mobile" id="mobile" class="form-control" placeholder="Mobile *" data-contact-picker="true" autocomplete="tel" required>
    <button type="button" class="btn btn-primary btn-contact-picker" title="Select from Phone Contacts">
        <i class="ri-contacts-book-2-line me-1"></i> Contacts
    </button>
</div>
<input type="password" name="password" id="password" class="form-control mb-2" placeholder="Password (Optional)">

<div class="form-check form-switch p-2 border rounded bg-light mt-2">
    <input class="form-check-input ms-0 me-2" type="checkbox" name="can_manage_teams" id="modal_can_manage_teams" value="1">
    <label class="form-check-label fw-semibold" for="modal_can_manage_teams">
        Global Team Admin Privilege
        <div class="fs-12 text-muted fw-normal">Allow this manager to create and manage workforce teams</div>
    </label>
</div>

</div>

<div class="modal-footer">
<button type="submit" name="save_manager" class="btn btn-success">Save</button>
</div>

</div>
</form>
</div>
</div>

<!-- JS -->
<script>
function openAddModal()
{
document.getElementById('modalTitle').innerText = "Add Manager";
document.getElementById('manager_id').value = '';
document.getElementById('fname').value = '';
document.getElementById('lname').value = '';
document.getElementById('email').value = '';
document.getElementById('mobile').value = '';
document.getElementById('password').value = '';
document.getElementById('modal_can_manage_teams').checked = false;
}

function openEditModal(id,fname,lname,email,mobile,can_manage_teams)
{
document.getElementById('modalTitle').innerText = "Edit Manager";
document.getElementById('manager_id').value = id;
document.getElementById('fname').value = fname;
document.getElementById('lname').value = lname;
document.getElementById('email').value = email;
document.getElementById('mobile').value = mobile;
document.getElementById('password').value = '';
document.getElementById('modal_can_manage_teams').checked = (parseInt(can_manage_teams) === 1);

var myModal = new bootstrap.Modal(document.getElementById('managerModal'));
myModal.show();
}
</script>

<script src="../assets/js/contact-picker.js"></script>
<?php include('footer.php'); ?>
```
