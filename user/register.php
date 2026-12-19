<?php
include('config.php');
require_once __DIR__ . '/../includes/activity_helper.php';
core_ensure_schema($con);

if(isset($_POST['register'])) {
    $fname = trim($_POST['fname']);
    $lname = trim($_POST['lname']);
    $email = trim($_POST['email']);
    $raw_mobile = trim($_POST['mobile']);
    $address = trim((string)($_POST['address'] ?? ''));
    $reference_name = trim((string)($_POST['reference_name'] ?? ''));
    $kyc_doc_type = in_array($_POST['kyc_doc_type'] ?? '', ['PAN Card', 'Aadhaar'], true) ? $_POST['kyc_doc_type'] : '';
    $kyc_doc_number = trim((string)($_POST['kyc_doc_number'] ?? ''));
    $mobile = sanitize_and_validate_mobile($raw_mobile);
    $date = date('Y-m-d H:i');

    if(!$mobile) {
        die("<script>alert('Invalid mobile number format. Please enter a valid number.');window.location.href='register.php';</script>");
    }

    // Email validation
    if(!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        die("<script>alert('Invalid email format');window.location.href='register.php';</script>");
    }

    // Check if user already exists
    $stmt = $con->prepare("SELECT * FROM user WHERE email = ?");
    $stmt->bind_param("s", $email);
    $stmt->execute();
    $result = $stmt->get_result();

    if($result->num_rows > 0) {
        echo "<script>alert('Email already registered');window.location.href='register.php';</script>";
        exit;
    }

    // Generate random password
    function generatePassword($length = 8) {
        $chars = 'abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ0123456789!@#$%^&*()';
        $password = '';
        for($i=0; $i<$length; $i++){
            $password .= $chars[rand(0, strlen($chars)-1)];
        }
        return $password;
    }

    $password = generatePassword(10); // 10-character random password

    $kyc_doc_file = null;
    if (!empty($_FILES['kyc_doc_file']['name']) && is_uploaded_file($_FILES['kyc_doc_file']['tmp_name'])) {
        $ext = strtolower(pathinfo($_FILES['kyc_doc_file']['name'], PATHINFO_EXTENSION));
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $mime = $finfo ? finfo_file($finfo, $_FILES['kyc_doc_file']['tmp_name']) : '';
        if ($finfo) finfo_close($finfo);
        if (in_array($ext, ['jpg', 'jpeg', 'png', 'pdf'], true) && in_array($mime, ['image/jpeg', 'image/png', 'application/pdf'], true) && $_FILES['kyc_doc_file']['size'] <= 5242880) {
            $kyc_doc_file = 'kyc_' . date('YmdHis') . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
            move_uploaded_file($_FILES['kyc_doc_file']['tmp_name'], __DIR__ . '/../img/' . $kyc_doc_file);
        } else {
            die("<script>alert('Invalid KYC file. Allowed: JPG, PNG, PDF up to 5MB.');window.location.href='register.php';</script>");
        }
    }

    // Insert new Direct User WITH hashed password + Reference + Location + KYC
    $hashed_pwd = password_hash($password, PASSWORD_DEFAULT);
    $stmt = $con->prepare("INSERT INTO user (type, fname, lname, email, mobile, address, reference_name, kyc_doc_type, kyc_doc_number, kyc_doc_file, password, date, status) VALUES ('direct_user', ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1)");
    $stmt->bind_param("sssssssssss", $fname, $lname, $email, $mobile, $address, $reference_name, $kyc_doc_type, $kyc_doc_number, $kyc_doc_file, $hashed_pwd, $date);

    if($stmt->execute()) {
        $new_user_id = (int)$con->insert_id;
        if ($new_user_id > 0 && function_exists('ensure_entity_arn')) {
            $full_name = trim($fname . ' ' . $lname);
            ensure_entity_arn($con, 'user', $new_user_id, ['name' => $full_name]);
        }
        log_activity($con, 'User', $new_user_id, 'user_registered', 'user', $new_user_id, null, ['email' => $email, 'reference_name' => $reference_name, 'kyc_doc_type' => $kyc_doc_type]);

        // Send HTML email with password
        $subject = "Your Account Details - Alfwa";

        $message = '
        <!DOCTYPE html>
        <html lang="en">
        <head>
        <meta charset="UTF-8">
        <meta name="viewport" content="width=device-width, initial-scale=1.0">
        <title>Account Details</title>
        <style>
            body {
                font-family: "Helvetica Neue", Helvetica, Arial, sans-serif;
                background-color: #f0f2f5;
                color: #333333;
                margin: 0;
                padding: 0;
            }
            .email-wrapper {
                width: 100%;
                padding: 20px 0;
                background-color: #f0f2f5;
            }
            .email-container {
                max-width: 600px;
                margin: 0 auto;
                background-color: #ffffff;
                border-radius: 10px;
                overflow: hidden;
                box-shadow: 0 4px 12px rgba(0,0,0,0.1);
                border-top: 5px solid #0d6efd;
            }
            .email-header {
                text-align: center;
                padding: 30px 20px 10px 20px;
                background-color: #ffffff;
            }
            .email-header img {
                max-height: 80px;
            }
            .email-body {
                padding: 30px 20px;
                line-height: 1.6;
                color: #51545E;
            }
            .email-body h2 {
                color: #0d6efd;
                font-size: 26px;
                margin: 0 0 15px 0;
            }
            .email-body p {
                margin: 10px 0;
                font-size: 16px;
            }
            .credentials {
                background-color: #e7f1ff;
                padding: 20px;
                margin: 20px 0;
                border-radius: 8px;
                text-align: center;
                font-weight: 600;
                font-size: 16px;
                color: #0d6efd;
            }
            .btn {
                display: inline-block;
                background-color: #0d6efd;
                color: #ffffff !important;
                padding: 12px 25px;
                border-radius: 6px;
                text-decoration: none;
                font-weight: bold;
                font-size: 16px;
                margin-top: 15px;
            }
            .footer {
                text-align: center;
                padding: 20px;
                font-size: 13px;
                color: #999999;
            }
            @media screen and (max-width: 620px) {
                .email-body h2 { font-size: 22px; }
                .email-body p, .credentials { font-size: 15px; }
                .btn { font-size: 15px; padding: 10px 20px; }
            }
        </style>
        </head>
        <body>
        <div class="email-wrapper">
            <div class="email-container">
                <div class="email-header">
                    <img src="https://bhartiyacoders.com/WEBSITE/YASH/alfwa/User_ahu2681bxwyfv63/img/logo1.png" alt="WEBNAME Logo">
                </div>
                <div class="email-body">
                    <h2>Welcome to WEBNAME!</h2>
                    <p>Hi ' . htmlspecialchars($fname) . ' ' . htmlspecialchars($lname) . ',</p>
                    <p>Your account has been successfully created. Here are your login details:</p>
                    <div class="credentials">
                        Email: ' . htmlspecialchars($email) . '<br>
                        Password: ' . htmlspecialchars($password) . '
                    </div>
                    <p>For security reasons, please log in and change your password immediately.</p>
                    <p style="text-align:center;">
                        <a href="https://bhartiyacoders.com/WEBSITE/YASH/alfwa/User_ahu2681bxwyfv63/login.php" class="btn">Login Now</a>
                    </p>
                </div>
                <div class="footer">
                    &copy; ' . date('Y') . ' WEBNAME. All rights reserved.
                </div>
            </div>
        </div>
        </body>
        </html>
        ';

        $from = 'info@disjaipur.com';
        $to = $email;
        $header = "From:".$from." \r\n";
        $header .= "MIME-Version: 1.0\r\n";
        $header .= "Content-type: text/html\r\n";
        $mail_status = mail($to, $subject, $message, $header);
        if($mail_status){
            echo "<script>alert('Registration Successful. Password has been sent to your email.');window.location.href='login.php';</script>";
        } else {
            echo "<script>alert('Registration Successful, but email sending failed.');window.location.href='login.php';</script>";
        }

    } else {
        echo "<script>alert('Registration Failed');window.location.href='register.php';</script>";
    }
}
?>

<!doctype html>
<html lang="en">

<head>
    <meta charset="utf-8" />
    <title>WEBNAME | Register</title>
    <meta name="viewport" content="width=device-width, initial-scale=1.0">

    <script src="assets/js/layout.js"></script>
    <link href="assets/css/bootstrap.min.css" rel="stylesheet" type="text/css" />
    <link href="assets/css/icons.min.css" rel="stylesheet" type="text/css" />
    <link href="assets/css/app.min.css" rel="stylesheet" type="text/css" />
    <link href="assets/css/custom.min.css" rel="stylesheet" type="text/css" />
</head>

<body>
<div class="auth-page-wrapper pt-5">
    <div class="auth-one-bg-position auth-one-bg" id="auth-particles">
        <div class="bg-overlay"></div>
        <div class="shape">
            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 1440 120">
                <path d="M 0,36 C 144,53.6 432,123.2 720,124 C 1008,124.8 1296,56.8 1440,40L1440 140L0 140z"></path>
            </svg>
        </div>
    </div>

    <div class="auth-page-content">
        <div class="container">
            <div class="row justify-content-center">
                <div class="col-md-8 col-lg-6 col-xl-5">
                    <div class="card mt-4 card-bg-fill">
                        <div class="card-body p-4">
                            <div class="text-center mt-2">
                                <img src="img/logo.png" style="height: 76px;">
                                <h5 class="text-primary mt-3">Create Account</h5>
                            </div>
                            <div class="p-2 mt-4">
                                <form action="" method="POST" enctype="multipart/form-data">
                                    <div class="mb-3">
                                        <label class="form-label">First Name</label>
                                        <input type="text" name="fname" required class="form-control" placeholder="Enter First Name">
                                    </div>
                                    <div class="mb-3">
                                        <label class="form-label">Last Name</label>
                                        <input type="text" name="lname" required class="form-control" placeholder="Enter Last Name">
                                    </div>
                                    <div class="mb-3">
                                        <label class="form-label">Email</label>
                                        <input type="email" name="email" required class="form-control" placeholder="Enter Email">
                                    </div>
                                     <div class="mb-3">
                                         <label class="form-label">Location / Address</label>
                                         <input type="text" name="address" required class="form-control" placeholder="Enter City / Address">
                                     </div>
                                     <div class="mb-3">
                                         <label class="form-label">Reference Name (Optional)</label>
                                         <input type="text" name="reference_name" class="form-control" placeholder="Referred by...">
                                     </div>
                                     <div class="row g-2 mb-3">
                                         <div class="col-5">
                                             <label class="form-label">KYC ID Type</label>
                                             <select name="kyc_doc_type" class="form-select">
                                                 <option value="">-- Optional --</option>
                                                 <option value="PAN Card">PAN Card</option>
                                                 <option value="Aadhaar">Aadhaar</option>
                                             </select>
                                         </div>
                                         <div class="col-7">
                                             <label class="form-label">ID Number</label>
                                             <input type="text" name="kyc_doc_number" class="form-control" placeholder="PAN / Aadhaar No.">
                                         </div>
                                     </div>
                                     <div class="mb-3">
                                         <label class="form-label">Upload KYC Document (JPG/PNG/PDF)</label>
                                         <input type="file" name="kyc_doc_file" class="form-control" accept=".jpg,.jpeg,.png,.pdf">
                                     </div>
                                     <div class="mb-3">
                                         <label class="form-label">Mobile</label>
                                         <div class="input-group">
                                             <input type="tel" name="mobile" required class="form-control" placeholder="Enter Mobile" data-contact-picker="true" autocomplete="tel">
                                             <button type="button" class="btn btn-primary btn-contact-picker" title="Select from Phone Contacts">
                                                 <i class="ri-contacts-book-2-line me-1"></i> Contacts
                                             </button>
                                         </div>
                                     </div>

                                    <div class="mt-4">
                                        <button class="btn btn-success w-100" type="submit" name="register">Register Now</button>
                                    </div>

                                    <div class="mt-3 text-center">
                                        <p class="text-muted">Already have an account? <a href="login.php" class="text-primary">Login</a></p>
                                    </div>
                                </form>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <footer class="footer mt-5">
            <div class="container text-center">
                <p class="text-muted mb-0">&copy; <script>document.write(new Date().getFullYear())</script> WEBNAME</p>
            </div>
        </footer>
    </div>
</div>

<script src="assets/libs/bootstrap/js/bootstrap.bundle.min.js"></script>
<script src="assets/libs/simplebar/simplebar.min.js"></script>
<script src="assets/libs/node-waves/waves.min.js"></script>
<script src="assets/libs/feather-icons/feather.min.js"></script>
<script src="../assets/js/contact-picker.js"></script>
</body>
</html>