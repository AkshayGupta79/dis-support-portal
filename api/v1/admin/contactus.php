<?php
/**
 * GET /api/v1/admin/contactus.php
 * Returns contact inquiries (Admin only; graceful if `contact` table does not exist).
 */
declare(strict_types=1);

require_once __DIR__ . '/../_core/bootstrap.php';

api_require_method('GET');
api_require_auth($con, ['admin']);

$chk = mysqli_query($con, "SHOW TABLES LIKE 'contact'");
if (!$chk || mysqli_num_rows($chk) === 0) {
    api_ok([], 'No contact inquiries table present.');
}

$res = mysqli_query($con, "SELECT * FROM contact ORDER BY 1 DESC LIMIT 100");
api_ok($res ? mysqli_fetch_all($res, MYSQLI_ASSOC) : [], 'Contact inquiries loaded.');
