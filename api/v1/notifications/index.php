<?php
/**
 * GET /api/v1/notifications/index.php
 * Paginated & incremental notifications list + unread_count for the authenticated actor.
 */
declare(strict_types=1);

require_once __DIR__ . '/../_core/bootstrap.php';

api_require_method('GET');
$actor = api_require_auth($con);
[$page, $limit, $offset] = api_pagination_params(20, 100);

$utype = $actor['user_type'];
$uid = $actor['user_id'];
$filter = strtolower(api_str('filter', 'all')); // all | unread | read
$after_sno = api_int('after_sno', 0);

$scope_sql = "LOWER(user_type) = LOWER(?) AND (user_id = ? OR (user_id = 0 AND ? IN ('Admin', 'Manager')))";

$cstmt = $con->prepare("SELECT COUNT(*) AS unread_cnt FROM notifications WHERE {$scope_sql} AND is_read = 0");
$cstmt->bind_param('sis', $utype, $uid, $utype);
$cstmt->execute();
$unread_count = (int)($cstmt->get_result()->fetch_assoc()['unread_cnt'] ?? 0);
$cstmt->close();

$extra = '';
if ($filter === 'unread') {
    $extra .= ' AND is_read = 0';
} elseif ($filter === 'read') {
    $extra .= ' AND is_read = 1';
}

if ($after_sno > 0) {
    $stmt = $con->prepare("SELECT sno, arn, title, message, link, is_read, date_time FROM notifications WHERE {$scope_sql} {$extra} AND sno > ? ORDER BY sno ASC LIMIT ?");
    $stmt->bind_param('sisii', $utype, $uid, $utype, $after_sno, $limit);
    $stmt->execute();
    $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
    $stmt->close();

    $max_sno = $after_sno;
    foreach ($rows as &$r) {
        $r['sno'] = (int)$r['sno'];
        $r['is_read'] = (int)$r['is_read'];
        if ($r['sno'] > $max_sno) {
            $max_sno = $r['sno'];
        }
    }
    api_ok([
        'unread_count'  => $unread_count,
        'max_sno'       => $max_sno,
        'notifications' => $rows,
    ], 'New notifications loaded.');
}

$tstmt = $con->prepare("SELECT COUNT(*) AS cnt FROM notifications WHERE {$scope_sql} {$extra}");
$tstmt->bind_param('sis', $utype, $uid, $utype);
$tstmt->execute();
$total = (int)($tstmt->get_result()->fetch_assoc()['cnt'] ?? 0);
$tstmt->close();

$stmt = $con->prepare("SELECT sno, arn, title, message, link, is_read, date_time FROM notifications WHERE {$scope_sql} {$extra} ORDER BY sno DESC LIMIT ? OFFSET ?");
$stmt->bind_param('sisii', $utype, $uid, $utype, $limit, $offset);
$stmt->execute();
$rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);
$stmt->close();

$max_sno = 0;
foreach ($rows as &$r) {
    $r['sno'] = (int)$r['sno'];
    $r['is_read'] = (int)$r['is_read'];
    if ($r['sno'] > $max_sno) {
        $max_sno = $r['sno'];
    }
}

api_ok([
    'unread_count'  => $unread_count,
    'max_sno'       => $max_sno,
    'notifications' => $rows,
], 'Notifications loaded.', 200, api_pagination_meta($page, $limit, $total));
