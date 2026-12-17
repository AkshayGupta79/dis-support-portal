<?php include('header.php'); 

$stmt_pending = $con->prepare("SELECT sno FROM `ticket` WHERE user_id=? AND status='0'");
$stmt_pending->bind_param("i", $u_user_id);
$stmt_pending->execute();
$student2 = $stmt_pending->get_result()->num_rows;

$stmt_assigned = $con->prepare("SELECT sno FROM `ticket` WHERE user_id=? AND status='1'");
$stmt_assigned->bind_param("i", $u_user_id);
$stmt_assigned->execute();
$student22 = $stmt_assigned->get_result()->num_rows;

$stmt_completed = $con->prepare("SELECT sno FROM `ticket` WHERE user_id=? AND status='2'");
$stmt_completed->bind_param("i", $u_user_id);
$stmt_completed->execute();
$student222 = $stmt_completed->get_result()->num_rows;

$total_tickets = $student2 + $student22 + $student222;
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
                                Client Dashboard
                            </h4>
                            <p class="text-muted mb-0">Welcome back, <?php echo htmlspecialchars($u_fname . ' ' . $u_lname); ?>. Track your requests and get in touch with our team.</p>
                        </div>
                        <div>
                            <a href="ticket_add.php" class="btn btn-primary" style="border-radius: 8px;">
                                <i class="ri-add-line align-middle me-1"></i> Create New Ticket
                            </a>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Stats Grid -->
            <div class="row">
                <!-- Total Tickets -->
                <div class="col-xl-3 col-md-6 mb-4">
                    <div class="card card-animate h-100" style="background: var(--platform-card-bg); border: 1px solid var(--platform-card-border); box-shadow: var(--platform-card-shadow); border-radius: 12px;">
                        <div class="card-body">
                            <div class="d-flex align-items-center justify-content-between">
                                <div>
                                    <p class="text-uppercase fw-semibold text-muted mb-2 fs-12">Total Requests</p>
                                    <h4 class="mb-0 fs-24 fw-bold text-primary"><?php echo $total_tickets; ?></h4>
                                </div>
                                <div class="avatar-sm">
                                    <span class="avatar-title rounded-circle bg-primary-subtle text-primary fs-20" style="width:40px; height:40px; display:flex; align-items:center; justify-content:center;">
                                        <i class="ri-ticket-2-line"></i>
                                    </span>
                                </div>
                            </div>
                            <div class="mt-3">
                                <span class="text-muted fs-12">Total tickets registered</span>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Pending Tickets -->
                <div class="col-xl-3 col-md-6 mb-4">
                    <div class="card card-animate h-100" style="background: var(--platform-card-bg); border: 1px solid var(--platform-card-border); box-shadow: var(--platform-card-shadow); border-radius: 12px;">
                        <div class="card-body">
                            <div class="d-flex align-items-center justify-content-between">
                                <div>
                                    <p class="text-uppercase fw-semibold text-muted mb-2 fs-12">Pending Allocation</p>
                                    <h4 class="mb-0 fs-24 fw-bold text-danger"><?php echo $student2; ?></h4>
                                </div>
                                <div class="avatar-sm">
                                    <span class="avatar-title rounded-circle bg-danger-subtle text-danger fs-20" style="width:40px; height:40px; display:flex; align-items:center; justify-content:center;">
                                        <i class="ri-time-line"></i>
                                    </span>
                                </div>
                            </div>
                            <div class="mt-3">
                                <span class="text-muted fs-12">Awaiting manager assignment</span>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Assigned/Active Tickets -->
                <div class="col-xl-3 col-md-6 mb-4">
                    <div class="card card-animate h-100" style="background: var(--platform-card-bg); border: 1px solid var(--platform-card-border); box-shadow: var(--platform-card-shadow); border-radius: 12px;">
                        <div class="card-body">
                            <div class="d-flex align-items-center justify-content-between">
                                <div>
                                    <p class="text-uppercase fw-semibold text-muted mb-2 fs-12">Active Tickets</p>
                                    <h4 class="mb-0 fs-24 fw-bold text-warning"><?php echo $student22; ?></h4>
                                </div>
                                <div class="avatar-sm">
                                    <span class="avatar-title rounded-circle bg-warning-subtle text-warning fs-20" style="width:40px; height:40px; display:flex; align-items:center; justify-content:center;">
                                        <i class="ri-user-follow-line"></i>
                                    </span>
                                </div>
                            </div>
                            <div class="mt-3">
                                <span class="text-muted fs-12">Currently being resolved</span>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Completed Tickets -->
                <div class="col-xl-3 col-md-6 mb-4">
                    <div class="card card-animate h-100" style="background: var(--platform-card-bg); border: 1px solid var(--platform-card-border); box-shadow: var(--platform-card-shadow); border-radius: 12px;">
                        <div class="card-body">
                            <div class="d-flex align-items-center justify-content-between">
                                <div>
                                    <p class="text-uppercase fw-semibold text-muted mb-2 fs-12">Resolved Tickets</p>
                                    <h4 class="mb-0 fs-24 fw-bold text-success"><?php echo $student222; ?></h4>
                                </div>
                                <div class="avatar-sm">
                                    <span class="avatar-title rounded-circle bg-success-subtle text-success fs-20" style="width:40px; height:40px; display:flex; align-items:center; justify-content:center;">
                                        <i class="ri-checkbox-circle-line"></i>
                                    </span>
                                </div>
                            </div>
                            <div class="mt-3">
                                <span class="text-muted fs-12">Successfully closed requests</span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Split Layout -->
            <div class="row">
                <!-- Recent Active Tickets -->
                <div class="col-xl-8 mb-4">
                    <div class="card" style="background: var(--platform-card-bg); border: 1px solid var(--platform-card-border); box-shadow: var(--platform-card-shadow); border-radius: 12px;">
                        <div class="card-header align-items-center d-flex border-bottom-0 pb-0 pt-4 px-4" style="background:transparent;">
                            <div class="flex-grow-1">
                                <h5 class="card-title mb-1 fw-bold text-dark">Recent Active Tickets</h5>
                                <p class="text-muted mb-0 fs-13">The latest ticket requests currently under review or allocation.</p>
                            </div>
                            <div>
                                <a href="ticket_request.php" class="btn btn-sm btn-soft-primary">
                                    View All Active <i class="ri-arrow-right-line align-middle ms-1"></i>
                                </a>
                            </div>
                        </div>
                        <div class="card-body p-4">
                            <div class="table-responsive table-card">
                                <table class="table table-borderless table-centered align-middle table-nowrap mb-0">
                                    <thead class="text-muted table-light fs-12">
                                        <tr style="border-bottom: 1px solid var(--platform-table-border);">
                                            <th scope="col">Ticket ID</th>
                                            <th scope="col">Date Created</th>
                                            <th scope="col">Assigned Manager</th>
                                            <th scope="col">Status</th>
                                            <th scope="col" style="width: 120px;">Action</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php
                                        $recent_tickets_q = $con->prepare("
                                            SELECT t.*, m.fname, m.lname, ct.name AS call_type_name
                                            FROM ticket t
                                            LEFT JOIN manager m ON t.assigned_id = m.sno
                                            LEFT JOIN call_type ct ON t.call_type_id = ct.id
                                            WHERE t.user_id = ? AND t.status != '2'
                                            ORDER BY t.sno DESC LIMIT 5
                                        ");
                                        $recent_tickets_q->bind_param("i", $u_user_id);
                                        $recent_tickets_q->execute();
                                        $recent_tickets = $recent_tickets_q->get_result();

                                        if ($recent_tickets->num_rows > 0) {
                                            while($row = $recent_tickets->fetch_assoc()) {
                                                $status = (int)$row['status'];
                                                $ct_id = (int)($row['call_type_id'] ?? 1);
                                                $stage_pct = 18;
                                                $stage_label = 'Logged';
                                                if ($status === 2 || $ct_id === 8) { $stage_pct = 100; $stage_label = 'Completed'; }
                                                elseif ($ct_id === 7 || $ct_id === 5) { $stage_pct = 82; $stage_label = 'In Repair'; }
                                                elseif ($ct_id === 6) { $stage_pct = 66; $stage_label = 'Quotation'; }
                                                elseif (!empty($row['diagnosed_at'])) { $stage_pct = 50; $stage_label = 'Diagnosed'; }
                                                elseif ((int)($row['assigned_id'] ?? 0) > 0) { $stage_pct = 34; $stage_label = 'Assigned'; }

                                                if($status === 0) {
                                                    $status_badge = '<span class="badge bg-danger-subtle text-danger">Pending Assignment</span>';
                                                } else {
                                                    $status_badge = '<span class="badge bg-warning-subtle text-warning">Assigned &amp; Active</span>';
                                                }
                                                $manager_name = !empty($row['fname']) ? htmlspecialchars($row['fname'] . ' ' . $row['lname']) : '<span class="text-muted italic">Unassigned</span>';
                                        ?>
                                        <tr style="border-bottom: 1px solid var(--platform-table-border);">
                                            <td>
                                                <span class="fw-semibold text-primary"><?php echo htmlspecialchars($row['ticket_id']); ?></span>
                                                <div class="progress mt-1" style="height: 5px; width: 130px;" title="Stage: <?php echo htmlspecialchars($stage_label); ?>">
                                                    <div class="progress-bar bg-primary" role="progressbar" style="width: <?php echo $stage_pct; ?>%;"></div>
                                                </div>
                                                <small class="text-muted fs-11">Stage: <?php echo htmlspecialchars($stage_label); ?></small>
                                            </td>
                                            <td>
                                                <span class="text-muted fs-12"><?php echo htmlspecialchars($row['date']); ?></span>
                                            </td>
                                            <td>
                                                <span class="text-dark fw-medium fs-13"><?php echo $manager_name; ?></span>
                                            </td>
                                            <td>
                                                <?php echo $status_badge; ?>
                                            </td>
                                            <td>
                                                <a href="ticket_history.php?ticket_id=<?php echo urlencode($row['ticket_id']); ?>" class="btn btn-sm btn-light">
                                                    Chat <i class="ri-chat-3-line align-middle ms-1"></i>
                                                </a>
                                            </td>
                                        </tr>
                                        <?php
                                            }
                                        } else {
                                        ?>
                                        <tr>
                                            <td colspan="5" class="text-center py-4 text-muted fs-13">
                                                No active tickets found! Create one to get started.
                                            </td>
                                        </tr>
                                        <?php } ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Right Column: AMC Plan & Profile Summary -->
                <div class="col-xl-4 mb-4">
                    <div class="card mb-3" style="background: var(--platform-card-bg); border: 1px solid var(--platform-card-border); box-shadow: var(--platform-card-shadow); border-radius: 12px;">
                        <div class="card-body p-3 d-flex align-items-center justify-content-between">
                            <div>
                                <p class="text-uppercase fw-semibold text-muted mb-1 fs-11">Service / AMC Plan</p>
                                <?php $is_amc_active = !empty($u_amc) && strcasecmp(trim($u_amc), 'Non-AMC') !== 0 && $u_amc !== '0'; ?>
                                <h6 class="mb-0 fw-bold <?php echo $is_amc_active ? 'text-success' : 'text-secondary'; ?>">
                                    <?php echo htmlspecialchars(!empty($u_amc) ? $u_amc : 'Non-AMC (Standard)', ENT_QUOTES, 'UTF-8'); ?>
                                </h6>
                                <small class="text-muted fs-11"><?php echo $is_amc_active ? 'Priority SLA (12h FRT / 24h Res)' : 'Standard SLA (24h FRT / 48h Res)'; ?></small>
                            </div>
                            <span class="badge <?php echo $is_amc_active ? 'bg-success-subtle text-success' : 'bg-light text-muted'; ?> px-3 py-2">
                                <?php echo $is_amc_active ? 'Active AMC' : 'Standard'; ?>
                            </span>
                        </div>
                    </div>

                    <div class="card" style="background: var(--platform-card-bg); border: 1px solid var(--platform-card-border); box-shadow: var(--platform-card-shadow); border-radius: 12px;">
                        <div class="card-header align-items-center d-flex border-bottom-0 pb-0 pt-4 px-4" style="background:transparent;">
                            <h5 class="card-title mb-0 fw-bold text-dark">Profile Summary</h5>
                        </div>
                        <div class="card-body p-4 text-center">
                            <div class="mx-auto mb-3" style="width: 80px; height: 80px;">
                                <?php if (!empty($u_profile_image)) { ?>
                                    <img src="../img/<?php echo htmlspecialchars($u_profile_image); ?>" class="img-fluid rounded-circle img-thumbnail shadow" style="width: 80px; height: 80px; object-fit: cover;">
                                <?php } else { ?>
                                    <div class="avatar-title rounded-circle bg-primary-subtle text-primary fs-24 img-thumbnail" style="width: 80px; height: 80px; display: flex; align-items: center; justify-content: center;">
                                        <?php echo strtoupper(substr($u_fname, 0, 1)); ?>
                                    </div>
                                <?php } ?>
                            </div>
                            <h5 class="fs-16 mb-1 fw-bold text-dark"><?php echo htmlspecialchars($u_fname . ' ' . $u_lname); ?></h5>
                            <p class="text-muted mb-4 fs-13"><?php echo htmlspecialchars($u_company_name ?: 'Client'); ?></p>

                            <div class="table-responsive text-start">
                                <table class="table table-borderless table-sm mb-0 fs-13 text-muted">
                                    <tbody>
                                        <tr>
                                            <td class="fw-semibold text-dark" style="width: 35%;">Email:</td>
                                            <td><?php echo htmlspecialchars($useremail); ?></td>
                                        </tr>
                                        <tr>
                                            <td class="fw-semibold text-dark">Mobile:</td>
                                            <td><?php echo htmlspecialchars($u_mobile ?: 'Not Available'); ?></td>
                                        </tr>
                                        <tr>
                                            <td class="fw-semibold text-dark">Company:</td>
                                            <td><?php echo htmlspecialchars($u_company_name ?: 'Not Available'); ?></td>
                                        </tr>
                                        <tr>
                                            <td class="fw-semibold text-dark">AMC Status:</td>
                                            <td>
                                                <span class="badge bg-<?php echo ($u_amc == 'Active' || $u_amc == '1' || strtolower($u_amc) == 'yes' ? 'success' : 'secondary'); ?>">
                                                    <?php echo htmlspecialchars($u_amc ?: 'Inactive'); ?>
                                                </span>
                                            </td>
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