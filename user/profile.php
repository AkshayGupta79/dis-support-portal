
<?php include('header.php');
require_once __DIR__ . '/../includes/activity_helper.php';
core_ensure_schema($con);

// Fetch user's KYC, Reference & Company Group / shared AMC info
$u_extra_st = $con->prepare("SELECT u.reference_name, u.kyc_doc_type, u.kyc_doc_number, u.kyc_doc_file, u.kyc_status, u.company_group_id, cg.company_name AS cg_name FROM `user` u LEFT JOIN `company_groups` cg ON cg.id = u.company_group_id WHERE u.sno = ? LIMIT 1");
$u_extra_st->bind_param("i", $u_user_id);
$u_extra_st->execute();
$u_extra = $u_extra_st->get_result()->fetch_assoc() ?: [];
$u_extra_st->close();
?>

<?php 
if(isset($_POST['save'])) {
    $fname = trim($_POST['fname']);
    $lname = trim($_POST['lname']);
    $password = trim($_POST['password']);
    $raw_mobile = trim($_POST['mobile']);
    $mobile = sanitize_and_validate_mobile($raw_mobile);
    $address = trim($_POST['address']);

    if (!$mobile) {
        die("<script>alert('Invalid mobile number format. Please enter a valid number.');window.location.href='$url_file_name';</script>");
    }
    $company_name = trim($_POST['company_name'] ?? '');
    $company_address = trim($_POST['company_address'] ?? '');
    $other = trim($_POST['other'] ?? '');
    $reference_name = trim((string)($_POST['reference_name'] ?? ''));
    $kyc_doc_type = in_array($_POST['kyc_doc_type'] ?? '', ['PAN Card', 'Aadhaar'], true) ? $_POST['kyc_doc_type'] : '';
    $kyc_doc_number = trim((string)($_POST['kyc_doc_number'] ?? ''));

    if (!empty($_FILES['kyc_doc_file']['name']) && is_uploaded_file($_FILES['kyc_doc_file']['tmp_name'])) {
        $ext = strtolower(pathinfo($_FILES['kyc_doc_file']['name'], PATHINFO_EXTENSION));
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $mime = $finfo ? finfo_file($finfo, $_FILES['kyc_doc_file']['tmp_name']) : '';
        if ($finfo) finfo_close($finfo);
        if (in_array($ext, ['jpg', 'jpeg', 'png', 'pdf'], true) && in_array($mime, ['image/jpeg', 'image/png', 'application/pdf'], true) && $_FILES['kyc_doc_file']['size'] <= 5242880) {
            $kyc_file = 'kyc_' . date('YmdHis') . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
            move_uploaded_file($_FILES['kyc_doc_file']['tmp_name'], __DIR__ . '/../img/' . $kyc_file);
            $kst = $con->prepare("UPDATE `user` SET kyc_doc_file=?, kyc_status='pending' WHERE sno=?");
            $kst->bind_param("si", $kyc_file, $u_user_id);
            $kst->execute();
            $kst->close();
        }
    }

    // Handle image upload if exists
    if(isset($_FILES['profile_image']) && $_FILES['profile_image']['name'] != '') {
        $upload = validate_and_upload_image($_FILES['profile_image']);
        if(isset($upload['error'])) {
            die("<script>alert('" . $upload['error'] . "');window.location.href='$url_file_name';</script>");
        }
        $new_file_name = $upload['filename'];
        $stmt = $con->prepare("UPDATE `user` SET profile_image=? WHERE `sno` = ?");
        $stmt->bind_param("si", $new_file_name, $u_user_id);
        $stmt->execute();
    }

    // Update other user details (AMC is Admin/Manager controlled — never client-editable)
    if (!empty($password)) {
        $hashed_pwd = password_hash($password, PASSWORD_DEFAULT);
        $stmt = $con->prepare("UPDATE `user` SET address=?, company_name=?, company_address=?, other=?, reference_name=?, kyc_doc_type=?, kyc_doc_number=?, fname=?, lname=?, password=?, mobile=? WHERE `sno` = ?");
        $stmt->bind_param("sssssssssssi", $address, $company_name, $company_address, $other, $reference_name, $kyc_doc_type, $kyc_doc_number, $fname, $lname, $hashed_pwd, $mobile, $u_user_id);
    } else {
        $stmt = $con->prepare("UPDATE `user` SET address=?, company_name=?, company_address=?, other=?, reference_name=?, kyc_doc_type=?, kyc_doc_number=?, fname=?, lname=?, mobile=? WHERE `sno` = ?");
        $stmt->bind_param("ssssssssssi", $address, $company_name, $company_address, $other, $reference_name, $kyc_doc_type, $kyc_doc_number, $fname, $lname, $mobile, $u_user_id);
    }
    $run = $stmt->execute();
    if ($run) {
        log_activity($con, 'User', $u_user_id, 'user_profile_updated', 'user', $u_user_id);
    }

    if($run){
        echo "<script>alert('Profile Updated Successfully');window.location.href='$url_file_name';</script>";
    } else {
        echo "<script>alert('Update Error');</script>";
    }
}
?>

        <!-- ============================================================== -->
        <!-- Start right Content here -->
        <!-- ============================================================== -->
        <div class="main-content">

            <div class="page-content">
                <div class="container-fluid">

                    <div class="row">
                        <div class="col-12">
                            <div class="page-title-box d-sm-flex align-items-center justify-content-between bg-galaxy-transparent">
                                <h4 class="mb-sm-0">Update Profile</h4>

                                <div class="page-title-right">
                                    <ol class="breadcrumb m-0">
                                        <li class="breadcrumb-item"><a href="javascript: void(0);"><?php echo $ttname; ?></a></li>
                                        <li class="breadcrumb-item active">Update Profile</li>
                                    </ol>
                                </div>

                            </div>
                        </div>
                    </div>




                    <div class="row" style="margin-top: 40px;">
                        
                        <form action="" method="POST" enctype="multipart/form-data">
                            <div class="col-xxl-3">
                                <div class="card mt-n5">
                                    <div class="card-body p-4">
                                        <div class="text-center">
                                            <div class="profile-user position-relative d-inline-block mx-auto  mb-4">
                                                <?php if($u_profile_image!='') { ?>
                                                    <img src="../img/<?php echo $u_profile_image; ?>" style='height:120px;' accept="image/jpeg, image/png, image/jpg" class="rounded-circle avatar-xl img-thumbnail user-profile-image material-shadow" alt="user-profile-image">
                                                <?php } else { ?>
                                                <img src="assets/images/users/avatar-1.jpg" class="rounded-circle avatar-xl img-thumbnail user-profile-image material-shadow" alt="user-profile-image">
                                                <?php } ?>
                                                <div class="avatar-xs p-0 rounded-circle profile-photo-edit">
                                                    <input id="profile-img-file-input" type="file" name='profile_image' accept="image/jpeg, image/png, image/jpg" class="profile-img-file-input">
                                                    <label for="profile-img-file-input" class="profile-photo-edit avatar-xs">
                                                        <span class="avatar-title rounded-circle bg-light text-body material-shadow">
                                                            <i class="ri-camera-fill"></i>
                                                        </span>
                                                    </label>
                                                </div>
                                            </div>
                                            <h5 class="fs-16 mb-1"><?php echo $u_fname; ?></h5>
                                            <p class="text-muted mb-0">Main User</p>
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <!--end col-->
                            <div class="col-xxl-9" style="margin-top:80px;">
                                <div class="card mt-xxl-n5">
                                    <div class="card-header">
                                        <ul class="nav nav-tabs-custom rounded card-header-tabs border-bottom-0" role="tablist">
                                            <li class="nav-item">
                                                <a class="nav-link active" data-bs-toggle="tab" href="#personalDetails" role="tab">
                                                    <i class="fas fa-home"></i> Personal Details
                                                </a>
                                            </li>
                                        </ul>
                                    </div>
                                    <div class="card-body p-4">
                                        <div class="tab-content">
                                            <div class="tab-pane active" id="personalDetails" role="tabpanel">
                                                <div class="row">
                                                    <div class="col-lg-6">
                                                        <div class="mb-3">
                                                            <label for="firstnameInput" class="form-label">F.Name <span style="color:red;">*</span></label>
                                                            <input type="text" class="form-control"  placeholder="" required value='<?php echo $u_fname; ?>' name="fname">
                                                        </div>
                                                    </div>
                                                    <div class="col-lg-6">
                                                        <div class="mb-3">
                                                            <label for="firstnameInput" class="form-label">L.Name <span style="color:red;">*</span></label>
                                                            <input type="text" class="form-control"  placeholder="" required value='<?php echo $u_lname; ?>' name="lname">
                                                        </div>
                                                    </div>
                                                     <div class="col-lg-6">
                                                         <div class="mb-3">
                                                             <label for="mobileInput" class="form-label">Mobile*</label>
                                                             <div class="input-group">
                                                                 <input type="tel" class="form-control" id="mobileInput" name="mobile" value="<?php echo h($u_mobile); ?>" required data-contact-picker="true" autocomplete="tel">
                                                                 <button type="button" class="btn btn-primary btn-contact-picker" title="Select from Phone Contacts">
                                                                     <i class="ri-contacts-book-2-line me-1"></i> Contacts
                                                                 </button>
                                                             </div>
                                                         </div>
                                                     </div>
                                                    <div class="col-lg-6">
                                                         <div>
                                                             <label for="newpasswordInput" class="form-label">Password (Optional)</label>
                                                             <input type="password" class="form-control" id="newpasswordInput" name='password' placeholder="Leave blank to keep current">
                                                         </div>
                                                     </div>
                                                    <!-- ADDRESS -->
                                                    <div class="col-lg-6">
                                                        <div>
                                                            <label class="form-label">Address*</label>
                                                            <input type="text"
                                                            class="form-control"
                                                            name="address"
                                                            value="<?php echo $u_address; ?>"
                                                            required
                                                            placeholder="Enter Address">
                                                        </div>
                                                    </div>
                                                    
                                                    <?php if ($u_type === 'company_user') { ?>
                                                    <!-- COMPANY NAME -->
                                                    <div class="col-lg-6">
                                                        <div>
                                                            <label class="form-label">Company Name*</label>
                                                            <input type="text"
                                                            class="form-control"
                                                            name="company_name"
                                                            value="<?php echo $u_company_name; ?>"
                                                            required
                                                            placeholder="Enter Company Name">
                                                        </div>
                                                    </div>
                                                    
                                                    <!-- COMPANY ADDRESS -->
                                                    <div class="col-lg-6">
                                                        <div>
                                                            <label class="form-label">Company Address*</label>
                                                            <input type="text"
                                                            class="form-control"
                                                            name="company_address"
                                                            value="<?php echo $u_company_address; ?>"
                                                            required
                                                            placeholder="Enter Company Address">
                                                        </div>
                                                    </div>
                                                    <?php } else { ?>
                                                    <input type="hidden" name="company_name" value="">
                                                    <input type="hidden" name="company_address" value="">
                                                    <?php } ?>
                                                    
                                                    <!-- AMC (Read-Only, Admin/Manager Controlled) -->
                                                    <div class="col-lg-6">
                                                        <div>
                                                            <label class="form-label">AMC / Service Plan</label>
                                                            <input type="text" class="form-control bg-light" value="<?php echo htmlspecialchars(!empty($u_amc) ? $u_amc : 'Non-AMC', ENT_QUOTES, 'UTF-8'); ?>" readonly>
                                                            <small class="text-muted">Managed by Support / Admin <?php if (!empty($u_extra['cg_name'])) echo '| Company Pool: ' . htmlspecialchars($u_extra['cg_name'], ENT_QUOTES, 'UTF-8'); ?></small>
                                                        </div>
                                                    </div>

                                                    <!-- REFERENCE & KYC VERIFICATION -->
                                                    <div class="col-lg-6">
                                                        <label class="form-label">Reference Name</label>
                                                        <input type="text" class="form-control" name="reference_name" value="<?php echo htmlspecialchars((string)($u_extra['reference_name'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>" placeholder="Reference Name">
                                                    </div>
                                                    <div class="col-lg-4">
                                                        <label class="form-label">KYC Document Type
                                                            <?php $kst = $u_extra['kyc_status'] ?? 'pending'; ?>
                                                            <span class="badge <?php echo $kst === 'verified' ? 'bg-success' : ($kst === 'rejected' ? 'bg-danger' : 'bg-warning text-dark'); ?>"><?php echo strtoupper(htmlspecialchars($kst, ENT_QUOTES, 'UTF-8')); ?></span>
                                                        </label>
                                                        <select name="kyc_doc_type" class="form-select">
                                                            <option value="">-- Select --</option>
                                                            <option value="PAN Card" <?php echo ($u_extra['kyc_doc_type'] ?? '') === 'PAN Card' ? 'selected' : ''; ?>>PAN Card</option>
                                                            <option value="Aadhaar" <?php echo ($u_extra['kyc_doc_type'] ?? '') === 'Aadhaar' ? 'selected' : ''; ?>>Aadhaar</option>
                                                        </select>
                                                    </div>
                                                    <div class="col-lg-4">
                                                        <label class="form-label">KYC ID Number</label>
                                                        <input type="text" class="form-control" name="kyc_doc_number" value="<?php echo htmlspecialchars((string)($u_extra['kyc_doc_number'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>" placeholder="PAN / Aadhaar No.">
                                                    </div>
                                                    <div class="col-lg-4">
                                                        <label class="form-label">Upload KYC (JPG/PNG/PDF)</label>
                                                        <input type="file" class="form-control" name="kyc_doc_file" accept=".jpg,.jpeg,.png,.pdf">
                                                    </div>
                                                    
                                                    <!-- OTHER -->
                                                     <div class="col-lg-6">
                                                         <div>
                                                             <label class="form-label">Other (Optional)</label>
                                                             <input type="text"
                                                             class="form-control"
                                                             name="other"
                                                             value="<?php echo $u_other; ?>"
                                                             placeholder="Enter Other Details">
                                                         </div>
                                                     </div>
                                                    <div class="col-lg-12">
                                                        <div class="hstack gap-2 justify-content-end">
                                                            <button type="submit" name="save" class="btn btn-primary">Update</button>
                                                        </div>
                                                    </div>
                                                    
                                                </div>
                                            </div>
                                           
                                        </div>
                                    </div>
                                </div>
                            </div>
                            <!--end col-->
                        </form>
                    </div>
                    <!--end row-->
                  
                </div>
                <!-- container-fluid -->
            </div>
            <!-- End Page-content -->

            
<script src="../assets/js/contact-picker.js"></script>
<?php include('footer.php'); ?>