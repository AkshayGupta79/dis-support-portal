<?php
/**
 * DIS-Ticket Manager Portal: Printable Field Service Gate Pass & Work Order
 */

declare(strict_types=1);

session_start();
require_once __DIR__ . '/../config.php';
require_once __DIR__ . '/../includes/rbac_helper.php';
require_once __DIR__ . '/../includes/gate_pass_helper.php';

if (empty($_SESSION['Manaits_ecom_b']) && empty($_SESSION['manager'])) {
    header('Location: index.php');
    exit;
}

$m_email = (string)($_SESSION['Manaits_ecom_b'] ?? '');
$m_st = $con->prepare("SELECT sno, can_manage_teams FROM `manager` WHERE email = ? LIMIT 1");
if ($m_st) {
    $m_st->bind_param("s", $m_email);
    $m_st->execute();
    $m_row = $m_st->get_result()->fetch_assoc();
    $m_st->close();
    if ($m_row) {
        $u_user_id = (int)$m_row['sno'];
        $rbac_bundle = resolve_manager_permissions($con, $u_user_id, (int)($m_row['can_manage_teams'] ?? 0));
        $rbac_effective = $rbac_bundle['effective'];
        require_perm('gate_pass', 'view');
    }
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
