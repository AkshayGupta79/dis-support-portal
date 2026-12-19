<?php include('header.php');
require_once __DIR__ . '/../includes/rbac_helper.php';
require_once __DIR__ . '/../includes/activity_helper.php';
core_ensure_schema($con);

$vt_stages = [
    'assigned'                 => '1. Assigned',
    'diagnosed_quoted'         => '2. Diagnosed & Quoted',
    'ok_signal_sent'           => '3. OK Signal Sent',
    'in_repair'                => '4. In Repair',
    'completed_sent_to_office' => '5. Completed (Sent to Office)',
    'received_at_office'       => '6. Received at Office',
];

// CREATE LINKED VENDOR TICKET
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['create_vendor_ticket'])) {
    verify_csrf();
    $vt_tid = trim((string)($_POST['ticket_id'] ?? ''));
    $vt_vid = (int)($_POST['vendor_id'] ?? 0);
    $vt_issue = trim((string)($_POST['issue_summary'] ?? ''));
    $vt_eta = trim((string)($_POST['eta_date'] ?? ''));
    $vt_cost = (float)($_POST['repair_cost'] ?? 0);
    $admin_id = (int)($u_user_id ?? 1);

    if ($vt_tid !== '' && $vt_vid > 0 && $vt_issue !== '') {
        $eta_val = ($vt_eta !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $vt_eta)) ? $vt_eta : null;
        $st = $con->prepare("INSERT INTO `vendor_tickets` (ticket_id, vendor_id, issue_summary, eta_date, repair_cost, status, created_by) VALUES (?, ?, ?, ?, ?, 'assigned', ?)");
        $st->bind_param("sissdi", $vt_tid, $vt_vid, $vt_issue, $eta_val, $vt_cost, $admin_id);
        $st->execute();
        $vtid = (int)$con->insert_id;
        $st->close();
        log_activity($con, 'Admin', $admin_id, 'vendor_ticket_created', 'vendor_tickets', $vtid, null, ['ticket_id' => $vt_tid, 'vendor_id' => $vt_vid]);
    }
    echo "<script>window.location.href='vendor_problem.php?vt_saved=1';</script>";
    exit;
}

// ADVANCE VENDOR TICKET FLOW STAGE
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_vendor_ticket_stage'])) {
    verify_csrf();
    $vtid = (int)($_POST['vt_id'] ?? 0);
    $new_st = (string)($_POST['vt_status'] ?? 'assigned');
    $new_cost = (float)($_POST['vt_cost'] ?? 0);
    $new_eta = trim((string)($_POST['vt_eta'] ?? ''));
    $admin_id = (int)($u_user_id ?? 1);

    if ($vtid > 0 && isset($vt_stages[$new_st])) {
        $eta_val = ($new_eta !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $new_eta)) ? $new_eta : null;
        $st = $con->prepare("UPDATE `vendor_tickets` SET status=?, repair_cost=?, eta_date=? WHERE id=?");
        $st->bind_param("sdsi", $new_st, $new_cost, $eta_val, $vtid);
        $st->execute();
        $st->close();
        log_activity($con, 'Admin', $admin_id, 'vendor_ticket_stage_updated', 'vendor_tickets', $vtid, null, ['status' => $new_st, 'repair_cost' => $new_cost]);
    }
    echo "<script>window.location.href='vendor_problem.php?vt_saved=1';</script>";
    exit;
}

$vendors_list = [];
$vq = mysqli_query($con, "SELECT sno, name, cemail FROM `admin` WHERE sno != 1 AND status = '1' ORDER BY name ASC");
if ($vq) { while ($vr = mysqli_fetch_assoc($vq)) $vendors_list[] = $vr; }

$vendor_tickets = [];
$vtq = mysqli_query($con, "
    SELECT vt.*, a.name AS vendor_name
    FROM `vendor_tickets` vt
    LEFT JOIN `admin` a ON a.sno = vt.vendor_id
    ORDER BY vt.id DESC LIMIT 100
");
if ($vtq) { while ($vtr = mysqli_fetch_assoc($vtq)) $vendor_tickets[] = $vtr; }

// FETCH TICKETS
$cat = mysqli_query($con,"
SELECT tp.*, m.fname, m.lname 
FROM ticket_problem tp
LEFT JOIN manager m ON tp.user_id = m.sno
WHERE tp.admin_status = 1
ORDER BY tp.sno DESC
");

// APPROVE TICKET
if(isset($_GET['approve_id']))
{
    $aid = $_GET['approve_id'];
    $stmt = $con->prepare("UPDATE ticket_problem SET admin_status='1' WHERE sno=?");
    $stmt->bind_param("i", $aid);
    $stmt->execute();
    
    // Get reporter manager, ticket ID, and vendor name
    $stmt = $con->prepare("SELECT user_id, ticket_id, vendor_name FROM ticket_problem WHERE sno=?");
    $stmt->bind_param("i", $aid);
    $stmt->execute();
    $prob = $stmt->get_result()->fetch_assoc();
    $mgr_id = $prob['user_id'];
    $tid = $prob['ticket_id'];
    $v_name = $prob['vendor_name'];
    
    // Get ticket owner (client)
    $stmt = $con->prepare("SELECT user_id FROM ticket WHERE ticket_id=?");
    $stmt->bind_param("s", $tid);
    $stmt->execute();
    $tick = $stmt->get_result()->fetch_assoc();
    $client_id = $tick['user_id'];
    
    // Notify manager
    addNotification($con, 'Manager', $mgr_id, 'Problem Report Approved', "Admin approved problem reported to vendor $v_name on ticket $tid.", "ticket_history.php?ticket_id=" . urlencode($tid));
    // Notify ticket owner (client)
    addNotification($con, 'User', $client_id, 'Ticket Problem Logged', "A vendor concern has been approved and logged on ticket $tid.", "ticket_history.php?ticket_id=" . urlencode($tid));
    
    echo "<script>window.location.href='$url_file_name';</script>";
}

// DELETE (optional)
if(isset($_GET['did']))
{
    $did = $_GET['did'];
    $stmt = $con->prepare("DELETE FROM ticket_problem WHERE sno=?");
    $stmt->bind_param("i", $did);
    $stmt->execute();
    echo "<script>window.location.href='$url_file_name';</script>";
}
?>

<div class="main-content">
<div class="page-content">
<div class="container-fluid">

<div class="row">
<div class="col-12">
<div class="page-title-box">
<h4 class="mb-sm-0">Manage Ticket Problems</h4>
</div>
</div>
</div>

<div class="row">
<div class="col-lg-12">
<div class="card">
<div class="card-body">

<table id="example" class="table table-bordered table-striped">
<thead>
<tr>
<th>S.No</th>
<th>Manager Name</th>
<th>Ticket ID</th>
<th>Problem</th>
<th>Vendor Reply</th>
<th>Vendor Name</th>
<th>Action</th>
</tr>
</thead>

<tbody>
<?php
$i=1;
while($row=mysqli_fetch_array($cat))
{
?>
<tr>

<td><?php echo $i++; ?></td>

<td>
<?php echo $row['fname'].' '.$row['lname']; ?>
</td>

<td><?php echo $row['ticket_id']; ?></td>

<td><?php echo $row['problem']; ?></td>

<td><?php echo $row['vendor_remark']; ?></td>
<td><?php echo $row['vendor_name']; ?></td>

<td>

<?php if($row['admin_status']==0){ ?>
<a href="?approve_id=<?php echo $row['sno']; ?>" 
class="btn btn-sm btn-success"
onclick="return confirm('Approve this ticket?')">
Approve
</a>
<?php } ?>

<a href="?did=<?php echo $row['sno']; ?>" 
class="btn btn-sm btn-danger"
onclick="return confirm('Delete this ticket?')">
Delete
</a>

</td>

</tr>
<?php } ?>
</tbody>

</table>

</div>
</div>
</div>
</div>

<!-- LINKED VENDOR TICKETS & 6-STAGE FLOW TRACKER -->
<div class="row mt-3">
    <div class="col-lg-12">
        <div class="card">
            <div class="card-header d-flex justify-content-between align-items-center">
                <h5 class="mb-0">Linked Vendor Tickets &amp; 6-Stage Flow Tracker</h5>
            </div>
            <div class="card-body">
                <form method="POST" class="row g-2 mb-3 pb-3 border-bottom align-items-end">
                    <?php echo csrf_field(); ?>
                    <div class="col-md-2">
                        <label class="form-label fs-11">Ticket ID</label>
                        <input type="text" name="ticket_id" class="form-control form-control-sm" required placeholder="TKT-...">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label fs-11">Vendor</label>
                        <select name="vendor_id" class="form-select form-select-sm" required>
                            <option value="">-- Select Vendor --</option>
                            <?php foreach ($vendors_list as $vl): ?>
                                <option value="<?php echo (int)$vl['sno']; ?>"><?php echo htmlspecialchars($vl['name'] . ($vl['cemail'] ? ' (' . $vl['cemail'] . ')' : ''), ENT_QUOTES, 'UTF-8'); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label fs-11">Issue Summary</label>
                        <input type="text" name="issue_summary" class="form-control form-control-sm" required placeholder="Repair / part issue">
                    </div>
                    <div class="col-md-2">
                        <label class="form-label fs-11">ETA Date</label>
                        <input type="date" name="eta_date" class="form-control form-control-sm">
                    </div>
                    <div class="col-md-1">
                        <label class="form-label fs-11">Cost (₹)</label>
                        <input type="number" step="0.01" name="repair_cost" class="form-control form-control-sm" value="0">
                    </div>
                    <div class="col-md-1">
                        <button type="submit" name="create_vendor_ticket" class="btn btn-sm btn-primary w-100">Link</button>
                    </div>
                </form>

                <div class="table-responsive">
                    <table class="table table-sm table-bordered align-middle fs-12">
                        <thead class="table-light">
                            <tr>
                                <th>#</th>
                                <th>Ticket ID</th>
                                <th>Vendor</th>
                                <th>Issue Summary</th>
                                <th>Stage / Cost / ETA</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($vendor_tickets)): ?>
                                <tr><td colspan="5" class="text-center text-muted py-3">No linked vendor tickets yet.</td></tr>
                            <?php else: foreach ($vendor_tickets as $vt): ?>
                                <tr>
                                    <td><?php echo (int)$vt['id']; ?></td>
                                    <td><a href="ticket_history.php?ticket_id=<?php echo urlencode($vt['ticket_id']); ?>" class="fw-semibold"><?php echo htmlspecialchars($vt['ticket_id'], ENT_QUOTES, 'UTF-8'); ?></a></td>
                                    <td><?php echo htmlspecialchars($vt['vendor_name'] ?? 'Vendor #' . $vt['vendor_id'], ENT_QUOTES, 'UTF-8'); ?></td>
                                    <td><?php echo htmlspecialchars($vt['issue_summary'], ENT_QUOTES, 'UTF-8'); ?></td>
                                    <td>
                                        <form method="POST" class="d-flex flex-wrap gap-1 align-items-center">
                                            <?php echo csrf_field(); ?>
                                            <input type="hidden" name="vt_id" value="<?php echo (int)$vt['id']; ?>">
                                            <select name="vt_status" class="form-select form-select-sm" style="width:auto;">
                                                <?php foreach ($vt_stages as $sk => $sl): ?>
                                                    <option value="<?php echo $sk; ?>" <?php echo $vt['status'] === $sk ? 'selected' : ''; ?>><?php echo $sl; ?></option>
                                                <?php endforeach; ?>
                                            </select>
                                            <input type="number" step="0.01" name="vt_cost" class="form-control form-control-sm" style="width:85px;" value="<?php echo htmlspecialchars((string)$vt['repair_cost'], ENT_QUOTES, 'UTF-8'); ?>">
                                            <input type="date" name="vt_eta" class="form-control form-control-sm" style="width:130px;" value="<?php echo htmlspecialchars((string)($vt['eta_date'] ?? ''), ENT_QUOTES, 'UTF-8'); ?>">
                                            <button type="submit" name="update_vendor_ticket_stage" class="btn btn-sm btn-success">Update</button>
                                        </form>
                                    </td>
                                </tr>
                            <?php endforeach; endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>

</div>
</div>
</div>

<?php include('footer.php'); ?>