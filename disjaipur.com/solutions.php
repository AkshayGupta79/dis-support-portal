<?php
$page_title = "Solutions & Products | Enterprise IT Infrastructure";
$meta_description = "Explore innovative IT solutions by DIS Jaipur: Smart Class & Video Conferencing, CCTV Surveillance, Corporate Workstations, Cyber Security & Data Security.";
require_once __DIR__ . '/includes/header.php';
?>

<!-- Subpage Hero Banner -->
<section class="page-banner">
    <div class="site-container">
        <div class="banner-content">
            <div class="banner-breadcrumbs">
                <a href="index.php"><i class="fa-solid fa-house"></i> Home</a>
                <span>/</span>
                <span>Solutions</span>
            </div>
            <h1 class="banner-title">Solutions &amp; Products</h1>
            <p class="banner-lead">
                To develop and maintain long and trustful relationships with our clients through our commitment to providing them with the highest quality of innovative IT solutions.
            </p>
        </div>
    </div>
</section>

<!-- Products Section -->
<section class="section-py bg-white">
    <div class="site-container">
        <div class="section-header">
            <span class="section-badge">Hardware &amp; Systems</span>
            <h2 class="section-title">OUR PRODUCTS</h2>
            <p class="section-subtitle">
                Engineered for maximum reliability, enterprise-level performance, and seamless compliance across all operational environments.
            </p>
        </div>

        <div class="products-grid">
            <!-- Product 1: Smart Class & Video Conferencing -->
            <div class="product-card" id="smart-class">
                <div class="product-thumb-wrapper">
                    <picture>
                        <source srcset="assets/images/prod-smart-class.webp" type="image/webp">
                        <img src="assets/images/prod-smart-class.png" alt="Smart Class &amp; Video Conferencing Solutions" width="510" height="330" loading="lazy" decoding="async">
                    </picture>
                </div>
                <div class="product-body">
                    <h3 class="product-title">SMART CLASS &amp; VIDEO CONFERENCING</h3>
                    <ul class="product-feature-list">
                        <li class="product-feature-item"><i class="fa-solid fa-check"></i> <span>Interactive Touch Display 65", 75", 86"</span></li>
                        <li class="product-feature-item"><i class="fa-solid fa-check"></i> <span>Full HD PTZ Conferencing Cameras</span></li>
                        <li class="product-feature-item"><i class="fa-solid fa-check"></i> <span>Digital Smart Podiums &amp; AV Lecterns</span></li>
                        <li class="product-feature-item"><i class="fa-solid fa-check"></i> <span>Studio Microphones &amp; Array Systems</span></li>
                        <li class="product-feature-item"><i class="fa-solid fa-check"></i> <span>Enterprise Speakerphones &amp; DSPs</span></li>
                        <li class="product-feature-item"><i class="fa-solid fa-check"></i> <span>High-Res Document Scanners</span></li>
                    </ul>
                    <a href="contact.php?interest=smart-class" class="btn btn-primary product-btn">
                        <span>CONTACT NOW</span>
                        <i class="fa-solid fa-arrow-right"></i>
                    </a>
                </div>
            </div>

            <!-- Product 2: CCTV & Video Door Phone -->
            <div class="product-card" id="cctv-surveillance">
                <div class="product-thumb-wrapper">
                    <picture>
                        <source srcset="assets/images/prod-cctv.webp" type="image/webp">
                        <img src="assets/images/prod-cctv.png" alt="CCTV &amp; Video Door Phone Surveillance" width="500" height="330" loading="lazy" decoding="async">
                    </picture>
                </div>
                <div class="product-body">
                    <h3 class="product-title">CCTV &amp; VIDEO DOOR PHONE</h3>
                    <ul class="product-feature-list">
                        <li class="product-feature-item"><i class="fa-solid fa-check"></i> <span>PTZ (Pan-Tilt-Zoom) Optical Cameras</span></li>
                        <li class="product-feature-item"><i class="fa-solid fa-check"></i> <span>Industrial Box &amp; Bullet Cameras</span></li>
                        <li class="product-feature-item"><i class="fa-solid fa-check"></i> <span>Vandal-Resistant Dome Cameras</span></li>
                        <li class="product-feature-item"><i class="fa-solid fa-check"></i> <span>High-Def Network IP Surveillance</span></li>
                        <li class="product-feature-item"><i class="fa-solid fa-check"></i> <span>Multi-Apartment Video Door Phones</span></li>
                        <li class="product-feature-item"><i class="fa-solid fa-check"></i> <span>NVR / DVR Storage &amp; Remote Access</span></li>
                    </ul>
                    <a href="contact.php?interest=cctv" class="btn btn-primary product-btn">
                        <span>CONTACT NOW</span>
                        <i class="fa-solid fa-arrow-right"></i>
                    </a>
                </div>
            </div>

            <!-- Product 3: Home & Business Computers -->
            <div class="product-card" id="server-storage">
                <div class="product-thumb-wrapper">
                    <picture>
                        <source srcset="assets/images/prod-computers.webp" type="image/webp">
                        <img src="assets/images/prod-computers.png" alt="Home &amp; Business Computers and Enterprise Servers" width="500" height="330" loading="lazy" decoding="async">
                    </picture>
                </div>
                <div class="product-body">
                    <h3 class="product-title">HOME &amp; BUSINESS COMPUTERS</h3>
                    <ul class="product-feature-list">
                        <li class="product-feature-item"><i class="fa-solid fa-check"></i> <span>Workstations, Desktops &amp; Laptops</span></li>
                        <li class="product-feature-item"><i class="fa-solid fa-check"></i> <span>Enterprise Rack &amp; Tower Servers</span></li>
                        <li class="product-feature-item"><i class="fa-solid fa-check"></i> <span>Thin Clients &amp; Zero Clients</span></li>
                        <li class="product-feature-item"><i class="fa-solid fa-check"></i> <span>Cloud Computing Deployments</span></li>
                        <li class="product-feature-item"><i class="fa-solid fa-check"></i> <span>Virtual Machine (VM) Environments</span></li>
                        <li class="product-feature-item"><i class="fa-solid fa-check"></i> <span>High-Speed Network Switches</span></li>
                    </ul>
                    <a href="contact.php?interest=computers" class="btn btn-primary product-btn">
                        <span>CONTACT NOW</span>
                        <i class="fa-solid fa-arrow-right"></i>
                    </a>
                </div>
            </div>

            <!-- Product 4: Cyber Security -->
            <div class="product-card" id="cyber-security">
                <div class="product-thumb-wrapper" style="background: linear-gradient(135deg, #0A1128 0%, #1E3A8A 100%); display: flex; align-items: center; justify-content: center;">
                    <i class="fa-solid fa-shield-halved" style="font-size: 4.8rem; color: #60A5FA; opacity: 0.9;"></i>
                </div>
                <div class="product-body">
                    <h3 class="product-title">CYBER SECURITY</h3>
                    <ul class="product-feature-list">
                        <li class="product-feature-item"><i class="fa-solid fa-check"></i> <span>Next-Gen Firewalls (NGFW)</span></li>
                        <li class="product-feature-item"><i class="fa-solid fa-check"></i> <span>DLP | WAF | VAPT Assessments</span></li>
                        <li class="product-feature-item"><i class="fa-solid fa-check"></i> <span>Mail Server &amp; Anti-Spam Security</span></li>
                        <li class="product-feature-item"><i class="fa-solid fa-check"></i> <span>EDR / XDR End Point Protection</span></li>
                        <li class="product-feature-item"><i class="fa-solid fa-check"></i> <span>ZTNA (Zero Trust Network Access)</span></li>
                        <li class="product-feature-item"><i class="fa-solid fa-check"></i> <span>Encrypted Remote VPN Tunnels</span></li>
                    </ul>
                    <a href="contact.php?interest=cyber-security" class="btn btn-primary product-btn">
                        <span>CONTACT NOW</span>
                        <i class="fa-solid fa-arrow-right"></i>
                    </a>
                </div>
            </div>

            <!-- Product 5: Data Security -->
            <div class="product-card" id="data-security">
                <div class="product-thumb-wrapper" style="background: linear-gradient(135deg, #064E3B 0%, #065F46 100%); display: flex; align-items: center; justify-content: center;">
                    <i class="fa-solid fa-hard-drive" style="font-size: 4.8rem; color: #34D399; opacity: 0.9;"></i>
                </div>
                <div class="product-body">
                    <h3 class="product-title">DATA SECURITY</h3>
                    <ul class="product-feature-list">
                        <li class="product-feature-item"><i class="fa-solid fa-check"></i> <span>Automated Cloud Backup Systems</span></li>
                        <li class="product-feature-item"><i class="fa-solid fa-check"></i> <span>Synology / QNAP NAS Storage</span></li>
                        <li class="product-feature-item"><i class="fa-solid fa-check"></i> <span>Enterprise DLP &amp; Ransomware Defense</span></li>
                        <li class="product-feature-item"><i class="fa-solid fa-check"></i> <span>VMware &amp; Hyper-V Virtualization</span></li>
                        <li class="product-feature-item"><i class="fa-solid fa-check"></i> <span>Disaster Recovery &amp; Failover</span></li>
                        <li class="product-feature-item"><i class="fa-solid fa-check"></i> <span>Data Encryption At-Rest &amp; In-Transit</span></li>
                    </ul>
                    <a href="contact.php?interest=data-security" class="btn btn-primary product-btn">
                        <span>CONTACT NOW</span>
                        <i class="fa-solid fa-arrow-right"></i>
                    </a>
                </div>
            </div>
        </div>
    </div>
</section>

<!-- Core Services Section (6 Circular Icon Cards) -->
<section class="section-py bg-soft" id="amc-maintenance">
    <div class="site-container">
        <div class="section-header">
            <span class="section-badge">Service Lifecycle</span>
            <h2 class="section-title">Our Services</h2>
            <p class="section-subtitle">Comprehensive end-to-end IT lifecycle support from architecture and deployment to ongoing annual maintenance.</p>
        </div>

        <div class="solution-services-grid">
            <div class="solution-service-card">
                <div class="solution-service-icon"><i class="fa-solid fa-clock-rotate-left"></i></div>
                <div class="solution-service-title">Implementation</div>
            </div>

            <div class="solution-service-card">
                <div class="solution-service-icon"><i class="fa-solid fa-user-tie"></i></div>
                <div class="solution-service-title">Consultancy</div>
            </div>

            <div class="solution-service-card">
                <div class="solution-service-icon"><i class="fa-solid fa-rotate"></i></div>
                <div class="solution-service-title">Renewal</div>
            </div>

            <div class="solution-service-card">
                <div class="solution-service-icon"><i class="fa-solid fa-rocket"></i></div>
                <div class="solution-service-title">Installation</div>
            </div>

            <div class="solution-service-card">
                <div class="solution-service-icon"><i class="fa-solid fa-file-contract"></i></div>
                <div class="solution-service-title">Licensing</div>
            </div>

            <div class="solution-service-card">
                <div class="solution-service-icon"><i class="fa-solid fa-boxes-packing"></i></div>
                <div class="solution-service-title">Annual Maintenance (AMC)</div>
            </div>
        </div>
    </div>
</section>

<!-- Callout Banner -->
<section class="server-mid-banner">
    <div class="site-container">
        <h2>Need a Custom Infrastructure Design?</h2>
        <p>
            Whether you are outfitting a new commercial office in Jaipur or upgrading your campus network backbone, our senior IT architects offer comprehensive on-site audits and solution blueprints.
        </p>
        <a href="contact.php" class="btn btn-primary btn-lg">
            <span>Schedule Site Assessment</span>
            <i class="fa-solid fa-arrow-right"></i>
        </a>
    </div>
</section>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
