<?php
/**
 * GET /api/v1/tickets/download_pdf.php
 * Printable HTML/PDF Gate Pass view (referenced by includes/mailer_helper.php).
 */
declare(strict_types=1);

define('API_RAW_OUTPUT', true);
header('Content-Type: text/html; charset=utf-8');

require_once __DIR__ . '/../_core/bootstrap.php';
require_once __DIR__ . '/../../../includes/gate_pass_helper.php';

$actor = api_authenticate($con, false);
$identifier = api_str('arn', api_str('ticket_id'));
if ($identifier === '') {
    http_response_code(400);
    echo 'Missing ticket identifier.';
    exit;
}

// Allow Bearer token OR active web session
if (!$actor) {
    if (session_status() === PHP_SESSION_NONE) {
        @session_start();
    }
    $has_session = !empty($_SESSION['ADMINits_ecom_b']) || !empty($_SESSION['Manaits_ecom_b']) || !empty($_SESSION['Venits_ecom_b']) || !empty($_SESSION['userits_ecom_b']);
    if (!$has_session) {
        http_response_code(401);
        echo 'Unauthorized.';
        exit;
    }
}

$gp = get_ticket_gate_pass_data($con, $identifier);
if (!$gp) {
    http_response_code(404);
    echo 'Gate pass not found.';
    exit;
}

if ($actor && $actor['role'] === 'user' && (int)($gp['customer']['id'] ?? 0) !== $actor['user_id']) {
    http_response_code(403);
    echo 'Forbidden.';
    exit;
}

include __DIR__ . '/../../../includes/gate_pass_view.php';
