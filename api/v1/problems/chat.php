<?php
/**
 * GET/POST /api/v1/problems/chat.php
 * Vendor <-> Manager/Admin chat on a ticket_problem (ticket_problem_chat).
 */
declare(strict_types=1);

require_once __DIR__ . '/../_core/bootstrap.php';

$method = api_require_method(['GET', 'POST']);
$actor = api_require_auth($con, ['vendor', 'manager', 'admin']);

$prob_id = api_int('problem_id', api_int('sno', 0));
if ($prob_id <= 0) {
    api_error('Valid problem_id is required.', 422);
}

$ps = $con->prepare("SELECT sno, ticket_id, user_id, vendor_id FROM ticket_problem WHERE sno = ? LIMIT 1");
$ps->bind_param('i', $prob_id);
$ps->execute();
$prob = $ps->get_result()->fetch_assoc();
$ps->close();
if (!$prob) {
    api_error('Problem not found.', 404);
}
if ($actor['role'] === 'vendor' && (int)$prob['vendor_id'] !== $actor['user_id']) {
    api_error('Forbidden: problem not assigned to you.', 403);
}

if ($method === 'GET') {
    $after_sno = api_int('after_sno', 0);
    $stmt = $con->prepare("
        SELECT c.*,
               CASE
                   WHEN c.sender_type = 'Manager' THEN CONCAT(COALESCE(m.fname,''), ' ', COALESCE(m.lname,''))
                   WHEN c.sender_type = 'Vendor' THEN COALESCE(a.name, 'Vendor')
                   ELSE COALESCE(adm.name, 'Admin')
               END AS sender_name
        FROM ticket_problem_chat c
        LEFT JOIN manager m ON c.sender_type = 'Manager' AND c.sender_id = m.sno
        LEFT JOIN `admin` a ON c.sender_type = 'Vendor' AND c.sender_id = a.sno
        LEFT JOIN `admin` adm ON c.sender_type = 'Admin' AND c.sender_id = adm.sno
        WHERE c.problem_id = ? AND c.sno > ?
        ORDER BY c.sno ASC
    ");
    $stmt->bind_param('ii', $prob_id, $after_sno);
    $stmt->execute();
    $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    api_ok($rows, 'Problem chat loaded.');
}

if ($replay = api_sync_check_replay($con, $actor['role'], $actor['user_id'])) {
    api_ok($replay, 'Problem chat sent (idempotent replay).');
}

$msg = api_str('message', api_str('problem_message'));
if ($msg === '') {
    api_error('message is required.', 422);
}

$st = $actor['user_type'];
$sid = $actor['user_id'];
$ins = $con->prepare("INSERT INTO ticket_problem_chat (problem_id, sender_type, sender_id, message, date_time) VALUES (?, ?, ?, ?, NOW())");
$ins->bind_param('isis', $prob_id, $st, $sid, $msg);
$ins->execute();
$new_sno = (int)$con->insert_id;
$ins->close();
$arn = ensure_entity_arn($con, 'ticket_problem_chat', $new_sno);

$tid = $prob['ticket_id'];
if ($actor['role'] === 'vendor') {
    if ((int)$prob['user_id'] > 0) {
        addNotification($con, 'Manager', (int)$prob['user_id'], 'Vendor Message', "Vendor replied on problem #{$prob_id} ({$tid}).", "ticket_history.php?ticket_id=" . urlencode($tid));
    }
} else {
    addNotification($con, 'Vendor', (int)$prob['vendor_id'], 'New Problem Message', "New message on problem #{$prob_id} ({$tid}).", 'order_request.php');
}

$resp = ['sno' => $new_sno, 'arn' => $arn, 'problem_id' => $prob_id, 'message' => $msg];
api_sync_record($con, $actor['role'], $actor['user_id'], 'problems/chat', $resp);
api_created($resp, 'Message sent.');
