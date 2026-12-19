<?php
include('header.php');
require_perm('vendor_problems', 'view');

// Approve Level 1 Quotation (POST + CSRF)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['approve_id'])) {
    verify_csrf();
    require_perm('vendor_problems', 'edit');
    $aid = (int)$_POST['approve_id'];

    $p_stmt = $con->prepare("SELECT user_id, ticket_id, vendor_name, total_amount FROM ticket_problem WHERE sno = ? LIMIT 1");
    $p_stmt->bind_param("i", $aid);
    $p_stmt->execute();
    $prob = $p_stmt->get_result()->fetch_assoc();
    $p_stmt->close();

    if ($prob) {
        $tid = (string)$prob['ticket_id'];
        $total_amt = (float)($prob['total_amount'] ?? 0);

        $u_stmt = $con->prepare("UPDATE ticket_problem SET admin_status = '1', level1_manager_approval = '1' WHERE sno = ?");
        $u_stmt->bind_param("i", $aid);
        $u_stmt->execute();
        $u_stmt->close();

        if ($total_amt > 0) {
            $t_stmt = $con->prepare("UPDATE ticket SET call_type_id = 6 WHERE ticket_id = ?");
            $t_stmt->bind_param("s", $tid);
            $t_stmt->execute();
            $t_stmt->close();
            $log_msg = "Level 1 Audit Approved: Hardware repair quotation of ₹" . number_format($total_amt, 2) . " approved by Manager ($u_name). Sent to customer for authorization.";
        } else {
            $log_msg = "Vendor remark/report approved by Manager ($u_name).";
        }

        $h_stmt = $con->prepare("INSERT INTO ticket_history (user_type, user_id, ticket_id, message, date_time) VALUES ('Manager', ?, ?, ?, NOW())");
        $h_stmt->bind_param("iss", $u_user_id, $tid, $log_msg);
        $h_stmt->execute();
        $h_stmt->close();
    }
    echo "<script>window.location.href='vendor_problem_request.php';</script>";
    exit;
}

// Delete Problem Request
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_problem_id'])) {
    verify_csrf();
    require_perm('vendor_problems', 'delete');
    $did = (int)$_POST['delete_problem_id'];
    if ($did > 0) {
        $d_stmt = $con->prepare("DELETE FROM ticket_problem WHERE sno = ?");
        $d_stmt->bind_param("i", $did);
        $d_stmt->execute();
        $d_stmt->close();
    }
    echo "<script>window.location.href='vendor_problem_request.php';</script>";
    exit;
}

$cat = mysqli_query($con, "
    SELECT tp.*, m.fname, m.lname
    FROM ticket_problem tp
    LEFT JOIN manager m ON tp.user_id = m.sno
    WHERE tp.admin_status = 0 AND tp.vendor_status = 1
    ORDER BY tp.sno DESC
");
?>

<div class="main-content">
<div class="page-content">
<div class="container-fluid">

    <div class="d-flex align-items-center justify-content-between mb-4">
        <h4 class="mb-0 fw-bold">Vendor Problem Requests (Pending Approval)</h4>
        <a href="vendor_problem.php" class="btn btn-outline-primary btn-sm">View Approved History</a>
    </div>

    <div class="card">
        <div class="card-body">
            <table id="example" class="table table-bordered dt-responsive nowrap table-striped align-middle" style="width:100%">
                <thead class="table-light">
                    <tr>
                        <th>S.No</th>
                        <th>Ticket ID</th>
                        <th>Manager</th>
                        <th>Vendor</th>
                        <th>Problem / Remark</th>
                        <th>Amount</th>
                        <th>Date</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                <?php $i = 1; while ($row = mysqli_fetch_assoc($cat)) { ?>
                    <tr>
                        <td><?php echo $i++; ?></td>
                        <td><a href="ticket_history.php?ticket_id=<?php echo urlencode((string)$row['ticket_id']); ?>" class="fw-bold"><?php echo htmlspecialchars((string)$row['ticket_id'], ENT_QUOTES, 'UTF-8'); ?></a></td>
                        <td><?php echo htmlspecialchars(trim(($row['fname'] ?? '') . ' ' . ($row['lname'] ?? '')), ENT_QUOTES, 'UTF-8'); ?></td>
                        <td><?php echo htmlspecialchars((string)($row['vendor_name'] ?? '-'), ENT_QUOTES, 'UTF-8'); ?></td>
                        <td><?php echo htmlspecialchars((string)($row['problem'] ?? $row['remark'] ?? '-'), ENT_QUOTES, 'UTF-8'); ?></td>
                        <td>₹<?php echo number_format((float)($row['total_amount'] ?? 0), 2); ?></td>
                        <td><?php echo htmlspecialchars((string)($row['date_time'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></td>
                        <td>
                            <?php if (has_perm('vendor_problems', 'edit')) { ?>
                                <form method="POST" class="d-inline" onsubmit="return confirm('Approve this vendor quotation/report?');">
                                    <?php echo csrf_field(); ?>
                                    <input type="hidden" name="approve_id" value="<?php echo (int)$row['sno']; ?>">
                                    <button type="submit" class="btn btn-sm btn-success">Approve</button>
                                </form>
                            <?php } ?>
                            <?php if (has_perm('vendor_problems', 'delete')) { ?>
                                <form method="POST" class="d-inline" onsubmit="return confirm('Delete this request?');">
                                    <?php echo csrf_field(); ?>
                                    <input type="hidden" name="delete_problem_id" value="<?php echo (int)$row['sno']; ?>">
                                    <button type="submit" class="btn btn-sm btn-danger">Delete</button>
                                </form>
                            <?php } ?>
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

<?php include('footer.php'); ?>
