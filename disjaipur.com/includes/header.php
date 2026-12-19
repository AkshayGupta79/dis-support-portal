<?php
require_once __DIR__ . '/config.php';

// Fallback page title if not set on individual page
if (!isset($page_title)) {
    $page_title = SITE_NAME . ' | ' . SITE_TAGLINE;
} else {
    $page_title = $page_title . ' | ' . SITE_SHORT_NAME . ' Jaipur';
}

if (!isset($meta_description)) {
    $meta_description = 'Data Integrated Solutions (DIS) Jaipur - Complete IT Infrastructure Sales, Designing, Implementation, Cyber Security and 24x7 Maintenance.';
}

$canonical_path = ($current_page === '' || $current_page === 'index.php') ? '/' : '/' . $current_page;
$canonical_url = SITE_URL . $canonical_path;
$og_image = SITE_URL . '/assets/images/hero-tech.png';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?php echo htmlspecialchars($page_title, ENT_QUOTES, 'UTF-8'); ?></title>
    <meta name="description" content="<?php echo htmlspecialchars($meta_description, ENT_QUOTES, 'UTF-8'); ?>">
    <meta name="robots" content="index, follow">
    <link rel="canonical" href="<?php echo htmlspecialchars($canonical_url, ENT_QUOTES, 'UTF-8'); ?>">

    <!-- Open Graph & Twitter Card -->
    <meta property="og:type" content="website">
    <meta property="og:site_name" content="<?php echo htmlspecialchars(SITE_NAME, ENT_QUOTES, 'UTF-8'); ?>">
    <meta property="og:title" content="<?php echo htmlspecialchars($page_title, ENT_QUOTES, 'UTF-8'); ?>">
    <meta property="og:description" content="<?php echo htmlspecialchars($meta_description, ENT_QUOTES, 'UTF-8'); ?>">
    <meta property="og:url" content="<?php echo htmlspecialchars($canonical_url, ENT_QUOTES, 'UTF-8'); ?>">
    <meta property="og:image" content="<?php echo htmlspecialchars($og_image, ENT_QUOTES, 'UTF-8'); ?>">
    <meta property="og:locale" content="en_IN">
    <meta name="twitter:card" content="summary_large_image">
    <meta name="twitter:title" content="<?php echo htmlspecialchars($page_title, ENT_QUOTES, 'UTF-8'); ?>">
    <meta name="twitter:description" content="<?php echo htmlspecialchars($meta_description, ENT_QUOTES, 'UTF-8'); ?>">
    <meta name="twitter:image" content="<?php echo htmlspecialchars($og_image, ENT_QUOTES, 'UTF-8'); ?>">

    <!-- Favicon & Touch Icons -->
    <link rel="icon" type="image/png" sizes="32x32" href="assets/images/favicon-32x32.png">
    <link rel="icon" type="image/png" sizes="16x16" href="assets/images/favicon-16x16.png">
    <link rel="icon" type="image/png" sizes="48x48" href="assets/images/favicon-48x48.png">
    <link rel="icon" type="image/png" href="assets/images/logo.png">
    <link rel="shortcut icon" href="favicon.ico">
    <link rel="apple-touch-icon" sizes="180x180" href="assets/images/apple-touch-icon.png">
    
    <?php if ($current_page === '' || $current_page === 'index.php'): ?>
    <!-- Preload LCP Hero Image -->
    <link rel="preload" as="image" href="assets/images/hero-tech.webp" type="image/webp" fetchpriority="high">
    <?php endif; ?>

    <!-- Google Fonts: Plus Jakarta Sans (Headings) & Inter (Body) -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&family=Plus+Jakarta+Sans:wght@500;600;700;800&display=swap" rel="stylesheet">
    
    <!-- Font Awesome Icons CDN -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.5.1/css/all.min.css" integrity="sha512-DTOQO9RWCH3ppGqcWaEA1BIZOC6xxalwEsw9c2QQeAIftl+Vegovlnee1c9QX4TctnWMn13TZye+giMm8e2LwA==" crossorigin="anonymous" referrerpolicy="no-referrer" />
    
    <!-- Custom Design System Stylesheets -->
    <link rel="stylesheet" href="<?php echo htmlspecialchars(asset_url('assets/css/style.css'), ENT_QUOTES, 'UTF-8'); ?>">
    <link rel="stylesheet" href="<?php echo htmlspecialchars(asset_url('assets/css/responsive.css'), ENT_QUOTES, 'UTF-8'); ?>">

    <!-- LocalBusiness Structured Data (JSON-LD) -->
    <script type="application/ld+json">
    {
      "@context": "https://schema.org",
      "@type": "LocalBusiness",
      "name": "Data Integrated Solutions",
      "alternateName": "DIS Jaipur",
      "url": "https://disjaipur.com",
      "logo": "https://disjaipur.com/assets/images/logo.png",
      "image": "https://disjaipur.com/assets/images/hero-tech.png",
      "description": "IT Infrastructure, Server, Networking, Cyber Security, Smart Class, CCTV & 24x7 AMC Maintenance solutions provider in Jaipur since 2012.",
      "foundingDate": "2012",
      "founder": {
        "@type": "Person",
        "name": "Mr. Rajendra Prasad"
      },
      "telephone": "+91-87420-04000",
      "email": "rajender@disjaipur.com",
      "address": {
        "@type": "PostalAddress",
        "streetAddress": "273, Kalidas Marg, Sindhi Colony, Bani Park",
        "addressLocality": "Jaipur",
        "addressRegion": "Rajasthan",
        "postalCode": "302016",
        "addressCountry": "IN"
      },
      "areaServed": {
        "@type": "State",
        "name": "Rajasthan"
      }
    }
    </script>
</head>
<body>
<?php require_once __DIR__ . '/navbar.php'; ?>
