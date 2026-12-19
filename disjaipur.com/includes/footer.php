<?php
require_once __DIR__ . '/config.php';
?>
<!-- Global Site Footer -->
<footer class="site-footer">
    <div class="site-container footer-top">
        <div class="footer-grid">
            <!-- Col 1: About DIS -->
            <div class="footer-col footer-col-brand">
                <a href="index.php" class="footer-logo">
                    <picture>
                        <source srcset="assets/images/logo-white.webp" type="image/webp">
                        <img src="assets/images/logo-white.png" alt="Data Integrated Solutions (DIS)" class="site-logo-img footer-logo-img" width="50" height="42" loading="lazy" decoding="async">
                    </picture>
                    <div class="logo-text">
                        <span class="brand-name">DATA INTEGRATED</span>
                        <span class="brand-sub">SOLUTIONS</span>
                    </div>
                </a>
                <p class="footer-desc">
                    We are experts in solution designing of IT Infrastructure like Server, Network, and Security. Our certified engineers handle your assigned projects prudently, ensuring 99.9% uptime.
                </p>
                <div class="footer-contact-mini">
                    <div class="mini-item">
                        <i class="fa-solid fa-location-dot"></i>
                        <span><?php echo OFFICE_ADDRESS; ?></span>
                    </div>
                    <div class="mini-item">
                        <i class="fa-solid fa-phone"></i>
                        <a href="tel:<?php echo PHONE_CALL_LINK; ?>"><?php echo PHONE_PRIMARY; ?></a>
                    </div>
                </div>
            </div>

            <!-- Col 2: Quick Links -->
            <div class="footer-col">
                <h3 class="footer-heading">Quick Links</h3>
                <ul class="footer-links">
                    <li><a href="index.php"><i class="fa-solid fa-chevron-right"></i> Home</a></li>
                    <li><a href="about.php"><i class="fa-solid fa-chevron-right"></i> About Us</a></li>
                    <li><a href="solutions.php"><i class="fa-solid fa-chevron-right"></i> Solutions & Products</a></li>
                    <li><a href="contact.php"><i class="fa-solid fa-chevron-right"></i> Contact Us</a></li>
                </ul>
            </div>

            <!-- Col 3: Key Solutions -->
            <div class="footer-col">
                <h3 class="footer-heading">Our Expertise</h3>
                <ul class="footer-links">
                    <li><a href="solutions.php#cyber-security"><i class="fa-solid fa-chevron-right"></i> Cyber Security & Firewalls</a></li>
                    <li><a href="solutions.php#server-storage"><i class="fa-solid fa-chevron-right"></i> Server & Data Storage</a></li>
                    <li><a href="solutions.php#smart-class"><i class="fa-solid fa-chevron-right"></i> Smart Class & Conferencing</a></li>
                    <li><a href="solutions.php#cctv-surveillance"><i class="fa-solid fa-chevron-right"></i> CCTV & Surveillance</a></li>
                    <li><a href="solutions.php#amc-maintenance"><i class="fa-solid fa-chevron-right"></i> 24x7 AMC & Maintenance</a></li>
                </ul>
            </div>

            <!-- Col 4: Connect & Socials -->
            <div class="footer-col">
                <h3 class="footer-heading">Let’s Connect!</h3>
                <p class="footer-call-prompt">Call Us Today for Immediate Consultation:</p>
                <a href="tel:<?php echo PHONE_CALL_LINK; ?>" class="footer-phone-highlight">
                    <i class="fa-solid fa-phone-volume"></i>
                    <span><?php echo PHONE_PRIMARY; ?></span>
                </a>
                
                <div class="footer-social-links">
                    <a href="https://facebook.com" target="_blank" rel="noopener noreferrer" class="social-icon" aria-label="Facebook">
                        <i class="fa-brands fa-facebook-f"></i>
                    </a>
                    <a href="https://twitter.com" target="_blank" rel="noopener noreferrer" class="social-icon" aria-label="Twitter">
                        <i class="fa-brands fa-x-twitter"></i>
                    </a>
                    <a href="https://youtube.com" target="_blank" rel="noopener noreferrer" class="social-icon" aria-label="YouTube">
                        <i class="fa-brands fa-youtube"></i>
                    </a>
                    <a href="https://linkedin.com" target="_blank" rel="noopener noreferrer" class="social-icon" aria-label="LinkedIn">
                        <i class="fa-brands fa-linkedin-in"></i>
                    </a>
                </div>

                <div class="footer-newsletter">
                    <span class="secure-badge"><i class="fa-solid fa-shield-halved"></i> Trusted IT Partner Since 2012</span>
                </div>
            </div>
        </div>
    </div>

    <!-- Bottom Copyright Bar -->
    <div class="footer-bottom">
        <div class="site-container footer-bottom-inner">
            <div class="copyright-text">
                Copyright &copy; <?php echo date('Y'); ?> DIS Jaipur. All Rights Reserved.
            </div>
            <div class="powered-text">
                Powered by <a href="index.php">DIS Jaipur</a>
            </div>
        </div>
    </div>
</footer>

<!-- Include Floating WhatsApp Action -->
<?php require_once __DIR__ . '/whatsapp-float.php'; ?>

<!-- Main JavaScript Bundle -->
<script src="<?php echo htmlspecialchars(asset_url('assets/js/main.js'), ENT_QUOTES, 'UTF-8'); ?>" defer></script>
</body>
</html>
