<?php
include('config.php');
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

$user_type = '';
$user_id = 0;

// Identify logged-in user via prepared statements
if (isset($_SESSION['ADMINits_ecom_b'])) {
    $email = $_SESSION['ADMINits_ecom_b'];
    $stmt = $con->prepare("SELECT sno FROM `admin` WHERE email = ? LIMIT 1");
    if ($stmt) {
        $stmt->bind_param("s", $email);
        $stmt->execute();
        $res = $stmt->get_result();
        if ($row = $res->fetch_assoc()) {
            $user_type = 'Admin';
            $user_id = (int)$row['sno'];
        }
        $stmt->close();
    }
} elseif (isset($_SESSION['Manaits_ecom_b'])) {
    $email = $_SESSION['Manaits_ecom_b'];
    $stmt = $con->prepare("SELECT sno FROM `manager` WHERE email = ? LIMIT 1");
    if ($stmt) {
        $stmt->bind_param("s", $email);
        $stmt->execute();
        $res = $stmt->get_result();
        if ($row = $res->fetch_assoc()) {
            $user_type = 'Manager';
            $user_id = (int)$row['sno'];
        }
        $stmt->close();
    }
} elseif (isset($_SESSION['userits_ecom_b'])) {
    $email = $_SESSION['userits_ecom_b'];
    $stmt = $con->prepare("SELECT sno FROM `user` WHERE email = ? LIMIT 1");
    if ($stmt) {
        $stmt->bind_param("s", $email);
        $stmt->execute();
        $res = $stmt->get_result();
        if ($row = $res->fetch_assoc()) {
            $user_type = 'User';
            $user_id = (int)$row['sno'];
        }
        $stmt->close();
    }
} elseif (isset($_SESSION['Venits_ecom_b'])) {
    $email = $_SESSION['Venits_ecom_b'];
    $stmt = $con->prepare("SELECT sno FROM `admin` WHERE status = 1 AND email = ? LIMIT 1");
    if ($stmt) {
        $stmt->bind_param("s", $email);
        $stmt->execute();
        $res = $stmt->get_result();
        if ($row = $res->fetch_assoc()) {
            $user_type = 'Vendor';
            $user_id = (int)$row['sno'];
        }
        $stmt->close();
    }
}

$last_sno = isset($_GET['last_sno']) ? intval($_GET['last_sno']) : 0;

$response = [
    'success' => false,
    'new_notifications' => [],
    'unread_count' => 0,
    'max_sno' => $last_sno
];

if (!empty($user_type) && $user_id > 0) {
    // 1. Get total unread count (including broadcast notifications where user_id = 0 for Admin/Manager)
    $cstmt = $con->prepare("
        SELECT COUNT(*) AS unread_count 
        FROM notifications 
        WHERE LOWER(user_type) = LOWER(?) 
          AND (user_id = ? OR (user_id = 0 AND ? IN ('Admin', 'Manager'))) 
          AND is_read = '0'
    ");
    if ($cstmt) {
        $cstmt->bind_param("sis", $user_type, $user_id, $user_type);
        $cstmt->execute();
        $cres = $cstmt->get_result();
        if ($count_row = $cres->fetch_assoc()) {
            $response['unread_count'] = (int)$count_row['unread_count'];
        }
        $cstmt->close();
    }

    // 2. Fetch new notifications:
    // If last_sno is passed (>0), fetch all unread notifications with sno > last_sno (zero dropped messages)
    // Otherwise fallback to recent 25 seconds
    if ($last_sno > 0) {
        $rstmt = $con->prepare("
            SELECT sno, title, message, link, date_time 
            FROM notifications 
            WHERE LOWER(user_type) = LOWER(?) 
              AND (user_id = ? OR (user_id = 0 AND ? IN ('Admin', 'Manager'))) 
              AND is_read = '0' 
              AND sno > ?
            ORDER BY sno ASC
        ");
        if ($rstmt) {
            $rstmt->bind_param("sisi", $user_type, $user_id, $user_type, $last_sno);
            $rstmt->execute();
            $recent_res = $rstmt->get_result();
            $max_sno = $last_sno;
            while ($row = $recent_res->fetch_assoc()) {
                $cur_sno = (int)$row['sno'];
                if ($cur_sno > $max_sno) {
                    $max_sno = $cur_sno;
                }
                $response['new_notifications'][] = [
                    'sno' => $cur_sno,
                    'title' => htmlspecialchars((string)$row['title'], ENT_QUOTES, 'UTF-8'),
                    'message' => htmlspecialchars((string)$row['message'], ENT_QUOTES, 'UTF-8'),
                    'link' => (string)$row['link'],
                    'date_time' => (string)$row['date_time']
                ];
            }
            $response['max_sno'] = $max_sno;
            $rstmt->close();
        }
    } else {
        $rstmt = $con->prepare("
            SELECT sno, title, message, link, date_time 
            FROM notifications 
            WHERE LOWER(user_type) = LOWER(?) 
              AND (user_id = ? OR (user_id = 0 AND ? IN ('Admin', 'Manager'))) 
              AND is_read = '0' 
              AND date_time >= DATE_SUB(NOW(), INTERVAL 25 SECOND)
            ORDER BY sno DESC
        ");
        if ($rstmt) {
            $rstmt->bind_param("sis", $user_type, $user_id, $user_type);
            $rstmt->execute();
            $recent_res = $rstmt->get_result();
            $max_sno = 0;
            while ($row = $recent_res->fetch_assoc()) {
                $cur_sno = (int)$row['sno'];
                if ($cur_sno > $max_sno) {
                    $max_sno = $cur_sno;
                }
                $response['new_notifications'][] = [
                    'sno' => $cur_sno,
                    'title' => htmlspecialchars((string)$row['title'], ENT_QUOTES, 'UTF-8'),
                    'message' => htmlspecialchars((string)$row['message'], ENT_QUOTES, 'UTF-8'),
                    'link' => (string)$row['link'],
                    'date_time' => (string)$row['date_time']
                ];
            }
            $response['max_sno'] = $max_sno;
            $rstmt->close();
        }
    }
    $response['success'] = true;
}

if (!headers_sent()) {
    @header('Content-Type: application/json; charset=UTF-8');
}
echo json_encode($response);
exit;
