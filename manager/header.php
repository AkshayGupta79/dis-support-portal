
<?php 
// Determine protocol (http or https)
$protocol = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? 'https://' : 'http://';
// Get the host
$host = $_SERVER['HTTP_HOST'];
// Get the current script path
$script_path = $_SERVER['SCRIPT_NAME'];
// Get the query string, if any
$query_string = $_SERVER['QUERY_STRING'];
// Combine them to get the full URL
$full_url = $protocol . $host . $script_path;
// Append query string, if present
if (!empty($query_string)) {
    $full_url .= '?' . $query_string;
}
if(strpos($full_url, '%3Cscript%3E') !== false) 
{
	// echo ("<script LANGUAGE='JavaScript'>
	// 	window.location.href='index.php';
	// 	</script>");
}

ob_start();
include('config.php');
require_once __DIR__ . '/../includes/rbac_helper.php';

if(isset($_SESSION['Manaits_ecom_b']))
{
    $useremail = $_SESSION['Manaits_ecom_b'];
    $stmt = $con->prepare("SELECT * FROM `manager` WHERE email = ? LIMIT 1");
    $stmt->bind_param("s", $useremail);
    $stmt->execute();
    $result = $stmt->get_result();
    if($juw = $result->fetch_assoc())
    {
      $u_user_id=(int)$juw['sno'];
      $u_fname = $juw['fname'];
      $u_lname = $juw['lname'];
      $u_name = $juw['fname'] . ' ' . $juw['lname'];
      $u_password = $juw['password'];
      $u_profile_image = $juw['profile_image'];
      $u_mobile = $juw['mobile'];
      $u_can_manage_teams = (int)($juw['can_manage_teams'] ?? 0);
      $u_perm_version = (int)($juw['perm_version'] ?? 1);
      $_SESSION['Manaits_perm_version'] = $u_perm_version;

      // 3-Layer RBAC Resolution: (Direct Roles OR Team Roles OR Legacy Flags) + Inline Allow/Deny Overrides
      // Hard-lock admin-only modules ('roles', 'managers') so managers can never be granted privilege-admin access
      $rbac_bundle    = resolve_manager_permissions($con, $u_user_id, $u_can_manage_teams);
      $rbac_effective = $rbac_bundle['effective'];
      $rbac_effective['roles'] = ['view' => 0, 'create' => 0, 'edit' => 0, 'delete' => 0];
      $rbac_effective['managers'] = ['view' => 0, 'create' => 0, 'edit' => 0, 'delete' => 0];
      $rbac_base      = $rbac_bundle['base'];
      $rbac_inline    = $rbac_bundle['inline'];

      // Legacy $my_permissions compatibility map
      $my_permissions = [
          'can_diagnose'           => (int)($rbac_effective['diagnosis']['create'] || $rbac_effective['diagnosis']['edit']),
          'can_assign_tickets'     => (int)($rbac_effective['tickets']['edit']),
          'can_manage_vendors'     => (int)($rbac_effective['vendors']['view'] || $rbac_effective['vendors']['edit']),
          'can_approve_quotations' => (int)($rbac_effective['vendor_problems']['edit']),
          'can_manage_teams'       => (int)($rbac_effective['teams']['edit'] || $rbac_effective['teams']['create']),
          'can_view_reports'       => (int)($rbac_effective['reports']['view']),
          'can_create_tickets'     => (int)($rbac_effective['tickets']['create']),
      ];
    }
    else
    {
      unset($_SESSION['Manaits_ecom_b']);
      if (!headers_sent()) {
          header("Location: login.php");
      } else {
          echo "<script>window.location.href='login.php';</script>";
      }
      exit;
    }
    $stmt->close();
    
    $But = mysqli_query($con, "SELECT * FROM `admin` WHERE sno = '1'");
    if($But && $nuw = mysqli_fetch_array($But))
    {
      $a_user_id=$nuw['sno'];
      $a_payment_qr = $nuw['payment_qr'];
    }
}
else
{
    if (!headers_sent()) {
        header("Location: login.php");
    } else {
        echo "<script>window.location.href='login.php';</script>";
    }
    exit;
}
$protocol = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? 'https' : 'http';
$host = $_SERVER['HTTP_HOST']; // Get the host (e.g., localhost or example.com)
$request_uri = $_SERVER['REQUEST_URI']; // Get the path and query string
$complete_url = $protocol . '://' . $host . $request_uri;
$parsed_url = parse_url($complete_url);
$url_file_name = basename($parsed_url['path']);

date_default_timezone_set("Asia/Calcutta");
$datetime= date('d-m-Y-H-i');
$udate= date('YmdHis');
$date= date('d-m-Y');
$y=date('Y');
$m= date('m');

$ttname='domain-name';
$user_type='Manager';

// Handle mark all read
if (isset($_GET['mark_all_read'])) {
    mysqli_query($con, "UPDATE notifications SET is_read='1' WHERE user_type='$user_type' AND user_id='$u_user_id'");
    $clean_url = strtok($full_url, '?');
    if (!empty($query_string)) {
        parse_str($query_string, $q_params);
        unset($q_params['mark_all_read']);
        if (!empty($q_params)) {
            $clean_url .= '?' . http_build_query($q_params);
        }
    }
    echo "<script>window.location.href='$clean_url';</script>";
    exit;
}

// Auto-read notifications for this ticket on page view
if (isset($_GET['ticket_id'])) {
    $tid = mysqli_real_escape_string($con, $_GET['ticket_id']);
    mysqli_query($con, "UPDATE notifications SET is_read='1' WHERE user_type='$user_type' AND user_id='$u_user_id' AND link LIKE '%ticket_id=$tid%'");
}
if ($url_file_name == 'ticket_request.php') {
    mysqli_query($con, "UPDATE notifications SET is_read='1' WHERE user_type='$user_type' AND user_id='$u_user_id' AND link='ticket_request.php'");
}
?>
<!doctype html>
<html lang="en" data-layout="vertical" data-topbar="light" data-sidebar="dark" data-sidebar-size="lg" data-sidebar-image="none" data-preloader="disable" data-theme="default" data-theme-colors="default">

<head>
    <script>
        (function () {
            var theme = sessionStorage.getItem("data-bs-theme") || localStorage.getItem("data-bs-theme") || "light";
            document.documentElement.setAttribute("data-bs-theme", theme);
        })();

        document.addEventListener("DOMContentLoaded", function() {
            var buttons = document.querySelectorAll(".light-dark-mode");
            buttons.forEach(function(btn) {
                btn.addEventListener("click", function() {
                    setTimeout(function() {
                        var currentTheme = document.documentElement.getAttribute("data-bs-theme") || "light";
                        sessionStorage.setItem("data-bs-theme", currentTheme);
                        localStorage.setItem("data-bs-theme", currentTheme);
                    }, 50);
                });
            });
        });
    </script>
    <meta charset="utf-8" />
    <title><?php echo $ttname; ?> |Dashboard</title>
    <link rel="icon" type="image/png" href="../img/logo.png">
    <link rel="apple-touch-icon" href="../img/logo.png">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta content="<?php echo $ttname; ?> |Dashboard" name="<?php echo $ttname; ?>" />
    <meta content="<?php echo $ttname; ?>" name="<?php echo $ttname; ?>" />
    <!--datatable css-->
    <link rel="stylesheet" href="https://cdn.datatables.net/1.11.5/css/dataTables.bootstrap5.min.css" />
    <!--datatable responsive css-->
    <link rel="stylesheet" href="https://cdn.datatables.net/responsive/2.2.9/css/responsive.bootstrap.min.css" />

    <link rel="stylesheet" href="https://cdn.datatables.net/buttons/2.2.2/css/buttons.dataTables.min.css">

    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/all.min.css" integrity="sha512-Evv84Mr4kqVGRNSgIGL/F/aIDqQb7xQ2vcrdIwxfjThSH8CSR7PBEakCr51Ck+w+/U6swU2Im1vVX0SVk9ABhg==" crossorigin="anonymous" referrerpolicy="no-referrer" />
    <!-- Layout config Js -->
    <script src="assets/js/layout.js"></script>
    <!-- Bootstrap Css -->
    <link href="assets/css/bootstrap.min.css" rel="stylesheet" type="text/css" />
    <!-- Icons Css -->
    <link href="assets/css/icons.min.css" rel="stylesheet" type="text/css" />
    <!-- App Css-->
    <link href="assets/css/app.min.css" rel="stylesheet" type="text/css" />
    <!-- custom Css-->
    <link href="assets/css/custom.min.css?v=<?php echo time(); ?>" rel="stylesheet" type="text/css" />

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Outfit:wght@100..900&display=swap" rel="stylesheet">

    <script src="ckeditor/ckeditor.js" ></script>
    <style>
    .h1, .h2, .h3, .h4, .h5, .h6, .p , h1, h2, h3, h4, h5, h6 , p{font-family: 'Outfit', sans-serif !important;}
    </style>
</head>

<body style="font-family: 'Outfit', sans-serif !important;">
    <!-- Begin page -->
    <div id="layout-wrapper">
        <header id="page-topbar">
            <div class="layout-width">
                <div class="navbar-header">
                    <div class="d-flex">
                        <!-- LOGO -->
                        <div class="navbar-brand-box horizontal-logo">
                            <a href="index.php" class="logo logo-dark">
                                <span class="logo-sm">
                                    <img src="logo.png" alt="" height="22">
                                </span>
                                <span class="logo-lg">
                                    <img src="logo.png" alt="" height="17">
                                </span>
                            </a>
                            <a href="index.php" class="logo logo-light">
                                <span class="logo-sm">
                                    <img src="logo.png" alt="" height="22">
                                </span>
                                <span class="logo-lg">
                                    <img src="logo.png" alt="" height="17">
                                </span>
                            </a>
                        </div>
                        <button type="button" class="btn btn-sm px-3 fs-16 header-item vertical-menu-btn topnav-hamburger material-shadow-none" id="topnav-hamburger-icon">
                            <span class="hamburger-icon">
                                <span></span>
                                <span></span>
                                <span></span>
                            </span>
                        </button>
                    </div>

                    <!-- Center Logged-In Manager Identifier -->
                    <div class="d-flex align-items-center justify-content-center mx-auto px-2">
                        <span class="badge bg-primary-subtle text-primary border border-primary border-opacity-25 px-3 py-2 rounded-pill fs-13 fw-semibold text-truncate" style="max-width: 260px;" title="Logged in as <?php echo htmlspecialchars($u_name, ENT_QUOTES, 'UTF-8'); ?>">
                            <i class="ri-user-star-line me-1 align-middle"></i>
                            <span class="d-none d-sm-inline">Manager: </span><?php echo htmlspecialchars($u_name, ENT_QUOTES, 'UTF-8'); ?>
                        </span>
                    </div>

                    <div class="d-flex align-items-center">
                        <div class="ms-1 header-item d-sm-flex">
                            <button type="button" class="btn btn-icon btn-topbar material-shadow-none btn-ghost-secondary rounded-circle" data-toggle="fullscreen">
                                <i class='bx bx-fullscreen fs-22'></i>
                            </button>
                        </div>
                        <div class="ms-1 header-item  d-sm-flex">
                            <button type="button" class="btn btn-icon btn-topbar material-shadow-none btn-ghost-secondary rounded-circle light-dark-mode">
                                <i class='bx bx-moon fs-22'></i>
                            </button>
                        </div>
                        <!-- NOTIFICATIONS DROPDOWN -->
                        <?php
                        $unread_q = mysqli_query($con, "SELECT COUNT(*) AS unread_count FROM notifications WHERE user_type='$user_type' AND user_id='$u_user_id' AND is_read='0'");
                        $unread_row = mysqli_fetch_assoc($unread_q);
                        $unread_count = $unread_row['unread_count'];

                        $notif_res = mysqli_query($con, "
                            SELECT * FROM notifications 
                            WHERE user_type='$user_type' AND user_id='$u_user_id'
                            ORDER BY sno DESC LIMIT 10
                        ");
                        ?>
                        <div class="dropdown topbar-head-dropdown ms-1 header-item" id="notificationDropdown">
                            <button type="button" class="btn btn-icon btn-topbar material-shadow-none btn-ghost-secondary rounded-circle" 
                                    id="page-header-notifications-dropdown" data-bs-toggle="dropdown" aria-haspopup="true" aria-expanded="false">
                                <i class='bx bx-bell fs-22 align-middle'></i>
                                <span class="position-absolute topbar-badge fs-10 translate-middle badge rounded-pill bg-danger" style="<?php echo $unread_count > 0 ? '' : 'display: none;'; ?>"><?php echo $unread_count > 99 ? '99+' : $unread_count; ?></span>
                            </button>
                            <div class="dropdown-menu dropdown-menu-lg dropdown-menu-end p-0" aria-labelledby="page-header-notifications-dropdown" style="width: 360px;">
                                <!-- Header -->
                                <div class="p-3 border-bottom d-flex justify-content-between align-items-center" style="background: linear-gradient(135deg,#4f46e5,#7c3aed); border-radius: 8px 8px 0 0;">
                                    <div class="d-flex align-items-center gap-2">
                                        <i class="ri-notification-3-fill text-white fs-18"></i>
                                        <h6 class="m-0 fs-14 fw-semibold text-white">Notifications</h6>
                                        <span id="topbar-notifications-new-count" class="badge bg-white text-primary fs-10" style="<?php echo $unread_count > 0 ? '' : 'display: none;'; ?>"><?php echo $unread_count; ?> new</span>
                                    </div>
                                    <a id="topbar-notifications-mark-read" href="?mark_all_read=1" class="text-white-50 fs-11 text-decoration-none" style="opacity:.85; <?php echo $unread_count > 0 ? '' : 'display: none;'; ?>">Mark all read</a>
                                </div>
                                <!-- Body -->
                                <div id="topbar-notifications-list" style="max-height: 320px; overflow-y: auto;">
                                    <?php if (mysqli_num_rows($notif_res) > 0) { 
                                        while ($notif = mysqli_fetch_array($notif_res)) {
                                            $notif_bg = $notif['is_read'] == 0 ? 'bg-soft-primary' : '';
                                            $ntitle = strtolower($notif['title']);
                                            if (strpos($ntitle,'assign') !== false) $nicon = 'ri-user-received-2-line';
                                            elseif (strpos($ntitle,'message') !== false || strpos($ntitle,'chat') !== false) $nicon = 'ri-message-3-line';
                                            elseif (strpos($ntitle,'closed') !== false || strpos($ntitle,'close') !== false) $nicon = 'ri-checkbox-circle-line';
                                            elseif (strpos($ntitle,'problem') !== false || strpos($ntitle,'vendor') !== false) $nicon = 'ri-alert-line';
                                            elseif (strpos($ntitle,'new ticket') !== false || strpos($ntitle,'registered') !== false) $nicon = 'ri-ticket-2-line';
                                            elseif (strpos($ntitle,'remark') !== false) $nicon = 'ri-file-text-line';
                                            else $nicon = 'ri-notification-3-line';
                                            $is_unread = $notif['is_read'] == 0;
                                    ?>
                                    <a href="read_notification.php?id=<?php echo $notif['sno']; ?>&redirect=<?php echo urlencode($notif['link']); ?>" class="dropdown-item py-2 px-3 border-bottom d-flex align-items-start gap-3 <?php echo $notif_bg; ?>" style="white-space: normal; <?php echo $is_unread ? 'background:#f0f0ff;' : ''; ?>">
                                        <div class="flex-shrink-0 mt-1">
                                            <span class="avatar-title rounded-circle fs-15 <?php echo $is_unread ? 'bg-primary text-white' : 'bg-light text-primary'; ?>" style="width: 34px; height: 34px; display: flex; align-items: center; justify-content: center;">
                                                <i class="<?php echo $nicon; ?>"></i>
                                            </span>
                                        </div>
                                        <div class="flex-grow-1">
                                            <div class="d-flex justify-content-between align-items-center mb-1">
                                                <h6 class="mb-0 fs-13 <?php echo $is_unread ? 'fw-bold text-primary' : 'fw-semibold text-dark'; ?>"><?php echo htmlspecialchars($notif['title']); ?></h6>
                                                <?php if ($is_unread) { ?><span class="badge bg-danger rounded-pill" style="width:8px;height:8px;padding:0;"></span><?php } ?>
                                            </div>
                                            <p class="mb-1 fs-12 text-muted" style="line-height:1.4;"><?php echo htmlspecialchars($notif['message']); ?></p>
                                            <small class="fs-10 text-muted"><i class="ri-time-line me-1"></i><?php echo date('h:i A, M d', strtotime($notif['date_time'])); ?></small>
                                        </div>
                                    </a>
                                    <?php } } else { ?>
                                        <div class="text-center py-5">
                                            <i class="ri-notification-off-line fs-36 text-muted mb-2 d-block"></i>
                                            <p class="text-muted fs-13 mb-0">You're all caught up!</p>
                                            <small class="text-muted fs-11">No new notifications</small>
                                        </div>
                                    <?php } ?>
                                </div>
                                <!-- Footer -->
                                <div class="p-2 border-top d-flex justify-content-between align-items-center px-3" style="background:#f8f9fa;border-radius:0 0 8px 8px;">
                                    <a href="notifications.php" class="btn btn-sm btn-link text-primary p-0 fs-12 text-decoration-none fw-semibold" style="font-family: 'Outfit', sans-serif !important;"><i class="ri-eye-line me-1"></i>View All</a>
                                    <div id="topbar-notifications-footer-actions">
                                        <?php if ($unread_count > 0) { ?>
                                        <a href="?mark_all_read=1" class="btn btn-sm btn-soft-primary fs-11 py-1" style="font-family: 'Outfit', sans-serif !important;"><i class="ri-check-double-line me-1"></i>Mark all read</a>
                                        <?php } else { ?>
                                        <span class="text-muted fs-11" style="font-family: 'Outfit', sans-serif !important;"><i class="ri-checkbox-circle-line me-1 text-success"></i>All read</span>
                                        <?php } ?>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="dropdown ms-sm-3 header-item topbar-user">
                            <button type="button" class="btn material-shadow-none" id="page-header-user-dropdown" data-bs-toggle="dropdown" aria-haspopup="true" aria-expanded="false">
                                <span class="d-flex align-items-center">
                                    <?php if($u_profile_image!='') { ?>
                                        <img src="../img/<?php echo $u_profile_image; ?>" class="rounded-circle header-profile-user" >
                                    <?php } else { ?>
                                    <img class="rounded-circle header-profile-user" src="assets/images/users/avatar-1.jpg" alt="Header Avatar">
                                    <?php } ?>
                                    <span class="text-start ms-xl-2">
                                        <span class="d-none d-xl-inline-block ms-1 fw-medium user-name-text"><?php echo $u_fname; ?></span>
                                    </span>
                                </span>
                            </button>
                            <div class="dropdown-menu dropdown-menu-end">
                                <!-- item-->
                                <h6 class="dropdown-header">Welcome <?php echo $u_fname; ?>!</h6>
                                <a class="dropdown-item" href="profile.php"><i class="mdi mdi-account-circle text-muted fs-16 align-middle me-1"></i> <span class="align-middle">Edit Profile</span></a>
                                <div class="dropdown-divider"></div>
                                <a class="dropdown-item" href="logout.php"><i class="mdi mdi-logout text-muted fs-16 align-middle me-1"></i> <span class="align-middle" data-key="t-logout">Logout</span></a>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </header>

        <!-- ========== App Menu ========== -->
        <div class="app-menu navbar-menu">
            <!-- LOGO -->
            <div class="navbar-brand-box">
                <!-- Dark Logo-->
                <a href="index.php" class="logo logo-dark">
                    <span class="logo-sm">
                        <img src="img/logo.png" alt="" height="22">
                    </span>
                    <span class="logo-lg">
                        <img src="img/logo.png" alt="" height="17">
                    </span>
                </a>
                <!-- Light Logo-->
                <a href="index.php" class="logo logo-light" style="margin-top: 15px;">
                    <span class="logo-sm">
                        <img src="img/logo.png" alt="" height="22" style="height: 75px;">
                    </span>
                    <span class="logo-lg">
                        <img src="img/logo.png" alt="" height="17" style="height: 75px;">
                    </span>
                </a>
                <button type="button" class="btn btn-sm p-0 fs-20 header-item float-end btn-vertical-sm-hover" id="vertical-hover">
                    <i class="ri-record-circle-line"></i>
                </button>
            </div>
    
            <div class="dropdown sidebar-user m-1 rounded">
                <button type="button" class="btn material-shadow-none" id="page-header-user-dropdown" data-bs-toggle="dropdown" aria-haspopup="true" aria-expanded="false">
                    <span class="d-flex align-items-center gap-2">
                        <?php if($u_profile_image!='') { ?>
                            <img src="../img/<?php echo $u_profile_image; ?>" class="rounded-circle header-profile-user" >
                        <?php } else { ?>
                        <img class="rounded header-profile-user" src="assets/images/users/avatar-1.jpg" alt="Header Avatar">
                        <?php } ?>
                        <span class="text-start">
                            <span class="d-block fw-medium sidebar-user-name-text"><?php echo $u_fname; ?></span>
                            <span class="d-block fs-14 sidebar-user-name-sub-text"><i class="ri ri-circle-fill fs-10 text-success align-baseline"></i> <span class="align-middle">Online</span></span>
                        </span>
                    </span>
                </button>
                <div class="dropdown-menu dropdown-menu-end">
                    <!-- item-->
                    <h6 class="dropdown-header">Welcome <?php echo $u_fname; ?>!</h6>
                    <a class="dropdown-item" href="profile.php"><i class="mdi mdi-account-circle text-muted fs-16 align-middle me-1"></i> <span class="align-middle">Profile</span></a>
                    <div class="dropdown-divider"></div>
                    <a class="dropdown-item" href="logout.php"><i class="mdi mdi-logout text-muted fs-16 align-middle me-1"></i> <span class="align-middle" data-key="t-logout">Logout</span></a>
                </div>
            </div>
            <div id="scrollbar">
                <div class="container-fluid">
                    <div id="two-column-menu">
                    </div>
                    <ul class="navbar-nav" id="navbar-nav">
                        <li class="menu-title"><span data-key="t-menu">Menu</span></li>
                        
                        <li class="nav-item">
                            <a class="nav-link menu-link" href="index.php">
                                <i class="ri-dashboard-2-line"></i> <span data-key="t-dashboards" style="font-family: 'Outfit', sans-serif !important;">Dashboards</span>
                            </a>
                        </li> <!-- end Dashboard Menu -->

                        <?php if (has_perm('users', 'view')) { ?>
                        <li class="nav-item">
                            <a class="nav-link menu-link" href="#sidebarManageUsers" data-bs-toggle="collapse" role="button" aria-expanded="false" aria-controls="sidebarManageUsers">
                                <i class="ri-team-line"></i> <span data-key="t-users" style="font-family: 'Outfit', sans-serif !important;"> Manage Users</span>
                            </a>
                            <div class="collapse menu-dropdown" id="sidebarManageUsers">
                                <ul class="nav nav-sm flex-column">
                                    <li class="nav-item">
                                        <a href="user.php?type=all" class="nav-link" style="font-family: 'Outfit', sans-serif !important;">All Users</a>
                                    </li>
                                    <li class="nav-item">
                                        <a href="user.php?type=direct_user" class="nav-link" style="font-family: 'Outfit', sans-serif !important;">Direct Users</a>
                                    </li>
                                    <li class="nav-item">
                                        <a href="user.php?type=company_user" class="nav-link" style="font-family: 'Outfit', sans-serif !important;">Company Users</a>
                                    </li>
                                </ul>
                            </div>
                        </li>
                        <?php } ?>

                        <?php if (has_perm('teams', 'view') || has_perm('team_members', 'view')) { ?>
                        <li class="nav-item">
                            <a class="nav-link menu-link" href="team.php">
                                <i class="ri-group-line"></i> <span style="font-family: 'Outfit', sans-serif !important;">Teams &amp; Groups</span>
                            </a>
                        </li>
                        <?php } ?>

                        <?php if (has_perm('vendors', 'view')) { ?>
                        <li class="nav-item">
                            <a class="nav-link menu-link" href="vendor.php">
                                <i class="ri-store-3-line"></i> <span data-key="t-dashboards" style="font-family: 'Outfit', sans-serif !important;">Manage Vendor</span>
                            </a>
                        </li>
                        <?php } ?>

                        <?php if (has_perm('vendor_problems', 'view')) { ?>
                        <li class="nav-item">
                            <a class="nav-link menu-link" href="#sidebarVendorProb" data-bs-toggle="collapse" role="button" aria-expanded="false" aria-controls="sidebarVendorProb">
                                <i class="ri-tools-line"></i> <span style="font-family: 'Outfit', sans-serif !important;">Vendor Problems</span>
                            </a>
                            <div class="collapse menu-dropdown" id="sidebarVendorProb">
                                <ul class="nav nav-sm flex-column">
                                    <li class="nav-item"><a href="vendor_problem_request.php" class="nav-link">Problem Requests</a></li>
                                    <li class="nav-item"><a href="vendor_problem.php" class="nav-link">Problem History</a></li>
                                </ul>
                            </div>
                        </li>
                        <?php } ?>

                        <?php if (has_perm('products', 'view')) { ?>
                        <li class="nav-item">
                            <a class="nav-link menu-link" href="product.php">
                                <i class="ri-store-2-line"></i> <span data-key="t-products" style="font-family: 'Outfit', sans-serif !important;">Manage Products</span>
                            </a>
                        </li>
                        <?php } ?>

                        <?php if (has_perm('tickets', 'view') || has_perm('tickets', 'create')) { ?>
                        <li class="nav-item">
                            <a class="nav-link menu-link" href="#sidebarAuthGENZ" data-bs-toggle="collapse" role="button" aria-expanded="false" aria-controls="sidebarAuthGENZ">
                                <i class="ri-ticket-2-line"></i> <span data-key="t-authentication" style="font-family: 'Outfit', sans-serif !important;"> Manage Tickets</span>
                            </a>
                            <div class="collapse menu-dropdown" id="sidebarAuthGENZ">
                                <ul class="nav nav-sm flex-column">
                                    <?php if (has_perm('tickets', 'create')) { ?>
                                    <li class="nav-item">
                                         <a href="ticket_add.php" class="nav-link" style="font-family: 'Outfit', sans-serif !important;">Tickets Add</a>
                                    </li>
                                    <?php } ?>
                                    <?php if (has_perm('tickets', 'view')) { ?>
                                    <li class="nav-item">
                                        <a href="ticket_request.php?type=my" class="nav-link" style="font-family: 'Outfit', sans-serif !important;">Personal Tickets</a>
                                    </li>
                                    <li class="nav-item">
                                        <a href="ticket_request.php" class="nav-link" style="font-family: 'Outfit', sans-serif !important;">Tickets Request</a>
                                    </li>
                                    <li class="nav-item">
                                        <a href="ticket.php" class="nav-link" style="font-family: 'Outfit', sans-serif !important;">Tickets Complete</a>
                                    </li>
                                    <li class="nav-item">
                                        <a href="ticket_logs.php" class="nav-link" style="font-family: 'Outfit', sans-serif !important;">Ticket Logs</a>
                                    </li>
                                    <?php } ?>
                                </ul>
                            </div>
                        </li>
                        <?php } ?>

                        <?php if (has_perm('call_types', 'view')) { ?>
                        <li class="nav-item">
                            <a class="nav-link menu-link" href="call_type.php">
                                <i class="ri-git-branch-line"></i> <span style="font-family: 'Outfit', sans-serif !important;">Call Types Workflow</span>
                            </a>
                        </li>
                        <?php } ?>

                        <?php if (has_perm('promocodes', 'view')) { ?>
                        <li class="nav-item">
                            <a class="nav-link menu-link" href="promocode.php">
                                <i class="ri-coupon-3-line"></i> <span style="font-family: 'Outfit', sans-serif !important;">Promo Codes</span>
                            </a>
                        </li>
                        <?php } ?>

                        <!-- Admin-only modules (activity_logs, roles, manager_privileges) are hard-locked to admin/ -->

                        <?php if (has_perm('reports', 'view')) { ?>
                        <li class="nav-item">
                            <a class="nav-link menu-link" href="manager_report.php">
                                <i class="ri-bar-chart-grouped-line"></i> <span style="font-family: 'Outfit', sans-serif !important;">Manager Reports</span>
                            </a>
                        </li>
                        <?php } ?>

                        <?php if (has_perm('contactus', 'view')) { ?>
                        <li class="nav-item">
                            <a class="nav-link menu-link" href="contactus.php">
                                <i class="ri-contacts-line"></i> <span style="font-family: 'Outfit', sans-serif !important;">Contact Inquiries</span>
                            </a>
                        </li>
                        <?php } ?>

                        <?php if (has_perm('amc_plans', 'view')) { ?>
                        <li class="nav-item">
                            <a class="nav-link menu-link" href="amc_plans.php">
                                <i class="ri-vip-crown-line"></i> <span style="font-family: 'Outfit', sans-serif !important;">AMC Plans &amp; Subs</span>
                            </a>
                        </li>
                        <?php } ?>

                        <?php if (has_perm('orders', 'view')) { ?>
                        <li class="nav-item">
                            <a class="nav-link menu-link" href="orders.php">
                                <i class="ri-shopping-bag-3-line"></i> <span style="font-family: 'Outfit', sans-serif !important;">Hardware Orders</span>
                            </a>
                        </li>
                        <?php } ?>

                        <li class="nav-item">
                            <a class="nav-link menu-link" href="rewards.php">
                                <i class="ri-award-line"></i> <span style="font-family: 'Outfit', sans-serif !important;">Performance &amp; Rewards</span>
                            </a>
                        </li>

                        <?php if (has_perm('admin_chat', 'view')) { ?>
                        <li class="nav-item">
                            <a class="nav-link menu-link" href="admin_chat.php">
                                <i class="ri-chat-voice-line"></i> <span style="font-family: 'Outfit', sans-serif !important;">Chat with Admin</span>
                            </a>
                        </li>
                        <?php } ?>

                        <li class="menu-title"><i class="ri-more-fill"></i> <span data-key="t-components">Others</span></li>
                        <li class="nav-item">
                            <a class="nav-link menu-link" href="logout.php">
                                <i class="ri-logout-box-r-line"></i> <span data-key="t-dashboards" style="font-family: 'Outfit', sans-serif !important;">Logout</span>
                            </a>
                        </li> <!-- end Support Menu -->
                    </ul>
                </div>
                <!-- Sidebar -->
            </div>

            <div class="sidebar-background"></div>
        </div>
        <!-- Left Sidebar End -->
        <!-- Vertical Overlay-->
        <div class="vertical-overlay"></div>

<style>
#custom-toast-container {
    position: fixed;
    bottom: 24px;
    right: 24px;
    z-index: 9999;
    display: flex;
    flex-direction: column;
    gap: 12px;
    max-width: 380px;
    width: 100%;
}
.custom-toast {
    background: rgba(255, 255, 255, 0.9);
    backdrop-filter: blur(12px);
    -webkit-backdrop-filter: blur(12px);
    border: 1px solid rgba(226, 232, 240, 0.8);
    border-radius: 12px;
    padding: 16px;
    box-shadow: 0 10px 25px -5px rgba(0, 0, 0, 0.1), 0 8px 10px -6px rgba(0, 0, 0, 0.1);
    display: flex;
    align-items: start;
    gap: 12px;
    transform: translateX(120%);
    transition: transform 0.4s cubic-bezier(0.16, 1, 0.3, 1);
    cursor: pointer;
}
.custom-toast.show {
    transform: translateX(0);
}
.custom-toast-icon {
    width: 36px;
    height: 36px;
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    background: linear-gradient(135deg, #4f46e5, #7c3aed);
    color: white;
    font-size: 18px;
    flex-shrink: 0;
}
.custom-toast-content {
    flex-grow: 1;
}
.custom-toast-title {
    font-weight: 700;
    font-size: 13px;
    color: #1e1b4b;
    margin-bottom: 2px;
    font-family: 'Outfit', sans-serif !important;
}
.custom-toast-message {
    font-size: 12px;
    color: #4b5563;
    line-height: 1.4;
    font-family: 'Outfit', sans-serif !important;
}
.custom-toast-close {
    background: none;
    border: none;
    color: #9ca3af;
    cursor: pointer;
    font-size: 16px;
    padding: 0;
    line-height: 1;
    margin-left: auto;
}
.custom-toast-close:hover {
    color: #4b5563;
}
</style>

<script>
(function() {
    var container = document.getElementById('custom-toast-container');
    if (!container) {
        container = document.createElement('div');
        container.id = 'custom-toast-container';
        document.body.appendChild(container);
    }

    var lastNotificationSno = 0;
    var shownNotifications = new Set();

    // Harmonic Web Audio API chime synthesizer (Dual-frequency D5-A5)
    function playNotificationChime() {
        try {
            var AudioCtx = window.AudioContext || window.webkitAudioContext;
            if (!AudioCtx) return;
            var ctx = new AudioCtx();
            if (ctx.state === 'suspended') {
                ctx.resume();
            }
            var now = ctx.currentTime;

            // Tone 1: 587.33 Hz (D5)
            var osc1 = ctx.createOscillator();
            var gain1 = ctx.createGain();
            osc1.type = 'sine';
            osc1.frequency.setValueAtTime(587.33, now);
            gain1.gain.setValueAtTime(0.12, now);
            gain1.gain.exponentialRampToValueAtTime(0.0001, now + 0.35);
            osc1.connect(gain1);
            gain1.connect(ctx.destination);
            osc1.start(now);
            osc1.stop(now + 0.35);

            // Tone 2: 880.00 Hz (A5)
            var osc2 = ctx.createOscillator();
            var gain2 = ctx.createGain();
            osc2.type = 'sine';
            osc2.frequency.setValueAtTime(880.00, now + 0.10);
            gain2.gain.setValueAtTime(0.15, now + 0.10);
            gain2.gain.exponentialRampToValueAtTime(0.0001, now + 0.50);
            osc2.connect(gain2);
            gain2.connect(ctx.destination);
            osc2.start(now + 0.10);
            osc2.stop(now + 0.50);
        } catch(e) {}
    }

    function showToast(title, message, link) {
        playNotificationChime();
        var toast = document.createElement('div');
        toast.className = 'custom-toast';
        toast.innerHTML = `
            <div class="custom-toast-icon">
                <i class="ri-notification-3-line"></i>
            </div>
            <div class="custom-toast-content">
                <div class="custom-toast-title">${title}</div>
                <div class="custom-toast-message">${message}</div>
            </div>
            <button class="custom-toast-close">&times;</button>
        `;

        toast.addEventListener('click', function(e) {
            if (!e.target.classList.contains('custom-toast-close')) {
                window.location.href = link;
            }
        });

        toast.querySelector('.custom-toast-close').addEventListener('click', function(e) {
            e.stopPropagation();
            toast.classList.remove('show');
            setTimeout(function() { toast.remove(); }, 400);
        });

        container.appendChild(toast);
        toast.offsetHeight; // trigger reflow
        toast.classList.add('show');

        setTimeout(function() {
            if (toast.parentNode) {
                toast.classList.remove('show');
                setTimeout(function() { toast.remove(); }, 400);
            }
        }, 6000);
    }

    function checkNotifications() {
        var xhr = new XMLHttpRequest();
        var url = '../check_new_notifications.php' + (lastNotificationSno > 0 ? '?last_sno=' + lastNotificationSno : '');
        xhr.open('GET', url, true);
        xhr.onload = function() {
            if (xhr.status === 200) {
                try {
                    var data = JSON.parse(xhr.responseText);
                    if (data.success) {
                        if (data.max_sno && data.max_sno > lastNotificationSno) {
                            lastNotificationSno = data.max_sno;
                        }
                        var badges = document.querySelectorAll('.topbar-badge');
                        badges.forEach(function(badge) {
                            if (data.unread_count > 0) {
                                badge.textContent = data.unread_count > 99 ? '99+' : data.unread_count;
                                badge.style.display = 'block';
                            } else {
                                badge.style.display = 'none';
                            }
                        });

                        data.new_notifications.forEach(function(notif) {
                            if (!shownNotifications.has(notif.sno)) {
                                shownNotifications.add(notif.sno);
                                showToast(notif.title, notif.message, notif.link);
                            }
                        });
                    }
                } catch(e) {}
            }
        };
        xhr.send();
    }

    // Refresh notification dropdown dynamically on click
    function initClickRefresh() {
        const bellBtn = document.getElementById('page-header-notifications-dropdown');
        const dropdownContainer = document.getElementById('notificationDropdown');
        
        let isRefreshing = false;
        
        async function performRefresh() {
            if (isRefreshing) return;
            isRefreshing = true;
            try {
                const response = await fetch('index.php');
                const htmlText = await response.text();
                
                const parser = new DOMParser();
                const doc = parser.parseFromString(htmlText, 'text/html');
                
                const newDropdown = doc.querySelector('#notificationDropdown');
                const currentDropdown = document.getElementById('notificationDropdown');
                
                if (newDropdown && currentDropdown) {
                    const newMenu = newDropdown.querySelector('.dropdown-menu');
                    const currentMenu = currentDropdown.querySelector('.dropdown-menu');
                    if (newMenu && currentMenu) {
                        currentMenu.innerHTML = newMenu.innerHTML;
                    }
                    
                    const newBadge = newDropdown.querySelector('.topbar-badge');
                    const currentBadge = currentDropdown.querySelector('.topbar-badge');
                    if (currentBadge) {
                        if (newBadge) {
                            currentBadge.textContent = newBadge.textContent;
                            currentBadge.style.display = newBadge.style.display;
                        } else {
                            currentBadge.style.display = 'none';
                        }
                    }
                }
            } catch (error) {
                console.error("Error refreshing notification dropdown:", error);
            } finally {
                isRefreshing = false;
            }
        }
        
        if (bellBtn) {
            bellBtn.addEventListener('click', performRefresh);
        }
        if (dropdownContainer) {
            dropdownContainer.addEventListener('show.bs.dropdown', performRefresh);
        }
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', initClickRefresh);
    } else {
        initClickRefresh();
    }

    // Initial check and run interval
    setTimeout(checkNotifications, 2000);
    setInterval(checkNotifications, 10000);
})();
</script>