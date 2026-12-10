<?php
/**
 * DIS-Ticket Manager Portal: Printable Field Service Gate Pass & Work Order
 */

declare(strict_types=1);

session_start();
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/gate_pass_helper.php';

if (empty($_SESSION['Manaits_ecom_b']) && empty($_SESSION['manager'])) {
    header('Location: index.php');
    exit;
}

$ticket_id = trim((string)($_GET['ticket_id'] ?? ''));
if (empty($ticket_id)) {
    die("Error: Missing ticket_id parameter.");
}

$gp = get_ticket_gate_pass_data($con, $ticket_id);
if (!$gp) {
    die("Error: Ticket not found.");
}

require __DIR__ . '/../includes/gate_pass_view.php';
