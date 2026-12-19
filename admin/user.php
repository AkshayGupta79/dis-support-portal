<?php include('header.php');
require_once __DIR__ . '/../includes/rbac_helper.php';
require_once __DIR__ . '/../includes/activity_helper.php';
core_ensure_schema($con);

// Fetch Company Groups for dropdown
$company_groups = [];
$cg_q = @mysqli_query($con, "SELECT id, company_name, company_address FROM `company_groups` WHERE status = 1 ORDER BY company_name ASC");
if ($cg_q) {
    while ($cg = mysqli_fetch_assoc($cg_q)) {
        $company_groups[] = $cg;
    }
}

// KYC VERIFICATION (Admin-Only)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['kyc_verify_action'])) {
    verify_csrf();
    $k_uid = (int)($_POST['kyc_user_id'] ?? 0);
    $k_act = ($_POST['kyc_verify_action'] ?? '') === 'verified' ? 'verified' : 'rejected';
    $admin_id = (int)($u_user_id ?? 1);
    if ($k_uid > 0) {
        $kst = $con->prepare("UPDATE `user` SET kyc_status = ?, kyc_verified_by = ?, kyc_verified_at = NOW() WHERE sno = ?");
        $kst->bind_param("sii", $k_act, $admin_id, $k_uid);
        $kst->execute();
        $kst->close();
        log_activity($con, 'Admin', $admin_id, 'user_kyc_' . $k_act, 'user', $k_uid, null, ['kyc_status' => $k_act]);
    }
    $redirect_type = $_GET['type'] ?? 'all';
    echo "<script>window.location.href='user.php?type=" . urlencode($redirect_type) . "';</script>";
    exit;
}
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

// INSERT + UPDATE
if(isset($_POST['save_user']))
{
    verify_csrf();
    $id = trim($_POST['user_id']);

    $type = trim($_POST['type']);
    $fname = trim($_POST['fname']);
    $lname = trim($_POST['lname']);
    $email = trim($_POST['email']);
    $raw_mobile = trim($_POST['mobile']);
    $mobile = sanitize_and_validate_mobile($raw_mobile);
    if(!$mobile) {
        die("<script>alert('Invalid mobile number format.');window.location.href='$url_file_name';</script>");
    }
    $password = trim($_POST['password']);

    // NEW FIELDS
    $address = trim($_POST['address']);
    $company_group_id = isset($_POST['company_group_id']) && (int)$_POST['company_group_id'] > 0 ? (int)$_POST['company_group_id'] : null;
    $company_name = trim($_POST['company_name']);
    $company_address = trim($_POST['company_address']);
    $amc = trim($_POST['amc']);
    $other = trim($_POST['other']);
    $reference_name = trim((string)($_POST['reference_name'] ?? ''));
    $kyc_doc_type = trim((string)($_POST['kyc_doc_type'] ?? ''));
    $kyc_doc_number = trim((string)($_POST['kyc_doc_number'] ?? ''));

    // Auto-create / link company_groups for company_user
    if ($type === 'company_user' && $company_group_id === null && $company_name !== '') {
        $cg_chk = $con->prepare("SELECT id FROM `company_groups` WHERE company_name = ? LIMIT 1");
        $cg_chk->bind_param("s", $company_name);
        $cg_chk->execute();
        $cg_row = $cg_chk->get_result()->fetch_assoc();
        $cg_chk->close();
        if ($cg_row) {
            $company_group_id = (int)$cg_row['id'];
        } else {
            $cg_ins = $con->prepare("INSERT INTO `company_groups` (company_name, company_address, status) VALUES (?, ?, 1)");
            $cg_ins->bind_param("ss", $company_name, $company_address);
            $cg_ins->execute();
            $company_group_id = (int)$con->insert_id;
            $cg_ins->close();
        }
    }

    // Secure KYC Upload (extension + finfo_file MIME check; no SVG)
    $kyc_doc_file = null;
    if (!empty($_FILES['kyc_doc_file']['name']) && is_uploaded_file($_FILES['kyc_doc_file']['tmp_name'])) {
        $ext = strtolower(pathinfo($_FILES['kyc_doc_file']['name'], PATHINFO_EXTENSION));
        $allowed_ext = ['jpg', 'jpeg', 'png', 'pdf'];
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $mime = $finfo ? finfo_file($finfo, $_FILES['kyc_doc_file']['tmp_name']) : '';
        if ($finfo) finfo_close($finfo);
        $allowed_mime = ['image/jpeg', 'image/png', 'application/pdf'];
        if (in_array($ext, $allowed_ext, true) && in_array($mime, $allowed_mime, true) && $_FILES['kyc_doc_file']['size'] <= 5242880) {
            $kyc_doc_file = 'kyc_' . date('YmdHis') . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
            move_uploaded_file($_FILES['kyc_doc_file']['tmp_name'], __DIR__ . '/../img/' . $kyc_doc_file);
        } else {
            die("<script>alert('Invalid KYC file. Allowed: JPG, PNG, PDF up to 5MB.');window.location.href='$url_file_name';</script>");
        }
    }

    $admin_id = (int)($u_user_id ?? 1);
    if($id == '')
    {
        $hashed_pwd = password_hash($password, PASSWORD_DEFAULT);
        $stmt = $con->prepare("INSERT INTO user (type, fname, lname, email, mobile, password, address, company_group_id, company_name, company_address, amc, other, reference_name, kyc_doc_type, kyc_doc_number, kyc_doc_file, status, date) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, '1', NOW())");
        $stmt->bind_param("sssssssissssssss", $type, $fname, $lname, $email, $mobile, $hashed_pwd, $address, $company_group_id, $company_name, $company_address, $amc, $other, $reference_name, $kyc_doc_type, $kyc_doc_number, $kyc_doc_file);
        $stmt->execute();
        $new_uid = (int)$con->insert_id;
        $stmt->close();
        if ($new_uid > 0 && function_exists('ensure_entity_arn')) {
            $full_name = trim($fname . ' ' . $lname);
            ensure_entity_arn($con, 'user', $new_uid, ['name' => $full_name]);
        }
        log_activity($con, 'Admin', $admin_id, 'user_created', 'user', $new_uid, null, ['type' => $type, 'email' => $email, 'company_name' => $company_name]);
    }
    else
    {
        $uid_int = (int)$id;
        if ($kyc_doc_file !== null) {
            if(!empty($password)) {
                $hashed_pwd = password_hash($password, PASSWORD_DEFAULT);
                $stmt = $con->prepare("UPDATE user SET type=?, fname=?, lname=?, email=?, mobile=?, address=?, company_group_id=?, company_name=?, company_address=?, amc=?, other=?, reference_name=?, kyc_doc_type=?, kyc_doc_number=?, kyc_doc_file=?, password=? WHERE sno=?");
                $stmt->bind_param("ssssssisssssssssi", $type, $fname, $lname, $email, $mobile, $address, $company_group_id, $company_name, $company_address, $amc, $other, $reference_name, $kyc_doc_type, $kyc_doc_number, $kyc_doc_file, $hashed_pwd, $uid_int);
            } else {
                $stmt = $con->prepare("UPDATE user SET type=?, fname=?, lname=?, email=?, mobile=?, address=?, company_group_id=?, company_name=?, company_address=?, amc=?, other=?, reference_name=?, kyc_doc_type=?, kyc_doc_number=?, kyc_doc_file=? WHERE sno=?");
                $stmt->bind_param("ssssssissssssssi", $type, $fname, $lname, $email, $mobile, $address, $company_group_id, $company_name, $company_address, $amc, $other, $reference_name, $kyc_doc_type, $kyc_doc_number, $kyc_doc_file, $uid_int);
            }
        } else {
            if(!empty($password)) {
                $hashed_pwd = password_hash($password, PASSWORD_DEFAULT);
                $stmt = $con->prepare("UPDATE user SET type=?, fname=?, lname=?, email=?, mobile=?, address=?, company_group_id=?, company_name=?, company_address=?, amc=?, other=?, reference_name=?, kyc_doc_type=?, kyc_doc_number=?, password=? WHERE sno=?");
                $stmt->bind_param("ssssssissssssssi", $type, $fname, $lname, $email, $mobile, $address, $company_group_id, $company_name, $company_address, $amc, $other, $reference_name, $kyc_doc_type, $kyc_doc_number, $hashed_pwd, $uid_int);
            } else {
                $stmt = $con->prepare("UPDATE user SET type=?, fname=?, lname=?, email=?, mobile=?, address=?, company_group_id=?, company_name=?, company_address=?, amc=?, other=?, reference_name=?, kyc_doc_type=?, kyc_doc_number=? WHERE sno=?");
                $stmt->bind_param("ssssssisssssssi", $type, $fname, $lname, $email, $mobile, $address, $company_group_id, $company_name, $company_address, $amc, $other, $reference_name, $kyc_doc_type, $kyc_doc_number, $uid_int);
            }
        }
        $stmt->execute();
        $stmt->close();
        log_activity($con, 'Admin', $admin_id, 'user_updated', 'user', $uid_int, null, ['type' => $type, 'email' => $email]);
    }

    $redirect_url = ($type == 'company_user') ? 'user.php?type=company_user' : 'user.php?type=direct_user';
    echo "<script>window.location.href='$redirect_url';</script>";
    exit;
}

// BLOCK / UNBLOCK
if(isset($_GET['b_status']))
{
    $id = $_GET['id'];
    $b_status = $_GET['b_status'];

    $stmt = $con->prepare("UPDATE `user` SET status=? WHERE sno=?");
    $stmt->bind_param("si", $b_status, $id);
    $stmt->execute();

    $redirect_type = isset($_GET['type']) ? $_GET['type'] : 'all';
    echo "<script>window.location.href='user.php?type=$redirect_type';</script>";
}

// DELETE
if(isset($_GET['did']))
{
    $did = $_GET['did'];

    $stmt = $con->prepare("DELETE FROM `user` WHERE sno=?");
    $stmt->bind_param("i", $did);
    $stmt->execute();

    $redirect_type = isset($_GET['type']) ? $_GET['type'] : 'all';
    echo "<script>window.location.href='user.php?type=$redirect_type';</script>";
}
?>

<div class="main-content">
<div class="page-content">
<div class="container-fluid">

<div class="d-flex align-items-center justify-content-between flex-wrap gap-2 mb-3">
    <h4 class="mb-0"><?php echo $page_title; ?></h4>
    <!-- ADD BUTTON -->
    <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#userModal" onclick="openAddModal()">
        <i class="ri-add-line me-1 align-middle"></i> Add User
    </button>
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
<table id="adminUserTable" class="table table-bordered align-middle table-nowrap mb-0" style="width:100%">

<thead>
<tr>
<th>Action</th>
<th>S.No</th>
<th>Type</th>
<th>First Name</th>
<th>Last Name</th>
<th>Email</th>
<th>Mobile</th>
<th>Password</th>
<th>Address</th>
<?php if ($type_filter != 'direct_user'): ?>
<th>Company Name</th>
<th>Company Address</th>
<th>AMC</th>
<th>Other</th>
<?php endif; ?>
<th>Reference &amp; KYC</th>
<th>Date</th>
</tr>
</thead>

<tbody>

<?php
$i = 1;

while($row = mysqli_fetch_array($cat))
{
    $status = $row['status'];
?>

<tr>

<td>

<!-- EDIT -->
<a class="btn btn-sm btn-info"
href="javascript:void(0);"

onclick="openEditModal(

'<?php echo $row['sno']; ?>',
'<?php echo $row['type']; ?>',
'<?php echo $row['fname']; ?>',
'<?php echo $row['lname']; ?>',
'<?php echo $row['email']; ?>',
'<?php echo $row['mobile']; ?>',
'<?php echo $row['address']; ?>',
'<?php echo $row['company_name']; ?>',
'<?php echo $row['company_address']; ?>',
'<?php echo $row['amc']; ?>',
'<?php echo $row['other']; ?>'

)">

Edit
</a>



<!-- BLOCK / UNBLOCK -->
<?php if($status=='1') { ?>

<a class="btn btn-sm btn-warning"
href="<?php echo $url_file_name ?>?b_status=2&id=<?php echo $row['sno']; ?>">
Block
</a>

<?php } else { ?>

<a class="btn btn-sm btn-success"
href="<?php echo $url_file_name ?>?b_status=1&id=<?php echo $row['sno']; ?>">
Unblock
</a>

<?php } ?>



<!-- DELETE -->
<a class="btn btn-sm btn-danger"
href="<?php echo $url_file_name ?>?did=<?php echo $row['sno']; ?>"
onclick="return confirm('Are you sure?')">

Delete

</a>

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
<td>••••••</td>

<td>
    <?php if(!empty($row['address'])) { ?>
        <a href="https://www.google.com/maps/search/?api=1&query=<?php echo urlencode($row['address']); ?>" target="_blank" rel="noopener noreferrer" class="text-primary">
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

<td>
    <?php if (!empty($row['reference_name'])): ?>
        <div class="fs-11 text-muted">Ref: <?php echo htmlspecialchars($row['reference_name'], ENT_QUOTES, 'UTF-8'); ?></div>
    <?php endif; ?>
    <?php $kst = $row['kyc_status'] ?? 'pending'; ?>
    <span class="badge <?php echo $kst === 'verified' ? 'bg-success' : ($kst === 'rejected' ? 'bg-danger' : 'bg-warning text-dark'); ?>">
        KYC: <?php echo strtoupper(htmlspecialchars($kst, ENT_QUOTES, 'UTF-8')); ?>
    </span>
    <?php if (!empty($row['kyc_doc_type'])): ?>
        <div class="fs-11"><?php echo htmlspecialchars($row['kyc_doc_type'] . ': ' . ($row['kyc_doc_number'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></div>
    <?php endif; ?>
    <?php if (!empty($row['kyc_doc_file'])): ?>
        <a href="../img/<?php echo urlencode($row['kyc_doc_file']); ?>" target="_blank" rel="noopener noreferrer" class="fs-11 text-primary">View Doc</a>
    <?php endif; ?>
    <?php if ($kst !== 'verified'): ?>
        <form method="POST" class="d-inline ms-1">
            <?php echo csrf_field(); ?>
            <input type="hidden" name="kyc_user_id" value="<?php echo (int)$row['sno']; ?>">
            <button type="submit" name="kyc_verify_action" value="verified" class="btn btn-xs btn-success py-0 px-1 fs-11">Verify</button>
        </form>
    <?php endif; ?>
</td>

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

<form method="POST" enctype="multipart/form-data">
<?php echo csrf_field(); ?>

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

<input type="hidden"
name="user_id"
id="user_id">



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
placeholder="Password (Optional)">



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

<option value="AMC">
AMC
</option>

<option value="Yearly AMC">
Yearly AMC
</option>

<option value="Non-AMC">
Non-AMC
</option>

</select>



<!-- OTHER -->
<input type="text"
name="other"
id="other"
class="form-control mb-2"
placeholder="Other (Optional)">

<!-- DIRECT USER REFERENCE & KYC -->
<hr class="my-2">
<div class="fw-semibold fs-12 mb-2 text-primary">Reference &amp; KYC Verification (PAN / Aadhaar)</div>
<input type="text" name="reference_name" id="reference_name" class="form-control mb-2" placeholder="Reference Name (for Direct Users)">
<div class="row g-2 mb-2">
    <div class="col-5">
        <select name="kyc_doc_type" id="kyc_doc_type" class="form-select">
            <option value="">-- KYC Doc --</option>
            <option value="PAN Card">PAN Card</option>
            <option value="Aadhaar">Aadhaar</option>
        </select>
    </div>
    <div class="col-7">
        <input type="text" name="kyc_doc_number" id="kyc_doc_number" class="form-control" placeholder="PAN / Aadhaar Number">
    </div>
</div>
<input type="file" name="kyc_doc_file" class="form-control mb-2" accept=".jpg,.jpeg,.png,.pdf">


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

    var activeType = '<?php echo $type_filter; ?>';
    if (activeType === 'company_user') {
        document.getElementById('type').value = 'company_user';
        if (document.getElementById('type_company')) document.getElementById('type_company').checked = true;
    } else {
        document.getElementById('type').value = 'direct_user';
        if (document.getElementById('type_direct')) document.getElementById('type_direct').checked = true;
    }

    document.getElementById('user_id').value = '';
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

function openEditModal(
id,
type,
fname,
lname,
email,
mobile,
address,
company_name,
company_address,
amc,
other
)
{
    document.getElementById('modalTitle').innerText = "Edit User";

    document.getElementById('user_id').value = id;
    document.getElementById('type').value = type;
    document.getElementById('fname').value = fname;
    document.getElementById('lname').value = lname;
    document.getElementById('email').value = email;
    document.getElementById('mobile').value = mobile;

    document.getElementById('password').value = '';

    // NEW FIELDS
    document.getElementById('address').value = address;
    document.getElementById('company_name').value = company_name;
    document.getElementById('company_address').value = company_address;
    document.getElementById('amc').value = amc;
    document.getElementById('other').value = other;

    toggleCompanyFields();

    var myModal = new bootstrap.Modal(document.getElementById('userModal'));

    myModal.show();
}

</script>



<script src="../assets/js/contact-picker.js"></script>
<?php include('footer.php'); ?>

<script>
$(document).ready(function() {
    if ($.fn.DataTable) {
        $('#adminUserTable').DataTable({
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