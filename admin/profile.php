
<?php include('header.php'); ?> 

<?php 
    if(isset($_POST['save']))
    {
        $name = trim($_POST['name']);
        $password = trim($_POST['password']);
        $mobile = trim($_POST['mobile']);
        $email ="";
        $address ="";
        $linkedin ="";
        $fb ="";
        $insta ="";
        $twitter ="";
        $pp ="";
        $toc ="";
        
        if(!empty($_FILES['profile_image']['name']))
        {
            $upload = validate_and_upload_image($_FILES['profile_image']);
            if(isset($upload['error'])) {
                die("<script>alert('" . $upload['error'] . "');window.location.href='$url_file_name';</script>");
            }
            $profile_image1 = $upload['filename'];
            $stmt = $con->prepare("UPDATE `admin` SET profile_image=? WHERE `sno` = ?");
            $stmt->bind_param("si", $profile_image1, $u_user_id);
            $stmt->execute();
        }
        if(!empty($_FILES['payment_qr']['name']))
        {
            $upload = validate_and_upload_image($_FILES['payment_qr']);
            if(isset($upload['error'])) {
                die("<script>alert('" . $upload['error'] . "');window.location.href='$url_file_name';</script>");
            }
            $payment_qr1 = $upload['filename'];
            $stmt = $con->prepare("UPDATE `admin` SET payment_qr=? WHERE `sno` = ?");
            $stmt->bind_param("si", $payment_qr1, $u_user_id);
            $stmt->execute();
        }
        
        if (!empty($password)) {
            $hashed_pwd = password_hash($password, PASSWORD_DEFAULT);
            $stmt = $con->prepare("UPDATE `admin` SET name=?, password=?, mobile=?, cemail=?, address=?, pp=?, toc=?, twitter=?, insta=?, fb=?, linkedin=? WHERE `sno` = ?");
            $stmt->bind_param("sssssssssssi", $name, $hashed_pwd, $mobile, $email, $address, $pp, $toc, $twitter, $insta, $fb, $linkedin, $u_user_id);
        } else {
            $stmt = $con->prepare("UPDATE `admin` SET name=?, mobile=?, cemail=?, address=?, pp=?, toc=?, twitter=?, insta=?, fb=?, linkedin=? WHERE `sno` = ?");
            $stmt->bind_param("ssssssssssi", $name, $mobile, $email, $address, $pp, $toc, $twitter, $insta, $fb, $linkedin, $u_user_id);
        }
        $run = $stmt->execute();
        
        if($run)
        {
            echo ("<script LANGUAGE='JavaScript'>
            window.alert('Profile Updated');
            window.location.href='$url_file_name';
            </script>");
        }
        else 
        {
            echo '<script>alert("Welcome Error")</script>';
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
                                            <h5 class="fs-16 mb-1"><?php echo $u_name; ?></h5>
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
                                                            <label for="firstnameInput" class="form-label">Name <span style="color:red;">*</span></label>
                                                            <input type="text" class="form-control"  placeholder="" required value='<?php echo $u_name; ?>' name="name">
                                                        </div>
                                                    </div>
                                                    <div class="col-lg-3">
                                                        <div>
                                                            <label for="newpasswordInput" class="form-label">Mobile*</label>
                                                            <input type="" class="form-control" id="newpasswordInput" name='mobile' value='<?php echo $u_mobile; ?>' required >
                                                        </div>
                                                    </div>
                                                    
                                                    <div class="col-lg-3">
                                                         <div>
                                                             <label for="newpasswordInput" class="form-label">Password (Optional)</label>
                                                             <input type="password" class="form-control" id="newpasswordInput" name='password' placeholder="Leave blank to keep current">
                                                         </div>
                                                     </div>
                                                     <div class="col-lg-12">
                                                         <div>
                                                             <label for="newpasswordInput" class="form-label">Upload Payment QR Code (Optional)</label>
                                                             <input type="file" class="form-control" id="newpasswordInput" name='payment_qr'>
                                                             <img src="../img/<?php echo $u_payment_qr; ?>" style='height:120px;'>
                                                         </div>
                                                     </div>
                                                    <!-- 
                                                    <div class="col-lg-6">
                                                        <div>
                                                            <label for="newpasswordInput" class="form-label">Email*</label>
                                                            <input type="" class="form-control" id="newpasswordInput" name='email' value='<?php echo $u_cemail; ?>' required>
                                                        </div>
                                                    </div>
                                                    <div class="col-lg-12">
                                                        <div>
                                                            <label for="newpasswordInput" class="form-label">Address*</label>
                                                            <input type="" class="form-control" id="newpasswordInput" name='address' value='<?php echo $u_address; ?>' required>
                                                        </div>
                                                    </div>
                                                    
                                                    <div class="col-lg-12">
                                                        <div>
                                                            <label for="newpasswordInput" class="form-label">Instagram*</label>
                                                            <input type="" class="form-control" id="newpasswordInput" name='insta' value='<?php echo $u_insta; ?>'>
                                                        </div>
                                                    </div>
                                                    
                                                    <div class="col-lg-12">
                                                        <div>
                                                            <label for="newpasswordInput" class="form-label">Facebook*</label>
                                                            <input type="" class="form-control" id="newpasswordInput" name='fb' value='<?php echo $u_fb; ?>'>
                                                        </div>
                                                    </div>
                                                    
                                                    <div class="col-lg-12">
                                                        <div>
                                                            <label for="newpasswordInput" class="form-label">Linkedin*</label>
                                                            <input type="" class="form-control" id="newpasswordInput" name='linkedin' value='<?php echo $u_linkedin; ?>'>
                                                        </div>
                                                    </div> 
                                                    
                                                    <div class="col-lg-12">
                                                        <div>
                                                            <label for="newpasswordInput" class="form-label">Twitter*</label>
                                                            <input type="" class="form-control" id="newpasswordInput" name='twitter' value='<?php echo $u_twitter; ?>'>
                                                        </div>
                                                    </div>

                                                    <div class="col-sm-12" style="margin-top: 10px;">
                                                        <div class="form-group">
                                                            <label for="usr">Enter Privacy Policy :</label>
                                                            <textarea type="text" id='long_des' required name="pp" class="form-control"><?php echo $u_pp; ?></textarea>
                                                        </div>
                                                    </div>
                                                    <div class="col-sm-12" style="margin-top: 10px;">
                                                        <div class="form-group">
                                                            <label for="usr">Enter Term Of Condition :</label>
                                                            <textarea type="text" id='long_desc' required name="toc" class="form-control"><?php echo $u_toc; ?></textarea>
                                                        </div>
                                                    </div>-->
                                                    
                                                    <div class="col-lg-12">
                                                        <div class="hstack gap-2 justify-content-end">
                                                            <button type="submit" name="save" class="btn btn-primary">Update</button>
                                                        </div>
                                                    </div>
                                                    <!--end col-->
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

            
<?php include('footer.php'); ?>