<?php
require_once __DIR__ . '/config.php';
?>
<!-- Top Notification / Contact Strip -->
<div class="top-bar">
    <div class="site-container top-bar-inner">
        <div class="top-bar-left">
            <span><i class="fa-solid fa-location-dot"></i> Bani Park, Jaipur, Rajasthan</span>
            <span class="top-bar-separator">•</span>
            <a href="mailto:<?php echo EMAIL_CONTACT; ?>" class="top-bar-link">
                <i class="fa-solid fa-envelope"></i> <?php echo EMAIL_CONTACT; ?>
            </a>
        </div>
        <div class="top-bar-right">
            <span class="support-badge"><i class="fa-solid fa-headset"></i> 24x7 IT Support</span>
            <span class="top-bar-separator">•</span>
            <a href="tel:<?php echo PHONE_CALL_LINK; ?>" class="top-bar-link highlight">
                <i class="fa-solid fa-phone-volume"></i> <?php echo PHONE_PRIMARY; ?>
            </a>
        </div>
    </div>
</div>

<!-- Main Sticky Header & Navigation -->
<header class="site-header" id="siteHeader">
    <div class="site-container nav-container">
        <!-- Brand Logo -->
        <a href="index.php" class="brand-logo" aria-label="Data Integrated Solutions Home">
            <picture>
                <source srcset="assets/images/logo.webp" type="image/webp">
                <img src="assets/images/logo.png" alt="Data Integrated Solutions (DIS)" class="site-logo-img" width="55" height="46" decoding="async">
            </picture>
            <div class="logo-text">
                <span class="brand-name">DATA INTEGRATED</span>
                <span class="brand-sub">SOLUTIONS</span>
            </div>
        </a>

        <!-- Desktop Navigation Links -->
        <nav class="desktop-nav" aria-label="Primary Navigation">
            <ul class="nav-menu">
                <?php foreach ($nav_items as $file => $item): ?>
                    <li class="nav-item">
                        <a href="<?php echo $item['href']; ?>" class="nav-link <?php echo is_active($file); ?>">
                            <?php echo $item['title']; ?>
                        </a>
                    </li>
                <?php endforeach; ?>
            </ul>
        </nav>

        <!-- Header CTA Actions -->
        <div class="header-actions">
            <a href="contact.php" class="btn btn-primary btn-sm btn-header">
                <span>Get in Touch</span>
                <i class="fa-solid fa-arrow-right"></i>
            </a>
            
            <!-- Mobile Menu Hamburger Button -->
            <button class="hamburger-btn" id="hamburgerBtn" aria-label="Toggle Navigation Menu" aria-expanded="false">
                <span class="hamburger-line"></span>
                <span class="hamburger-line"></span>
                <span class="hamburger-line"></span>
            </button>
        </div>
    </div>
</header>

<!-- Mobile Navigation Drawer -->
<div class="mobile-drawer" id="mobileDrawer">
    <div class="mobile-drawer-overlay" id="drawerOverlay"></div>
    <div class="mobile-drawer-panel">
        <div class="drawer-header">
            <a href="index.php" class="brand-logo" aria-label="DIS Home">
                <picture>
                    <source srcset="assets/images/logo.webp" type="image/webp">
                    <img src="assets/images/logo.png" alt="DIS" class="site-logo-img" width="46" height="38" decoding="async">
                </picture>
                <div class="logo-text">
                    <span class="brand-name">DATA INTEGRATED</span>
                    <span class="brand-sub">SOLUTIONS</span>
                </div>
            </a>
            <button class="drawer-close-btn" id="drawerCloseBtn" aria-label="Close Menu">
                <i class="fa-solid fa-xmark"></i>
            </button>
        </div>
        
        <ul class="drawer-menu">
            <?php foreach ($nav_items as $file => $item): ?>
                <li class="drawer-item">
                    <a href="<?php echo $item['href']; ?>" class="drawer-link <?php echo is_active($file); ?>">
                        <span><?php echo $item['title']; ?></span>
                        <i class="fa-solid fa-chevron-right"></i>
                    </a>
                </li>
            <?php endforeach; ?>
        </ul>

        <div class="drawer-footer">
            <div class="drawer-contact-card">
                <div class="contact-icon"><i class="fa-solid fa-phone"></i></div>
                <div>
                    <div class="label">Direct Support Line</div>
                    <a href="tel:<?php echo PHONE_CALL_LINK; ?>" class="val"><?php echo PHONE_PRIMARY; ?></a>
                </div>
            </div>
            <a href="contact.php" class="btn btn-primary btn-block">
                <span>Request Free Consultation</span>
                <i class="fa-solid fa-arrow-right"></i>
            </a>
        </div>
    </div>
</div>
