<?php
/**
 * GET /api/v1/tickets/show.php
 * Returns full ticket details, SLA status, latest diagnosis + photos, and vendor problems.
 */
declare(strict_types=1);

require_once __DIR__ . '/../_core/bootstrap.php';

api_require_method('GET');
$actor = api_require_auth($con);

$identifier = api_str('ticket_id', api_str('arn', api_str('sno')));
$ticket = api_resolve_ticket($con, $identifier);
if (!$ticket) {
    api_error('Ticket not found.', 404);
}

if ($actor['role'] === 'user' && (int)$ticket['user_id'] !== $actor['user_id']) {
    api_error('Forbidden: you do not own this ticket.', 403);
}
if ($actor['role'] === 'vendor') {
    $vchk = $con->prepare("SELECT sno FROM ticket_problem WHERE ticket_id = ? AND vendor_id = ? LIMIT 1");
    $vchk->bind_param('si', $ticket['ticket_id'], $actor['user_id']);
    $vchk->execute();
    if (!$vchk->get_result()->fetch_assoc()) {
        $vchk->close();
        api_error('Forbidden: no vendor problem assigned to you on this ticket.', 403);
    }
    $vchk->close();
}

$tid = $ticket['ticket_id'];

$stmt = $con->prepare("
    SELECT t.*,
           u.fname AS u_fname, u.lname AS u_lname, u.email AS u_email, u.mobile AS u_mobile, u.company_name AS u_company, u.address AS u_address, u.amc AS u_amc,
           m.fname AS m_fname, m.lname AS m_lname, m.email AS m_email, m.mobile AS m_mobile,
           ct.name AS call_type_name, ct.slug AS call_type_slug, ct.color AS call_type_color, ct.icon AS call_type_icon, ct.is_terminal AS call_type_terminal,
           tm.name AS team_name
    FROM ticket t
    LEFT JOIN `user` u ON t.user_id = u.sno
    LEFT JOIN manager m ON t.assigned_id = m.sno
    LEFT JOIN call_type ct ON t.call_type_id = ct.id
    LEFT JOIN team tm ON t.team_id = tm.id
    WHERE t.sno = ? LIMIT 1
");
$t_sno = (int)$ticket['sno'];
$stmt->bind_param('i', $t_sno);
$stmt->execute();
$detail = $stmt->get_result()->fetch_assoc();
$stmt->close();

$detail['fault_photo_url'] = api_img_url($detail['fault_photo'] ?? '');
$detail['sla'] = api_compute_sla($detail['date'] ?? '', $detail['u_amc'] ?? '', (int)$detail['status']);

// Latest diagnosis + photos
$dstmt = $con->prepare("SELECT d.*, m.fname AS diag_fname, m.lname AS diag_lname FROM diagnosis d LEFT JOIN manager m ON d.diagnosed_by = m.sno WHERE d.ticket_id = ? ORDER BY d.id DESC LIMIT 1");
$dstmt->bind_param('s', $tid);
$dstmt->execute();
$diagnosis = $dstmt->get_result()->fetch_assoc();
$dstmt->close();

if ($diagnosis) {
    $did = (int)$diagnosis['id'];
    $pht = $con->prepare("SELECT id, arn, file_name, original_name, file_type, uploaded_at FROM diagnosis_photo WHERE diagnosis_id = ? ORDER BY id ASC");
    $pht->bind_param('i', $did);
    $pht->execute();
    $photos = $pht->get_result()->fetch_all(MYSQLI_ASSOC);
    $pht->close();
    foreach ($photos as &$ph) {
        $ph['url'] = api_img_url($ph['file_name'], 'diagnosis');
    }
    $diagnosis['photos'] = $photos;
}

// Problems / quotations
if ($actor['role'] === 'user') {
    $prstmt = $con->prepare("SELECT * FROM ticket_problem WHERE ticket_id = ? AND admin_status = 1 ORDER BY sno DESC");
    $prstmt->bind_param('s', $tid);
} elseif ($actor['role'] === 'vendor') {
    $prstmt = $con->prepare("SELECT * FROM ticket_problem WHERE ticket_id = ? AND vendor_id = ? ORDER BY sno DESC");
    $prstmt->bind_param('si', $tid, $actor['user_id']);
} else {
    $prstmt = $con->prepare("SELECT * FROM ticket_problem WHERE ticket_id = ? ORDER BY sno DESC");
    $prstmt->bind_param('s', $tid);
}
$prstmt->execute();
$problems = $prstmt->get_result()->fetch_all(MYSQLI_ASSOC);
$prstmt->close();

// Ticket Sub-Queries (Part Purchase, Service Charge, Repair Intake, Courtesy ₹0)
$qstmt = $con->prepare("SELECT * FROM `ticket_queries` WHERE ticket_id = ? ORDER BY id DESC");
$queries = [];
if ($qstmt) {
    $qstmt->bind_param('s', $tid);
    $qstmt->execute();
    $queries = $qstmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $qstmt->close();
}

// Linked Vendor 6-stage progress
$vstmt = $con->prepare("
    SELECT vt.id, vt.vendor_id, vt.issue_summary, vt.eta_date, vt.repair_cost, vt.status, vt.diagnosis_notes, vt.quote_file, vt.updated_at,
           a.name AS vendor_name
    FROM `vendor_tickets` vt
    LEFT JOIN `admin` a ON a.sno = vt.vendor_id
    WHERE vt.ticket_id = ?
    ORDER BY vt.id DESC
    LIMIT 1
");
$vendor_ticket = null;
if ($vstmt) {
    $vstmt->bind_param('s', $tid);
    $vstmt->execute();
    $vendor_ticket = $vstmt->get_result()->fetch_assoc() ?: null;
    $vstmt->close();
    if ($vendor_ticket) {
        $vendor_ticket['quote_file_url'] = !empty($vendor_ticket['quote_file']) ? api_img_url($vendor_ticket['quote_file'], 'vendor_quotes') : '';
    }
}

api_ok([
    'ticket'        => $detail,
    'diagnosis'     => $diagnosis,
    'problems'      => $problems,
    'queries'       => $queries,
    'vendor_ticket' => $vendor_ticket,
], 'Ticket details loaded.');
