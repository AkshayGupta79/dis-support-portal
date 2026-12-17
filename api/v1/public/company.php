<?php
/**
 * GET /api/v1/public/company.php
 * Returns public company profile, legal text, social links, and payment QR.
 */
declare(strict_types=1);

require_once __DIR__ . '/../_core/bootstrap.php';

api_require_method('GET');

$stmt = $con->prepare("SELECT sno, arn, name, email, mobile, cemail, address, pp, toc, twitter, insta, fb, linkedin, site_url, payment_qr, profile_image FROM `admin` WHERE sno = 1 LIMIT 1");
$stmt->execute();
$row = $stmt->get_result()->fetch_assoc();
$stmt->close();

if (!$row) {
    api_error('Company configuration not found.', 404);
}

$row['payment_qr_url'] = api_img_url($row['payment_qr'] ?? '');
$row['logo_url'] = api_img_url($row['profile_image'] ?? '');

api_ok($row, 'Company details loaded.');
