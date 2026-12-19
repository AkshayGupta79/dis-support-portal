<?php
/**
 * DIS-Ticket Enterprise Field Service Management (FSM)
 * Professional Client Landing Page & Service Showcase
 * 
 * Features:
 * - Session-Aware Auto Router (Logged-in users automatically reach their private portal)
 * - Public Company Services Showcase dynamically driven by Admin database configuration
 * - "How We Resolve Concerns" Automation Workflow Showcase
 * - Direct Client CTAs: Sign In (user/login.php) & Register (user/register.php)
 * - Zero exposure of internal administrative, manager, or vendor URLs
 */

declare(strict_types=1);

require_once __DIR__ . '/config.php';

// Intelligent Session Redirection: Route active sessions directly to their private dashboards
if (!empty($_SESSION['ADMINits_ecom_b'])) {
    header('Location: admin/index.php');
    exit;
}
if (!empty($_SESSION['Manaits_ecom_b'])) {
    header('Location: manager/index.php');
    exit;
}
if (!empty($_SESSION['Venits_ecom_b'])) {
    header('Location: vendor/index.php');
    exit;
}
if (!empty($_SESSION['userits_ecom_b'])) {
    header('Location: user/index.php');
    exit;
}

// 1. Fetch Dynamic Company Information from Admin Settings
$adm_query = $con->query("SELECT name, email, mobile, address, profile_image, site_url FROM admin WHERE status = 0 LIMIT 1");
$adm = $adm_query ? $adm_query->fetch_assoc() : [];

$company_name    = (!empty($adm['name']) && $adm['name'] !== 'Admin') ? htmlspecialchars($adm['name']) : 'DIS-Ticket Support Platform';
$company_email   = !empty($adm['email']) ? htmlspecialchars($adm['email']) : 'support@disjaipur.com';
$company_phone   = !empty($adm['mobile']) ? htmlspecialchars($adm['mobile']) : '+91 82786 98501';
$company_address = !empty($adm['address']) ? htmlspecialchars($adm['address']) : 'Plot No. 12, Corporate Tech Center, Malviya Industrial Area, Jaipur - 302017';
$company_logo    = !empty($adm['profile_image']) && file_exists(__DIR__ . '/img/' . $adm['profile_image']) 
                   ? 'img/' . htmlspecialchars($adm['profile_image']) 
                   : 'img/logo.png';

// 2. Fetch Active Hardware Services & Supported Products from Database
$prod_query = $con->query("SELECT sno, arn, name, image, price, detail, availability FROM product WHERE availability = 1 ORDER BY sno DESC LIMIT 6");
$active_services = [];
if ($prod_query) {
    while ($row = $prod_query->fetch_assoc()) {
        $active_services[] = $row;
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <title><?php echo $company_name; ?> | Enterprise Hardware Support & Field Service Desk</title>
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="description" content="Next-generation automated enterprise hardware ticketing, on-site diagnostics, and SLA-guaranteed support management.">
    <link rel="icon" type="image/png" href="img/logo.png">
    <link rel="apple-touch-icon" href="img/logo.png">
    <meta property="og:image" content="https://support.disjaipur.com/img/logo.png">

    <!-- Stylesheets -->
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/remixicon@3.5.0/fonts/remixicon.css" rel="stylesheet">
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link href="assets/css/dis-theme.css?v=1" rel="stylesheet" type="text/css" />

    <style>
        :root {
            --primary: #4338ca;
            --primary-dark: #3730a3;
            --primary-light: #e0e7ff;
            --accent: #06b6d4;
            --dark: #0f172a;
            --slate: #334155;
            --muted: #64748b;
            --bg-light: #f8fafc;
            --card-border: #e2e8f0;
        }

        body {
            font-family: 'Plus Jakarta Sans', sans-serif;
            color: var(--slate);
            background-color: #ffffff;
            overflow-x: hidden;
        }

        h1, h2, h3, h4, h5, h6, .brand-font {
            font-family: 'Plus Jakarta Sans', sans-serif;
        }

        /* Navbar */
        .navbar-custom {
            padding: 14px 0;
            background: #ffffff;
            border-bottom: 1px solid var(--card-border);
            position: sticky;
            top: 0;
            z-index: 1000;
            transform: translateZ(0);
            -webkit-backface-visibility: hidden;
            backface-visibility: hidden;
        }

        .brand-logo-box {
            height: 44px;
            width: 44px;
            display: flex;
            align-items: center;
            justify-content: center;
            flex-shrink: 0;
        }

        .brand-logo-img {
            max-height: 44px;
            max-width: 44px;
            width: auto;
            height: auto;
            object-fit: contain;
            display: block;
        }

        /* Hero Section */
        .hero-section {
            background: radial-gradient(circle at 80% 20%, rgba(67, 56, 202, 0.08) 0%, rgba(255, 255, 255, 0) 50%),
                        radial-gradient(circle at 10% 80%, rgba(6, 182, 212, 0.08) 0%, rgba(255, 255, 255, 0) 50%),
                        linear-gradient(180deg, #f8fafc 0%, #ffffff 100%);
            padding: 90px 0 80px 0;
            position: relative;
        }

        .hero-badge {
            background: var(--primary-light);
            color: var(--primary);
            font-size: 13px;
            font-weight: 700;
            padding: 8px 18px;
            border-radius: 999px;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            letter-spacing: 0.03em;
        }

        .hero-title {
            font-size: 52px;
            font-weight: 800;
            color: var(--dark);
            line-height: 1.15;
            letter-spacing: -0.03em;
        }

        .hero-subtitle {
            font-size: 18px;
            color: var(--muted);
            line-height: 1.6;
        }

        /* Feature Cards */
        .step-card {
            background: #ffffff;
            border: 1px solid var(--card-border);
            border-radius: 18px;
            padding: 28px 24px;
            transition: all 0.3s cubic-bezier(0.16, 1, 0.3, 1);
            position: relative;
            height: 100%;
        }

        .step-card:hover {
            transform: translateY(-6px);
            box-shadow: 0 20px 35px -10px rgba(67, 56, 202, 0.12);
            border-color: #cbd5e1;
        }

        .step-number {
            width: 44px;
            height: 44px;
            border-radius: 12px;
            background: var(--primary-light);
            color: var(--primary);
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 18px;
            font-weight: 800;
            margin-bottom: 20px;
        }

        /* Metric Counters */
        .metric-box {
            border-right: 1px solid var(--card-border);
            padding: 16px 24px;
            text-align: center;
        }

        .metric-box:last-child {
            border-right: none;
        }

        .metric-val {
            font-size: 38px;
            font-weight: 800;
            color: var(--dark);
        }

        .metric-label {
            font-size: 13px;
            font-weight: 600;
            color: var(--muted);
            text-transform: uppercase;
            letter-spacing: 0.04em;
        }

        /* Product Cards */
        .service-card {
            background: #ffffff;
            border: 1px solid var(--card-border);
            border-radius: 16px;
            overflow: hidden;
            transition: all 0.25s ease;
            height: 100%;
            display: flex;
            flex-direction: column;
        }

        .service-card:hover {
            transform: translateY(-4px);
            box-shadow: 0 16px 30px rgba(15, 23, 42, 0.08);
            border-color: var(--primary);
        }

        .service-img {
            height: 190px;
            width: 100%;
            object-fit: cover;
            background: #f1f5f9;
        }

        .service-body {
            padding: 22px;
            flex: 1;
            display: flex;
            flex-direction: column;
            justify-content: space-between;
        }

        /* CTA Banner */
        .cta-banner {
            background: linear-gradient(135deg, var(--primary) 0%, var(--primary-dark) 100%);
            border-radius: 24px;
            padding: 60px 40px;
            color: #ffffff;
            position: relative;
            overflow: hidden;
        }

        /* Footer */
        .footer-custom {
            background: #0b1120;
            color: #94a3b8;
            padding: 70px 0 30px 0;
            font-size: 14px;
        }
    </style>
</head>
<body>

    <!-- ========================================================================= -->
    <!-- 1. NAVIGATION BAR                                                         -->
    <!-- ========================================================================= -->
    <nav class="navbar-custom">
        <div class="container d-flex justify-content-between align-items-center">
            <a href="index.php" class="d-flex align-items-center gap-3 text-decoration-none">
                <div class="brand-logo-box">
                    <img src="<?php echo $company_logo; ?>" alt="Logo" class="brand-logo-img" onerror="this.onerror=null; this.src='img/logo.png';">
                </div>
                <div>
                    <h5 class="fw-bold mb-0 text-dark"><?php echo $company_name; ?></h5>
                    <span class="text-muted fs-12">Enterprise Operations Desk</span>
                </div>
            </a>

            <!-- Navigation Links & Client Portal CTAs -->
            <div class="d-flex align-items-center gap-2 gap-md-3">
                <a href="#workflow" class="nav-link text-muted fw-semibold d-none d-lg-inline-block px-2">How It Works</a>
                <a href="#services" class="nav-link text-muted fw-semibold d-none d-lg-inline-block px-2">Services & Hardware</a>
                <a href="#contact" class="nav-link text-muted fw-semibold d-none d-lg-inline-block px-2">Contact</a>

                <!-- Client Access Buttons -->
                <a href="user/login.php" class="btn btn-outline-primary btn-sm rounded-pill px-3 py-2 fw-semibold">
                    <i class="ri-user-shared-line me-1"></i> Client Sign In
                </a>
                <a href="user/register.php" class="btn btn-primary btn-sm rounded-pill px-3 py-2 fw-semibold shadow-sm">
                    <i class="ri-user-add-line me-1"></i> Register Account
                </a>
            </div>
        </div>
    </nav>

    <!-- ========================================================================= -->
    <!-- 2. HERO SECTION                                                           -->
    <!-- ========================================================================= -->
    <header class="hero-section">
        <div class="container">
            <div class="row align-items-center g-5">
                <div class="col-lg-7">
                    <div class="hero-badge mb-3">
                        <i class="ri-shield-star-line"></i> Certified Enterprise Field Service Management (FSM)
                    </div>
                    <h1 class="hero-title mb-4">
                        Intelligent Hardware Support, <span style="color: var(--primary);">Engineered for Uptime.</span>
                    </h1>
                    <p class="hero-subtitle mb-4 pe-lg-4">
                        Experience next-generation service desk operations. From instant cryptographic ticket logging to on-site mobile diagnostics and transparent quotation approval — manage every stage with complete confidence.
                    </p>

                    <div class="d-flex flex-wrap gap-3 align-items-center">
                        <a href="user/login.php" class="btn btn-primary btn-lg rounded-pill px-4 py-3 fw-bold shadow">
                            <i class="ri-login-box-line me-2"></i> Client Portal Login
                        </a>
                        <a href="user/register.php" class="btn btn-outline-secondary btn-lg rounded-pill px-4 py-3 fw-bold">
                            <i class="ri-building-line me-2"></i> Create Client Account
                        </a>
                    </div>

                    <div class="mt-4 pt-2 d-flex flex-wrap gap-4 text-muted fs-13">
                        <span><i class="ri-check-line text-success fw-bold me-1"></i> SLA-Backed Resolution</span>
                        <span><i class="ri-check-line text-success fw-bold me-1"></i> On-Site Photo Diagnostics</span>
                        <span><i class="ri-check-line text-success fw-bold me-1"></i> Digital Material Gate Passes</span>
                    </div>
                </div>

                <!-- Interactive Workflow Highlight Card -->
                <div class="col-lg-5">
                    <div class="card border-0 shadow-lg p-4" style="border-radius: 22px; background: #ffffff;">
                        <div class="d-flex justify-content-between align-items-center mb-3">
                            <span class="badge bg-success-subtle text-success fs-12 px-3 py-2 rounded-pill fw-bold">
                                <i class="ri-radar-line me-1"></i> Live Operations Engine
                            </span>
                            <small class="text-muted fw-semibold">Platform v4.0</small>
                        </div>
                        <h5 class="fw-bold text-dark mb-1">Automated Resolution Cycle</h5>
                        <p class="text-muted fs-13 mb-4">Every support call follows our strict 5-stage SLA automation pipeline:</p>

                        <div class="vstack gap-3">
                            <div class="p-3 rounded-3 bg-light border d-flex align-items-center gap-3">
                                <div class="rounded-circle bg-primary-subtle text-primary p-2 fs-18">
                                    <i class="ri-fingerprint-line"></i>
                                </div>
                                <div class="flex-grow-1">
                                    <h6 class="mb-0 fw-bold fs-14">Cryptographic ARN Logging</h6>
                                    <small class="text-muted fs-12">Instant tamper-proof ticket tracking</small>
                                </div>
                                <span class="badge bg-white text-dark border fs-11">Stage 1</span>
                            </div>

                            <div class="p-3 rounded-3 bg-light border d-flex align-items-center gap-3">
                                <div class="rounded-circle bg-info-subtle text-info p-2 fs-18">
                                    <i class="ri-stethoscope-line"></i>
                                </div>
                                <div class="flex-grow-1">
                                    <h6 class="mb-0 fw-bold fs-14">Mobile On-Site Diagnosis</h6>
                                    <small class="text-muted fs-12">Hardware inspection & photo evidence</small>
                                </div>
                                <span class="badge bg-white text-dark border fs-11">Stage 2</span>
                            </div>

                            <div class="p-3 rounded-3 bg-light border d-flex align-items-center gap-3">
                                <div class="rounded-circle bg-warning-subtle text-warning p-2 fs-18">
                                    <i class="ri-file-shield-2-line"></i>
                                </div>
                                <div class="flex-grow-1">
                                    <h6 class="mb-0 fw-bold fs-14">Two-Tier Quote Approval</h6>
                                    <small class="text-muted fs-12">Manager audited, client authorized</small>
                                </div>
                                <span class="badge bg-white text-dark border fs-11">Stage 3</span>
                            </div>

                            <div class="p-3 rounded-3 bg-light border d-flex align-items-center gap-3">
                                <div class="rounded-circle bg-success-subtle text-success p-2 fs-18">
                                    <i class="ri-qr-code-line"></i>
                                </div>
                                <div class="flex-grow-1">
                                    <h6 class="mb-0 fw-bold fs-14">Digital Material Gate Pass</h6>
                                    <small class="text-muted fs-12">Verified chain of custody handoff</small>
                                </div>
                                <span class="badge bg-white text-dark border fs-11">Stage 4</span>
                            </div>
                        </div>

                        <div class="mt-4 pt-2 text-center">
                            <a href="user/login.php" class="text-decoration-none fw-bold fs-13 text-primary">
                                Track active tickets in your private client portal <i class="ri-arrow-right-line"></i>
                            </a>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </header>

    <!-- ========================================================================= -->
    <!-- 3. METRICS BANNER                                                         -->
    <!-- ========================================================================= -->
    <section class="py-4 border-top border-bottom bg-white">
        <div class="container">
            <div class="row g-0 justify-content-center">
                <div class="col-6 col-md-3 metric-box">
                    <div class="metric-val">99.4%</div>
                    <div class="metric-label">First-Time Fix Rate</div>
                </div>
                <div class="col-6 col-md-3 metric-box">
                    <div class="metric-val">&lt; 4h</div>
                    <div class="metric-label">Avg. Field Dispatch</div>
                </div>
                <div class="col-6 col-md-3 metric-box">
                    <div class="metric-val">100%</div>
                    <div class="metric-label">Custody Traceability</div>
                </div>
                <div class="col-6 col-md-3 metric-box">
                    <div class="metric-val">5.0 ★</div>
                    <div class="metric-label">CSAT Satisfaction</div>
                </div>
            </div>
        </div>
    </section>

    <!-- ========================================================================= -->
    <!-- 4. HOW WE RESOLVE CLIENT CONCERNS (AUTOMATION ENGINE)                     -->
    <!-- ========================================================================= -->
    <section id="workflow" class="py-5 my-4">
        <div class="container">
            <div class="text-center mb-5 max-w-700 mx-auto">
                <span class="badge bg-primary-subtle text-primary px-3 py-2 rounded-pill fw-bold mb-2">
                    <i class="ri-cpu-line me-1"></i> Automation & Transparency
                </span>
                <h2 class="fw-bold text-dark fs-32">How We Resolve Your Hardware Concerns</h2>
                <p class="text-muted fs-16">
                    Our platform replaces manual paperwork with real-time audit trails, structured approvals, and verifiable chain-of-custody protocols.
                </p>
            </div>

            <div class="row g-4">
                <!-- Step 1 -->
                <div class="col-md-6 col-lg-3">
                    <div class="step-card">
                        <div class="step-number">01</div>
                        <h5 class="fw-bold text-dark mb-2">Instant Ticket Registration</h5>
                        <p class="text-muted fs-14 mb-0">
                            Raise service calls in seconds. Each request is assigned a Universal Canonical ARN, logging device serials and timestamps for permanent auditability.
                        </p>
                    </div>
                </div>

                <!-- Step 2 -->
                <div class="col-md-6 col-lg-3">
                    <div class="step-card">
                        <div class="step-number">02</div>
                        <h5 class="fw-bold text-dark mb-2">Certified Field Diagnostics</h5>
                        <p class="text-muted fs-14 mb-0">
                            Our field engineers arrive on-site with mobile diagnostic tools, logging symptom findings, root cause analysis, and high-resolution photo evidence.
                        </p>
                    </div>
                </div>

                <!-- Step 3 -->
                <div class="col-md-6 col-lg-3">
                    <div class="step-card">
                        <div class="step-number">03</div>
                        <h5 class="fw-bold text-dark mb-2">Transparent Quotations</h5>
                        <p class="text-muted fs-14 mb-0">
                            No hidden charges. Spare parts and labor quotes undergo Level-1 Manager review before reaching you for one-click digital authorization.
                        </p>
                    </div>
                </div>

                <!-- Step 4 -->
                <div class="col-md-6 col-lg-3">
                    <div class="step-card">
                        <div class="step-number">04</div>
                        <h5 class="fw-bold text-dark mb-2">Secure Material Gate Pass</h5>
                        <p class="text-muted fs-14 mb-0">
                            Equipped with tri-party signatures (Sender, Logistics, Client) and verification QR codes to safeguard enterprise hardware during transit.
                        </p>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- ========================================================================= -->
    <!-- 5. DYNAMIC SERVICES & SUPPORTED HARDWARE (FROM ADMIN DATABASE)            -->
    <!-- ========================================================================= -->
    <section id="services" class="py-5 bg-light border-top border-bottom">
        <div class="container">
            <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-end mb-5">
                <div>
                    <span class="badge bg-info-subtle text-info px-3 py-2 rounded-pill fw-bold mb-2">
                        <i class="ri-server-line me-1"></i> Hardware Catalog
                    </span>
                    <h2 class="fw-bold text-dark fs-32 mb-0">Supported Hardware & Service Solutions</h2>
                </div>
                <div class="mt-3 mt-md-0">
                    <a href="user/login.php" class="btn btn-outline-primary rounded-pill px-4 fw-semibold">
                        Request Service in Portal <i class="ri-arrow-right-line ms-1"></i>
                    </a>
                </div>
            </div>

            <div class="row g-4">
                <?php if (!empty($active_services)) { ?>
                    <?php foreach ($active_services as $srv) { 
                        $img_path = (!empty($srv['image']) && file_exists(__DIR__ . '/img/' . $srv['image']))
                                    ? 'img/' . htmlspecialchars($srv['image'])
                                    : 'img/logo.png';
                    ?>
                        <div class="col-sm-6 col-lg-4">
                            <div class="service-card card">
                                <div class="dis-product-img-wrap">
                                    <img src="<?php echo $img_path; ?>" alt="<?php echo htmlspecialchars($srv['name']); ?>" onerror="this.onerror=null; this.src='img/logo.png';">
                                </div>
                                <div class="service-body">
                                    <div>
                                        <div class="d-flex justify-content-between align-items-start gap-2 mb-2">
                                            <h5 class="fw-bold text-dark mb-0 dis-product-title"><?php echo htmlspecialchars($srv['name']); ?></h5>
                                            <?php if ((float)$srv['price'] > 0) { ?>
                                                <span class="badge bg-success-subtle text-success fw-bold fs-12 tabular-nums">
                                                    ₹<?php echo number_format((float)$srv['price'], 2); ?>
                                                </span>
                                            <?php } ?>
                                        </div>
                                        <p class="text-muted fs-13 mb-3" style="white-space: pre-line;">
                                            <?php echo htmlspecialchars($srv['detail'] ?? 'Comprehensive diagnostic & component-level maintenance.'); ?>
                                        </p>
                                    </div>
                                    <div class="pt-3 border-top d-flex justify-content-between align-items-center gap-2">
                                        <small class="text-muted"><i class="ri-shield-check-line text-primary me-1"></i> AMC Eligible</small>
                                        <div class="d-flex gap-2 align-items-center">
                                            <a href="user/cart.php?add=<?php echo (int)$srv['sno']; ?>" class="btn btn-sm btn-success dis-btn-touch px-3">Buy Now</a>
                                            <a href="user/login.php" class="text-primary fw-bold fs-13 text-decoration-none d-inline-flex align-items-center">
                                                Book Service <i class="ri-arrow-right-line ms-1"></i>
                                            </a>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    <?php } ?>
                <?php } else { ?>
                    <!-- Default Corporate Solutions if database has no active products -->
                    <div class="col-md-4">
                        <div class="service-card p-4">
                            <div class="step-number bg-primary-subtle text-primary"><i class="ri-computer-line"></i></div>
                            <h5 class="fw-bold text-dark">Laptops & Workstations</h5>
                            <p class="text-muted fs-14">Screen replacements, motherboard repairs, chipset reflowing, and performance upgrades.</p>
                            <a href="user/login.php" class="text-primary fw-bold text-decoration-none fs-14">Raise Request &rarr;</a>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="service-card p-4">
                            <div class="step-number bg-info-subtle text-info"><i class="ri-server-line"></i></div>
                            <h5 class="fw-bold text-dark">Enterprise Servers & Racks</h5>
                            <p class="text-muted fs-14">24/7 mission-critical server maintenance, RAID troubleshooting, and power supply repairs.</p>
                            <a href="user/login.php" class="text-primary fw-bold text-decoration-none fs-14">Raise Request &rarr;</a>
                        </div>
                    </div>
                    <div class="col-md-4">
                        <div class="service-card p-4">
                            <div class="step-number bg-success-subtle text-success"><i class="ri-shield-star-line"></i></div>
                            <h5 class="fw-bold text-dark">Comprehensive AMC Contracts</h5>
                            <p class="text-muted fs-14">Scheduled preventive maintenance, dedicated service managers, and priority SLA resolution.</p>
                            <a href="user/login.php" class="text-primary fw-bold text-decoration-none fs-14">Raise Request &rarr;</a>
                        </div>
                    </div>
                <?php } ?>
            </div>
        </div>
    </section>

    <!-- ========================================================================= -->
    <!-- 6. CALL TO ACTION BANNER                                                  -->
    <!-- ========================================================================= -->
    <section class="py-5">
        <div class="container">
            <div class="cta-banner">
                <div class="row align-items-center">
                    <div class="col-lg-8">
                        <h2 class="fw-bold mb-3 text-white fs-36">Ready for Zero-Downtime Hardware Support?</h2>
                        <p class="fs-16 text-white-50 mb-4 mb-lg-0 pe-lg-4">
                            Log in to your private client portal to raise new tickets, authorize quotes, and inspect live diagnostic reports. New client? Register in less than 60 seconds.
                        </p>
                    </div>
                    <div class="col-lg-4 text-lg-end">
                        <div class="d-flex flex-column flex-sm-row justify-content-lg-end gap-3">
                            <a href="user/login.php" class="btn btn-light btn-lg rounded-pill px-4 fw-bold text-primary shadow">
                                Client Sign In
                            </a>
                            <a href="user/register.php" class="btn btn-outline-light btn-lg rounded-pill px-4 fw-bold">
                                Register Account
                            </a>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>

    <!-- ========================================================================= -->
    <!-- 7. CONTACT & FOOTER                                                       -->
    <!-- ========================================================================= -->
    <footer id="contact" class="footer-custom">
        <div class="container">
            <div class="row g-5 mb-5">
                <div class="col-lg-4">
                    <div class="d-flex align-items-center gap-3 mb-3">
                        <img src="<?php echo $company_logo; ?>" alt="Logo" style="height: 44px; filter: brightness(0) invert(1);" onerror="this.onerror=null; this.style.display='none';">
                        <h5 class="fw-bold text-white mb-0"><?php echo $company_name; ?></h5>
                    </div>
                    <p class="fs-13 text-secondary mb-4">
                        Enterprise Field Service Management (FSM) platform delivering automated hardware ticketing, transparent quotation auditing, and digital custody tracking.
                    </p>
                    <div class="d-flex align-items-center gap-2">
                        <span class="badge bg-success-subtle text-success px-3 py-2 rounded-pill fs-12 fw-bold">
                            <i class="ri-shield-check-line me-1"></i> 100% Private & Audited
                        </span>
                    </div>
                </div>

                <div class="col-6 col-lg-2">
                    <h6 class="text-white fw-bold mb-3">Client Quick Links</h6>
                    <ul class="list-unstyled vstack gap-2 fs-13">
                        <li><a href="user/login.php" class="text-secondary text-decoration-none hover-white">Client Portal Sign In</a></li>
                        <li><a href="user/register.php" class="text-secondary text-decoration-none hover-white">New Client Registration</a></li>
                        <li><a href="#workflow" class="text-secondary text-decoration-none hover-white">Automation Lifecycle</a></li>
                        <li><a href="#services" class="text-secondary text-decoration-none hover-white">Supported Hardware</a></li>
                    </ul>
                </div>

                <div class="col-6 col-lg-3">
                    <h6 class="text-white fw-bold mb-3">Corporate Office</h6>
                    <p class="fs-13 text-secondary mb-2">
                        <i class="ri-map-pin-line text-primary me-2"></i> <?php echo $company_address; ?>
                    </p>
                    <p class="fs-13 text-secondary mb-2">
                        <i class="ri-phone-line text-primary me-2"></i> Helpline: <?php echo $company_phone; ?>
                    </p>
                    <p class="fs-13 text-secondary mb-0">
                        <i class="ri-mail-line text-primary me-2"></i> Support: <?php echo $company_email; ?>
                    </p>
                </div>

                <div class="col-lg-3">
                    <h6 class="text-white fw-bold mb-3">Operating Hours</h6>
                    <p class="fs-13 text-secondary mb-1">
                        <strong>Monday – Saturday:</strong> 9:00 AM – 7:30 PM
                    </p>
                    <p class="fs-13 text-secondary mb-3">
                        <strong>Emergency SLA:</strong> 24/7 on-call dispatch for AMC clients.
                    </p>
                    <div class="pt-2">
                        <a href="user/login.php" class="btn btn-outline-light btn-sm rounded-pill px-3">
                            <i class="ri-customer-service-2-line me-1"></i> Open Support Desk
                        </a>
                    </div>
                </div>
            </div>

            <div class="pt-4 border-top border-secondary border-opacity-25 d-flex flex-column flex-sm-row justify-content-between align-items-center gap-2">
                <small class="text-secondary">
                    &copy; <?php echo date('Y'); ?> <?php echo $company_name; ?>. All rights reserved.
                </small>
                <small class="text-secondary">
                    Powered by Enterprise FSM v4.0.0 &bull; Private Multi-Tenant Architecture
                </small>
            </div>
        </div>
    </footer>

</body>
</html>
