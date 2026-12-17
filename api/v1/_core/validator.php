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
