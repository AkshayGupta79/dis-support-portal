<?php
/**
 * GET/POST /api/v1/chat/admin_manager.php
 * Direct internal chat between Admin and Manager (AM_chat_{manager_id} in ticket_history).
 */
declare(strict_types=1);

require_once __DIR__ . '/../_core/bootstrap.php';

$method = api_require_method(['GET', 'POST']);
$actor = api_require_auth($con, ['admin', 'manager']);

$manager_id = ($actor['role'] === 'manager') ? $actor['user_id'] : api_int('manager_id', 0);
if ($manager_id <= 0) {
    api_error('Valid manager_id is required.', 422);
}
$channel_id = 'AM_chat_' . $manager_id;

if ($method === 'GET') {
    $after_sno = api_int('after_sno', 0);
    $stmt = $con->prepare("SELECT sno, arn, user_type, user_id, message, date_time FROM ticket_history WHERE ticket_id = ? AND sno > ? ORDER BY sno ASC LIMIT 100");
    $stmt->bind_param('si', $channel_id, $after_sno);
    $stmt->execute();
    $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    api_ok(['channel_id' => $channel_id, 'messages' => $rows], 'Chat messages loaded.');
}

$message = api_str('message');
$image_base64 = (string)api_param('image_base64', '');
$pdf_base64 = (string)api_param('pdf_base64', '');
$pdf_name = api_str('pdf_name', 'document.pdf');
$img_dir = api_root_img_dir();

if ($image_base64 !== '') {
    $saved_img = compress_and_save_chat_image($image_base64, $img_dir);
    if ($saved_img) {
        $message .= ($message !== '' ? "\n" : '') . format_chat_attachment_html($saved_img, 'image', 'photo.jpg', '../img/');
    }
}
if ($pdf_base64 !== '') {
    $saved_pdf = save_chat_pdf_document($pdf_base64, $pdf_name, $img_dir);
    if ($saved_pdf) {
        $message .= ($message !== '' ? "\n" : '') . format_chat_attachment_html($saved_pdf, 'pdf', $pdf_name, '../img/');
    }
}

if (trim($message) === '') {
    api_error('Message or attachment is required.', 422);
}

$dt = date('d-m-Y-H-i');
$ut = $actor['user_type'];
$uid = $actor['user_id'];
$ins = $con->prepare("INSERT INTO ticket_history (user_type, user_id, ticket_id, message, date_time) VALUES (?, ?, ?, ?, ?)");
$ins->bind_param('sisss', $ut, $uid, $channel_id, $message, $dt);
$ins->execute();
$new_sno = (int)$con->insert_id;
$ins->close();
$arn = ensure_entity_arn($con, 'ticket_history', $new_sno);

if ($actor['role'] === 'admin') {
    addNotification($con, 'Manager', $manager_id, 'New Admin Message', 'You have a new direct message from Admin.', 'admin_chat.php');
} else {
    addNotification($con, 'Admin', 1, 'New Manager Message', "New message from Manager #{$manager_id}.", "manager_chat.php?manager_id={$manager_id}");
}

api_created(['sno' => $new_sno, 'arn' => $arn, 'channel_id' => $channel_id, 'message' => $message, 'date_time' => $dt], 'Message sent.');
