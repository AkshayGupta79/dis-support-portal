<?php
/**
 * POST/PUT /api/v1/auth/profile.php
 * Updates authenticated user's profile, optional password, and optional profile_image/payment_qr.
 */
declare(strict_types=1);

require_once __DIR__ . '/../_core/bootstrap.php';

api_require_method(['POST', 'PUT']);
$actor = api_require_auth($con);

$role = $actor['role'];
$uid = $actor['user_id'];
$p = $actor['profile'];

$raw_mobile = api_str('mobile', (string)($p['mobile'] ?? ''));
$mobile = sanitize_and_validate_mobile($raw_mobile);
if (!$mobile) {
    api_error('Valid 10-digit mobile number is required.', 422);
}

$new_password = (string)api_param('password', '');
$hashed_pw = null;
if ($new_password !== '') {
    if (strlen($new_password) < 6) {
        api_error('Password must be at least 6 characters.', 422);
    }
    $hashed_pw = password_hash($new_password, PASSWORD_DEFAULT);
}

$img_dir = api_root_img_dir();
$profile_img = (string)($p['profile_image'] ?? '');
if (!empty($_FILES['profile_image']['name'])) {
    $err = api_validate_upload($_FILES['profile_image'], ['jpg', 'jpeg', 'png', 'webp'], 5242880);
    if ($err !== null) {
        api_error($err, 422);
    }
    $uploaded = validate_and_upload_image($_FILES['profile_image'], $img_dir);
    if (!$uploaded) {
        api_error('Failed to upload profile image.', 500);
    }
    $profile_img = $uploaded;
}

if ($role === 'user') {
    $fname = api_str('fname', (string)$p['fname']);
    $lname = api_str('lname', (string)$p['lname']);
    $address = api_str('address', (string)($p['address'] ?? ''));
    $company_name = api_str('company_name', (string)($p['company_name'] ?? ''));
    $company_address = api_str('company_address', (string)($p['company_address'] ?? ''));
    $other = api_str('other', (string)($p['other'] ?? ''));

    if ($hashed_pw !== null) {
        $stmt = $con->prepare("UPDATE `user` SET fname=?, lname=?, mobile=?, address=?, company_name=?, company_address=?, other=?, profile_image=?, password=? WHERE sno=?");
        $stmt->bind_param('sssssssssi', $fname, $lname, $mobile, $address, $company_name, $company_address, $other, $profile_img, $hashed_pw, $uid);
    } else {
        $stmt = $con->prepare("UPDATE `user` SET fname=?, lname=?, mobile=?, address=?, company_name=?, company_address=?, other=?, profile_image=? WHERE sno=?");
        $stmt->bind_param('ssssssssi', $fname, $lname, $mobile, $address, $company_name, $company_address, $other, $profile_img, $uid);
    }
    $stmt->execute();
    $stmt->close();
} elseif ($role === 'manager') {
    $fname = api_str('fname', (string)$p['fname']);
    $lname = api_str('lname', (string)$p['lname']);
    if ($hashed_pw !== null) {
        $stmt = $con->prepare("UPDATE `manager` SET fname=?, lname=?, mobile=?, profile_image=?, password=? WHERE sno=?");
        $stmt->bind_param('sssssi', $fname, $lname, $mobile, $profile_img, $hashed_pw, $uid);
    } else {
        $stmt = $con->prepare("UPDATE `manager` SET fname=?, lname=?, mobile=?, profile_image=? WHERE sno=?");
        $stmt->bind_param('ssssi', $fname, $lname, $mobile, $profile_img, $uid);
    }
    $stmt->execute();
    $stmt->close();
} else {
    // vendor or admin (both in `admin` table)
    $name = api_str('name', (string)$p['name']);
    $cemail = api_str('company_name', api_str('cemail', (string)($p['cemail'] ?? '')));
    $address = api_str('address', (string)($p['address'] ?? ''));
    $payment_qr = (string)($p['payment_qr'] ?? '');

    if ($role === 'admin' && !empty($_FILES['payment_qr']['name'])) {
        $err = api_validate_upload($_FILES['payment_qr'], ['jpg', 'jpeg', 'png', 'webp'], 5242880);
        if ($err !== null) {
            api_error($err, 422);
        }
        $qr_up = validate_and_upload_image($_FILES['payment_qr'], $img_dir);
        if ($qr_up) {
            $payment_qr = $qr_up;
        }
    }

    if ($hashed_pw !== null) {
        $stmt = $con->prepare("UPDATE `admin` SET name=?, mobile=?, cemail=?, address=?, profile_image=?, payment_qr=?, password=? WHERE sno=?");
        $stmt->bind_param('sssssssi', $name, $mobile, $cemail, $address, $profile_img, $payment_qr, $hashed_pw, $uid);
    } else {
        $stmt = $con->prepare("UPDATE `admin` SET name=?, mobile=?, cemail=?, address=?, profile_image=?, payment_qr=? WHERE sno=?");
        $stmt->bind_param('ssssssi', $name, $mobile, $cemail, $address, $profile_img, $payment_qr, $uid);
    }
    $stmt->execute();
    $stmt->close();
}

api_ok([
    'profile_image_url' => api_img_url($profile_img),
], 'Profile updated successfully.');
