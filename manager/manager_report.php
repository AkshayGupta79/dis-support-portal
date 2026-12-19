<?php
include('header.php');
require_perm('reports', 'view');

$preset = isset($_GET['preset']) ? trim((string)$_GET['preset']) : 'all';
$ticket_date_where = "1=1";
if ($preset === 'today') {
    $ticket_date_where = "DATE(t.date) = CURDATE()";
} elseif ($preset === 'week') {
    $ticket_date_where = "YEARWEEK(DATE(t.date), 1) = YEARWEEK(CURDATE(), 1)";
} elseif ($preset === 'month') {
    $ticket_date_where = "MONTH(DATE(t.date)) = MONTH(CURDATE()) AND YEAR(DATE(t.date)) = YEAR(CURDATE())";
}

$rep_q = mysqli_query($con, "
    SELECT m.sno, m.fname, m.lname, m.email, m.mobile,
           COUNT(t.sno) AS total_tickets,
           SUM(CASE WHEN t.status = '2' THEN 1 ELSE 0 END) AS resolved_tickets,
           SUM(CASE WHEN t.status != '2' THEN 1 ELSE 0 END) AS active_tickets
    FROM `manager` m
    LEFT JOIN `ticket` t ON t.assigned_id = m.sno AND $ticket_date_where
    WHERE m.status = '1'
    GROUP BY m.sno
    ORDER BY total_tickets DESC, m.fname ASC
");
?>

<div class="main-content">
<div class="page-content">
<div class="container-fluid">

    <div class="d-flex align-items-center justify-content-between flex-wrap gap-2 mb-4">
        <h4 class="mb-0 fw-bold">Manager Performance Reports</h4>
        <div class="btn-group">
            <a href="manager_report.php?preset=all" class="btn btn-sm <?php echo $preset === 'all' ? 'btn-primary' : 'btn-outline-primary'; ?>">All Time</a>
            <a href="manager_report.php?preset=today" class="btn btn-sm <?php echo $preset === 'today' ? 'btn-primary' : 'btn-outline-primary'; ?>">Today</a>
            <a href="manager_report.php?preset=week" class="btn btn-sm <?php echo $preset === 'week' ? 'btn-primary' : 'btn-outline-primary'; ?>">This Week</a>
            <a href="manager_report.php?preset=month" class="btn btn-sm <?php echo $preset === 'month' ? 'btn-primary' : 'btn-outline-primary'; ?>">This Month</a>
        </div>
    </div>

    <div class="card">
        <div class="card-body">
            <table id="example" class="table table-bordered dt-responsive nowrap table-striped align-middle" style="width:100%">
                <thead class="table-light">
                    <tr>
                        <th>S.No</th>
                        <th>Manager</th>
                        <th>Email / Mobile</th>
                        <th class="text-center">Total Assigned</th>
                        <th class="text-center">Active</th>
                        <th class="text-center">Resolved</th>
                        <th class="text-center">Activity</th>
                    </tr>
                </thead>
                <tbody>
                <?php $i = 1; while ($r = mysqli_fetch_assoc($rep_q)) { ?>
                    <tr>
                        <td><?php echo $i++; ?></td>
                        <td><strong><?php echo htmlspecialchars($r['fname'] . ' ' . $r['lname'], ENT_QUOTES, 'UTF-8'); ?></strong></td>
                        <td><?php echo htmlspecialchars($r['email'], ENT_QUOTES, 'UTF-8'); ?> <small class="text-muted">(<?php echo htmlspecialchars($r['mobile'], ENT_QUOTES, 'UTF-8'); ?>)</small></td>
                        <td class="text-center"><span class="badge bg-primary"><?php echo (int)$r['total_tickets']; ?></span></td>
                        <td class="text-center"><span class="badge bg-warning text-dark"><?php echo (int)$r['active_tickets']; ?></span></td>
                        <td class="text-center"><span class="badge bg-success"><?php echo (int)$r['resolved_tickets']; ?></span></td>
                        <td class="text-center">
                            <button type="button" class="btn btn-sm btn-soft-info" onclick="viewManagerActivity(<?php echo (int)$r['sno']; ?>)">View Activity</button>
                        </td>
                    </tr>
                <?php } ?>
                </tbody>
            </table>
        </div>
    </div>

</div>
</div>
</div>

<div class="modal fade" id="activityModal" tabindex="-1">
    <div class="modal-dialog modal-lg modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Manager Activity</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body" id="activityModalBody">Loading...</div>
        </div>
    </div>
</div>

<script>
function viewManagerActivity(mid) {
    var body = document.getElementById('activityModalBody');
    body.innerHTML = 'Loading...';
    new bootstrap.Modal(document.getElementById('activityModal')).show();
    fetch('get_manager_activity_ajax.php?manager_id=' + encodeURIComponent(mid))
        .then(function(r) { return r.text(); })
        .then(function(html) { body.innerHTML = html; })
        .catch(function() { body.innerHTML = '<div class="alert alert-danger mb-0">Failed to load activity.</div>'; });
}
</script>

<?php include('footer.php'); ?>
