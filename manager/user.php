<?php include('header.php'); 
require_perm('users', 'view');
?>

<?php
// FETCH COUNTS & USERS BASED ON TYPE FILTER
$type_filter = isset($_GET['type']) ? trim($_GET['type']) : 'all';

$total_q = mysqli_query($con, "SELECT COUNT(*) as count FROM `user` WHERE status!='0'");
$total_count = mysqli_fetch_assoc($total_q)['count'];

$direct_q = mysqli_query($con, "SELECT COUNT(*) as count FROM `user` WHERE status!='0' AND type='direct_user'");
$direct_count = mysqli_fetch_assoc($direct_q)['count'];

$company_q = mysqli_query($con, "SELECT COUNT(*) as count FROM `user` WHERE status!='0' AND type='company_user'");
$company_count = mysqli_fetch_assoc($company_q)['count'];

if ($type_filter == 'direct_user') {
    $cat = mysqli_query($con, "SELECT * FROM `user` WHERE status!='0' AND type='direct_user' ORDER BY sno DESC");
    $page_title = "Direct Users";
} elseif ($type_filter == 'company_user') {
    $cat = mysqli_query($con, "SELECT * FROM `user` WHERE status!='0' AND type='company_user' ORDER BY sno DESC");
    $page_title = "Company Users";
} else {
    $cat = mysqli_query($con, "SELECT * FROM `user` WHERE status!='0' ORDER BY sno DESC");
    $page_title = "Manage All Users";
}

// INSERT / UPDATE USER
if(isset($_POST['save_user']))
{
    verify_csrf();
    $edit_uid = isset($_POST['user_sno']) ? (int)$_POST['user_sno'] : 0;
    require_perm('users', $edit_uid === 0 ? 'create' : 'edit');
    $type = trim($_POST['type']);
    $fname = trim($_POST['fname']);
    $lname = trim($_POST['lname']);
    $email = trim($_POST['email']);
    $raw_mobile = trim($_POST['mobile']);
    $mobile = sanitize_and_validate_mobile($raw_mobile);
    if(!$mobile) {
        die("<script>alert('Invalid mobile number format.');window.location.href='user.php';</script>");
    }
    $password = trim($_POST['password']);

    // NEW FIELDS
    $address = trim($_POST['address']);
    $company_name = trim($_POST['company_name']);
    $company_address = trim($_POST['company_address']);
    $amc = trim($_POST['amc']);
    $other = trim($_POST['other']);

    if ($edit_uid === 0) {
        $hashed_pwd = password_hash($password, PASSWORD_DEFAULT);
        $stmt = $con->prepare("INSERT INTO user (type, fname, lname, email, mobile, password, address, company_name, company_address, amc, other, status, date) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, '1', NOW())");
        $stmt->bind_param("sssssssssss", $type, $fname, $lname, $email, $mobile, $hashed_pwd, $address, $company_name, $company_address, $amc, $other);
        $stmt->execute();
        $new_uid = (int)$con->insert_id;
        $stmt->close();
        if ($new_uid > 0 && function_exists('ensure_entity_arn')) {
            $full_name = trim($fname . ' ' . $lname);
            ensure_entity_arn($con, 'user', $new_uid, ['name' => $full_name]);
        }
    } else {
        if ($password !== '') {
            $hashed_pwd = password_hash($password, PASSWORD_DEFAULT);
            $stmt = $con->prepare("UPDATE user SET type=?, fname=?, lname=?, email=?, mobile=?, password=?, address=?, company_name=?, company_address=?, amc=?, other=? WHERE sno=?");
            $stmt->bind_param("sssssssssssi", $type, $fname, $lname, $email, $mobile, $hashed_pwd, $address, $company_name, $company_address, $amc, $other, $edit_uid);
        } else {
            $stmt = $con->prepare("UPDATE user SET type=?, fname=?, lname=?, email=?, mobile=?, address=?, company_name=?, company_address=?, amc=?, other=? WHERE sno=?");
            $stmt->bind_param("ssssssssssi", $type, $fname, $lname, $email, $mobile, $address, $company_name, $company_address, $amc, $other, $edit_uid);
        }
        $stmt->execute();
        $stmt->close();
    }

    $redirect_url = ($type == 'company_user') ? 'user.php?type=company_user' : 'user.php?type=direct_user';
    echo "<script>window.location.href='$redirect_url';</script>";
    exit;
}

// DELETE USER (POST + CSRF)
if (isset($_POST['delete_user_id'])) {
    verify_csrf();
    require_perm('users', 'delete');
    $del_id = (int)$_POST['delete_user_id'];
    if ($del_id > 0) {
        $stmt = $con->prepare("DELETE FROM user WHERE sno=?");
        $stmt->bind_param("i", $del_id);
        $stmt->execute();
        $stmt->close();
    }
    echo "<script>window.location.href='user.php';</script>";
    exit;
}
?>

<div class="main-content">
<div class="page-content">
<div class="container-fluid">

<div class="d-flex align-items-center justify-content-between flex-wrap gap-2 mb-3">
    <h4 class="mb-0"><?php echo $page_title; ?></h4>
    <!-- ADD BUTTON -->
    <?php if (has_perm('users', 'create')) { ?>
    <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#userModal" onclick="openAddModal()">
        <i class="ri-add-line me-1 align-middle"></i> Add User
    </button>
    <?php } ?>
</div>

<!-- NAV TABS FOR USER TYPES -->
<ul class="nav nav-pills nav-custom nav-custom-light mb-3" role="tablist">
    <li class="nav-item">
        <a class="nav-link <?php echo ($type_filter == 'all' || empty($type_filter)) ? 'active' : ''; ?> px-3 py-2 fw-medium" href="user.php?type=all">
            <i class="ri-user-line me-1 align-middle"></i> All Users 
            <span class="badge bg-secondary ms-1"><?php echo $total_count; ?></span>
        </a>
    </li>
    <li class="nav-item">
        <a class="nav-link <?php echo $type_filter == 'direct_user' ? 'active' : ''; ?> px-3 py-2 fw-medium" href="user.php?type=direct_user">
            <i class="ri-user-follow-line me-1 align-middle"></i> Direct Users 
            <span class="badge bg-primary ms-1"><?php echo $direct_count; ?></span>
        </a>
    </li>
    <li class="nav-item">
        <a class="nav-link <?php echo $type_filter == 'company_user' ? 'active' : ''; ?> px-3 py-2 fw-medium" href="user.php?type=company_user">
            <i class="ri-building-line me-1 align-middle"></i> Company Users 
            <span class="badge bg-success ms-1"><?php echo $company_count; ?></span>
        </a>
    </li>
</ul>

<div class="card shadow-sm border-0" style="border-radius: 14px;">
<div class="card-body p-4">

<div class="table-responsive" style="overflow-x: auto; width: 100%; -webkit-overflow-scrolling: touch;">
<table id="managerUserTable" class="table table-bordered align-middle table-nowrap mb-0" style="width:100%">

<thead>
<tr>
<th>Action</th>
<th>S.No</th>
<th>Type</th>
<th>First Name</th>
<th>Last Name</th>
<th>Email</th>
<th>Mobile</th>
<th>Address</th>
<?php if ($type_filter != 'direct_user'): ?>
<th>Company Name</th>
<th>Company Address</th>
<th>AMC</th>
<th>Other</th>
<?php endif; ?>
<th>Date</th>
</tr>
</thead>

<tbody>

<?php
$i = 1;
while($row = mysqli_fetch_array($cat))
{
    $status = $row['status'];
$safe_row = $row;
unset($safe_row['password']);
?>

<tr>
<td>
    <a class="btn btn-sm btn-soft-primary" href="javascript:void(0);" onclick="openViewModal(<?php echo h(json_encode($safe_row)); ?>)">View</a>
    <?php if (has_perm('users', 'edit')) { ?>
        <button type="button" class="btn btn-sm btn-info" onclick="openEditUserModal(<?php echo h(json_encode($safe_row)); ?>)">Edit</button>
    <?php } ?>
    <?php if (has_perm('users', 'delete')) { ?>
        <form method="POST" class="d-inline" onsubmit="return confirm('Delete this user?');">
            <?php echo csrf_field(); ?>
            <input type="hidden" name="delete_user_id" value="<?php echo (int)$row['sno']; ?>">
            <button type="submit" class="btn btn-sm btn-danger">Delete</button>
        </form>
    <?php } ?>
</td>
<td><?php echo $i++; ?></td>
<td>
<?php if ($row['type'] == 'direct_user'): ?>
    <span class="badge bg-primary-subtle text-primary px-2 py-1 fs-11">Direct User</span>
<?php else: ?>
    <span class="badge bg-success-subtle text-success px-2 py-1 fs-11">Company User</span>
<?php endif; ?>
</td>
<td><?php echo htmlspecialchars($row['fname']); ?></td>
<td><?php echo htmlspecialchars($row['lname']); ?></td>
<td><?php echo htmlspecialchars($row['email']); ?></td>
<td><?php echo htmlspecialchars($row['mobile']); ?></td>
<td>
    <?php if(!empty($row['address'])) { ?>
        <a href="https://www.google.com/maps/search/?api=1&query=<?php echo urlencode($row['address']); ?>" target="_blank" class="text-primary">
            <?php echo htmlspecialchars($row['address']); ?> <i class="ri-map-pin-line align-middle ms-1"></i>
        </a>
    <?php } else { echo '-'; } ?>
</td>
<?php if ($type_filter != 'direct_user'): ?>
<td><?php echo htmlspecialchars($row['company_name'] ?: '-'); ?></td>
<td>
    <?php if(!empty($row['company_address'])) { ?>
        <a href="https://www.google.com/maps/search/?api=1&query=<?php echo urlencode($row['company_address']); ?>" target="_blank" class="text-primary">
            <?php echo htmlspecialchars($row['company_address']); ?> <i class="ri-map-pin-line align-middle ms-1"></i>
        </a>
    <?php } else { echo '-'; } ?>
</td>
<td><?php echo htmlspecialchars($row['amc'] ?: '-'); ?></td>
<td><?php echo htmlspecialchars($row['other'] ?: '-'); ?></td>
<?php endif; ?>
<td><?php echo $row['date']; ?></td>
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

<!-- USER MODAL -->
<div class="modal fade" id="userModal" tabindex="-1">
<div class="modal-dialog">
<form method="POST">
<div class="modal-content">

<div class="modal-header">
<h5 class="modal-title" id="modalTitle">
Add User
</h5>
<button type="button"
class="btn-close"
data-bs-dismiss="modal">
</button>
</div>

<div class="modal-body">
<?php echo csrf_field(); ?>
<input type="hidden" name="user_sno" id="user_sno" value="0">

<!-- USER TYPE HIDDEN INPUT & TOGGLE BUTTON GROUP -->
<input type="hidden" name="type" id="type" value="direct_user">
<div class="btn-group w-100 mb-3" role="group" aria-label="User Type Group">
    <input type="radio" class="btn-check" name="user_type_toggle" id="type_direct" value="direct_user" autocomplete="off" checked>
    <label class="btn btn-outline-primary" for="type_direct">Direct User</label>

    <input type="radio" class="btn-check" name="user_type_toggle" id="type_company" value="company_user" autocomplete="off">
    <label class="btn btn-outline-primary" for="type_company">Company User</label>
</div>

<!-- FIRST NAME -->
<input type="text"
name="fname"
id="fname"
class="form-control mb-2"
placeholder="First Name *"
required>

<!-- LAST NAME -->
<input type="text"
name="lname"
id="lname"
class="form-control mb-2"
placeholder="Last Name *"
required>

<!-- EMAIL -->
<input type="email"
name="email"
id="email"
class="form-control mb-2"
placeholder="Email *"
required>

<!-- MOBILE -->
<div class="input-group mb-2">
    <input type="tel" name="mobile" id="mobile" class="form-control" placeholder="Mobile *" data-contact-picker="true" autocomplete="tel" required>
    <button type="button" class="btn btn-primary btn-contact-picker" title="Select from Phone Contacts">
        <i class="ri-contacts-book-2-line me-1"></i> Contacts
    </button>
</div>

<!-- PASSWORD -->
<input type="password"
name="password"
id="password"
class="form-control mb-2"
placeholder="Password *"
required>

<!-- ADDRESS -->
<input type="text"
name="address"
id="address"
class="form-control mb-2"
placeholder="Address *"
required>

<!-- COMPANY FIELDS CONTAINER -->
<div id="company_fields_container">
    <!-- COMPANY NAME -->
    <input type="text"
    name="company_name"
    id="company_name"
    class="form-control mb-2"
    placeholder="Company Name *">

    <!-- COMPANY ADDRESS -->
    <input type="text"
    name="company_address"
    id="company_address"
    class="form-control mb-2"
    placeholder="Company Address *">
</div>

<!-- AMC -->
<select name="amc"
id="amc"
class="form-control mb-2"
required>
<option value="">Select AMC Type *</option>
<option value="AMC">AMC</option>
<option value="Yearly AMC">Yearly AMC</option>
<option value="Non-AMC">Non-AMC</option>
</select>

<!-- OTHER -->
<input type="text"
name="other"
id="other"
class="form-control mb-2"
placeholder="Other (Optional)">

</div>

<div class="modal-footer">
<button type="submit"
name="save_user"
class="btn btn-success">
Save
</button>
</div>

</div>
</form>
</div>
</div>

<!-- JS -->
<script>
function toggleCompanyFields() {
    var userType = document.getElementById('type').value || 'direct_user';
    document.getElementById('type').value = userType;

    // Synchronize radio buttons checked state
    if (userType === 'company_user') {
        document.getElementById('type_company').checked = true;
    } else {
        document.getElementById('type_direct').checked = true;
    }

    var container = document.getElementById('company_fields_container');
    var companyName = document.getElementById('company_name');
    var companyAddress = document.getElementById('company_address');

    if (userType === 'company_user') {
        container.style.display = 'block';
        companyName.setAttribute('required', 'required');
        companyAddress.setAttribute('required', 'required');
    } else {
        container.style.display = 'none';
        companyName.removeAttribute('required');
        companyAddress.removeAttribute('required');
        // Clear value when hidden
        companyName.value = '';
        companyAddress.value = '';
    }
}

// Hook toggleCompanyFields to type change event
document.addEventListener('DOMContentLoaded', function() {
    var typeDirect = document.getElementById('type_direct');
    var typeCompany = document.getElementById('type_company');

    if (typeDirect) {
        typeDirect.addEventListener('change', function() {
            if (this.checked) {
                document.getElementById('type').value = 'direct_user';
                toggleCompanyFields();
            }
        });
    }
    if (typeCompany) {
        typeCompany.addEventListener('change', function() {
            if (this.checked) {
                document.getElementById('type').value = 'company_user';
                toggleCompanyFields();
            }
        });
    }
});

function openAddModal()
{
    document.getElementById('modalTitle').innerText = "Add User";
    document.getElementById('user_sno').value = '0';
    document.getElementById('password').required = true;

    var activeType = '<?php echo htmlspecialchars($type_filter, ENT_QUOTES, 'UTF-8'); ?>';
    if (activeType === 'company_user') {
        document.getElementById('type').value = 'company_user';
    } else {
        document.getElementById('type').value = 'direct_user';
    }

    document.getElementById('fname').value = '';
    document.getElementById('lname').value = '';
    document.getElementById('email').value = '';
    document.getElementById('mobile').value = '';
    document.getElementById('password').value = '';

    // NEW FIELDS
    document.getElementById('address').value = '';
    document.getElementById('company_name').value = '';
    document.getElementById('company_address').value = '';
    document.getElementById('amc').value = '';
    document.getElementById('other').value = '';

    toggleCompanyFields();
}

function openEditUserModal(u)
{
    document.getElementById('modalTitle').innerText = "Edit User";
    document.getElementById('user_sno').value = u.sno;
    document.getElementById('type').value = u.type || 'direct_user';
    toggleCompanyFields();
    document.getElementById('fname').value = u.fname || '';
    document.getElementById('lname').value = u.lname || '';
    document.getElementById('email').value = u.email || '';
    document.getElementById('mobile').value = u.mobile || '';
    document.getElementById('password').value = '';
    document.getElementById('password').required = false;
    document.getElementById('address').value = u.address || '';
    document.getElementById('company_name').value = u.company_name || '';
    document.getElementById('company_address').value = u.company_address || '';
    document.getElementById('amc').value = u.amc || '';
    document.getElementById('other').value = u.other || '';
    new bootstrap.Modal(document.getElementById('userModal')).show();
}

function openViewModal(userData) {
    document.getElementById('user_detail_type').innerText = userData.type === 'direct_user' ? 'Direct User' : 'Company User';
    document.getElementById('user_detail_fname').innerText = userData.fname || 'N/A';
    document.getElementById('user_detail_lname').innerText = userData.lname || 'N/A';
    document.getElementById('user_detail_email').innerText = userData.email || 'N/A';
    document.getElementById('user_detail_mobile').innerText = userData.mobile || 'N/A';
    
    var address = userData.address || '';
    var addressEl = document.getElementById('user_detail_address');
    if (address) {
        addressEl.innerText = address + ' ';
        addressEl.href = 'https://www.google.com/maps/search/?api=1&query=' + encodeURIComponent(address);
        addressEl.innerHTML += '<i class="ri-map-pin-line align-middle ms-1"></i>';
        addressEl.style.pointerEvents = 'auto';
    } else {
        addressEl.innerText = 'N/A';
        addressEl.removeAttribute('href');
        addressEl.style.pointerEvents = 'none';
    }
    
    var compNameRow = document.getElementById('user_detail_company_name_row');
    var compAddrRow = document.getElementById('user_detail_company_address_row');
    
    if (userData.type === 'company_user') {
        compNameRow.style.display = 'table-row';
        compAddrRow.style.display = 'table-row';
        document.getElementById('user_detail_company_name').innerText = userData.company_name || 'N/A';
        
        var compAddress = userData.company_address || '';
        var compAddressEl = document.getElementById('user_detail_company_address');
        if (compAddress) {
            compAddressEl.innerText = compAddress + ' ';
            compAddressEl.href = 'https://www.google.com/maps/search/?api=1&query=' + encodeURIComponent(compAddress);
            compAddressEl.innerHTML += '<i class="ri-map-pin-line align-middle ms-1"></i>';
            compAddressEl.style.pointerEvents = 'auto';
        } else {
            compAddressEl.innerText = 'N/A';
            compAddressEl.removeAttribute('href');
            compAddressEl.style.pointerEvents = 'none';
        }
    } else {
        compNameRow.style.display = 'none';
        compAddrRow.style.display = 'none';
    }
    
    document.getElementById('user_detail_amc').innerText = userData.amc || 'N/A';
    document.getElementById('user_detail_other').innerText = userData.other || 'N/A';
    document.getElementById('user_detail_date').innerText = userData.date || 'N/A';
    
    var modalEl = document.getElementById('UserDetailsModal');
    document.body.appendChild(modalEl); // prevent backdrop/blur issues
    var modal = new bootstrap.Modal(modalEl);
    modal.show();
}
</script>

<!-- USER DETAILS MODAL -->
<div class="modal fade" id="UserDetailsModal" tabindex="-1">
<div class="modal-dialog">
<div class="modal-content">
    <div class="modal-header">
        <h5 class="modal-title"><i class="ri-user-search-line align-middle me-1"></i> User Details</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
    </div>
    <div class="modal-body p-4">
        <table class="table table-sm table-borderless mb-0">
            <tbody>
                <tr style="border-bottom: 1px solid rgba(226, 232, 240, 0.5);">
                    <td class="fw-semibold text-muted text-uppercase py-2" style="font-size: 11px; width: 35%;">User Type:</td>
                    <td id="user_detail_type" class="fw-bold text-dark py-2"></td>
                </tr>
                <tr style="border-bottom: 1px solid rgba(226, 232, 240, 0.5);">
                    <td class="fw-semibold text-muted text-uppercase py-2" style="font-size: 11px;">First Name:</td>
                    <td id="user_detail_fname" class="py-2"></td>
                </tr>
                <tr style="border-bottom: 1px solid rgba(226, 232, 240, 0.5);">
                    <td class="fw-semibold text-muted text-uppercase py-2" style="font-size: 11px;">Last Name:</td>
                    <td id="user_detail_lname" class="py-2"></td>
                </tr>
                <tr style="border-bottom: 1px solid rgba(226, 232, 240, 0.5);">
                    <td class="fw-semibold text-muted text-uppercase py-2" style="font-size: 11px;">Email Address:</td>
                    <td id="user_detail_email" class="py-2"></td>
                </tr>
                <tr style="border-bottom: 1px solid rgba(226, 232, 240, 0.5);">
                    <td class="fw-semibold text-muted text-uppercase py-2" style="font-size: 11px;">Mobile:</td>
                    <td id="user_detail_mobile" class="py-2"></td>
                </tr>
                <tr style="border-bottom: 1px solid rgba(226, 232, 240, 0.5);">
                    <td class="fw-semibold text-muted text-uppercase py-2" style="font-size: 11px;">Address:</td>
                    <td class="py-2"><a id="user_detail_address" href="#" target="_blank" class="text-primary fw-bold"></a></td>
                </tr>
                <tr style="border-bottom: 1px solid rgba(226, 232, 240, 0.5);" id="user_detail_company_name_row">
                    <td class="fw-semibold text-muted text-uppercase py-2" style="font-size: 11px;">Company Name:</td>
                    <td id="user_detail_company_name" class="py-2"></td>
                </tr>
                <tr style="border-bottom: 1px solid rgba(226, 232, 240, 0.5);" id="user_detail_company_address_row">
                    <td class="fw-semibold text-muted text-uppercase py-2" style="font-size: 11px;">Company Address:</td>
                    <td class="py-2"><a id="user_detail_company_address" href="#" target="_blank" class="text-primary fw-bold"></a></td>
                </tr>
                <tr style="border-bottom: 1px solid rgba(226, 232, 240, 0.5);">
                    <td class="fw-semibold text-muted text-uppercase py-2" style="font-size: 11px;">AMC:</td>
                    <td id="user_detail_amc" class="py-2"></td>
                </tr>
                <tr style="border-bottom: 1px solid rgba(226, 232, 240, 0.5);">
                    <td class="fw-semibold text-muted text-uppercase py-2" style="font-size: 11px;">Other:</td>
                    <td id="user_detail_other" class="py-2"></td>
                </tr>
                <tr>
                    <td class="fw-semibold text-muted text-uppercase py-2" style="font-size: 11px;">Date Added:</td>
                    <td id="user_detail_date" class="py-2"></td>
                </tr>
            </tbody>
        </table>
    </div>
    <div class="modal-footer">
        <button type="button" class="btn btn-light" data-bs-dismiss="modal">Close</button>
    </div>
</div>
</div>
</div>

<script src="../assets/js/contact-picker.js"></script>
<?php include('footer.php'); ?>

<script>
$(document).ready(function() {
    if ($.fn.DataTable) {
        $('#managerUserTable').DataTable({
            responsive: false,
            scrollX: true,
            language: {
                searchPlaceholder: "Search users...",
                search: ""
            }
        });
    }
});
</script>
