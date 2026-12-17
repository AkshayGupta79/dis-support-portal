<?php
/**
 * GET /api/v1/diagnosis/index.php
 * Lists diagnosis records & evidence photos for a ticket.
 */
declare(strict_types=1);

require_once __DIR__ . '/../_core/bootstrap.php';

api_require_method('GET');
$actor = api_require_auth($con, ['user', 'manager', 'admin']);

$identifier = api_str('ticket_id', api_str('arn', api_str('sno')));
$ticket = api_resolve_ticket($con, $identifier);
if (!$ticket) {
    api_error('Ticket not found.', 404);
}
if ($actor['role'] === 'user' && (int)$ticket['user_id'] !== $actor['user_id']) {
    api_error('Forbidden: you do not own this ticket.', 403);
}

$tid = $ticket['ticket_id'];
$stmt = $con->prepare("
    SELECT d.*, m.fname AS diag_fname, m.lname AS diag_lname
    FROM diagnosis d
    LEFT JOIN manager m ON d.diagnosed_by = m.sno
    WHERE d.ticket_id = ?
    ORDER BY d.id DESC
");
$stmt->bind_param('s', $tid);
$stmt->execute();
$rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

foreach ($rows as &$r) {
    $did = (int)$r['id'];
    $ps = $con->prepare("SELECT id, arn, file_name, original_name, file_type, uploaded_at FROM diagnosis_photo WHERE diagnosis_id = ? ORDER BY id ASC");
    $ps->bind_param('i', $did);
    $ps->execute();
    $photos = $ps->get_result()->fetch_all(MYSQLI_ASSOC);
    $ps->close();
    foreach ($photos as &$ph) {
        $ph['url'] = api_img_url($ph['file_name'], 'diagnosis');
    }
    $r['photos'] = $photos;
}

api_ok($rows, 'Diagnosis history loaded.');
