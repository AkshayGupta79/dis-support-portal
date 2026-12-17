<?php
/**
 * DIS-Ticket User Portal: Printable Field Service Gate Pass & Work Order
 */

declare(strict_types=1);

session_start();
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/gate_pass_helper.php';

if (empty($_SESSION['userits_ecom_b'])) {
    header('Location: login.php');
    exit;
}

$u_stmt = $con->prepare("SELECT sno FROM `user` WHERE email = ? LIMIT 1");
$u_email = (string)$_SESSION['userits_ecom_b'];
$u_stmt->bind_param("s", $u_email);
$u_stmt->execute();
$u_row = $u_stmt->get_result()->fetch_assoc();
$u_stmt->close();
$current_user_id = $u_row ? (int)$u_row['sno'] : 0;

$ticket_id = trim((string)($_GET['ticket_id'] ?? ''));
if (empty($ticket_id)) {
    die("Error: Missing ticket_id parameter.");
}

$gp = get_ticket_gate_pass_data($con, $ticket_id);
if (!$gp) {
    die("Error: Ticket not found.");
}

// IDOR Tenant Guard: User can only access their own gate pass
if ($current_user_id <= 0 || (int)$gp['customer']['id'] !== $current_user_id) {
    http_response_code(403);
    die("Forbidden: You do not have permission to view this gate pass.");
}

require __DIR__ . '/../includes/gate_pass_view.php';
