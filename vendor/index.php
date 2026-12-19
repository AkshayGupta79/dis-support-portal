<?php include('header.php'); 

$stmt2 = $con->prepare("SELECT sno FROM `ticket_problem` WHERE vendor_id=?");
$stmt2->bind_param("i", $u_user_id);
$stmt2->execute();
$stu21 = $stmt2->get_result();
$student21 = $stu21->num_rows;

// Pending Problem Requests (needs attention)
$stmt_pending = $con->prepare("SELECT sno FROM `ticket_problem` WHERE vendor_id=? AND vendor_status=0");
$stmt_pending->bind_param("i", $u_user_id);
$stmt_pending->execute();
$pending_problems = $stmt_pending->get_result()->num_rows;

// Replied Problem Requests
$stmt_replied = $con->prepare("SELECT sno FROM `ticket_problem` WHERE vendor_id=? AND vendor_status=1");
$stmt_replied->bind_param("i", $u_user_id);
$stmt_replied->execute();
$replied_problems = $stmt_replied->get_result()->num_rows;

require_once __DIR__ . '/../includes/core_schema_helper.php';
core_ensure_schema($con);
$vt_ok_count = 0;
$vt_st = @$con->prepare("SELECT COUNT(*) AS cnt FROM `vendor_tickets` WHERE vendor_id = ? AND status IN ('assigned','ok_signal_sent','in_repair')");
if ($vt_st) {
    $vt_st->bind_param("i", $u_user_id);
    $vt_st->execute();
    $vt_ok_count = (int)($vt_st->get_result()->fetch_assoc()['cnt'] ?? 0);
    $vt_st->close();
}
?>

<div class="main-content">
    <div class="page-content">
        <div class="container-fluid">

            <!-- Welcome Header -->
            <div class="row mb-4">
                <div class="col-12">
                    <div class="d-flex align-items-center justify-content-between flex-wrap gap-3">
                        <div>
                            <h4 class="mb-1 text-dark" style="font-weight: 700; background: linear-gradient(135deg, var(--vz-primary), var(--vz-secondary)); -webkit-background-clip: text; -webkit-text-fill-color: transparent;">
                                Vendor Dashboard
                            </h4>
                            <p class="text-muted mb-0">Welcome back, <?php echo htmlspecialchars($u_name); ?>. Here is your partner portal overview.</p>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Stats Grid -->
            <div class="row">
                <!-- Needs Attention (Pending Problem Requests) -->
                <div class="col-xl-6 col-md-6 mb-4">
                    <div class="card card-animate h-100" style="background: var(--platform-card-bg); border: 1px solid var(--platform-card-border); box-shadow: var(--platform-card-shadow); border-radius: 12px;">
                        <div class="card-body">
                            <div class="d-flex align-items-center justify-content-between">
                                <div>
                                    <p class="text-uppercase fw-semibold text-muted mb-2 fs-12">Needs Attention</p>
                                    <h4 class="mb-0 fs-24 fw-bold text-danger"><?php echo $pending_problems; ?></h4>
                                </div>
                                <div class="avatar-sm">
                                    <span class="avatar-title rounded-circle bg-danger-subtle text-danger fs-20" style="width:40px; height:40px; display:flex; align-items:center; justify-content:center;">
                                        <i class="ri-error-warning-line"></i>
                                    </span>
                                </div>
                            </div>
                            <div class="mt-3">
                                <span class="text-muted fs-12">Pending reply requests</span>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Total Problem Requests -->
                <div class="col-xl-6 col-md-6 mb-4">
                    <div class="card card-animate h-100" style="background: var(--platform-card-bg); border: 1px solid var(--platform-card-border); box-shadow: var(--platform-card-shadow); border-radius: 12px;">
                        <div class="card-body">
                            <div class="d-flex align-items-center justify-content-between">
                                <div>
                                    <p class="text-uppercase fw-semibold text-muted mb-2 fs-12">Total Problems</p>
                                    <h4 class="mb-0 fs-24 fw-bold text-warning"><?php echo $student21; ?></h4>
                                </div>
                                <div class="avatar-sm">
                                    <span class="avatar-title rounded-circle bg-warning-subtle text-warning fs-20" style="width:40px; height:40px; display:flex; align-items:center; justify-content:center;">
                                        <i class="ri-alert-line"></i>
                                    </span>
                                </div>
                            </div>
                            <div class="mt-3">
                                <span class="text-muted fs-12">Total reported problems</span>
                            </div>
                        </div>
                    </div>
                </div>


            </div>

            <!-- Split Layout -->
            <div class="row">
                <!-- Recent Problem Requests -->
                <div class="col-xl-8 mb-4">
                    <div class="card" style="background: var(--platform-card-bg); border: 1px solid var(--platform-card-border); box-shadow: var(--platform-card-shadow); border-radius: 12px;">
                        <div class="card-header align-items-center d-flex border-bottom-0 pb-0 pt-4 px-4" style="background:transparent;">
                            <div class="flex-grow-1">
                                <h5 class="card-title mb-1 fw-bold text-dark">Recent Pending Problem Requests</h5>
                                <p class="text-muted mb-0 fs-13">The latest problems reported that require your review and action.</p>
                            </div>
                            <div>
                                <a href="order_request.php" class="btn btn-sm btn-soft-primary">
                                    View All <i class="ri-arrow-right-line align-middle ms-1"></i>
                                </a>
                            </div>
                        </div>
                        <div class="card-body p-4">
                            <div class="table-responsive table-card">
                                <table class="table table-borderless table-centered align-middle table-nowrap mb-0">
                                    <thead class="text-muted table-light fs-12">
                                        <tr style="border-bottom: 1px solid var(--platform-table-border);">
                                            <th scope="col">Ticket ID</th>
                                            <th scope="col">Problem</th>
                                            <th scope="col">Date Reported</th>
                                            <th scope="col">Status</th>
                                            <th scope="col" style="width: 120px;">Action</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php
                                        $recent_problems_q = $con->prepare("
                                            SELECT * 
                                            FROM ticket_problem 
                                            WHERE vendor_id = ? AND vendor_status = 0
                                            ORDER BY sno DESC LIMIT 5
                                        ");
                                        $recent_problems_q->bind_param("i", $u_user_id);
                                        $recent_problems_q->execute();
                                        $recent_problems = $recent_problems_q->get_result();

                                        if ($recent_problems->num_rows > 0) {
                                            while($row = $recent_problems->fetch_assoc()) {
                                        ?>
                                        <tr style="border-bottom: 1px solid var(--platform-table-border);">
                                            <td>
                                                <span class="fw-semibold text-primary"><?php echo htmlspecialchars($row['ticket_id']); ?></span>
                                            </td>
                                            <td>
                                                <div class="text-truncate" style="max-width: 250px;" title="<?php echo htmlspecialchars($row['problem']); ?>">
                                                    <?php echo htmlspecialchars($row['problem']); ?>
                                                </div>
                                            </td>
                                            <td>
                                                <span class="text-muted fs-12"><?php echo htmlspecialchars($row['date_time']); ?></span>
                                            </td>
                                            <td>
                                                <span class="badge bg-warning-subtle text-warning">Pending Reply</span>
                                            </td>
                                            <td>
                                                <a href="order_request.php" class="btn btn-sm btn-light">
                                                    Action <i class="ri-external-link-line align-middle ms-1"></i>
                                                </a>
                                            </td>
                                        </tr>
                                        <?php
                                            }
                                        } else {
                                        ?>
                                        <tr>
                                            <td colspan="5" class="text-center py-4 text-muted fs-13">
                                                No pending problem requests found! All caught up.
                                            </td>
                                        </tr>
                                        <?php } ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Right Column: Profile Summary -->
                <div class="col-xl-4 mb-4">
                    <div class="card h-100" style="background: var(--platform-card-bg); border: 1px solid var(--platform-card-border); box-shadow: var(--platform-card-shadow); border-radius: 12px;">
                        <div class="card-header align-items-center d-flex border-bottom-0 pb-0 pt-4 px-4" style="background:transparent;">
                            <h5 class="card-title mb-0 fw-bold text-dark">Profile Summary</h5>
                        </div>
                        <div class="card-body p-4 text-center">
                            <div class="mx-auto mb-3" style="width: 80px; height: 80px;">
                                <?php if (!empty($u_profile_image)) { ?>
                                    <img src="../img/<?php echo htmlspecialchars($u_profile_image); ?>" class="img-fluid rounded-circle img-thumbnail shadow" style="width: 80px; height: 80px; object-fit: cover;">
                                <?php } else { ?>
                                    <div class="avatar-title rounded-circle bg-primary-subtle text-primary fs-24 img-thumbnail" style="width: 80px; height: 80px; display: flex; align-items: center; justify-content: center;">
                                        <?php echo strtoupper(substr($u_name, 0, 1)); ?>
                                    </div>
                                <?php } ?>
                            </div>
                            <h5 class="fs-16 mb-1 fw-bold text-dark"><?php echo htmlspecialchars($u_name); ?></h5>
                            <p class="text-muted mb-4 fs-13">Vendor Partner</p>

                            <div class="table-responsive text-start">
                                <table class="table table-borderless table-sm mb-0 fs-13 text-muted">
                                    <tbody>
                                        <tr>
                                            <td class="fw-semibold text-dark" style="width: 30%;">Email:</td>
                                            <td><?php echo htmlspecialchars($u_cemail ?: $_SESSION['Venits_ecom_b']); ?></td>
                                        </tr>
                                        <tr>
                                            <td class="fw-semibold text-dark">Mobile:</td>
                                            <td><?php echo htmlspecialchars($u_mobile ?: 'Not Available'); ?></td>
                                        </tr>
                                        <tr>
                                            <td class="fw-semibold text-dark">Address:</td>
                                            <td><?php echo htmlspecialchars($u_address ?: 'Not Available'); ?></td>
                                        </tr>
                                    </tbody>
                                </table>
                            </div>

                            <div class="mt-4 pt-2">
                                <a href="profile.php" class="btn btn-primary btn-sm w-100">
                                    <i class="ri-user-settings-line align-middle me-1"></i> Edit Profile
                                </a>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

        </div>
        <!-- container-fluid -->
    </div>
    <!-- End Page-content -->

    <?php include('footer.php'); ?>
</div>