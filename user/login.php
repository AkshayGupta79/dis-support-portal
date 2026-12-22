<?php
include('config.php');
require_once __DIR__ . '/../includes/activity_helper.php';

$error_msg = "";

if (isset($_POST['login'])) {
    $email = trim($_POST['email'] ?? '');
    $password = trim($_POST['password'] ?? '');

    if (web_login_is_rate_limited($con, 'web_login_user')) {
        $error_msg = "Too many failed login attempts. Please wait 5 minutes and try again.";
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error_msg = "Please enter a valid email address.";
    } else {
        $stmt = $con->prepare("SELECT * FROM user WHERE status='1' AND email = ?");
        $stmt->bind_param("s", $email);
        $stmt->execute();
        $result = $stmt->get_result();

        if ($row = $result->fetch_assoc()) {
            $pwd_correct = false;
            if (password_verify($password, $row['password'])) {
                $pwd_correct = true;
            } elseif ($password === $row['password']) {
                $new_hash = password_hash($password, PASSWORD_DEFAULT);
                $mig_stmt = $con->prepare("UPDATE user SET password = ? WHERE sno = ?");
                $mig_stmt->bind_param("si", $new_hash, $row['sno']);
                $mig_stmt->execute();
                $pwd_correct = true;
            }

            if ($pwd_correct) {
                web_login_reset_rate_limit($con, 'web_login_user');
                if (session_status() === PHP_SESSION_ACTIVE) {
                    @session_regenerate_id(true);
                }
                $_SESSION['userits_ecom_b'] = $email;
                log_activity($con, 'User', (int)$row['sno'], 'login_success', 'user', (int)$row['sno'], null, ['email' => $email]);
                header("Location: index.php");
                exit();
            } else {
                web_login_record_failure($con, 'web_login_user');
                log_activity($con, 'User', (int)$row['sno'], 'login_failed', 'user', (int)$row['sno'], null, ['email' => $email, 'reason' => 'wrong_password']);
                $error_msg = "Invalid email or password. Please try again.";
            }
        } else {
            web_login_record_failure($con, 'web_login_user');
            log_activity($con, 'User', 0, 'login_failed', 'user', 0, null, ['email' => $email, 'reason' => 'unknown_email']);
            $error_msg = "Invalid email or password. Please try again.";
        }
    }
}
?>
<!doctype html>
<html lang="en" data-portal="user" data-layout="vertical" data-topbar="light" data-sidebar="light" data-sidebar-size="lg">
<head>
    <script>(function(){var t=localStorage.getItem('dis_theme')||'light';document.documentElement.setAttribute('data-bs-theme',t);})();</script>
    <meta charset="utf-8" />
    <title>User Login | DIS Support Platform</title>
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="icon" type="image/png" href="../img/logo.png">
    <link rel="apple-touch-icon" href="../img/logo.png">
    <meta property="og:image" content="https://support.disjaipur.com/img/logo.png">
    
    <script src="assets/js/layout.js"></script>
    <link href="assets/css/bootstrap.min.css" rel="stylesheet" type="text/css" />
    <link href="assets/css/icons.min.css" rel="stylesheet" type="text/css" />
    <link href="assets/css/app.min.css" rel="stylesheet" type="text/css" />
    <link href="assets/css/custom.min.css" rel="stylesheet" type="text/css" />
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link href="../assets/css/dis-theme.css?v=1" rel="stylesheet" type="text/css" />
</head>

<body>

    <div class="auth-page-wrapper pt-5 d-flex justify-content-center align-items-center min-vh-100">
        <div class="auth-page-content w-100">
            <div class="container">
                <div class="row justify-content-center">
                    <div class="col-md-8 col-lg-6 col-xl-5">
                        
                        <!-- HEADER LOGO & BRANDING -->
                        <div class="text-center mb-4">
                            <a href="../index.php" class="d-inline-block">
                                <img src="img/logo.png" alt="DIS Logo" style="height: 65px; object-fit: contain;">
                            </a>
                            <h4 class="fw-bold text-dark mt-3 mb-1">DIS Support Platform</h4>
                            <span class="badge bg-success-subtle text-success fs-12 px-3 py-2 rounded-pill fw-semibold">
                                <i class="ri-user-3-line me-1 align-middle"></i> User Portal
                            </span>
                        </div>

                        <!-- LOGIN CARD -->
                        <div class="card border-0 shadow-lg" style="border-radius: 18px; overflow: hidden; background: #ffffff;">
                            <div class="card-body p-4 p-sm-5">
                                <div class="text-center mb-4">
                                    <h5 class="fw-bold text-dark fs-18 mb-1">Welcome Back!</h5>
                                    <p class="text-muted fs-13 mb-0">Sign in to access your DIS support tickets</p>
                                </div>

                                <!-- INLINE ERROR ALERT -->
                                <?php if (!empty($error_msg)): ?>
                                    <div class="alert alert-danger alert-dismissible fade show shadow-sm border-0 mb-4" role="alert" style="background: rgba(239, 68, 68, 0.12); color: #b91c1c; border-radius: 10px;">
                                        <i class="ri-error-warning-line me-2 align-middle fs-16"></i>
                                        <span class="fs-13 fw-medium"><?php echo htmlspecialchars($error_msg); ?></span>
                                        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                                    </div>
                                <?php endif; ?>

                                <form action="login.php" method="POST">
                                    <!-- EMAIL INPUT -->
                                    <div class="mb-3">
                                        <label for="useremail" class="form-label fw-medium text-dark fs-13">Email Address</label>
                                        <div class="input-group">
                                            <span class="input-group-text bg-light border-end-0 text-muted" style="border-radius: 10px 0 0 10px;">
                                                <i class="ri-mail-line fs-15"></i>
                                            </span>
                                            <input type="email" name="email" required class="form-control bg-light border-start-0 px-3 py-2 fs-14" id="useremail" placeholder="enter your email..." style="border-radius: 0 10px 10px 0;">
                                        </div>
                                    </div>

                                    <!-- PASSWORD INPUT -->
                                    <div class="mb-4">
                                        <label class="form-label fw-medium text-dark fs-13" for="password-input">Password</label>
                                        <div class="input-group">
                                            <span class="input-group-text bg-light border-end-0 text-muted" style="border-radius: 10px 0 0 10px;">
                                                <i class="ri-lock-line fs-15"></i>
                                            </span>
                                            <input type="password" name="password" required class="form-control bg-light border-start-0 border-end-0 px-3 py-2 fs-14" placeholder="enter password..." id="password-input">
                                            <button class="btn btn-light border border-start-0 text-muted px-3" type="button" id="password-addon" style="border-radius: 0 10px 10px 0;">
                                                <i class="ri-eye-fill align-middle" id="password-icon"></i>
                                            </button>
                                        </div>
                                    </div>

                                    <!-- SUBMIT BUTTON -->
                                    <div class="mt-4">
                                        <button class="btn btn-success w-100 py-2.5 fw-semibold fs-15 shadow-sm" type="submit" name="login" style="border-radius: 10px;">
                                            <i class="ri-login-box-line me-1 align-middle"></i> Log In
                                        </button>
                                    </div>

                                    <!-- REGISTER LINK -->
                                    <div class="mt-4 text-center">
                                        <p class="mb-0 fs-13 text-muted">Don't have an account? <a href="register.php" class="fw-bold text-primary text-decoration-none">Sign Up Now</a></p>
                                    </div>
                                </form>
                            </div>
                        </div>

                        <!-- FOOTER -->
                        <div class="text-center mt-4">
                            <p class="mb-0 text-muted fs-13">&copy; <?php echo date('Y'); ?> DIS Support Platform. All rights reserved.</p>
                        </div>

                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="assets/libs/bootstrap/js/bootstrap.bundle.min.js"></script>

    <!-- PASSWORD VISIBILITY TOGGLE JS -->
    <script>
    document.addEventListener('DOMContentLoaded', function() {
        var passwordAddon = document.getElementById('password-addon');
        var passwordInput = document.getElementById('password-input');
        var passwordIcon = document.getElementById('password-icon');

        if (passwordAddon && passwordInput && passwordIcon) {
            passwordAddon.addEventListener('click', function() {
                if (passwordInput.type === 'password') {
                    passwordInput.type = 'text';
                    passwordIcon.className = 'ri-eye-off-fill align-middle';
                } else {
                    passwordInput.type = 'password';
                    passwordIcon.className = 'ri-eye-fill align-middle';
                }
            });
        }
    });
    </script>
</body>
</html>
