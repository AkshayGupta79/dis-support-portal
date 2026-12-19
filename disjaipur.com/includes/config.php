<?php
/**
 * Global Configuration & Helper Functions
 * DIS - Data Integrated Solutions
 */

// Define basic site constants
if (function_exists('header_remove') && !headers_sent()) {
    header_remove('X-Powered-By');
}
define('SITE_NAME', 'Data Integrated Solutions');
define('SITE_SHORT_NAME', 'DIS');
define('SITE_URL', 'https://disjaipur.com');
define('SITE_TAGLINE', 'IT Infrastructure, Network & Cyber Security Specialists Since 2012');
define('PHONE_PRIMARY', '+91 87420 04000');
define('PHONE_SECONDARY', '+91 99836 55643');
define('PHONE_CALL_LINK', '+918742004000');
define('EMAIL_CONTACT', 'rajender@disjaipur.com');
define('WHATSAPP_LINK', 'https://wa.me/918742004000?text=Hello%20DIS%20Team,%20I%20would%20like%20to%20inquire%20about%20your%20IT%20services.');
define('OFFICE_ADDRESS', '273, Kalidas Marg, Sindhi Colony, Bani Park, Jaipur, Rajasthan 302016');
define('MAP_EMBED_URL', 'https://www.google.com/maps/embed?pb=!1m18!1m12!1m3!1d3557.3486338575013!2d75.79250007544005!3d26.924166676641775!2m3!1f0!2f0!3f0!3m2!1i1024!2i768!4f13.1!3m3!1m2!1s0x396db3ed2a969f1d%3A0xe5a3f1246dbb1ee7!2sData%20Integrated%20Solutions!5e0!3m2!1sen!2sin!4v1700000000000!5m2!1sen!2sin');

// Current script detection for active navbar link
$current_page = basename($_SERVER['SCRIPT_NAME']);

// Navigation items array
$nav_items = [
    'index.php' => [
        'title' => 'Home',
        'href' => 'index.php'
    ],
    'about.php' => [
        'title' => 'About Us',
        'href' => 'about.php'
    ],
    'solutions.php' => [
        'title' => 'Solutions',
        'href' => 'solutions.php'
    ],
    'contact.php' => [
        'title' => 'Contact Us',
        'href' => 'contact.php'
    ]
];

/**
 * Returns 'active' CSS class if current page matches
 */
function is_active($page_file) {
    global $current_page;
    if ($current_page == $page_file || ($page_file == 'index.php' && $current_page == '')) {
        return 'active';
    }
    return '';
}

/**
 * Append filemtime cache-buster to local assets
 */
function asset_url($relative_path) {
    $full_path = dirname(__DIR__) . '/' . ltrim($relative_path, '/');
    $ver = file_exists($full_path) ? filemtime($full_path) : '1';
    return $relative_path . '?v=' . $ver;
}
