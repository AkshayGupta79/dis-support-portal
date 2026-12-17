<?php
/**
 * GET/POST/DELETE /api/v1/canned_responses/index.php
 * Manage manager/admin canned chat responses.
 */
declare(strict_types=1);

require_once __DIR__ . '/../_core/bootstrap.php';

$method = api_require_method(['GET', 'POST', 'DELETE']);
$actor = api_require_auth($con, ['manager', 'admin']);

$ut = $actor['user_type'];
$uid = $actor['user_id'];

if ($method === 'GET') {
    $stmt = $con->prepare("SELECT sno, title, content, created_at FROM canned_responses WHERE created_by_type = ? AND created_by_id = ? ORDER BY sno DESC");
    $stmt->bind_param('si', $ut, $uid);
    $stmt->execute();
    $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();
    api_ok($rows, 'Canned responses loaded.');
}

if ($method === 'POST') {
    $title = api_str('title');
    $content = api_str('content');
    if ($title === '' || $content === '') {
        api_error('title and content are required.', 422);
    }
    $ins = $con->prepare("INSERT INTO canned_responses (title, content, created_by_type, created_by_id, created_at) VALUES (?, ?, ?, ?, NOW())");
    $ins->bind_param('sssi', $title, $content, $ut, $uid);
    $ins->execute();
    $new_sno = (int)$con->insert_id;
    $ins->close();
    api_created(['sno' => $new_sno, 'title' => $title, 'content' => $content], 'Canned response saved.');
}

$sno = api_int('sno', 0);
if ($sno <= 0) {
    api_error('Valid sno is required.', 422);
}
$del = $con->prepare("DELETE FROM canned_responses WHERE sno = ? AND created_by_type = ? AND created_by_id = ?");
$del->bind_param('isi', $sno, $ut, $uid);
$del->execute();
$affected = $del->affected_rows;
$del->close();
if ($affected === 0) {
    api_error('Canned response not found or not owned by you.', 404);
}
api_ok(['sno' => $sno], 'Canned response deleted.');
