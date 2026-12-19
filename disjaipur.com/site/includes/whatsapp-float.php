<?php
if (!defined('DIS_APP')) {
    http_response_code(403);
    exit('Forbidden');
}
require_once __DIR__ . '/config.php';
?>
<!-- Floating WhatsApp Support Button -->
<a href="<?php echo WHATSAPP_LINK; ?>" target="_blank" rel="noopener noreferrer" class="whatsapp-floating-btn" aria-label="Chat with DIS on WhatsApp">
    <span class="whatsapp-tooltip">Chat with us on WhatsApp</span>
    <div class="whatsapp-icon-wrapper">
        <i class="fa-brands fa-whatsapp"></i>
        <span class="whatsapp-pulse"></span>
    </div>
</a>
