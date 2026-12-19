<?php
include('config.php');
require_once __DIR__ . '/../includes/rbac_helper.php';

if (!isset($_SESSION['Manaits_ecom_b'])) {
    http_response_code(401);
    echo '<div class="alert alert-danger mb-0">Unauthorized access.</div>';
    exit;
}

$email = (string)$_SESSION['Manaits_ecom_b'];
$m_stmt = $con->prepare("SELECT sno, can_manage_teams FROM `manager` WHERE email = ? LIMIT 1");
$m_stmt->bind_param("s", $email);
$m_stmt->execute();
$me = $m_stmt->get_result()->fetch_assoc();
$m_stmt->close();

if (!$me) {
    http_response_code(401);
    echo '<div class="alert alert-danger mb-0">Unauthorized access.</div>';
    exit;
}

$rbac_bundle = resolve_manager_permissions($con, (int)$me['sno'], (int)($me['can_manage_teams'] ?? 0));
if (empty($rbac_bundle['effective']['reports']['view'])) {
    http_response_code(403);
    echo '<div class="alert alert-danger mb-0">Access denied: reports.view permission required.</div>';
    exit;
}

$manager_id = isset($_GET['manager_id']) ? (int)$_GET['manager_id'] : 0;
if ($manager_id <= 0) {
    echo '<div class="alert alert-warning mb-0">Invalid manager ID.</div>';
    exit;
}

$t_stmt = $con->prepare("
    SELECT t.ticket_id, t.status, t.date, u.fname AS client_fname, u.lname AS client_lname
    FROM ticket t
    LEFT JOIN user u ON t.user_id = u.sno
    WHERE t.assigned_id = ?
    ORDER BY t.sno DESC
    LIMIT 20
");
$t_stmt->bind_param("i", $manager_id);
$t_stmt->execute();
$tickets = $t_stmt->get_result();
?>
<h6 class="fw-bold mb-2">Recent Assigned Tickets (Latest 20)</h6>
<div class="table-responsive">
    <table class="table table-sm table-bordered align-middle mb-0">
        <thead class="table-light">
            <tr><th>Ticket ID</th><th>Client</th><th>Status</th><th>Date</th></tr>
        </thead>
        <tbody>
        <?php while ($t = $tickets->fetch_assoc()) { ?>
            <tr>
                <td><a href="ticket_history.php?ticket_id=<?php echo urlencode((string)$t['ticket_id']); ?>"><?php echo htmlspecialchars((string)$t['ticket_id'], ENT_QUOTES, 'UTF-8'); ?></a></td>
                <td><?php echo htmlspecialchars(trim(($t['client_fname'] ?? '') . ' ' . ($t['client_lname'] ?? '')), ENT_QUOTES, 'UTF-8'); ?></td>
                <td><?php echo ((string)$t['status'] === '2') ? '<span class="badge bg-success">Resolved</span>' : '<span class="badge bg-warning text-dark">Active</span>'; ?></td>
                <td><?php echo htmlspecialchars((string)$t['date'], ENT_QUOTES, 'UTF-8'); ?></td>
            </tr>
        <?php } ?>
        </tbody>
    </table>
</div>
<?php $t_stmt->close(); ?>
