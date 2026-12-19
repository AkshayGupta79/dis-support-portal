<?php
include('header.php');
require_perm('vendor_problems', 'view');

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
    echo "<script>window.location.href='vendor_problem.php';</script>";
    exit;
}

$cat = mysqli_query($con, "
    SELECT tp.*, m.fname, m.lname
    FROM ticket_problem tp
    LEFT JOIN manager m ON tp.user_id = m.sno
    WHERE tp.admin_status = 1
    ORDER BY tp.sno DESC
");
?>

<div class="main-content">
<div class="page-content">
<div class="container-fluid">

    <div class="d-flex align-items-center justify-content-between mb-4">
        <h4 class="mb-0 fw-bold">Vendor Problem History (Approved)</h4>
        <a href="vendor_problem_request.php" class="btn btn-outline-primary btn-sm">Pending Requests</a>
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
                        <?php if (has_perm('vendor_problems', 'delete')) { ?><th>Action</th><?php } ?>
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
                        <?php if (has_perm('vendor_problems', 'delete')) { ?>
                        <td>
                            <form method="POST" class="d-inline" onsubmit="return confirm('Delete this record?');">
                                <?php echo csrf_field(); ?>
                                <input type="hidden" name="delete_problem_id" value="<?php echo (int)$row['sno']; ?>">
                                <button type="submit" class="btn btn-sm btn-danger">Delete</button>
                            </form>
                        </td>
                        <?php } ?>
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
