<?php include('header.php'); 
require_perm('vendors', 'view');

// FETCH adminS (VENDORS)
$cat = mysqli_query($con,"SELECT * FROM `admin` WHERE sno!='1' AND status!='0' ORDER BY sno DESC");

// INSERT / UPDATE VENDOR
if(isset($_POST['save_admin']))
{
    verify_csrf();
    $vendor_id = isset($_POST['vendor_id']) ? (int)$_POST['vendor_id'] : 0;
    require_perm('vendors', $vendor_id === 0 ? 'create' : 'edit');
    $name = trim($_POST['name']);
    $email = trim($_POST['email']);
    $mobile = trim($_POST['mobile']);
    $password = trim($_POST['password']);
    $company = trim($_POST['company']);
    $address = trim($_POST['address']);

    if ($vendor_id === 0) {
        http_response_code(403);
        die("<script>alert('Vendors can only be created from the Super Admin panel.');window.location.href='vendor.php';</script>");
    } else {
        if ($password !== '') {
            $hashed_pwd = password_hash($password, PASSWORD_DEFAULT);
            $stmt = $con->prepare("UPDATE admin SET name=?, email=?, mobile=?, password=?, cemail=?, address=? WHERE sno=? AND sno!=1");
            $stmt->bind_param("ssssssi", $name, $email, $mobile, $hashed_pwd, $company, $address, $vendor_id);
        } else {
            $stmt = $con->prepare("UPDATE admin SET name=?, email=?, mobile=?, cemail=?, address=? WHERE sno=? AND sno!=1");
            $stmt->bind_param("sssssi", $name, $email, $mobile, $company, $address, $vendor_id);
        }
        $stmt->execute();
        $stmt->close();
    }

    echo "<script>window.location.href='$url_file_name';</script>";
    exit;
}

// DELETE VENDOR (POST + CSRF)
if (isset($_POST['delete_vendor_id'])) {
    verify_csrf();
    require_perm('vendors', 'delete');
    $del_id = (int)$_POST['delete_vendor_id'];
    if ($del_id > 1) {
        $stmt = $con->prepare("DELETE FROM admin WHERE sno=? AND sno!=1");
        $stmt->bind_param("i", $del_id);
        $stmt->execute();
        $stmt->close();
    }
    echo "<script>window.location.href='$url_file_name';</script>";
    exit;
}
?>

<div class="main-content">
<div class="page-content">
<div class="container-fluid">

<h4>Manage Vendor</h4>

<!-- Vendor creation is strictly Admin-only (admin/vendor.php) -->

<div class="card shadow-sm border-0" style="border-radius: 14px;">
<div class="card-body p-4">

<div class="table-responsive" style="overflow-x: auto; width: 100%; -webkit-overflow-scrolling: touch;">
<table id="managerVendorTable" class="table table-bordered align-middle table-nowrap mb-0" style="width:100%">
<thead>
<tr>
<th>Action</th>
<th>S.No</th>
<th>Name</th>
<th>Email</th>
<th>Mobile</th>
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
$safe_row = $row;
unset($safe_row['password']);
?>
<tr>
<td>
    <a class="btn btn-sm btn-soft-primary" href="javascript:void(0);" onclick="openViewModal(<?php echo h(json_encode($safe_row)); ?>)">View</a>
    <?php if (has_perm('vendors', 'edit')) { ?>
        <button type="button" class="btn btn-sm btn-info" onclick="openEditVendorModal(<?php echo h(json_encode($safe_row)); ?>)">Edit</button>
    <?php } ?>
    <?php if (has_perm('vendors', 'delete')) { ?>
        <form method="POST" class="d-inline" onsubmit="return confirm('Delete this vendor?');">
            <?php echo csrf_field(); ?>
            <input type="hidden" name="delete_vendor_id" value="<?php echo (int)$row['sno']; ?>">
            <button type="submit" class="btn btn-sm btn-danger">Delete</button>
        </form>
    <?php } ?>
</td>
<td><?php echo $i++; ?></td>
<td><?php echo htmlspecialchars((string)$row['name'], ENT_QUOTES, 'UTF-8');?></td>
<td><?php echo htmlspecialchars((string)$row['email'], ENT_QUOTES, 'UTF-8');?></td>
<td><?php echo htmlspecialchars((string)$row['mobile'], ENT_QUOTES, 'UTF-8');?></td>
<td><?php echo htmlspecialchars((string)$row['cemail'], ENT_QUOTES, 'UTF-8');?></td>
<td>
    <?php if(!empty($row['address'])) { ?>
        <a href="https://www.google.com/maps/search/?api=1&query=<?php echo urlencode($row['address']); ?>" target="_blank" rel="noopener noreferrer" class="text-primary">
            <?php echo htmlspecialchars($row['address']); ?> <i class="ri-map-pin-line align-middle ms-1"></i>
        </a>
    <?php } else { echo '-'; } ?>
</td>
<td><?php echo htmlspecialchars((string)$row['date'], ENT_QUOTES, 'UTF-8');?></td>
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
<?php echo csrf_field(); ?>
<input type="hidden" name="vendor_id" id="vendor_id" value="0">
<div class="modal-content">

<div class="modal-header">
<h5 class="modal-title" id="modalTitle">Add Vendor</h5>
<button type="button" class="btn-close" data-bs-dismiss="modal"></button>
</div>

<div class="modal-body">
<input type="text" name="name" id="name" class="form-control mb-2" placeholder="Name *" required>
<input type="email" name="email" id="email" class="form-control mb-2" placeholder="Email *" required>
<input type="text" name="mobile" id="mobile" class="form-control mb-2" placeholder="Mobile *" required>
<input type="password" name="password" id="password" class="form-control mb-2" placeholder="Password *">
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
document.getElementById('vendor_id').value = '0';
document.getElementById('name').value = '';
document.getElementById('email').value = '';
document.getElementById('mobile').value = '';
document.getElementById('password').value = '';
document.getElementById('password').required = true;
document.getElementById('company').value = '';
document.getElementById('address').value = '';
}

function openEditVendorModal(v)
{
document.getElementById('modalTitle').innerText = "Edit Vendor";
document.getElementById('vendor_id').value = v.sno;
document.getElementById('name').value = v.name || '';
document.getElementById('email').value = v.email || '';
document.getElementById('mobile').value = v.mobile || '';
document.getElementById('password').value = '';
document.getElementById('password').required = false;
document.getElementById('company').value = v.cemail || '';
document.getElementById('address').value = v.address || '';
new bootstrap.Modal(document.getElementById('adminModal')).show();
}

function openViewModal(vendorData) {
    document.getElementById('vendor_detail_name').innerText = vendorData.name || 'N/A';
    document.getElementById('vendor_detail_email').innerText = vendorData.email || 'N/A';
    document.getElementById('vendor_detail_mobile').innerText = vendorData.mobile || 'N/A';
    document.getElementById('vendor_detail_company').innerText = vendorData.cemail || 'N/A';
    
    var address = vendorData.address || '';
    var addressEl = document.getElementById('vendor_detail_address');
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
    
    document.getElementById('vendor_detail_date').innerText = vendorData.date || 'N/A';
    
    var modalEl = document.getElementById('VendorDetailsModal');
    document.body.appendChild(modalEl); // prevent backdrop/blur issues
    var modal = new bootstrap.Modal(modalEl);
    modal.show();
}
</script>

<!-- VENDOR DETAILS MODAL -->
<div class="modal fade" id="VendorDetailsModal" tabindex="-1">
<div class="modal-dialog">
<div class="modal-content">
    <div class="modal-header">
        <h5 class="modal-title"><i class="ri-user-search-line align-middle me-1"></i> Vendor Details</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
    </div>
    <div class="modal-body p-4">
        <table class="table table-sm table-borderless mb-0">
            <tbody>
                <tr style="border-bottom: 1px solid rgba(226, 232, 240, 0.5);">
                    <td class="fw-semibold text-muted text-uppercase py-2" style="font-size: 11px; width: 35%;">Vendor Name:</td>
                    <td id="vendor_detail_name" class="fw-bold text-dark py-2"></td>
                </tr>
                <tr style="border-bottom: 1px solid rgba(226, 232, 240, 0.5);">
                    <td class="fw-semibold text-muted text-uppercase py-2" style="font-size: 11px;">Email Address:</td>
                    <td id="vendor_detail_email" class="py-2"></td>
                </tr>
                <tr style="border-bottom: 1px solid rgba(226, 232, 240, 0.5);">
                    <td class="fw-semibold text-muted text-uppercase py-2" style="font-size: 11px;">Mobile:</td>
                    <td id="vendor_detail_mobile" class="py-2"></td>
                </tr>
                <tr style="border-bottom: 1px solid rgba(226, 232, 240, 0.5);">
                    <td class="fw-semibold text-muted text-uppercase py-2" style="font-size: 11px;">Company Name:</td>
                    <td id="vendor_detail_company" class="py-2"></td>
                </tr>
                <tr style="border-bottom: 1px solid rgba(226, 232, 240, 0.5);">
                    <td class="fw-semibold text-muted text-uppercase py-2" style="font-size: 11px;">Address:</td>
                    <td class="py-2"><a id="vendor_detail_address" href="#" target="_blank" class="text-primary fw-bold"></a></td>
                </tr>
                <tr>
                    <td class="fw-semibold text-muted text-uppercase py-2" style="font-size: 11px;">Date Added:</td>
                    <td id="vendor_detail_date" class="py-2"></td>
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

<?php include('footer.php'); ?>

<script>
$(document).ready(function() {
    if ($.fn.DataTable) {
        $('#managerVendorTable').DataTable({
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
