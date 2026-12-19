<?php
/**
 * DIS-Ticket Enterprise Field Service Management (FSM)
 * Public Self-Service Customer Ticket Tracking Portal
 * Accessible via: /track.php?arn=... OR ?ticket_id=...
 * Modeled after Enterprise ADR 14 Specifications
 */

declare(strict_types=1);

require_once __DIR__ . '/config.php';
require_once __DIR__ . '/includes/gate_pass_helper.php';

// STRICT AUTHENTICATION GUARD FOR PRIVATE ENTERPRISE TOOL
if (session_status() === PHP_SESSION_NONE) {
    @session_start();
}

$is_admin = !empty($_SESSION['ADMINits_ecom_b']);
$is_manager = !empty($_SESSION['Manaits_ecom_b']);
$is_vendor = !empty($_SESSION['Venits_ecom_b']);
$is_user = !empty($_SESSION['userits_ecom_b']);

// If not authenticated in any portal, immediately redirect to User Login
if (!$is_admin && !$is_manager && !$is_vendor && !$is_user) {
    header('Location: user/login.php', true, 302);
    exit;
}

$dashboard_link = $is_admin ? 'admin/index.php' : ($is_manager ? 'manager/index.php' : ($is_vendor ? 'vendor/index.php' : 'user/index.php'));

$ticket_identifier = trim((string)($_GET['arn'] ?? $_GET['ticket_id'] ?? ''));

$gp = null;
if (!empty($ticket_identifier)) {
    $gp = get_ticket_gate_pass_data($con, $ticket_identifier);
}

// Ownership verification for Clients: Users can ONLY track tickets they raised
if ($gp !== null && $is_user && !$is_admin && !$is_manager) {
    $useremail = $_SESSION['userits_ecom_b'];
    $stmt = $con->prepare("SELECT sno FROM `user` WHERE email = ? LIMIT 1");
    $stmt->bind_param("s", $useremail);
    $stmt->execute();
    $u_row = $stmt->get_result()->fetch_assoc();
    $current_client_id = $u_row ? (int)$u_row['sno'] : 0;
    
    $ticket_user_id = (int)($gp['customer']['id'] ?? $gp['ticket']['user_id'] ?? 0);
    if ($ticket_user_id !== $current_client_id) {
        http_response_code(403);
        die('<div style="font-family:sans-serif; text-align:center; padding:60px 20px;">
                <h3 style="color:#dc2626;">Access Denied</h3>
                <p style="color:#64748b;">You do not have permission to view this ticket. You can only view tickets raised under your account.</p>
                <a href="user/index.php" style="display:inline-block; margin-top:16px; padding:10px 20px; background:#4338ca; color:#fff; text-decoration:none; border-radius:8px;">Back to My Portal</a>
             </div>');
    }
}

$found = ($gp !== null);
$t   = $gp['ticket'] ?? [];
$c   = $gp['customer'] ?? [];
$eng = $gp['assigned_technician'] ?? [];
$d   = $gp['diagnosis'] ?? [];
$b   = $gp['billing'] ?? [];
$co  = $gp['company'] ?? [
    'name'   => 'DIS-Ticket Enterprise Operations Desk',
    'email'  => 'support@disjaipur.com',
    'mobile' => '+91 141 2780000',
    'address'=> 'Plot No. 12, Corporate Tower, Malviya Industrial Area, Jaipur - 302017'
];

// Determine Current Step (1 to 6)
$current_step = 1;
if ($found) {
    $status = (int)($t['status'] ?? 0);
    $call_type_id = (int)($t['call_type']['id'] ?? 1);
    $has_diag = !empty($d) && !empty($d['diagnosis_notes']);
    $has_quote = !empty($gp['quotations']);

    if ($status === 2 || $call_type_id === 8) {
        $current_step = 6; // Ready / Closed
    } elseif ($call_type_id === 7 || $call_type_id === 5) {
        $current_step = 5; // Repair in Progress / Testing
    } elseif ($call_type_id === 6 || ($has_quote && $b['payment_status'] !== 'PAID')) {
        $current_step = 4; // Quotation & Approval
    } elseif ($has_diag) {
        $current_step = 3; // Diagnostics Completed
    } elseif ((int)($t['assigned_id'] ?? 0) > 0 || !empty($eng['name'])) {
        $current_step = 2; // Engineer Assigned
    } else {
        $current_step = 1; // Logged / Received
    }
}

$steps = [
    1 => ['title' => 'Ticket Logged', 'desc' => 'Service request received', 'icon' => 'ri-file-list-3-line'],
    2 => ['title' => 'Engineer Assigned', 'desc' => 'Technician dispatched', 'icon' => 'ri-user-follow-line'],
    3 => ['title' => 'Diagnostic Audit', 'desc' => 'Hardware inspected', 'icon' => 'ri-stethoscope-line'],
    4 => ['title' => 'Quotation & Review', 'desc' => 'Parts & approval', 'icon' => 'ri-money-dollar-circle-line'],
    5 => ['title' => 'Repair in Progress', 'desc' => 'Lab service & testing', 'icon' => 'ri-tools-line'],
    6 => ['title' => 'Ready for Delivery', 'desc' => 'Quality check passed', 'icon' => 'ri-checkbox-circle-line'],
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo $found ? "Track Ticket #" . htmlspecialchars((string)$t['ticket_id']) . " - DIS-Ticket" : "Live Ticket Tracker - DIS-Ticket"; ?></title>
    <link rel="icon" type="image/png" href="img/logo.png">
    <link rel="apple-touch-icon" href="img/logo.png">
    <meta property="og:image" content="https://support.disjaipur.com/img/logo.png">
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/remixicon@3.5.0/fonts/remixicon.css" rel="stylesheet">
    <link href="assets/css/dis-theme.css?v=1" rel="stylesheet" type="text/css" />
    <style>
        :root {
            --primary: #4338ca;
            --primary-light: #6366f1;
            --primary-dark: #312e81;
            --success: #10b981;
            --warning: #f59e0b;
            --danger: #ef4444;
            --bg-slate: #0f172a;
            --card-bg: #ffffff;
            --text-dark: #1e293b;
            --text-muted: #64748b;
            --border-color: #e2e8f0;
        }
        * {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
        }
        body {
            font-family: 'Inter', sans-serif;
            background-color: #f8fafc;
            color: var(--text-dark);
            line-height: 1.6;
            min-height: 100vh;
            display: flex;
            flex-direction: column;
        }
        .header-bar {
            background: linear-gradient(135deg, var(--primary), var(--primary-dark));
            color: #ffffff;
            padding: 32px 20px 48px 20px;
            text-align: center;
            position: relative;
        }
        .header-content {
            max-width: 780px;
            margin: 0 auto;
        }
        .brand-badge {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            background: rgba(255, 255, 255, 0.15);
            backdrop-filter: blur(8px);
            padding: 4px 14px;
            border-radius: 999px;
            font-size: 12px;
            font-weight: 600;
            margin-bottom: 12px;
            text-transform: uppercase;
            letter-spacing: 0.05em;
        }
        .header-title {
            font-family: 'Outfit', sans-serif;
            font-size: 28px;
            font-weight: 800;
            letter-spacing: -0.02em;
            margin-bottom: 8px;
        }
        .header-subtitle {
            font-size: 14px;
            opacity: 0.85;
            max-width: 500px;
            margin: 0 auto;
        }
        .main-container {
            max-width: 820px;
            margin: -24px auto 40px auto;
            padding: 0 16px;
            width: 100%;
            flex: 1;
        }
        .card {
            background: var(--card-bg);
            border-radius: 14px;
            border: 1px solid var(--border-color);
            box-shadow: 0 10px 25px -5px rgba(0, 0, 0, 0.05), 0 8px 10px -6px rgba(0, 0, 0, 0.01);
            overflow: hidden;
            margin-bottom: 24px;
        }
        .card-header-styled {
            padding: 20px 24px;
            border-bottom: 1px solid var(--border-color);
            background: #fafafa;
            display: flex;
            align-items: center;
            justify-content: space-between;
            flex-wrap: gap;
        }
        .card-body {
            padding: 24px;
        }
        .search-box {
            display: flex;
            gap: 10px;
            margin-top: 16px;
        }
        .search-input {
            flex: 1;
            padding: 12px 16px;
            border: 1px solid var(--border-color);
            border-radius: 8px;
            font-size: 14px;
            outline: none;
            transition: border-color 0.2s;
        }
        .search-input:focus {
            border-color: var(--primary);
            box-shadow: 0 0 0 3px rgba(67, 56, 202, 0.1);
        }
        .btn-track {
            background: var(--primary);
            color: #ffffff;
            border: none;
            border-radius: 8px;
            padding: 12px 24px;
            font-weight: 600;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            transition: background 0.2s;
        }
        .btn-track:hover {
            background: var(--primary-dark);
        }
        /* Stepper */
        .stepper {
            position: relative;
            padding: 10px 0;
        }
        .step-item {
            display: flex;
            align-items: flex-start;
            position: relative;
            padding-bottom: 28px;
        }
        .step-item:last-child {
            padding-bottom: 0;
        }
        .step-item::before {
            content: '';
            position: absolute;
            top: 36px;
            left: 17px;
            bottom: 0;
            width: 2px;
            background: var(--border-color);
        }
        .step-item:last-child::before {
            display: none;
        }
        .step-item.completed::before {
            background: var(--success);
        }
        .step-icon {
            width: 36px;
            height: 36px;
            border-radius: 50%;
            background: #f1f5f9;
            color: var(--text-muted);
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 16px;
            z-index: 2;
            flex-shrink: 0;
            margin-right: 16px;
            border: 2px solid var(--border-color);
            transition: all 0.3s;
        }
        .step-item.completed .step-icon {
            background: #dcfce7;
            color: var(--success);
            border-color: var(--success);
        }
        .step-item.active .step-icon {
            background: var(--primary);
            color: #ffffff;
            border-color: var(--primary);
            box-shadow: 0 0 0 4px rgba(67, 56, 202, 0.2);
            animation: pulse-ring 2s infinite;
        }
        @keyframes pulse-ring {
            0% { box-shadow: 0 0 0 0 rgba(67, 56, 202, 0.4); }
            70% { box-shadow: 0 0 0 8px rgba(67, 56, 202, 0); }
            100% { box-shadow: 0 0 0 0 rgba(67, 56, 202, 0); }
        }
        .step-content {
            flex: 1;
        }
        .step-title {
            font-weight: 700;
            font-size: 15px;
            color: var(--text-dark);
            margin-bottom: 2px;
        }
        .step-item.active .step-title {
            color: var(--primary);
        }
        .step-desc {
            font-size: 13px;
            color: var(--text-muted);
        }
        .grid-meta {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 16px;
            margin-top: 16px;
        }
        .meta-box {
            background: #f8fafc;
            border: 1px solid var(--border-color);
            border-radius: 10px;
            padding: 14px 16px;
        }
        .meta-label {
            font-size: 11px;
            font-weight: 600;
            text-transform: uppercase;
            color: var(--text-muted);
            letter-spacing: 0.04em;
            margin-bottom: 4px;
        }
        .meta-val {
            font-size: 14px;
            font-weight: 600;
            color: var(--text-dark);
        }
        .badge {
            display: inline-block;
            padding: 4px 10px;
            border-radius: 6px;
            font-size: 11px;
            font-weight: 700;
            text-transform: uppercase;
        }
        .badge-success { background: #dcfce7; color: #15803d; }
        .badge-warning { background: #fef3c7; color: #b45309; }
        .badge-danger { background: #fee2e2; color: #b91c1c; }
        .badge-primary { background: #e0e7ff; color: #4338ca; }
        .badge-amc { background: #ecfdf5; color: #047857; border: 1px solid #6ee7b7; }
        .footer-note {
            text-align: center;
            font-size: 12px;
            color: var(--text-muted);
            padding: 24px;
        }
    </style>
</head>
<body>

    <!-- Header Section -->
    <header class="header-bar">
        <div class="header-content">
            <div class="brand-badge">
                <i class="ri-shield-check-line"></i> Private Support Desk
            </div>
            <div style="margin-bottom: 12px;">
                <a href="<?php echo htmlspecialchars($dashboard_link); ?>" style="color:#ffffff; text-decoration:none; font-size:13px; font-weight:600; display:inline-flex; align-items:center; gap:6px; background:rgba(255,255,255,0.2); padding:6px 16px; border-radius:999px;">
                    <i class="ri-arrow-left-line"></i> Back to My Portal
                </a>
            </div>
            <h1 class="header-title"><?php echo htmlspecialchars($co['name']); ?></h1>
            <p class="header-subtitle">Hardware diagnostic lifecycle, work order status & material gate pass verification.</p>
        </div>
    </header>

    <!-- Main Content -->
    <main class="main-container">

        <!-- Search Bar Card -->
        <div class="card">
            <div class="card-body">
                <form action="track.php" method="GET">
                    <label class="meta-label">Enter Ticket ID or Universal ARN</label>
                    <div class="search-box">
                        <input type="text" name="arn" class="search-input" placeholder="e.g. TKT-48201 or arn:disticket:ticket:..." value="<?php echo htmlspecialchars($ticket_identifier); ?>" required>
                        <button type="submit" class="btn-track">
                            <i class="ri-search-line"></i> Track Status
                        </button>
                    </div>
                </form>
            </div>
        </div>

        <?php if ($found) { ?>
            <!-- Ticket Overview Card -->
            <div class="card">
                <div class="card-header-styled">
                    <div>
                        <span class="meta-label">Ticket Reference</span>
                        <h2 style="font-family:'Outfit', sans-serif; font-size:20px; font-weight:800; color:var(--primary);">
                            #<?php echo htmlspecialchars((string)$t['ticket_id']); ?>
                        </h2>
                    </div>
                    <div style="display:flex; align-items:center; gap:8px; flex-wrap:wrap;">
                        <?php if ($c['is_amc']) { ?>
                            <span class="badge badge-amc"><i class="ri-shield-star-line"></i> AMC Covered</span>
                        <?php } ?>
                        <span class="badge badge-<?php echo strtolower((string)$t['priority']) === 'urgent' ? 'danger' : 'primary'; ?>">
                            Priority: <?php echo htmlspecialchars((string)$t['priority']); ?>
                        </span>
                        <a href="api/v1/tickets/download_pdf.php?arn=<?php echo urlencode((string)$t['arn']); ?>&autoprint=1" target="_blank" class="btn-track" style="padding:6px 14px; font-size:12px; background:#10b981;">
                            <i class="ri-printer-line"></i> Gate Pass PDF
                        </a>
                    </div>
                </div>
                <div class="card-body">
                    <!-- Hardware & Customer Meta -->
                    <div class="grid-meta">
                        <div class="meta-box">
                            <div class="meta-label">Device Brand & Model</div>
                            <div class="meta-val"><?php echo htmlspecialchars(trim(($t['device']['brand'] ?? '') . ' ' . ($t['device']['model'] ?? ''))); ?></div>
                        </div>
                        <div class="meta-box">
                            <div class="meta-label">Hardware Serial (S/N)</div>
                            <div class="meta-val" style="font-family:monospace;"><?php echo htmlspecialchars($t['device']['serial'] ?? 'N/A'); ?></div>
                        </div>
                        <div class="meta-box">
                            <div class="meta-label">Client Name</div>
                            <div class="meta-val"><?php echo htmlspecialchars($c['name'] ?? 'Client'); ?></div>
                        </div>
                        <div class="meta-box">
                            <div class="meta-label">Assigned Technician</div>
                            <div class="meta-val"><?php echo htmlspecialchars($eng['name'] ?: 'In-House Service Desk'); ?></div>
                        </div>
                    </div>

                    <hr style="border:none; border-top:1px solid var(--border-color); margin:24px 0;">

                    <!-- 6-Stage Visual Stepper -->
                    <h3 style="font-size:16px; font-weight:700; margin-bottom:20px; display:flex; align-items:center; gap:8px;">
                        <i class="ri-pulse-line" style="color:var(--primary);"></i> Current Service Progress
                    </h3>

                    <div class="stepper">
                        <?php foreach ($steps as $step_num => $sinfo) { 
                            $is_done = ($step_num < $current_step);
                            $is_current = ($step_num === $current_step);
                            $class_str = $is_done ? 'completed' : ($is_current ? 'active' : '');
                        ?>
                            <div class="step-item <?php echo $class_str; ?>">
                                <div class="step-icon">
                                    <i class="<?php echo $is_done ? 'ri-check-line' : $sinfo['icon']; ?>"></i>
                                </div>
                                <div class="step-content">
                                    <div class="step-title">
                                        <?php echo $sinfo['title']; ?>
                                        <?php if ($is_current) { ?>
                                            <span class="badge badge-primary" style="margin-left:8px; font-size:10px;">CURRENT STAGE</span>
                                        <?php } ?>
                                    </div>
                                    <div class="step-desc"><?php echo $sinfo['desc']; ?></div>
                                </div>
                            </div>
                        <?php } ?>
                    </div>

                    <!-- Diagnostic & Quotation Highlights if present -->
                    <?php if (!empty($d) && !empty($d['diagnosis_notes'])) { ?>
                        <div style="background:#f8fafc; border:1px solid var(--border-color); border-left:4px solid #8b5cf6; padding:16px; border-radius:8px; margin-top:24px;">
                            <div style="font-weight:700; font-size:14px; color:#6d28d9; margin-bottom:4px;">
                                <i class="ri-stethoscope-line"></i> Field Diagnostic Findings
                            </div>
                            <p style="font-size:13px; margin:0 0 6px 0; color:var(--text-dark);">
                                <?php echo htmlspecialchars($d['diagnosis_notes']); ?>
                            </p>
                            <?php if ($d['parts_required']) { ?>
                                <span class="badge badge-warning">Parts Required: <?php echo htmlspecialchars($d['parts_description']); ?></span>
                            <?php } else { ?>
                                <span class="badge badge-success">Field Resolved (Zero Parts Required)</span>
                            <?php } ?>
                        </div>
                    <?php } ?>

                    <?php if ($b['grand_total'] > 0) { ?>
                        <div style="background:#f0fdf4; border:1px solid #bbf7d0; border-left:4px solid #10b981; padding:16px; border-radius:8px; margin-top:16px; display:flex; align-items:center; justify-content:space-between; flex-wrap:wrap; gap:12px;">
                            <div>
                                <div style="font-size:11px; text-transform:uppercase; font-weight:700; color:#047857;">Work Order Total</div>
                                <div style="font-size:20px; font-weight:800; color:#065f46;">₹<?php echo number_format($b['grand_total'], 2); ?></div>
                            </div>
                            <div>
                                <span class="badge badge-<?php echo $b['payment_status'] === 'PAID' ? 'success' : 'warning'; ?>" style="font-size:12px; padding:6px 12px;">
                                    Payment: <?php echo htmlspecialchars($b['payment_status']); ?>
                                </span>
                            </div>
                        </div>
                    <?php } ?>
                </div>
            </div>

        <?php } elseif (!empty($ticket_identifier)) { ?>
            <!-- Not Found State -->
            <div class="card" style="text-align:center; padding:48px 24px;">
                <div style="width:60px; height:60px; background:#fee2e2; color:#ef4444; border-radius:50%; display:inline-flex; align-items:center; justify-content:center; font-size:28px; margin-bottom:16px;">
                    <i class="ri-error-warning-line"></i>
                </div>
                <h3 style="font-size:18px; font-weight:700; margin-bottom:8px;">Ticket Record Not Found</h3>
                <p style="color:var(--text-muted); max-width:400px; margin:0 auto 20px auto; font-size:13px;">
                    We could not locate any active or archived ticket with identifier <strong>"<?php echo htmlspecialchars($ticket_identifier); ?>"</strong>.
                </p>
                <a href="track.php" class="btn-track" style="margin:0 auto;">Search Again</a>
            </div>
        <?php } ?>

    </main>

    <!-- Footer -->
    <footer class="footer-note">
        <p>&copy; <?php echo date('Y'); ?> <?php echo htmlspecialchars($co['name']); ?>. All Rights Reserved.</p>
        <p style="margin-top:4px;">Helpline: <strong><?php echo htmlspecialchars($co['mobile']); ?></strong> &bull; Support: <strong><?php echo htmlspecialchars($co['email']); ?></strong></p>
    </footer>

</body>
</html>
