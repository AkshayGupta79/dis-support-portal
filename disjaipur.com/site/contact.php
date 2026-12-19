<?php
define('DIS_APP', true);
$page_title = "Contact Us | Get in Touch with DIS Jaipur";
$meta_description = "Connect with Data Integrated Solutions (DIS) Jaipur. Located in Bani Park. Call +91 8742004000 or chat on WhatsApp for immediate IT consultation.";

require_once __DIR__ . '/includes/config.php';

$csrf_token = dis_csrf_token();
$form_error = '';
$form_values = [
    'name' => '',
    'email' => '',
    'phone' => '',
    'subject' => '',
    'message' => '',
];

// Server-side fallback redirect to WhatsApp if JavaScript is disabled
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'POST') {
    if (!dis_verify_csrf($_POST['csrf_token'] ?? '')) {
        $form_error = 'Your session expired. Please refresh and submit your inquiry again.';
    } else {
        $name = mb_substr(trim((string)($_POST['name'] ?? '')), 0, 120);
        $email = mb_substr(trim((string)($_POST['email'] ?? '')), 0, 160);
        $phone = mb_substr(trim((string)($_POST['phone'] ?? '')), 0, 30);
        $subject = mb_substr(trim((string)($_POST['subject'] ?? '')), 0, 160);
        $message = mb_substr(trim((string)($_POST['message'] ?? '')), 0, 2000);

        $form_values = compact('name', 'email', 'phone', 'subject', 'message');

        if ($name === '' || $email === '' || $message === '') {
            $form_error = 'Please fill in all required fields (Name, Email, and Message).';
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $form_error = 'Please enter a valid business email address.';
        } else {
            $wa_text = "*New Inquiry — DIS Jaipur*\n"
                     . "----------------------------------------\n"
                     . "*Full Name:* " . $name . "\n"
                     . "*Email:* " . $email . "\n"
                     . "*Phone:* " . ($phone !== '' ? $phone : 'Not provided') . "\n"
                     . "*Subject:* " . ($subject !== '' ? $subject : 'General IT Inquiry') . "\n"
                     . "*Message:* " . $message . "\n"
                     . "----------------------------------------";

            $wa_url = "https://wa.me/918742004000?text=" . urlencode($wa_text);
            header("Location: " . $wa_url);
            exit;
        }
    }
}

// Pre-fill subject if directed from a product page
$preset_interest = $_GET['interest'] ?? '';
$preset_subject = $form_values['subject'];
if ($preset_subject === '') {
    if ($preset_interest === 'smart-class') $preset_subject = 'Inquiry: Smart Class & Video Conferencing';
    elseif ($preset_interest === 'cctv') $preset_subject = 'Inquiry: CCTV & Video Door Phone';
    elseif ($preset_interest === 'computers') $preset_subject = 'Inquiry: Home & Business Computers';
    elseif ($preset_interest === 'cyber-security') $preset_subject = 'Inquiry: Cyber Security Solutions';
    elseif ($preset_interest === 'data-security') $preset_subject = 'Inquiry: Data Security & Backup';
}

require_once __DIR__ . '/includes/header.php';
?>

<!-- Subpage Hero Banner -->
<section class="page-banner">
    <div class="site-container">
        <div class="banner-content">
            <div class="banner-breadcrumbs">
                <a href="index.php"><i class="fa-solid fa-house"></i> Home</a>
                <span>/</span>
                <span>Contact Us</span>
            </div>
            <h1 class="banner-title">Contact Us</h1>
            <p class="banner-lead">
                A dedicated team ready to architect, secure, and maintain your IT infrastructure. Reach out to us today for personalized solutions and zero-downtime support.
            </p>
        </div>
    </div>
</section>

<!-- Direct Communication & Contact Cards -->
<section class="section-py bg-white">
    <div class="site-container">
        <div class="section-header">
            <span class="section-badge">Direct Communication</span>
            <h2 class="section-title">Get in Touch</h2>
            <p class="section-subtitle">We are just one call, email, or WhatsApp message away to assist with all your enterprise technology needs.</p>
        </div>

        <div class="contact-social-strip">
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

        <div class="contact-cards-grid">
            <!-- Location Card -->
            <div class="contact-info-card">
                <div class="contact-card-icon">
                    <i class="fa-solid fa-location-dot"></i>
                </div>
                <h3 class="contact-card-title">Our Office</h3>
                <div class="contact-card-detail">
                    273, Kali Das Marg, Sindhi Colony,<br>
                    Bani Park, Jaipur, Rajasthan 302016
                    <a href="https://maps.google.com/?q=273,+Kali+Das+Marg,+Sindhi+Colony,+Bani+Park,+Jaipur,+Rajasthan+302016" target="_blank" rel="noopener noreferrer">
                        View on Google Maps &rarr;
                    </a>
                </div>
            </div>

            <!-- Call Us Card -->
            <div class="contact-info-card">
                <div class="contact-card-icon">
                    <i class="fa-solid fa-phone"></i>
                </div>
                <h3 class="contact-card-title">Call Us Direct</h3>
                <div class="contact-card-detail">
                    <a href="tel:+918742004000">+91 87420 04000</a>
                    <a href="tel:+919983655643">+91 99836 55643</a>
                    <span style="font-size: 0.84rem; color: var(--color-text-muted); display: block; margin-top: 6px;">Available 24x7 for Enterprise Support</span>
                </div>
            </div>

            <!-- WhatsApp Chat Card -->
            <div class="contact-info-card">
                <div class="contact-card-icon" style="color: #25D366; background: rgba(37, 211, 102, 0.12);">
                    <i class="fa-brands fa-whatsapp"></i>
                </div>
                <h3 class="contact-card-title">Direct WhatsApp</h3>
                <div class="contact-card-detail">
                    <a href="<?php echo WHATSAPP_LINK; ?>" target="_blank" rel="noopener noreferrer" style="color: #059669;">
                        +91 87420 04000
                    </a>
                    <span style="font-size: 0.84rem; color: var(--color-text-muted); display: block; margin-top: 6px;">Instant chat with Senior IT Architect</span>
                </div>
            </div>
        </div>
    </div>
</section>

<!-- Full Map Embed -->
<section style="padding: 0; background: var(--color-surface-soft); border-top: 1px solid var(--border-light); border-bottom: 1px solid var(--border-light);">
    <div style="width: 100%; height: 420px; overflow: hidden;">
        <iframe 
            src="<?php echo MAP_EMBED_URL; ?>" 
            width="100%" 
            height="420" 
            style="border:0;" 
            allowfullscreen="" 
            loading="lazy" 
            referrerpolicy="no-referrer-when-downgrade" 
            title="Google Maps Location DIS Jaipur">
        </iframe>
    </div>
</section>

<!-- Send us a Message Form Section (Direct WhatsApp Action) -->
<section class="section-py bg-white" id="message-form">
    <div class="site-container">
        <div class="section-header">
            <span class="section-badge"><i class="fa-brands fa-whatsapp" style="margin-right: 6px; color: #25D366;"></i> Instant WhatsApp Connect</span>
            <h2 class="section-title">Send Us Your Requirement</h2>
            <p class="section-subtitle">Fill in your requirements below and connect directly with our IT team on WhatsApp with a pre-formatted message.</p>
        </div>

        <div class="contact-form-section">
            <?php if ($form_error !== ''): ?>
                <div style="margin-bottom: 24px; padding: 16px 20px; background: #FEF2F2; border: 1px solid #FECACA; color: #991B1B; border-radius: var(--radius-sm); font-weight: 600;">
                    <?php echo e($form_error); ?>
                </div>
            <?php endif; ?>
            <div id="formFeedback" style="display: none; margin-bottom: 24px; padding: 16px 20px; background: #ECFDF5; border: 1px solid #A7F3D0; color: #065F46; border-radius: var(--radius-sm); font-weight: 600;"></div>

            <form id="contactForm" action="contact.php#message-form" method="POST" class="contact-form">
                <input type="hidden" name="csrf_token" value="<?php echo e($csrf_token); ?>">
                <div class="form-group">
                    <label for="name" class="form-label">Full Name <span style="color: #DC2626;">*</span></label>
                    <input type="text" id="name" name="name" class="form-control" placeholder="e.g. Mr. Rajesh Sharma" maxlength="120" value="<?php echo e($form_values['name']); ?>" required>
                </div>

                <div class="form-group">
                    <label for="email" class="form-label">Business Email <span style="color: #DC2626;">*</span></label>
                    <input type="email" id="email" name="email" class="form-control" placeholder="e.g. rajesh@company.com" maxlength="160" value="<?php echo e($form_values['email']); ?>" required>
                </div>

                <div class="form-group">
                    <label for="phone" class="form-label">Phone Number (Optional)</label>
                    <input type="tel" id="phone" name="phone" class="form-control" placeholder="e.g. +91 98290 12345" maxlength="30" value="<?php echo e($form_values['phone']); ?>">
                </div>

                <div class="form-group">
                    <label for="subject" class="form-label">Requirement Subject</label>
                    <input type="text" id="subject" name="subject" class="form-control" placeholder="e.g. Server Maintenance / Network Security / CCTV Setup" maxlength="160" value="<?php echo e($preset_subject); ?>">
                </div>

                <div class="form-group">
                    <label for="message" class="form-label">Your Message / Requirement Details <span style="color: #DC2626;">*</span></label>
                    <textarea id="message" name="message" class="form-control" rows="5" maxlength="2000" placeholder="Briefly describe your office setup, required services, or project scale..." required><?php echo e($form_values['message']); ?></textarea>
                </div>

                <button type="submit" class="btn btn-whatsapp btn-lg" style="width: 100%;">
                    <i class="fa-brands fa-whatsapp" style="font-size: 1.4rem;"></i>
                    <span>Send Inquiry on WhatsApp</span>
                </button>
            </form>
        </div>
    </div>
</section>

<!-- Direct WhatsApp Dispatch Script (Approach 1) -->
<script>
document.addEventListener('DOMContentLoaded', () => {
    const contactForm = document.getElementById('contactForm');
    const formFeedback = document.getElementById('formFeedback');

    contactForm?.addEventListener('submit', (e) => {
        const name = document.getElementById('name')?.value.trim();
        const email = document.getElementById('email')?.value.trim();
        const phone = document.getElementById('phone')?.value.trim();
        const subject = document.getElementById('subject')?.value.trim();
        const message = document.getElementById('message')?.value.trim();

        if (!name || !email || !message) {
            return; // Let browser HTML5 validation trigger
        }

        // Prevent default submission to launch WhatsApp directly
        e.preventDefault();

        const formattedText = 
            "*New Inquiry — DIS Jaipur*\n" +
            "----------------------------------------\n" +
            "*Full Name:* " + name + "\n" +
            "*Email:* " + email + "\n" +
            "*Phone:* " + (phone || "Not provided") + "\n" +
            "*Subject:* " + (subject || "General IT Inquiry") + "\n" +
            "*Message:* " + message + "\n" +
            "----------------------------------------";

        const whatsappUrl = "https://wa.me/918742004000?text=" + encodeURIComponent(formattedText);

        if (formFeedback) {
            formFeedback.style.display = "block";
            formFeedback.innerHTML = '<i class="fa-brands fa-whatsapp" style="margin-right: 8px; font-size: 1.2rem;"></i> <strong>Connecting to WhatsApp...</strong> Your inquiry has been formatted. Click "Send" in WhatsApp to connect directly with our team!';
        }

        // Open WhatsApp in a new tab/window
        window.open(whatsappUrl, '_blank', 'noopener,noreferrer');
    });
});
</script>

<?php require_once __DIR__ . '/includes/footer.php'; ?>
