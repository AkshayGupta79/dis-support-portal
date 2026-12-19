<?php
include('header.php');
require_perm('contactus', 'view');

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_contact_id'])) {
    verify_csrf();
    require_perm('contactus', 'delete');
    $did = (int)$_POST['delete_contact_id'];
    if ($did > 0) {
        $stmt = $con->prepare("DELETE FROM `contact` WHERE sno = ?");
        $stmt->bind_param("i", $did);
        $stmt->execute();
        $stmt->close();
    }
    echo "<script>window.location.href='contactus.php';</script>";
    exit;
}

$cat = mysqli_query($con, "SELECT * FROM `contact` ORDER BY sno DESC");
?>

<div class="main-content">
<div class="page-content">
<div class="container-fluid">

    <h4 class="mb-4 fw-bold">Contact Us Inquiries</h4>

    <div class="card">
        <div class="card-body">
            <table id="example" class="table table-bordered dt-responsive nowrap table-striped align-middle" style="width:100%">
                <thead class="table-light">
                    <tr>
                        <th>S.No</th>
                        <th>Name</th>
                        <th>Email</th>
                        <th>Phone</th>
                        <th>Message</th>
                        <th>Date</th>
                        <?php if (has_perm('contactus', 'delete')) { ?><th>Action</th><?php } ?>
                    </tr>
                </thead>
                <tbody>
                <?php $i = 1; while ($row = mysqli_fetch_assoc($cat)) { ?>
                    <tr>
                        <td><?php echo $i++; ?></td>
                        <td><?php echo htmlspecialchars((string)($row['name'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></td>
                        <td><?php echo htmlspecialchars((string)($row['email'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></td>
                        <td><?php echo htmlspecialchars((string)($row['phone'] ?? ($row['mobile'] ?? '')), ENT_QUOTES, 'UTF-8'); ?></td>
                        <td><?php echo htmlspecialchars((string)($row['message'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></td>
                        <td><?php echo htmlspecialchars((string)($row['date'] ?? ''), ENT_QUOTES, 'UTF-8'); ?></td>
                        <?php if (has_perm('contactus', 'delete')) { ?>
                        <td>
                            <form method="POST" class="d-inline" onsubmit="return confirm('Delete this inquiry?');">
                                <?php echo csrf_field(); ?>
                                <input type="hidden" name="delete_contact_id" value="<?php echo (int)$row['sno']; ?>">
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
