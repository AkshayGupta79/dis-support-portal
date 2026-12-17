<?php
/**
 * DIS-Ticket REST API v1 — Standardized JSON Response Helpers
 */
declare(strict_types=1);

function api_json(bool $success, string $message, mixed $data = null, int $status = 200, ?array $meta = null, ?array $errors = null): never {
    http_response_code($status);
    $payload = [
        'success' => $success,
        'message' => $message,
        'data'    => $data,
    ];
    if ($meta !== null) {
        $payload['meta'] = $meta;
    }
    if ($errors !== null) {
        $payload['errors'] = $errors;
    }
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function api_ok(mixed $data = null, string $message = 'OK', int $status = 200, ?array $meta = null): never {
    api_json(true, $message, $data, $status, $meta);
}

function api_created(mixed $data = null, string $message = 'Created'): never {
    api_json(true, $message, $data, 201);
}

function api_error(string $message, int $status = 400, ?array $errors = null): never {
    api_json(false, $message, null, $status, null, $errors);
}

function api_require_method(string|array $methods): string {
    $allowed = array_map('strtoupper', (array)$methods);
    $current = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
    if (!in_array($current, $allowed, true)) {
        api_error('Method not allowed. Expected: ' . implode(', ', $allowed), 405);
    }
    return $current;
}

function api_pagination_params(int $default_limit = 20, int $max_limit = 100): array {
    $page = max(1, (int)($_GET['page'] ?? 1));
    $limit = (int)($_GET['limit'] ?? $default_limit);
    if ($limit <= 0) {
        $limit = $default_limit;
    }
    $limit = min($limit, $max_limit);
    $offset = ($page - 1) * $limit;
    return [$page, $limit, $offset];
}

function api_pagination_meta(int $page, int $limit, int $total): array {
    return [
        'page'        => $page,
        'limit'       => $limit,
        'total'       => $total,
        'total_pages' => $limit > 0 ? (int)ceil($total / $limit) : 1,
    ];
}
