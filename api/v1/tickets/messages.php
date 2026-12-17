<?php
/**
 * GET/POST /api/v1/tickets/messages.php
 * Ticket chat timeline (ticket_history) with incremental polling & image/PDF upload.
 */
declare(strict_types=1);

require_once __DIR__ . '/../_core/bootstrap.php';

$method = api_require_method(['GET', 'POST']);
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

if ($method === 'GET') {
    [$page, $limit, $offset] = api_pagination_params(50, 200);
    $after_sno = api_int('after_sno', 0);

    if ($after_sno > 0) {
        $stmt = $con->prepare("
            SELECT th.*,
                   CASE
                       WHEN TRIM(th.user_type) = 'User' THEN CONCAT(COALESCE(u.fname,''), ' ', COALESCE(u.lname,''))
                       WHEN TRIM(th.user_type) = 'Manager' THEN CONCAT(COALESCE(m.fname,''), ' ', COALESCE(m.lname,''))
                       WHEN TRIM(th.user_type) = 'Admin' THEN COALESCE(a.name, 'Admin')
                       ELSE th.user_type
                   END AS sender_name
            FROM ticket_history th
            LEFT JOIN `user` u ON TRIM(th.user_type) = 'User' AND th.user_id = u.sno
            LEFT JOIN manager m ON TRIM(th.user_type) = 'Manager' AND th.user_id = m.sno
            LEFT JOIN `admin` a ON TRIM(th.user_type) = 'Admin' AND th.user_id = a.sno
            WHERE th.ticket_id = ? AND th.sno > ?
            ORDER BY th.sno ASC
            LIMIT ?
        ");
        $stmt->bind_param('sii', $tid, $after_sno, $limit);
        $stmt->execute();
        $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
        $stmt->close();
        api_ok($rows, 'New messages loaded.');
    }

    $cstmt = $con->prepare("SELECT COUNT(*) AS cnt FROM ticket_history WHERE ticket_id = ?");
    $cstmt->bind_param('s', $tid);
    $cstmt->execute();
    $total = (int)($cstmt->get_result()->fetch_assoc()['cnt'] ?? 0);
    $cstmt->close();

    $stmt = $con->prepare("
        SELECT th.*,
               CASE
                   WHEN TRIM(th.user_type) = 'User' THEN CONCAT(COALESCE(u.fname,''), ' ', COALESCE(u.lname,''))
                   WHEN TRIM(th.user_type) = 'Manager' THEN CONCAT(COALESCE(m.fname,''), ' ', COALESCE(m.lname,''))
                   WHEN TRIM(th.user_type) = 'Admin' THEN COALESCE(a.name, 'Admin')
                   ELSE th.user_type
               END AS sender_name
        FROM ticket_history th
        LEFT JOIN `user` u ON TRIM(th.user_type) = 'User' AND th.user_id = u.sno
        LEFT JOIN manager m ON TRIM(th.user_type) = 'Manager' AND th.user_id = m.sno
        LEFT JOIN `admin` a ON TRIM(th.user_type) = 'Admin' AND th.user_id = a.sno
        WHERE th.ticket_id = ?
        ORDER BY th.sno ASC
        LIMIT ? OFFSET ?
    ");
    $stmt->bind_param('sii', $tid, $limit, $offset);
    $stmt->execute();
    $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    api_ok($rows, 'Messages loaded.', 200, api_pagination_meta($page, $limit, $total));
}

// POST: send message
if ((int)$ticket['status'] === 2) {
    api_error('Cannot send messages to a closed ticket.', 422);
}

if ($replay = api_sync_check_replay($con, $actor['role'], $actor['user_id'])) {
    api_ok($replay, 'Message sent (idempotent replay).');
}

$message = api_str('message');
$image_base64 = (string)api_param('image_base64', '');
$pdf_base64 = (string)api_param('pdf_base64', '');
$pdf_name = api_str('pdf_name', 'document.pdf');
$img_dir = api_root_img_dir();

if (!empty($_FILES['image']['name'])) {
    $err = api_validate_upload($_FILES['image'], ['jpg', 'jpeg', 'png', 'webp'], 5242880);
    if ($err !== null) {
        api_error($err, 422);
    }
    $saved_img = validate_and_upload_image($_FILES['image'], $img_dir);
    if ($saved_img) {
        $message .= ($message !== '' ? "\n" : '') . format_chat_attachment_html($saved_img, 'image', $_FILES['image']['name'], '../img/');
    }
} elseif ($image_base64 !== '') {
    $saved_img = compress_and_save_chat_image($image_base64, $img_dir);
    if ($saved_img) {
        $message .= ($message !== '' ? "\n" : '') . format_chat_attachment_html($saved_img, 'image', 'photo.jpg', '../img/');
    }
}

if (!empty($_FILES['pdf']['name'])) {
    $err = api_validate_upload($_FILES['pdf'], ['pdf'], 10485760);
    if ($err !== null) {
        api_error($err, 422);
    }
    $new_pdf = 'chat_doc_' . date('YmdHis') . '_' . bin2hex(random_bytes(4)) . '.pdf';
    if (move_uploaded_file($_FILES['pdf']['tmp_name'], $img_dir . $new_pdf)) {
        $message .= ($message !== '' ? "\n" : '') . format_chat_attachment_html($new_pdf, 'pdf', $_FILES['pdf']['name'], '../img/');
    }
} elseif ($pdf_base64 !== '') {
    $saved_pdf = save_chat_pdf_document($pdf_base64, $pdf_name, $img_dir);
    if ($saved_pdf) {
        $message .= ($message !== '' ? "\n" : '') . format_chat_attachment_html($saved_pdf, 'pdf', $pdf_name, '../img/');
    }
}

if (trim($message) === '') {
    api_error('Message text or attachment is required.', 422);
}

$dt = date('d-m-Y-H-i');
$st = $actor['user_type'];
$sid = $actor['user_id'];
$ins = $con->prepare("INSERT INTO ticket_history (user_type, user_id, ticket_id, message, date_time) VALUES (?, ?, ?, ?, ?)");
$ins->bind_param('sisss', $st, $sid, $tid, $message, $dt);
$ins->execute();
$new_sno = (int)$con->insert_id;
$ins->close();
$arn = ensure_entity_arn($con, 'ticket_history', $new_sno);

$link = "ticket_history.php?ticket_id=" . urlencode($tid);
if ($actor['role'] !== 'user') {
    addNotification($con, 'User', (int)$ticket['user_id'], 'New Ticket Reply', "New reply on ticket {$tid}.", $link);
}
if ((int)$ticket['assigned_id'] > 0 && ($actor['role'] !== 'manager' || (int)$ticket['assigned_id'] !== $actor['user_id'])) {
    addNotification($con, 'Manager', (int)$ticket['assigned_id'], 'New Ticket Reply', "New reply on ticket {$tid}.", $link);
}
if ($actor['role'] !== 'admin') {
    $ar = mysqli_query($con, "SELECT sno FROM `admin` WHERE status = 0");
    while ($a = mysqli_fetch_assoc($ar)) {
        addNotification($con, 'Admin', (int)$a['sno'], 'New Ticket Reply', "New reply on ticket {$tid}.", $link);
    }
}

$resp = [
    'sno'       => $new_sno,
    'arn'       => $arn,
    'ticket_id' => $tid,
    'message'   => $message,
    'date_time' => $dt,
];
api_sync_record($con, $actor['role'], $actor['user_id'], 'tickets/messages', $resp);
api_created($resp, 'Message sent.');
