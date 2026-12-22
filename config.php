<?php
// Never leak raw PHP errors/paths to browsers in production; log them privately
@ini_set('display_errors', '0');
@ini_set('log_errors', '1');

// Prevent session timeout by setting long lifetime parameters (1 year) and custom save path
$session_lifetime = 31536000; // 1 year in seconds
$session_path = __DIR__ . '/sessions';

if (!is_dir($session_path)) {
    @mkdir($session_path, 0755, true);
    @file_put_contents($session_path . '/.htaccess', "Deny from all\n");
}

if (!headers_sent()) {
    @ini_set('session.gc_maxlifetime', (string)$session_lifetime);
    @ini_set('session.cookie_lifetime', (string)$session_lifetime);

    if (is_dir($session_path) && is_writable($session_path)) {
        @session_save_path($session_path);
    }

    if (session_status() === PHP_SESSION_NONE) {
        // Set cookie parameters to persist in WebView and browsers
        if (PHP_VERSION_ID >= 70300) {
            @session_set_cookie_params([
                'lifetime' => $session_lifetime,
                'path' => '/',
                'secure' => isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on',
                'httponly' => true,
                'samesite' => 'Lax'
            ]);
        } else {
            @session_set_cookie_params($session_lifetime, '/; SameSite=Lax', null, isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on', true);
        }
        @session_start();
    }
}


// DUAL-ENVIRONMENT DATABASE CONNECTOR (LOCALHOST <-> HOSTINGER SHARED SERVER)
$http_host = $_SERVER['HTTP_HOST'] ?? 'localhost';
$host_only = explode(':', $http_host)[0];

// Check if hostname is a private/local IP (e.g. 192.168.x.x, 10.x.x.x, 172.16-31.x.x)
$is_private_ip = filter_var($host_only, FILTER_VALIDATE_IP) && 
                 filter_var($host_only, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false;

$is_localhost = (
    strpos($http_host, 'localhost') !== false ||
    strpos($http_host, '127.0.0.1') !== false ||
    strpos($http_host, '::1') !== false ||
    strpos($http_host, '.local') !== false ||
    $is_private_ip
);

if ($is_localhost) {
    // LOCAL ENVIRONMENT CREDENTIALS
    $db_host = "127.0.0.1";
    $db_user = "ticketing";
    $db_pass = "Membership_ds@123";
    $db_name = "dissupport";

    @mysqli_report(MYSQLI_REPORT_OFF);
    $con = @mysqli_connect($db_host, $db_user, $db_pass, $db_name);

    // Fallback connection attempt for default XAMPP setup (user: root, no password)
    if (!$con) {
        $con = @mysqli_connect("127.0.0.1", "root", "", $db_name);
    }
    if (!$con) {
        $con = @mysqli_connect("localhost", "root", "", $db_name);
    }
} else {
    // HOSTINGER SHARED SERVER CREDENTIALS
    $db_host = "localhost";
    if (stripos($host_only, 'support.disjaipur.com') !== false) {
        $db_user = "u323851671_disjaipur";
        $db_pass = 'Dis@Code2024';
        $db_name = "u323851671_disupdate";
    } else {
        $db_user = "u323851671_disuser";
        $db_pass = 'w^Q34+;H0!';
        $db_name = "u323851671_disticket";
    }

    $con = @mysqli_connect($db_host, $db_user, $db_pass, $db_name);
}

// Check connection
if (!$con) {
    error_log('DIS-Support DB Connection Error: ' . mysqli_connect_error());
    if (!headers_sent()) {
        http_response_code(503);
    }
    die('Service temporarily unavailable. Please try again later.');
}

mysqli_query($con, "SET sql_mode = ''");

// Auto-initialize ticket_problem_chat table
mysqli_query($con, "
CREATE TABLE IF NOT EXISTS `ticket_problem_chat` (
    `sno` int(11) NOT NULL AUTO_INCREMENT,
    `problem_id` int(11) NOT NULL,
    `sender_type` varchar(255) NOT NULL,
    `sender_id` int(11) NOT NULL,
    `message` text NOT NULL,
    `date_time` datetime NOT NULL,
    PRIMARY KEY (`sno`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
");

$protocol = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? 'https' : 'http';
$host = $_SERVER['HTTP_HOST'] ?? 'localhost';
$request_uri = $_SERVER['REQUEST_URI'] ?? '/';
$complete_url = $protocol . '://' . $host . $request_uri;
$parsed_url = parse_url($complete_url);
$url_file_name = basename($parsed_url['path'] ?? '');

date_default_timezone_set("Asia/Calcutta");
$datetime= date('d-m-Y-H-i');
$udate= date('YmdHis');
$date= date('d-m-Y');
$time= date('H:i:s');
$y=date('Y');
$m= date('m');

// Auto-create notifications table if not exists
mysqli_query($con, "
CREATE TABLE IF NOT EXISTS `notifications` (
    `sno` int(11) NOT NULL AUTO_INCREMENT,
    `user_type` varchar(255) NOT NULL,
    `user_id` int(11) NOT NULL,
    `title` varchar(255) NOT NULL,
    `message` text NOT NULL,
    `link` varchar(255) NOT NULL,
    `is_read` int(11) NOT NULL DEFAULT 0,
    `date_time` datetime NOT NULL,
    PRIMARY KEY (`sno`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
");

if (!function_exists('dispatch_fsm_push_notification')) {
    function dispatch_fsm_push_notification($con, $user_type, $user_id, string $title, string $message, string $link = '', array $extra_data = []): array {
        try {
            if (!$con instanceof mysqli) {
                return ['success' => false, 'dispatched' => 0, 'reason' => 'invalid_db_connection'];
            }

            $norm_user_type = strtolower(trim((string)$user_type));
            $uid = (int)$user_id;

            // Fetch registered FCM device tokens for target actor
            $tokens = [];
            if ($uid > 0) {
                $stmt = $con->prepare("SELECT fcm_token, platform FROM api_device_tokens WHERE LOWER(user_type) = ? AND user_id = ?");
                if ($stmt) {
                    $stmt->bind_param("si", $norm_user_type, $uid);
                    $stmt->execute();
                    $res = $stmt->get_result();
                    while ($row = $res->fetch_assoc()) {
                        if (!empty($row['fcm_token'])) {
                            $tokens[] = [
                                'token'    => $row['fcm_token'],
                                'platform' => $row['platform'] ?? 'android'
                            ];
                        }
                    }
                    $stmt->close();
                }
            } elseif ($uid === 0 && in_array($norm_user_type, ['manager', 'admin'], true)) {
                // Broadcast to all active managers/admins when user_id is 0 (e.g., fresh unassigned call queue)
                $stmt = $con->prepare("SELECT fcm_token, platform FROM api_device_tokens WHERE LOWER(user_type) = ?");
                if ($stmt) {
                    $stmt->bind_param("s", $norm_user_type);
                    $stmt->execute();
                    $res = $stmt->get_result();
                    while ($row = $res->fetch_assoc()) {
                        if (!empty($row['fcm_token'])) {
                            $tokens[] = [
                                'token'    => $row['fcm_token'],
                                'platform' => $row['platform'] ?? 'android'
                            ];
                        }
                    }
                    $stmt->close();
                }
            }

            if (empty($tokens)) {
                return ['success' => true, 'dispatched' => 0, 'status' => 'no_device_tokens'];
            }

            $payload_data = array_merge([
                'click_action' => 'FLUTTER_NOTIFICATION_CLICK',
                'title'        => $title,
                'message'      => $message,
                'link'         => $link,
                'user_type'    => $norm_user_type,
                'user_id'      => (string)$uid,
                'timestamp'    => date('Y-m-d H:i:s')
            ], $extra_data);

            $fcm_server_key = defined('FCM_SERVER_KEY') ? FCM_SERVER_KEY : (getenv('FCM_SERVER_KEY') ?: '');

            if (!empty($fcm_server_key)) {
                $dispatched_count = 0;
                foreach ($tokens as $t_info) {
                    $post_fields = [
                        'to'           => $t_info['token'],
                        'notification' => [
                            'title' => $title,
                            'body'  => $message,
                            'sound' => 'default'
                        ],
                        'data'         => $payload_data,
                        'priority'     => 'high'
                    ];

                    $ch = curl_init();
                    curl_setopt_array($ch, [
                        CURLOPT_URL            => 'https://fcm.googleapis.com/fcm/send',
                        CURLOPT_POST           => true,
                        CURLOPT_HTTPHEADER     => [
                            'Authorization: key=' . $fcm_server_key,
                            'Content-Type: application/json'
                        ],
                        CURLOPT_POSTFIELDS     => json_encode($post_fields),
                        CURLOPT_RETURNTRANSFER => true,
                        CURLOPT_TIMEOUT        => 2,
                        CURLOPT_CONNECTTIMEOUT => 2,
                        CURLOPT_SSL_VERIFYPEER => true
                    ]);
                    curl_exec($ch);
                    curl_close($ch);
                    $dispatched_count++;
                }
                return [
                    'success'    => true,
                    'dispatched' => $dispatched_count,
                    'mode'       => 'fcm_live',
                    'status'     => 'dispatched'
                ];
            } else {
                return [
                    'success'    => true,
                    'dispatched' => count($tokens),
                    'mode'       => 'simulation',
                    'status'     => 'mock_delivered',
                    'tokens'     => count($tokens),
                    'payload'    => [
                        'title' => $title,
                        'body'  => $message,
                        'data'  => $payload_data
                    ]
                ];
            }
        } catch (\Throwable $e) {
            error_log("[DIS-Ticket Push Error]: " . $e->getMessage());
            return ['success' => false, 'dispatched' => 0, 'error' => $e->getMessage()];
        }
    }
}

if (!function_exists('addNotification')) {
    function addNotification($con, $user_type, $user_id, $title, $message, $link, array $extra_data = []) {
        $stmt = $con->prepare("INSERT INTO notifications (user_type, user_id, title, message, link, is_read, date_time) VALUES (?, ?, ?, ?, ?, '0', NOW())");
        if ($stmt) {
            $u_type_str = (string)$user_type;
            $u_id_str = (string)$user_id;
            $stmt->bind_param("sssss", $u_type_str, $u_id_str, $title, $message, $link);
            $stmt->execute();
            $new_sno = (int)$con->insert_id;
            $stmt->close();
            if ($new_sno > 0 && function_exists('ensure_entity_arn')) {
                ensure_entity_arn($con, 'notifications', $new_sno);
            }
        }

        // Automatic Push Notification Fan-Out to Mobile Apps
        if (function_exists('dispatch_fsm_push_notification')) {
            dispatch_fsm_push_notification($con, $user_type, $user_id, $title, $message, $link, $extra_data);
        }
    }
}

if (!function_exists('h')) {
    function h($str) {
        return htmlspecialchars($str ?? '', ENT_QUOTES, 'UTF-8');
    }
}

if (!function_exists('validate_and_upload_image')) {
    function validate_and_upload_image($file_array, $target_dir = '../img/') {
        if (!isset($file_array) || $file_array['error'] !== UPLOAD_ERR_OK) {
            return false;
        }
        $allowed_extensions = ['jpg', 'jpeg', 'png', 'gif'];
        $file_name = $file_array['name'];
        $file_tmp = $file_array['tmp_name'];
        $file_ext = strtolower(pathinfo($file_name, PATHINFO_EXTENSION));

        if (!in_array($file_ext, $allowed_extensions)) {
            return ['error' => 'Invalid file type. Only JPG, JPEG, PNG, GIF allowed.'];
        }

        $check = @getimagesize($file_tmp);
        if ($check === false) {
            return ['error' => 'Uploaded file is not a valid image.'];
        }

        if ($file_array['size'] > 2 * 1024 * 1024) {
            return ['error' => 'Image size exceeds 2MB.'];
        }

        $new_file_name = date('YmdHis') . '_' . uniqid() . '.' . $file_ext;
        if (move_uploaded_file($file_tmp, $target_dir . $new_file_name)) {
            return ['filename' => $new_file_name];
        }
        return ['error' => 'Failed to save uploaded file.'];
    }
}

if (!function_exists('sanitize_and_validate_mobile')) {
    function sanitize_and_validate_mobile($raw_number, $default_country_code = '91') {
        if (empty($raw_number)) {
            return false;
        }

        $sanitized = preg_replace('/[^\d+]/', '', trim($raw_number));

        if (strpos($sanitized, '00') === 0) {
            $sanitized = '+' . substr($sanitized, 2);
        }

        if (preg_match('/^\+?[1-9]\d{6,14}$/', $sanitized)) {
            return $sanitized;
        }

        if (preg_match('/^[6-9]\d{9}$/', $sanitized)) {
            return '+' . $default_country_code . $sanitized;
        }

        return false;
    }
}

if (!function_exists('compress_and_save_chat_image')) {
    function compress_and_save_chat_image($base64_data, $target_dir = '../img/') {
        if (empty($base64_data)) return false;

        $ext = 'jpg';
        if (preg_match('/^data:image\/(\w+);base64,/', $base64_data, $type)) {
            $base64_data = substr($base64_data, strpos($base64_data, ',') + 1);
            $ext = strtolower($type[1]);
            if ($ext === 'jpeg') $ext = 'jpg';
        }

        $raw_bytes = base64_decode($base64_data);
        if ($raw_bytes === false) return false;

        if (!is_dir($target_dir)) {
            @mkdir($target_dir, 0755, true);
        }

        $filename = 'chat_img_' . date('YmdHis') . '_' . uniqid() . '.' . $ext;
        $filepath = rtrim($target_dir, '/') . '/' . $filename;

        if (function_exists('imagecreatefromstring')) {
            $img = @imagecreatefromstring($raw_bytes);
            if ($img !== false) {
                $width = imagesx($img);
                $height = imagesy($img);

                $max_dim = 1920;
                if ($width > $max_dim || $height > $max_dim) {
                    if ($width >= $height) {
                        $new_w = $max_dim;
                        $new_h = (int)round(($height / $width) * $max_dim);
                    } else {
                        $new_h = $max_dim;
                        $new_w = (int)round(($width / $height) * $max_dim);
                    }

                    $resized = imagecreatetruecolor($new_w, $new_h);
                    if ($ext === 'png' || $ext === 'webp') {
                        imagealphablending($resized, false);
                        imagesavealpha($resized, true);
                    }
                    imagecopyresampled($resized, $img, 0, 0, 0, 0, $new_w, $new_h, $width, $height);
                    imagedestroy($img);
                    $img = $resized;
                }

                if ($ext === 'png') {
                    imagepng($img, $filepath, 6);
                } elseif ($ext === 'webp' && function_exists('imagewebp')) {
                    imagewebp($img, $filepath, 85);
                } else {
                    imagejpeg($img, $filepath, 85);
                }
                imagedestroy($img);
                return $filename;
            }
        }

        file_put_contents($filepath, $raw_bytes);
        return $filename;
    }
}

if (!function_exists('save_chat_pdf_document')) {
    function save_chat_pdf_document($base64_data, $original_filename = 'document.pdf', $target_dir = '../img/') {
        if (empty($base64_data)) return false;

        if (strpos($base64_data, 'base64,') !== false) {
            $base64_data = substr($base64_data, strpos($base64_data, ',') + 1);
        }

        $raw_bytes = base64_decode($base64_data);
        if ($raw_bytes === false) return false;

        if (!is_dir($target_dir)) {
            @mkdir($target_dir, 0755, true);
        }

        $filename = 'chat_doc_' . date('YmdHis') . '_' . uniqid() . '.pdf';
        $filepath = rtrim($target_dir, '/') . '/' . $filename;

        if (file_put_contents($filepath, $raw_bytes) !== false) {
            return ['filename' => $filename, 'original_name' => $original_filename];
        }
        return false;
    }
}

if (!function_exists('format_chat_attachment_html')) {
    function format_chat_attachment_html($filename, $type = 'image', $original_name = '', $base_url = '../img/') {
        $file_url = rtrim($base_url, '/') . '/' . $filename;
        
        if ($type === 'pdf') {
            $display_title = !empty($original_name) ? htmlspecialchars($original_name, ENT_QUOTES, 'UTF-8') : 'PDF Document';
            return '<div class="chat-pdf-card border rounded p-2 mt-2 bg-light d-flex align-items-center text-dark" style="max-width:290px; text-decoration:none;">
                <i class="ri-file-pdf-2-fill text-danger me-2" style="font-size:32px; line-height:1;"></i>
                <div class="flex-grow-1 overflow-hidden me-2" style="min-width:0;">
                    <div class="fw-bold text-truncate" style="font-size:13px; color:#212529;">' . $display_title . '</div>
                    <small class="text-muted" style="font-size:11px;">PDF Document</small>
                </div>
                <a href="' . $file_url . '" target="_blank" class="btn btn-sm btn-soft-danger text-nowrap px-2 py-1" style="font-size:12px;">
                    <i class="ri-download-2-line me-1"></i> Open
                </a>
            </div>';
        } else {
            return '<a href="' . $file_url . '" target="_blank" class="d-inline-block mt-2">
                <img src="' . $file_url . '" class="chat-img-upload img-fluid rounded border" style="max-width:220px; max-height:220px; object-fit:cover; border-radius:8px;" />
            </a>';
        }
    }
}

if (!function_exists('format_chat_location_html')) {
    function format_chat_location_html($lat, $lng) {
        if (!is_numeric($lat) || !is_numeric($lng)) {
            return '';
        }
        $lat_f = (float)$lat;
        $lng_f = (float)$lng;
        if ($lat_f < -90.0 || $lat_f > 90.0 || $lng_f < -180.0 || $lng_f > 180.0) {
            return '';
        }
        $lat_str = number_format($lat_f, 6, '.', '');
        $lng_str = number_format($lng_f, 6, '.', '');
        $maps_url = 'https://www.google.com/maps?q=' . urlencode($lat_str . ',' . $lng_str);
        return '<div class="chat-location-card border rounded p-2 mt-2 bg-light d-flex align-items-center text-dark" style="max-width:290px;">
            <i class="ri-map-pin-2-fill text-success me-2" style="font-size:28px; line-height:1;"></i>
            <div class="flex-grow-1 overflow-hidden me-2" style="min-width:0;">
                <div class="fw-bold text-truncate" style="font-size:13px; color:#212529;">Live Location Shared</div>
                <small class="text-muted tabular-nums" style="font-size:11px;">' . htmlspecialchars($lat_str . ', ' . $lng_str, ENT_QUOTES, 'UTF-8') . '</small>
            </div>
            <a href="' . htmlspecialchars($maps_url, ENT_QUOTES, 'UTF-8') . '" target="_blank" rel="noopener noreferrer" class="btn btn-sm btn-soft-success text-nowrap px-2 py-1" style="font-size:12px;">
                <i class="ri-external-link-line me-1"></i> Map
            </a>
        </div>';
    }
}

// =========================================================================
// UNIVERSAL ARN IDENTITY ENGINE (DIS-Ticket Standard modeled after OpusFlow)
// =========================================================================

if (!function_exists('encode_base62')) {
    function encode_base62($num) {
        $chars = '0123456789abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ';
        $base = strlen($chars);
        $res = '';
        $val = (int)$num + 1000;
        while ($val > 0) {
            $rem = $val % $base;
            $res = $chars[$rem] . $res;
            $val = (int)floor($val / $base);
        }
        return $res ?: '0';
    }
}

if (!function_exists('decode_base62')) {
    function decode_base62($code) {
        $chars = '0123456789abcdefghijklmnopqrstuvwxyzABCDEFGHIJKLMNOPQRSTUVWXYZ';
        $base = strlen($chars);
        $len = strlen($code);
        $val = 0;
        for ($i = 0; $i < $len; $i++) {
            $pos = strpos($chars, $code[$i]);
            if ($pos === false) return 0;
            $val = $val * $base + $pos;
        }
        return max(0, $val - 1000);
    }
}

if (!function_exists('slugify_disticket_name')) {
    function slugify_disticket_name($text, $fallback = 'entity') {
        $text = preg_replace('~[^\pL\d]+~u', '-', $text ?? '');
        if (function_exists('iconv')) {
            $text = iconv('utf-8', 'us-ascii//TRANSLIT', $text) ?: $text;
        }
        $text = preg_replace('~[^-\w]+~', '', $text);
        $text = trim($text, '-');
        $text = preg_replace('~-+~', '-', $text);
        $text = strtolower($text);
        return empty($text) ? $fallback : substr($text, 0, 35);
    }
}

if (!function_exists('generate_disticket_arn')) {
    function generate_disticket_arn($entity_type, $slug, $id, $year = null) {
        $code = encode_base62($id);
        $clean_slug = slugify_disticket_name($slug, 'entity');
        $yr = $year ?: date('Y');

        switch ($entity_type) {
            case 'user':
            case 'manager':
            case 'admin':
            case 'vendor':
            case 'product':
            case 'promocode':
            case 'team':
            case 'team_member':
            case 'call_type':
                return "arn:disticket:{$entity_type}:{$clean_slug}:{$code}";
            
            case 'ticket':
                return "arn:disticket:ticket:{$clean_slug}:{$yr}:{$code}";

            case 'problem':
                return "arn:disticket:problem:{$clean_slug}:{$yr}:{$code}";

            case 'diagnosis':
                return "arn:disticket:diagnosis:{$clean_slug}:{$yr}:{$code}";

            case 'diagnosis_photo':
                return "arn:disticket:diagnosis_photo:{$yr}:{$code}";

            case 'chat_ticket':
                return "arn:disticket:chat:ticket:{$yr}:{$code}";

            case 'chat_vendor':
                return "arn:disticket:chat:vendor:{$yr}:{$code}";

            case 'notify':
                return "arn:disticket:notify:{$yr}:{$code}";

            default:
                return "arn:disticket:{$entity_type}:{$clean_slug}:{$code}";
        }
    }
}

if (!function_exists('parse_disticket_arn')) {
    function parse_disticket_arn($arn) {
        if (empty($arn) || strpos($arn, 'arn:disticket:') !== 0) {
            return null;
        }
        $parts = explode(':', $arn);
        // format: arn:disticket:{type}:{slug_or_scope}:...:{code}
        $count = count($parts);
        if ($count < 5) return null;

        $type = $parts[2];
        $code = $parts[$count - 1];
        $id = decode_base62($code);

        return [
            'raw'         => $arn,
            'entity_type' => $type,
            'code'        => $code,
            'id'          => $id,
            'parts'       => $parts
        ];
    }
}

if (!function_exists('ensure_entity_arn')) {
    function ensure_entity_arn($con, $table, $id_val, $extra = []) {
        $id_val = (int)$id_val;
        if ($id_val <= 0) return false;

        // Dynamic Primary Key resolution: legacy tables use `sno`, new modular tables use `id`
        $pk = in_array($table, ['team', 'team_member', 'call_type', 'diagnosis', 'diagnosis_photo', 'api_tokens', 'api_device_tokens']) ? 'id' : 'sno';

        $check = mysqli_query($con, "SELECT arn FROM `$table` WHERE `$pk` = $id_val");
        if ($row = mysqli_fetch_assoc($check)) {
            if (!empty($row['arn'])) return $row['arn'];
        }

        $arn = '';
        $year = $extra['year'] ?? date('Y');

        if ($table === 'user') {
            $slug = slugify_disticket_name($extra['name'] ?? 'user', 'user');
            $arn = generate_disticket_arn('user', $slug, $id_val);
        } elseif ($table === 'manager') {
            $slug = slugify_disticket_name($extra['name'] ?? 'manager', 'manager');
            $arn = generate_disticket_arn('manager', $slug, $id_val);
        } elseif ($table === 'admin') {
            $role = (!empty($extra['status']) && (int)$extra['status'] === 1) ? 'vendor' : 'admin';
            $slug = slugify_disticket_name($extra['name'] ?? $role, $role);
            $arn = generate_disticket_arn($role, $slug, $id_val);
        } elseif ($table === 'ticket') {
            $slug = slugify_disticket_name($extra['name'] ?? 'user-' . ($extra['user_id'] ?? 'client'), 'client');
            $arn = generate_disticket_arn('ticket', $slug, $id_val, $year);
        } elseif ($table === 'ticket_history') {
            $arn = generate_disticket_arn('chat_ticket', '', $id_val, $year);
        } elseif ($table === 'ticket_problem') {
            $slug = slugify_disticket_name($extra['vendor_name'] ?? 'vendor', 'vendor');
            $arn = generate_disticket_arn('problem', $slug, $id_val, $year);
        } elseif ($table === 'ticket_problem_chat') {
            $arn = generate_disticket_arn('chat_vendor', '', $id_val, $year);
        } elseif ($table === 'notifications') {
            $arn = generate_disticket_arn('notify', '', $id_val, $year);
        } elseif ($table === 'product') {
            $slug = slugify_disticket_name($extra['name'] ?? 'product', 'product');
            $arn = generate_disticket_arn('product', $slug, $id_val);
        } elseif ($table === 'promocode') {
            $slug = slugify_disticket_name($extra['code'] ?? 'promo', 'promo');
            $arn = generate_disticket_arn('promocode', $slug, $id_val);
        } elseif ($table === 'team') {
            $slug = slugify_disticket_name($extra['name'] ?? 'team', 'team');
            $arn = generate_disticket_arn('team', $slug, $id_val);
        } elseif ($table === 'team_member') {
            $slug = slugify_disticket_name($extra['role'] ?? 'member', 'member');
            $arn = generate_disticket_arn('team_member', $slug, $id_val);
        } elseif ($table === 'call_type') {
            $slug = slugify_disticket_name($extra['slug'] ?? $extra['name'] ?? 'call_type', 'call_type');
            $arn = generate_disticket_arn('call_type', $slug, $id_val);
        } elseif ($table === 'diagnosis') {
            $slug = slugify_disticket_name($extra['ticket_id'] ?? 'diag', 'diag');
            $arn = generate_disticket_arn('diagnosis', $slug, $id_val, $year);
        } elseif ($table === 'diagnosis_photo') {
            $arn = generate_disticket_arn('diagnosis_photo', '', $id_val, $year);
        }

        if (!empty($arn)) {
            $escaped = mysqli_real_escape_string($con, $arn);
            mysqli_query($con, "UPDATE `$table` SET arn = '$escaped' WHERE `$pk` = $id_val");
            return $arn;
        }
        return false;
    }
}

if (!function_exists('upload_diagnosis_evidence')) {
    function upload_diagnosis_evidence($file_array, $target_dir = '../img/diagnosis/') {
        if (!isset($file_array) || $file_array['error'] !== UPLOAD_ERR_OK) {
            return ['error' => 'No file uploaded or upload error occurred.'];
        }

        $allowed_extensions = ['jpg', 'jpeg', 'png', 'webp', 'pdf'];
        $file_name = $file_array['name'];
        $file_tmp  = $file_array['tmp_name'];
        $file_size = $file_array['size'];
        $file_ext  = strtolower(pathinfo($file_name, PATHINFO_EXTENSION));

        if (!in_array($file_ext, $allowed_extensions)) {
            return ['error' => 'Invalid file format. Allowed: JPG, JPEG, PNG, WEBP, PDF.'];
        }

        if ($file_size > 5 * 1024 * 1024) {
            return ['error' => 'File size exceeds maximum allowed 5MB limit.'];
        }

        $file_type = ($file_ext === 'pdf') ? 'pdf' : 'image';
        if ($file_type === 'image') {
            $check = @getimagesize($file_tmp);
            if ($check === false && $file_ext !== 'webp') {
                return ['error' => 'Uploaded file is not a valid image.'];
            }
        }

        if (!is_dir($target_dir)) {
            @mkdir($target_dir, 0755, true);
        }

        $new_file_name = 'diag_' . date('YmdHis') . '_' . bin2hex(random_bytes(4)) . '.' . $file_ext;
        $dest_path = rtrim($target_dir, '/') . '/' . $new_file_name;

        if (move_uploaded_file($file_tmp, $dest_path)) {
            return [
                'filename'      => $new_file_name,
                'original_name' => $file_name,
                'file_type'     => $file_type
            ];
        }

        return ['error' => 'Failed to save uploaded evidence file.'];
    }
}

if (!function_exists('web_login_is_rate_limited')) {
    /**
     * Check if the current client IP has exceeded failed web login attempts for an endpoint.
     */
    function web_login_is_rate_limited(mysqli $con, string $endpoint, int $max_attempts = 10, int $window_seconds = 300): bool {
        $ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
        $stmt = $con->prepare("SELECT attempts, UNIX_TIMESTAMP(last_attempt) AS last_ts FROM api_rate_limits WHERE ip_address = ? AND endpoint = ? LIMIT 1");
        if (!$stmt) {
            return false;
        }
        $stmt->bind_param('ss', $ip, $endpoint);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$row) {
            return false;
        }
        $elapsed = time() - (int)$row['last_ts'];
        return ($elapsed <= $window_seconds && (int)$row['attempts'] >= $max_attempts);
    }
}

if (!function_exists('web_login_record_failure')) {
    /**
     * Record a failed web login attempt for rate-limiting.
     */
    function web_login_record_failure(mysqli $con, string $endpoint, int $window_seconds = 300): void {
        $ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
        $stmt = $con->prepare("SELECT attempts, UNIX_TIMESTAMP(last_attempt) AS last_ts FROM api_rate_limits WHERE ip_address = ? AND endpoint = ? LIMIT 1");
        if (!$stmt) {
            return;
        }
        $stmt->bind_param('ss', $ip, $endpoint);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if ($row) {
            $elapsed = time() - (int)$row['last_ts'];
            if ($elapsed > $window_seconds) {
                $u = $con->prepare("UPDATE api_rate_limits SET attempts = 1, last_attempt = NOW() WHERE ip_address = ? AND endpoint = ?");
            } else {
                $u = $con->prepare("UPDATE api_rate_limits SET attempts = attempts + 1, last_attempt = NOW() WHERE ip_address = ? AND endpoint = ?");
            }
            if ($u) {
                $u->bind_param('ss', $ip, $endpoint);
                $u->execute();
                $u->close();
            }
        } else {
            $ins = $con->prepare("INSERT INTO api_rate_limits (ip_address, endpoint, attempts, last_attempt) VALUES (?, ?, 1, NOW())");
            if ($ins) {
                $ins->bind_param('ss', $ip, $endpoint);
                $ins->execute();
                $ins->close();
            }
        }
    }
}

if (!function_exists('web_login_reset_rate_limit')) {
    /**
     * Clear failed login rate-limit counter after a successful authentication.
     */
    function web_login_reset_rate_limit(mysqli $con, string $endpoint): void {
        $ip = $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
        $stmt = $con->prepare("DELETE FROM api_rate_limits WHERE ip_address = ? AND endpoint = ?");
        if ($stmt) {
            $stmt->bind_param('ss', $ip, $endpoint);
            $stmt->execute();
            $stmt->close();
        }
    }
}
 