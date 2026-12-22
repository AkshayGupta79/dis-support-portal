<?php
/**
 * DIS-Ticket REST API v1 — Input Validation & Entity Resolvers
 */
declare(strict_types=1);

function api_input(): array {
    static $cached = null;
    if ($cached !== null) {
        return $cached;
    }
    $content_type = $_SERVER['CONTENT_TYPE'] ?? '';
    if (stripos($content_type, 'application/json') !== false) {
        $raw = file_get_contents('php://input');
        $decoded = json_decode($raw ?: '', true);
        $cached = is_array($decoded) ? $decoded : [];
        return $cached;
    }
    $method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
    if (in_array($method, ['PUT', 'PATCH', 'DELETE'], true) && empty($_POST)) {
        $raw = file_get_contents('php://input');
        $decoded = json_decode($raw ?: '', true);
        if (is_array($decoded)) {
            $cached = $decoded;
            return $cached;
        }
        parse_str($raw ?: '', $parsed);
        $cached = is_array($parsed) ? $parsed : [];
        return $cached;
    }
    $cached = $_POST;
    return $cached;
}

function api_param(string $key, mixed $default = null): mixed {
    $in = api_input();
    if (array_key_exists($key, $in)) {
        return $in[$key];
    }
    if (array_key_exists($key, $_GET)) {
        return $_GET[$key];
    }
    return $default;
}

function api_str(string $key, string $default = ''): string {
    $v = api_param($key, $default);
    return trim((string)($v ?? $default));
}

function api_int(string $key, int $default = 0): int {
    $v = api_param($key, $default);
    return (int)($v ?? $default);
}

function api_float(string $key, float $default = 0.0): float {
    $v = api_param($key, $default);
    return (float)($v ?? $default);
}

function api_base_url(): string {
    $protocol = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    $host = $_SERVER['HTTP_HOST'] ?? 'localhost';
    $script = $_SERVER['SCRIPT_NAME'] ?? '';
    $prefix = '';
    foreach (['/api/v1/', '/api/index.php', '/api/'] as $marker) {
        $pos = strpos($script, $marker);
        if ($pos !== false) {
            $prefix = substr($script, 0, $pos);
            break;
        }
    }
    return $protocol . '://' . $host . $prefix;
}

function api_img_url(?string $filename, string $sub = ''): ?string {
    if (empty($filename)) {
        return null;
    }
    $clean = ltrim($filename, '/');
    if (str_starts_with($clean, 'http://') || str_starts_with($clean, 'https://')) {
        return $clean;
    }
    $path = $sub !== '' ? 'img/' . trim($sub, '/') . '/' . $clean : 'img/' . $clean;
    return api_base_url() . '/' . $path;
}

function api_resolve_ticket(mysqli $con, string|int $identifier): ?array {
    $id_str = trim((string)$identifier);
    if ($id_str === '') {
        return null;
    }
    if (str_starts_with($id_str, 'arn:disticket:ticket:')) {
        $stmt = $con->prepare("SELECT * FROM ticket WHERE arn = ? LIMIT 1");
        $stmt->bind_param('s', $id_str);
    } elseif (ctype_digit($id_str)) {
        $sno = (int)$id_str;
        $stmt = $con->prepare("SELECT * FROM ticket WHERE sno = ? OR ticket_id = ? LIMIT 1");
        $stmt->bind_param('is', $sno, $id_str);
    } else {
        $stmt = $con->prepare("SELECT * FROM ticket WHERE ticket_id = ? LIMIT 1");
        $stmt->bind_param('s', $id_str);
    }
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return $row ?: null;
}

function api_compute_sla(?string $date_str, ?string $amc, int $status): array {
    $created_ts = !empty($date_str) ? strtotime($date_str) : time();
    if ($created_ts === false) {
        $created_ts = time();
    }
    $elapsed_h = round(max(0, time() - $created_ts) / 3600, 1);
    $is_amc = !empty($amc) && strcasecmp(trim($amc), 'none') !== 0 && trim($amc) !== '0';
    $frt_limit = $is_amc ? 12.0 : 24.0;
    $res_limit = $is_amc ? 24.0 : 48.0;

    if ($status === 2) {
        $state = 'closed';
    } elseif ($elapsed_h >= $res_limit) {
        $state = 'breached';
    } elseif ($elapsed_h >= $frt_limit) {
        $state = 'warning';
    } else {
        $state = 'within_sla';
    }

    return [
        'elapsed_hours' => $elapsed_h,
        'is_amc'        => $is_amc,
        'frt_limit_h'   => $frt_limit,
        'res_limit_h'   => $res_limit,
        'sla_state'     => $state,
    ];
}

function api_validate_upload(array $file, array $allowed_exts = ['jpg', 'jpeg', 'png', 'webp'], int $max_bytes = 5242880): ?string {
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        return 'File upload error.';
    }
    if (($file['size'] ?? 0) > $max_bytes) {
        return 'File exceeds maximum allowed size.';
    }
    $ext = strtolower(pathinfo((string)$file['name'], PATHINFO_EXTENSION));
    if (!in_array($ext, $allowed_exts, true)) {
        return 'Unsupported file extension.';
    }
    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    $mime = $finfo ? finfo_file($finfo, $file['tmp_name']) : '';
    if ($finfo) {
        finfo_close($finfo);
    }
    $allowed_mimes = [
        'jpg'  => ['image/jpeg'],
        'jpeg' => ['image/jpeg'],
        'png'  => ['image/png'],
        'webp' => ['image/webp'],
        'pdf'  => ['application/pdf'],
    ];
    if (isset($allowed_mimes[$ext]) && !in_array($mime, $allowed_mimes[$ext], true)) {
        return 'File MIME type does not match extension.';
    }
    return null;
}

function api_root_img_dir(string $sub = ''): string {
    $base = __DIR__ . '/../../../img';
    if ($sub !== '') {
        $base .= '/' . trim($sub, '/');
    }
    if (!is_dir($base)) {
        @mkdir($base, 0755, true);
    }
    return $base . '/';
}

function api_load_user_amc_summary(mysqli $con, int $user_id): array {
    $fallback = [
        'has_subscription' => false,
        'is_amc_active'    => false,
        'is_shared_pool'   => false,
        'plan_id'          => null,
        'plan_name'        => 'Non-AMC',
        'total_calls'      => 0,
        'used_calls'       => 0,
        'remaining_calls'  => 0,
        'valid_from'       => null,
        'valid_till'       => null,
        'status'           => 'none',
        'frt_sla_hours'    => 24,
        'res_sla_hours'    => 48,
    ];
    if ($user_id <= 0) {
        return $fallback;
    }
    $stmt = $con->prepare("
        SELECT s.id, s.user_id AS owner_user_id, s.plan_id, s.total_calls, s.used_calls,
               s.valid_from, s.valid_till, s.product_scope, s.status,
               COALESCE(p.plan_name, 'Annual AMC') AS plan_name
        FROM `user_amc_subscriptions` s
        LEFT JOIN `amc_plans` p ON p.id = s.plan_id
        LEFT JOIN `user` u ON u.sno = s.user_id
        LEFT JOIN `user` target ON target.sno = ?
        WHERE (s.user_id = ? OR (target.company_group_id IS NOT NULL AND u.company_group_id = target.company_group_id))
        ORDER BY (s.status = 'active') DESC, s.valid_till DESC, s.id DESC
        LIMIT 1
    ");
    if (!$stmt) {
        return $fallback;
    }
    $stmt->bind_param('ii', $user_id, $user_id);
    $stmt->execute();
    $sub = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$sub) {
        return $fallback;
    }

    $today = date('Y-m-d');
    $status = (string)$sub['status'];
    $valid_till = (string)$sub['valid_till'];
    if ($status === 'active' && $valid_till !== '' && $valid_till < $today) {
        $sid = (int)$sub['id'];
        $exp = $con->prepare("UPDATE `user_amc_subscriptions` SET status = 'expired' WHERE id = ?");
        if ($exp) {
            $exp->bind_param('i', $sid);
            $exp->execute();
            $exp->close();
        }
        $status = 'expired';
    }

    $total = (int)$sub['total_calls'];
    $used = (int)$sub['used_calls'];
    $remaining = max(0, $total - $used);
    $active = ($status === 'active' && $remaining > 0);

    return [
        'has_subscription' => true,
        'is_amc_active'    => $active,
        'is_shared_pool'   => ((int)$sub['owner_user_id'] !== $user_id),
        'subscription_id'  => (int)$sub['id'],
        'plan_id'          => (int)$sub['plan_id'],
        'plan_name'        => (string)$sub['plan_name'],
        'product_scope'    => (string)($sub['product_scope'] ?? 'All Hardware'),
        'total_calls'      => $total,
        'used_calls'       => $used,
        'remaining_calls'  => $remaining,
        'valid_from'       => (string)$sub['valid_from'],
        'valid_till'       => $valid_till,
        'status'           => $status,
        'frt_sla_hours'    => $active ? 12 : 24,
        'res_sla_hours'    => $active ? 24 : 48,
    ];
}

function api_load_user_company_group(mysqli $con, ?int $group_id): ?array {
    if (!$group_id || $group_id <= 0) {
        return null;
    }
    $stmt = $con->prepare("SELECT id, company_name, company_address, gst_number, contact_person, contact_mobile FROM `company_groups` WHERE id = ? LIMIT 1");
    if (!$stmt) {
        return null;
    }
    $stmt->bind_param('i', $group_id);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();
    return $row ?: null;
}
