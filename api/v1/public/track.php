<?php
/**
 * GET /api/v1/public/track.php
 * Authenticated 6-step ticket tracker (mirrors track.php).
 */
declare(strict_types=1);

require_once __DIR__ . '/../_core/bootstrap.php';
require_once __DIR__ . '/../../../includes/gate_pass_helper.php';

api_require_method('GET');
$actor = api_require_auth($con);

$identifier = api_str('arn', api_str('ticket_id'));
if ($identifier === '') {
    api_error('arn or ticket_id is required.', 422);
}

$gp = get_ticket_gate_pass_data($con, $identifier);
if (!$gp) {
    api_error('Ticket not found.', 404);
}

if ($actor['role'] === 'user') {
    $owner_id = (int)($gp['customer']['id'] ?? $gp['ticket']['user_id'] ?? 0);
    if ($owner_id !== $actor['user_id']) {
        api_error('Forbidden: you can only track your own tickets.', 403);
    }
}

$t = $gp['ticket'] ?? [];
$d = $gp['diagnosis'] ?? [];
$b = $gp['billing'] ?? [];
$eng = $gp['assigned_technician'] ?? [];
$status = (int)($t['status'] ?? 0);
$call_type_id = (int)($t['call_type']['id'] ?? 1);
$has_diag = !empty($d['diagnosis_notes']);
$has_quote = !empty($gp['quotations']);

$current_step = 1;
if ($status === 2 || $call_type_id === 8) {
    $current_step = 6;
} elseif ($call_type_id === 7 || $call_type_id === 5) {
    $current_step = 5;
} elseif ($call_type_id === 6 || ($has_quote && ($b['payment_status'] ?? '') !== 'PAID')) {
    $current_step = 4;
} elseif ($has_diag) {
    $current_step = 3;
} elseif ((int)($t['assigned_id'] ?? 0) > 0 || !empty($eng['name'])) {
    $current_step = 2;
}

$tid_str = (string)($t['ticket_id'] ?? $identifier);
$vendor_ticket = null;
$vst = $con->prepare("SELECT id, status, eta_date, updated_at FROM `vendor_tickets` WHERE ticket_id = ? ORDER BY id DESC LIMIT 1");
if ($vst) {
    $vst->bind_param('s', $tid_str);
    $vst->execute();
    $vendor_ticket = $vst->get_result()->fetch_assoc() ?: null;
    $vst->close();
}

api_ok([
    'current_step'  => $current_step,
    'vendor_ticket' => $vendor_ticket,
    'gate_pass'     => $gp,
], 'Tracking data loaded.');
