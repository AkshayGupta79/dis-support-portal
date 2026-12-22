<?php
/**
 * DIS-Ticket REST API — Single-URL Gateway Router
 * Usage: http(s)://<host>/dis-support/api/index.php
 * Pass `action` (or `route` / `endpoint`) via query string, form POST, or JSON body.
 * Example: ?action=auth/login  OR  {"action": "tickets/index", ...}
 */
declare(strict_types=1);

$routes = [
    // Public
    'public/company'         => __DIR__ . '/v1/public/company.php',
    'public/products'        => __DIR__ . '/v1/public/products.php',
    'public/track'           => __DIR__ . '/v1/public/track.php',

    // Auth & Profile
    'auth/login'             => __DIR__ . '/v1/auth/login.php',
    'auth/register'          => __DIR__ . '/v1/auth/register.php',
    'auth/logout'            => __DIR__ . '/v1/auth/logout.php',
    'auth/me'                => __DIR__ . '/v1/auth/me.php',
    'auth/profile'           => __DIR__ . '/v1/auth/profile.php',
    'auth/device_token'      => __DIR__ . '/v1/auth/device_token.php',

    // Dashboard & Reports
    'dashboard/summary'        => __DIR__ . '/v1/dashboard/summary.php',
    'dashboard/manager_report' => __DIR__ . '/v1/dashboard/manager_report.php',

    // Tickets & Chat
    'tickets/index'          => __DIR__ . '/v1/tickets/index.php',
    'tickets/create'         => __DIR__ . '/v1/tickets/create.php',
    'tickets/show'           => __DIR__ . '/v1/tickets/show.php',
    'tickets/assign'         => __DIR__ . '/v1/tickets/assign.php',
    'tickets/call_type'      => __DIR__ . '/v1/tickets/call_type.php',
    'tickets/close'          => __DIR__ . '/v1/tickets/close.php',
    'tickets/csat'           => __DIR__ . '/v1/tickets/csat.php',
    'tickets/reopen'         => __DIR__ . '/v1/tickets/reopen.php',
    'tickets/delete'         => __DIR__ . '/v1/tickets/delete.php',
    'tickets/messages'       => __DIR__ . '/v1/tickets/messages.php',
    'tickets/gate_pass'      => __DIR__ . '/v1/tickets/gate_pass.php',
    'tickets/download_pdf'   => __DIR__ . '/v1/tickets/download_pdf.php',
    'tickets/pay_query'      => __DIR__ . '/v1/tickets/pay_query.php',

    // AMC Subscriptions & Plans
    'amc/plans'              => __DIR__ . '/v1/amc/plans.php',
    'amc/subscribe'          => __DIR__ . '/v1/amc/subscribe.php',

    // Hardware E-Commerce Orders
    'orders/index'           => __DIR__ . '/v1/orders/index.php',
    'orders/create'          => __DIR__ . '/v1/orders/create.php',

    // Client Devices
    'devices/index'          => __DIR__ . '/v1/devices/index.php',

    // Diagnosis
    'diagnosis/index'        => __DIR__ . '/v1/diagnosis/index.php',
    'diagnosis/create'       => __DIR__ . '/v1/diagnosis/create.php',

    // Vendor Problems & Quotations
    'problems/index'         => __DIR__ . '/v1/problems/index.php',
    'problems/create'        => __DIR__ . '/v1/problems/create.php',
    'problems/quote'         => __DIR__ . '/v1/problems/quote.php',
    'problems/level1_review' => __DIR__ . '/v1/problems/level1_review.php',
    'problems/level2_review' => __DIR__ . '/v1/problems/level2_review.php',
    'problems/chat'          => __DIR__ . '/v1/problems/chat.php',
    'problems/delete'        => __DIR__ . '/v1/problems/delete.php',

    // Notifications
    'notifications/index'    => __DIR__ . '/v1/notifications/index.php',
    'notifications/read'     => __DIR__ . '/v1/notifications/read.php',
    'notifications/delete'   => __DIR__ . '/v1/notifications/delete.php',

    // Internal Chat & Canned Responses
    'chat/admin_manager'     => __DIR__ . '/v1/chat/admin_manager.php',
    'canned_responses/index' => __DIR__ . '/v1/canned_responses/index.php',

    // Master Data
    'master/call_types'      => __DIR__ . '/v1/master/call_types.php',
    'master/products'        => __DIR__ . '/v1/master/products.php',
    'master/promocodes'      => __DIR__ . '/v1/master/promocodes.php',

    // Admin Management
    'admin/teams'            => __DIR__ . '/v1/admin/teams.php',
    'admin/managers'         => __DIR__ . '/v1/admin/managers.php',
    'admin/vendors'          => __DIR__ . '/v1/admin/vendors.php',
    'admin/users'            => __DIR__ . '/v1/admin/users.php',
    'admin/contactus'        => __DIR__ . '/v1/admin/contactus.php',

    // Manager App v1 Endpoints
    'manager/me'             => __DIR__ . '/v1/manager/me.php',
    'manager/rewards'        => __DIR__ . '/v1/manager/rewards.php',
    'manager/ticket_triage'  => __DIR__ . '/v1/manager/ticket_triage.php',
    'manager/sub_queries'    => __DIR__ . '/v1/manager/sub_queries.php',
    'manager/vendor_tickets' => __DIR__ . '/v1/manager/vendor_tickets.php',
    'manager/orders'         => __DIR__ . '/v1/manager/orders.php',
    'manager/amc_plans'      => __DIR__ . '/v1/manager/amc_plans.php',
];

require_once __DIR__ . '/v1/_core/bootstrap.php';

$raw_action = api_str('action', api_str('route', api_str('endpoint')));
if ($raw_action === '') {
    api_ok([
        'gateway' => 'DIS-Ticket REST API v1',
        'usage'   => 'Pass action parameter via query string, form POST, or JSON body.',
        'actions' => array_keys($routes),
    ], 'API Gateway ready.');
}

// Normalize: trim slashes, remove optional .php suffix, convert dots to slashes
$normalized = trim($raw_action, "/ \t\n\r");
if (str_ends_with($normalized, '.php')) {
    $normalized = substr($normalized, 0, -4);
}
$normalized = str_replace('.', '/', $normalized);

if (!isset($routes[$normalized]) || !is_file($routes[$normalized])) {
    api_error("Unknown API action: {$raw_action}", 404);
}

require $routes[$normalized];
