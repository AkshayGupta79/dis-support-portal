<?php
include('config.php');
session_start();

if (!isset($_SESSION['ADMINits_ecom_b'])) {
    echo '<div class="alert alert-danger mb-0">Unauthorized access. Admin session required.</div>';
    exit;
}

$manager_id = isset($_GET['manager_id']) ? intval($_GET['manager_id']) : 0;
if ($manager_id <= 0) {
    echo '<div class="alert alert-warning mb-0">Invalid manager ID selected.</div>';
    exit;
}

// Fetch Manager Details
$m_q = mysqli_query($con, "SELECT * FROM manager WHERE sno = '$manager_id'");
$mgr = $m_q ? mysqli_fetch_assoc($m_q) : null;

if (!$mgr) {
    echo '<div class="alert alert-warning mb-0">Manager profile not found.</div>';
    exit;
}

// Fetch Assigned Tickets
$tickets_q = mysqli_query($con, "
    SELECT t.*, u.fname AS client_fname, u.lname AS client_lname, u.company_name AS client_company
    FROM ticket t
    LEFT JOIN user u ON t.user_id = u.sno
    WHERE t.assigned_id = '$manager_id'
    ORDER BY t.sno DESC
    LIMIT 20
");

// Fetch Recent Chat Replies Sent By Manager
$replies_q = mysqli_query($con, "
    SELECT th.*, t.ticket_id AS t_code, u.fname AS c_fname, u.lname AS c_lname
    FROM ticket_history th
    LEFT JOIN ticket t ON th.ticket_id = t.ticket_id
    LEFT JOIN user u ON t.user_id = u.sno
    WHERE TRIM(th.user_type) = 'Manager' AND th.user_id = '$manager_id'
    ORDER BY th.sno DESC
    LIMIT 15
");

// Fetch Vendor Escalations Raised By Manager
$problems_q = mysqli_query($con, "
    SELECT tp.* 
    FROM ticket_problem tp
    WHERE tp.user_id = '$manager_id'
    ORDER BY tp.sno DESC
    LIMIT 10
");

$tickets_cnt  = $tickets_q ? mysqli_num_rows($tickets_q) : 0;
$replies_cnt  = $replies_q ? mysqli_num_rows($replies_q) : 0;
$problems_cnt = $problems_q ? mysqli_num_rows($problems_q) : 0;
?>

<!-- TAB NAVIGATION INSIDE MODAL -->
<ul class="nav nav-pills nav-custom nav-custom-light mb-3" role="tablist">
    <li class="nav-item" role="presentation">
        <button class="nav-link active py-2 px-3" data-bs-toggle="pill" data-bs-target="#tabAssignedTickets" type="button" role="tab">
            <i class="ri-ticket-2-line me-1"></i> Assigned Tickets (<?php echo $tickets_cnt; ?>)
        </button>
    </li>
    <li class="nav-item" role="presentation">
        <button class="nav-link py-2 px-3" data-bs-toggle="pill" data-bs-target="#tabRecentReplies" type="button" role="tab">
            <i class="ri-chat-3-line me-1"></i> Recent Chat Activity (<?php echo $replies_cnt; ?>)
        </button>
    </li>
    <li class="nav-item" role="presentation">
        <button class="nav-link py-2 px-3" data-bs-toggle="pill" data-bs-target="#tabVendorEscalations" type="button" role="tab">
            <i class="ri-alert-line me-1"></i> Vendor Escalations (<?php echo $problems_cnt; ?>)
        </button>
    </li>
</ul>

<div class="tab-content text-muted">

    <!-- 1. ASSIGNED TICKETS TAB -->
    <div class="tab-pane fade show active" id="tabAssignedTickets" role="tabpanel">
        <?php if ($tickets_cnt > 0) { ?>
            <div class="table-responsive" style="max-height: 380px; overflow-y: auto;">
                <table class="table table-bordered align-middle table-sm mb-0 fs-12">
                    <thead class="table-light">
                        <tr>
                            <th>Ticket ID</th>
                            <th>Candidate / Client</th>
                            <th>Status</th>
                            <th>Date Created</th>
                            <th class="text-end">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php while ($t = mysqli_fetch_assoc($tickets_q)) { 
                            $status_st = (string)$t['status'];
                            if ($status_st === '2') {
                                $st_badge = '<span class="badge bg-success-subtle text-success">Resolved</span>';
                            } elseif ($status_st === '3') {
                                $st_badge = '<span class="badge bg-danger-subtle text-danger">Cancelled</span>';
                            } elseif ($status_st === '1') {
                                $st_badge = '<span class="badge bg-info-subtle text-info">In Progress</span>';
                            } else {
                                $st_badge = '<span class="badge bg-warning-subtle text-warning">Open / Pending</span>';
                            }
                            $client = trim(($t['client_fname'] ?? '') . ' ' . ($t['client_lname'] ?? ''));
                            if (!empty($t['client_company'])) $client .= ' (' . $t['client_company'] . ')';
                        ?>
                        <tr>
                            <td class="fw-bold text-primary">#<?php echo htmlspecialchars($t['ticket_id']); ?></td>
                            <td><?php echo htmlspecialchars($client ?: 'Candidate'); ?></td>
                            <td><?php echo $st_badge; ?></td>
                            <td><?php echo htmlspecialchars($t['date'] ?? ''); ?></td>
                            <td class="text-end">
                                <a href="ticket_history.php?ticket_id=<?php echo urlencode($t['ticket_id']); ?>" target="_blank" class="btn btn-xs btn-soft-primary">
                                    Open Ticket <i class="ri-external-link-line ms-1"></i>
                                </a>
                            </td>
                        </tr>
                        <?php } ?>
                    </tbody>
                </table>
            </div>
        <?php } else { ?>
            <div class="text-center py-4">
                <i class="ri-ticket-2-line fs-32 text-muted mb-1 d-block"></i>
                <p class="text-muted mb-0">No assigned tickets found for this manager.</p>
            </div>
        <?php } ?>
    </div>

    <!-- 2. RECENT CHAT REPLIES TAB -->
    <div class="tab-pane fade" id="tabRecentReplies" role="tabpanel">
        <?php if ($replies_cnt > 0) { ?>
            <div class="list-group list-group-flush" style="max-height: 380px; overflow-y: auto;">
                <?php while ($r = mysqli_fetch_assoc($replies_q)) { 
                    $msg_text = strip_tags($r['message'] ?? '');
                    if (mb_strlen($msg_text) > 120) $msg_text = mb_substr($msg_text, 0, 120) . '...';
                ?>
                <div class="list-group-item px-2 py-2 border-bottom">
                    <div class="d-flex justify-content-between align-items-center mb-1">
                        <span class="badge bg-soft-primary text-primary fs-11">Ticket #<?php echo htmlspecialchars(!empty($r['t_code']) ? $r['t_code'] : $r['ticket_id']); ?></span>
                        <small class="text-muted fs-11"><i class="ri-time-line me-1"></i><?php echo !empty($r['date_time']) ? date('M d, Y h:i A', strtotime($r['date_time'])) : ''; ?></small>
                    </div>
                    <p class="mb-1 text-dark fs-12 fw-medium"><?php echo htmlspecialchars($msg_text); ?></p>
                    <small class="text-muted fs-11">Sent to: <?php echo htmlspecialchars(trim(($r['c_fname'] ?? '') . ' ' . ($r['c_lname'] ?? '')) ?: 'Candidate'); ?></small>
                </div>
                <?php } ?>
            </div>
        <?php } else { ?>
            <div class="text-center py-4">
                <i class="ri-chat-delete-line fs-32 text-muted mb-1 d-block"></i>
                <p class="text-muted mb-0">No chat responses recorded for this manager.</p>
            </div>
        <?php } ?>
    </div>

    <!-- 3. VENDOR ESCALATIONS TAB -->
    <div class="tab-pane fade" id="tabVendorEscalations" role="tabpanel">
        <?php if ($problems_cnt > 0) { ?>
            <div class="table-responsive" style="max-height: 380px; overflow-y: auto;">
                <table class="table table-bordered table-sm align-middle mb-0 fs-12">
                    <thead class="table-light">
                        <tr>
                            <th>Ticket ID</th>
                            <th>Vendor Target</th>
                            <th>Problem Note</th>
                            <th>Admin Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php while ($p = mysqli_fetch_assoc($problems_q)) { 
                            $adm_st = (string)($p['admin_status'] ?? 0);
                            $adm_badge = $adm_st === '1' ? '<span class="badge bg-success-subtle text-success">Approved</span>' : '<span class="badge bg-warning-subtle text-warning">Pending Review</span>';
                        ?>
                        <tr>
                            <td class="fw-bold text-primary">#<?php echo htmlspecialchars($p['ticket_id'] ?? ''); ?></td>
                            <td><?php echo htmlspecialchars(!empty($p['vendor_name']) ? $p['vendor_name'] : 'Vendor'); ?></td>
                            <td class="text-muted"><?php echo htmlspecialchars(!empty($p['problem']) ? $p['problem'] : 'N/A'); ?></td>
                            <td><?php echo $adm_badge; ?></td>
                        </tr>
                        <?php } ?>
                    </tbody>
                </table>
            </div>
        <?php } else { ?>
            <div class="text-center py-4">
                <i class="ri-shield-flash-line fs-32 text-muted mb-1 d-block"></i>
                <p class="text-muted mb-0">No vendor escalations logged by this manager.</p>
            </div>
        <?php } ?>
    </div>

</div>
