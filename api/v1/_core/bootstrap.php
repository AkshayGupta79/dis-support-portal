<?php
/**
 * DIS-Ticket REST API v1 — Core Bootstrap
 */
declare(strict_types=1);

if (!defined('API_RAW_OUTPUT')) {
    header('Content-Type: application/json; charset=utf-8');
}
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, PUT, PATCH, DELETE, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization, X-Requested-With, X-Client-UUID');

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'OPTIONS') {
    http_response_code(204);
    exit;
}

require_once __DIR__ . '/../../../config.php';
require_once __DIR__ . '/../../../includes/core_schema_helper.php';
require_once __DIR__ . '/../../../includes/activity_helper.php';
require_once __DIR__ . '/../../../includes/whatsapp_helper.php';
if (isset($con) && $con instanceof mysqli) {
    core_ensure_schema($con);
}
require_once __DIR__ . '/response.php';
require_once __DIR__ . '/validator.php';
require_once __DIR__ . '/rate_limit.php';
require_once __DIR__ . '/sync.php';
require_once __DIR__ . '/auth.php';

set_exception_handler(function (\Throwable $e): void {
    error_log('[DIS-API Exception] ' . $e->getMessage() . ' in ' . $e->getFile() . ':' . $e->getLine());
    if (!defined('API_RAW_OUTPUT')) {
        api_error('An unexpected server error occurred.', 500);
    }
    http_response_code(500);
    echo 'Internal Server Error';
    exit;
});
