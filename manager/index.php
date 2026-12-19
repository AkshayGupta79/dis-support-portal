<?php include('header.php'); 

// Fetch stats using prepared statements
$stmt_p = $con->prepare("SELECT sno FROM ticket WHERE status='0'");
$stmt_p->execute();
$total_pending = $stmt_p->get_result()->num_rows;

$stmt_act = $con->prepare("SELECT sno FROM ticket WHERE status!='2'");
$stmt_act->execute();
$total_active = $stmt_act->get_result()->num_rows;

$stmt_c = $con->prepare("SELECT sno FROM ticket WHERE status='2'");
$stmt_c->execute();
$total_closed = $stmt_c->get_result()->num_rows;

$stmt_ma = $con->prepare("SELECT sno FROM ticket WHERE assigned_id=? AND status='1'");
$stmt_ma->bind_param("i", $u_user_id);
$stmt_ma->execute();
$my_active = $stmt_ma->get_result()->num_rows;

$stmt_mc = $con->prepare("SELECT sno FROM ticket WHERE assigned_id=? AND status='2'");
$stmt_mc->bind_param("i", $u_user_id);
$stmt_mc->execute();
$my_closed = $stmt_mc->get_result()->num_rows;

// Calculate Weekly Performance Index (Sunday to Saturday of current week)
$days_data = [];
$weekly_created = 0;
$weekly_resolved = 0;

$today_dayofweek = date('w'); // 0 (Sunday) to 6 (Saturday)
$sunday_time = strtotime("-$today_dayofweek days");

for ($i = 0; $i < 7; $i++) {
    $day_time = strtotime("+$i days", $sunday_time);
    $day_date = date('Y-m-d', $day_time);
    $day_name = date('D', $day_time);
    
    // query created count
    $q_created = mysqli_query($con, "SELECT COUNT(*) AS cnt FROM ticket WHERE date LIKE '$day_date%'");
    $created_cnt = mysqli_fetch_assoc($q_created)['cnt'];
    
    // query resolved count
    $q_resolved = mysqli_query($con, "SELECT COUNT(*) AS cnt FROM ticket WHERE status='2' AND date LIKE '$day_date%'");
    $resolved_cnt = mysqli_fetch_assoc($q_resolved)['cnt'];
    
    $days_data[] = [
        'name' => $day_name,
        'created' => (int)$created_cnt,
        'resolved' => (int)$resolved_cnt
    ];
    
    $weekly_created += $created_cnt;
    $weekly_resolved += $resolved_cnt;
}

$weekly_resolution_rate = $weekly_created > 0 ? round(($weekly_resolved / $weekly_created) * 100) : 100;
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
                                Manager Dashboard
                            </h4>
                            <p class="text-muted mb-0">Welcome back, <?php echo htmlspecialchars($u_fname . ' ' . $u_lname); ?>. Here is your ticketing platform overview.</p>
                        </div>
                        <div class="d-flex align-items-center gap-2">
                            <button class="btn btn-sm btn-outline-primary" type="button" data-bs-toggle="collapse" data-bs-target="#qrToggle">
                                <i class="ri-qr-code-line align-middle me-1"></i> Toggle Payment QR
                            </button>
                        </div>
                    </div>
                    
                    <div class="collapse mt-3" id="qrToggle">
                        <div class="card" style="max-width: 320px; border-radius: 12px; overflow: hidden; border: 1px solid var(--platform-card-border); background: var(--platform-card-bg);">
                            <div class="card-header bg-light py-2 px-3">
                                <span class="fw-semibold text-dark fs-13">System Payment QR</span>
                            </div>
                            <div class="card-body text-center p-3">
                                <img src="../img/<?php echo $a_payment_qr; ?>" style="max-height: 240px; width: auto;" class="img-fluid rounded shadow-sm">
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Stats Grid -->
            <div class="row">
                <!-- My Active Tickets -->
                <div class="col-xl-3 col-md-6 mb-4">
                    <a href="ticket_request.php?type=my" class="text-decoration-none d-block h-100">
                        <div class="card card-animate h-100" style="background: var(--platform-card-bg); border: 1px solid var(--platform-card-border); box-shadow: var(--platform-card-shadow); border-radius: 12px; cursor: pointer;">
                            <div class="card-body">
                                <div class="d-flex align-items-center justify-content-between">
                                    <div>
                                        <p class="text-uppercase fw-semibold text-muted mb-2 fs-12">My Active Workload</p>
                                        <h4 class="mb-0 fs-24 fw-bold text-primary"><?php echo $my_active; ?></h4>
                                    </div>
                                    <div class="avatar-sm">
                                        <span class="avatar-title rounded-circle bg-primary-subtle text-primary fs-20" style="width:40px; height:40px; display:flex; align-items:center; justify-content:center;">
                                            <i class="ri-user-star-line"></i>
                                        </span>
                                    </div>
                                </div>
                                <div class="mt-3">
                                    <span class="text-muted fs-12">Tickets assigned to me</span>
                                </div>
                            </div>
                        </div>
                    </a>
                </div>

                <!-- Unassigned/Pending -->
                <div class="col-xl-3 col-md-6 mb-4">
                    <a href="ticket_request.php?type=unassigned" class="text-decoration-none d-block h-100">
                        <div class="card card-animate h-100" style="background: var(--platform-card-bg); border: 1px solid var(--platform-card-border); box-shadow: var(--platform-card-shadow); border-radius: 12px; cursor: pointer;">
                            <div class="card-body">
                                <div class="d-flex align-items-center justify-content-between">
                                    <div>
                                        <p class="text-uppercase fw-semibold text-muted mb-2 fs-12">Needs Attention</p>
                                        <h4 class="mb-0 fs-24 fw-bold text-danger"><?php echo $total_pending; ?></h4>
                                    </div>
                                    <div class="avatar-sm">
                                        <span class="avatar-title rounded-circle bg-danger-subtle text-danger fs-20" style="width:40px; height:40px; display:flex; align-items:center; justify-content:center;">
                                            <i class="ri-error-warning-line"></i>
                                        </span>
                                    </div>
                                </div>
                                <div class="mt-3">
                                    <span class="badge bg-danger-subtle text-danger fs-11">Unassigned</span>
                                </div>
                            </div>
                        </div>
                    </a>
                </div>

                <!-- System Active -->
                <div class="col-xl-3 col-md-6 mb-4">
                    <a href="ticket_request.php?type=all" class="text-decoration-none d-block h-100">
                        <div class="card card-animate h-100" style="background: var(--platform-card-bg); border: 1px solid var(--platform-card-border); box-shadow: var(--platform-card-shadow); border-radius: 12px; cursor: pointer;">
                            <div class="card-body">
                                <div class="d-flex align-items-center justify-content-between">
                                    <div>
                                        <p class="text-uppercase fw-semibold text-muted mb-2 fs-12">System Active</p>
                                        <h4 class="mb-0 fs-24 fw-bold text-info"><?php echo $total_active; ?></h4>
                                    </div>
                                    <div class="avatar-sm">
                                        <span class="avatar-title rounded-circle bg-info-subtle text-info fs-20" style="width:40px; height:40px; display:flex; align-items:center; justify-content:center;">
                                            <i class="ri-ticket-line"></i>
                                        </span>
                                    </div>
                                </div>
                                <div class="mt-3">
                                    <span class="text-muted fs-12">Under review / handling</span>
                                </div>
                            </div>
                        </div>
                    </a>
                </div>

                <!-- Total Closed -->
                <div class="col-xl-3 col-md-6 mb-4">
                    <a href="ticket.php?type=all" class="text-decoration-none d-block h-100">
                        <div class="card card-animate h-100" style="background: var(--platform-card-bg); border: 1px solid var(--platform-card-border); box-shadow: var(--platform-card-shadow); border-radius: 12px; cursor: pointer;">
                            <div class="card-body">
                                <div class="d-flex align-items-center justify-content-between">
                                    <div>
                                        <p class="text-uppercase fw-semibold text-muted mb-2 fs-12">Resolved Tickets</p>
                                        <h4 class="mb-0 fs-24 fw-bold text-success"><?php echo $total_closed; ?></h4>
                                    </div>
                                    <div class="avatar-sm">
                                        <span class="avatar-title rounded-circle bg-success-subtle text-success fs-20" style="width:40px; height:40px; display:flex; align-items:center; justify-content:center;">
                                            <i class="ri-checkbox-circle-line"></i>
                                        </span>
                                    </div>
                                </div>
                                <div class="mt-3">
                                    <span class="text-muted fs-12">Completed issues</span>
                                </div>
                            </div>
                        </div>
                    </a>
                </div>
            </div>

            <!-- My Performance & Rewards Banner -->
            <?php
            $my_pts = 0;
            $my_csat = 'N/A';
            $pts_st = @$con->prepare("SELECT COALESCE(SUM(points), 0) AS pts FROM `manager_rewards_log` WHERE manager_id = ?");
            if ($pts_st) {
                $pts_st->bind_param("i", $u_user_id);
                $pts_st->execute();
                $my_pts = (int)($pts_st->get_result()->fetch_assoc()['pts'] ?? 0);
                $pts_st->close();
            }
            $csat_st = @$con->prepare("SELECT AVG(csat_rating) AS avg_c FROM `ticket` WHERE (assigned_id = ? OR engineer_id = ?) AND csat_rating > 0");
            if ($csat_st) {
                $csat_st->bind_param("ii", $u_user_id, $u_user_id);
                $csat_st->execute();
                $c_row = $csat_st->get_result()->fetch_assoc();
                if (!empty($c_row['avg_c'])) $my_csat = round((float)$c_row['avg_c'], 2) . ' / 5';
                $csat_st->close();
            }
            ?>
            <div class="card mb-4 border-warning border-opacity-25">
                <div class="card-body py-2 px-4 d-flex flex-wrap justify-content-between align-items-center gap-2">
                    <div class="d-flex align-items-center gap-3">
                        <span class="avatar-title rounded-circle bg-warning-subtle text-warning fs-20" style="width:38px;height:38px;display:inline-flex;align-items:center;justify-content:center;"><i class="ri-award-line"></i></span>
                        <div>
                            <div class="fw-bold fs-14">My Performance &amp; Rewards</div>
                            <div class="text-muted fs-12">Earned Points: <strong class="text-warning"><?php echo $my_pts; ?></strong> | CSAT Avg: <strong class="text-success"><?php echo $my_csat; ?></strong></div>
                        </div>
                    </div>
                    <a href="rewards.php" class="btn btn-sm btn-warning">View Full Scorecard</a>
                </div>
            </div>

            <!-- Dashboard Split Layout -->
            <div class="row">
                <!-- Recent Tickets -->
                <div class="col-xl-8 mb-4">
                    <div class="card" style="background: var(--platform-card-bg); border: 1px solid var(--platform-card-border); box-shadow: var(--platform-card-shadow); border-radius: 12px;">
                        <div class="card-header align-items-center d-flex border-bottom-0 pb-0 pt-4 px-4" style="background:transparent;">
                            <div class="flex-grow-1">
                                <h5 class="card-title mb-1 fw-bold text-dark">Recent Active Tickets</h5>
                                <p class="text-muted mb-0 fs-13">The latest support tickets registered in the system.</p>
                            </div>
                            <div>
                                <a href="ticket_request.php" class="btn btn-sm btn-soft-primary">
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
                                            <th scope="col">Client</th>
                                            <th scope="col">Assigned Manager</th>
                                            <th scope="col">Date</th>
                                            <th scope="col">Status</th>
                                            <th scope="col" style="width: 120px;">Action</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php
                                         $recent_q = $con->prepare("
                                             SELECT t.*, u.fname AS u_fname, u.lname AS u_lname, m.fname AS m_fname, m.lname AS m_lname
                                             FROM ticket t
                                             LEFT JOIN user u ON t.user_id = u.sno
                                             LEFT JOIN manager m ON t.assigned_id = m.sno
                                             WHERE t.status != '2'
                                             ORDER BY t.sno DESC LIMIT 5
                                         ");
                                         $recent_q->execute();
                                         $recent_res = $recent_q->get_result();
                                         if ($recent_res->num_rows > 0) {
                                             while($row = $recent_res->fetch_assoc()) {
                                                $assigned_id = $row['assigned_id'];
                                                $status = $row['status'];
                                                $client_name = trim($row['u_fname'] . ' ' . $row['u_lname']);
                                                if(empty($client_name)) $client_name = "Client";
                                                
                                                $manager_name = trim($row['m_fname'] . ' ' . $row['m_lname']);
                                                if(empty($manager_name)) $manager_name = "Unassigned";
                                        ?>
                                        <tr style="border-bottom: 1px solid var(--platform-table-border);">
                                            <td>
                                                <span class="fw-semibold text-primary"><?php echo htmlspecialchars($row['ticket_id']); ?></span>
                                            </td>
                                            <td>
                                                <div class="d-flex align-items-center gap-2">
                                                    <div class="avatar-xs flex-shrink-0">
                                                        <span class="avatar-title rounded-circle bg-primary-subtle text-primary fs-12" style="width:28px; height:28px; display:flex; align-items:center; justify-content:center;">
                                                            <?php echo strtoupper(substr($client_name, 0, 1)); ?>
                                                        </span>
                                                    </div>
                                                    <span class="fw-medium text-dark"><?php echo htmlspecialchars($client_name); ?></span>
                                                </div>
                                            </td>
                                            <td>
                                                <?php if($assigned_id == 0) { ?>
                                                    <span class="text-danger fw-semibold"><i class="ri-user-unfollow-line"></i> Unassigned</span>
                                                <?php } else { ?>
                                                    <span class="text-muted"><i class="ri-user-follow-line text-success"></i> <?php echo htmlspecialchars($manager_name); ?></span>
                                                <?php } ?>
                                            </td>
                                            <td>
                                                <span class="text-muted fs-13"><?php echo date('M d, Y', strtotime($row['date'])); ?></span>
                                            </td>
                                            <td>
                                                <?php if($status == 0) { ?>
                                                    <span class="badge bg-danger-subtle text-danger p-2 fs-11">Pending</span>
                                                <?php } else { ?>
                                                    <span class="badge bg-success-subtle text-success p-2 fs-11">Assigned</span>
                                                <?php } ?>
                                            </td>
                                            <td>
                                                <a href="ticket_history.php?ticket_id=<?php echo urlencode($row['ticket_id']); ?>" class="btn btn-sm btn-light">
                                                    <i class="ri-chat-1-line align-middle"></i> Chat
                                                </a>
                                            </td>
                                        </tr>
                                        <?php 
                                            }
                                        } else {
                                        ?>
                                        <tr>
                                            <td colspan="6" class="text-center py-4">
                                                <div class="text-muted">
                                                    <i class="ri-inbox-line fs-32 text-muted mb-2 d-block"></i>
                                                    No active tickets found.
                                                </div>
                                            </td>
                                        </tr>
                                        <?php } ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>

                    <!-- Live Operations Activity Stream -->
                    <?php
                    $dashboard_events = [];

                    // 1. Tickets
                    $dash_t = mysqli_query($con, "
                        SELECT t.ticket_id, t.date, t.priority, t.device_brand, t.device_model,
                               u.fname, u.lname, ct.name as call_type_name
                        FROM ticket t
                        LEFT JOIN user u ON t.user_id = u.sno
                        LEFT JOIN call_type ct ON t.call_type_id = ct.id
                        ORDER BY t.sno DESC LIMIT 6
                    ");
                    if ($dash_t) {
                        while ($r = mysqli_fetch_assoc($dash_t)) {
                            $cname = trim(($r['fname'] ?? '') . ' ' . ($r['lname'] ?? ''));
                            $dev = trim(($r['device_brand'] ?? '') . ' ' . ($r['device_model'] ?? ''));
                            $dashboard_events[] = [
                                'type' => 'ticket',
                                'icon' => 'ri-ticket-line',
                                'badge_bg' => 'bg-primary-subtle text-primary',
                                'border_color' => '#0d6efd',
                                'title' => 'New Ticket #' . $r['ticket_id'],
                                'subtitle' => 'Created by ' . ($cname ?: 'Client') . (!empty($dev) ? ' (' . $dev . ')' : ''),
                                'badge_text' => $r['call_type_name'] ?? 'Ticket Created',
                                'timestamp' => $r['date'],
                                'ticket_id' => $r['ticket_id']
                            ];
                        }
                    }

                    // 2. Field Diagnoses
                    $dash_d = mysqli_query($con, "
                        SELECT d.ticket_id, d.parts_required, d.estimated_cost, d.diagnosed_at, m.fname, m.lname
                        FROM diagnosis d
                        LEFT JOIN manager m ON d.diagnosed_by = m.sno
                        ORDER BY d.id DESC LIMIT 6
                    ");
                    if ($dash_d) {
                        while ($r = mysqli_fetch_assoc($dash_d)) {
                            $eng = trim(($r['fname'] ?? '') . ' ' . ($r['lname'] ?? ''));
                            $cost_str = ((int)$r['parts_required'] === 1) ? ' (Parts: ₹' . number_format((float)$r['estimated_cost'], 0) . ')' : ' (Field Solved)';
                            $dashboard_events[] = [
                                'type' => 'diagnosis',
                                'icon' => 'ri-stethoscope-line',
                                'badge_bg' => 'bg-info-subtle text-info',
                                'border_color' => '#0dcaf0',
                                'title' => 'Field Diagnosis #' . $r['ticket_id'],
                                'subtitle' => 'Inspected by ' . ($eng ?: 'Engineer') . $cost_str,
                                'badge_text' => ((int)$r['parts_required'] === 1) ? 'Parts Required' : 'Field Resolved',
                                'timestamp' => $r['diagnosed_at'],
                                'ticket_id' => $r['ticket_id']
                            ];
                        }
                    }

                    // 3. Quotations & Escrow Payments
                    $dash_p = mysqli_query($con, "
                        SELECT tp.ticket_id, tp.vendor_name, tp.total_amount, tp.payment_status, tp.level1_manager_approval, tp.level2_client_approval, tp.date_time
                        FROM ticket_problem tp
                        WHERE tp.total_amount > 0
                        ORDER BY tp.sno DESC LIMIT 6
                    ");
                    if ($dash_p) {
                        while ($r = mysqli_fetch_assoc($dash_p)) {
                            $amt = '₹' . number_format((float)$r['total_amount'], 2);
                            if ($r['payment_status'] === 'PAID') {
                                $dashboard_events[] = [
                                    'type' => 'payment',
                                    'icon' => 'ri-secure-payment-line',
                                    'badge_bg' => 'bg-success-subtle text-success',
                                    'border_color' => '#198754',
                                    'title' => 'Escrow Paid #' . $r['ticket_id'],
                                    'subtitle' => 'Customer paid ' . $amt . ' online',
                                    'badge_text' => 'Payment Received',
                                    'timestamp' => $r['date_time'],
                                    'ticket_id' => $r['ticket_id']
                                ];
                            } elseif ((int)$r['level1_manager_approval'] === 1) {
                                $dashboard_events[] = [
                                    'type' => 'quote_approved',
                                    'icon' => 'ri-check-double-line',
                                    'badge_bg' => 'bg-primary-subtle text-primary',
                                    'border_color' => '#0d6efd',
                                    'title' => 'Quote Approved #' . $r['ticket_id'],
                                    'subtitle' => 'Manager approved ' . $amt . ' from ' . $r['vendor_name'],
                                    'badge_text' => 'Approved',
                                    'timestamp' => $r['date_time'],
                                    'ticket_id' => $r['ticket_id']
                                ];
                            } else {
                                $dashboard_events[] = [
                                    'type' => 'quote_submitted',
                                    'icon' => 'ri-money-dollar-circle-line',
                                    'badge_bg' => 'bg-warning-subtle text-warning',
                                    'border_color' => '#ffc107',
                                    'title' => 'Quotation Logged #' . $r['ticket_id'],
                                    'subtitle' => $r['vendor_name'] . ' quoted ' . $amt,
                                    'badge_text' => 'Pending Review',
                                    'timestamp' => $r['date_time'],
                                    'ticket_id' => $r['ticket_id']
                                ];
                            }
                        }
                    }

                    // 4. SLA Alerts
                    $dash_sla = mysqli_query($con, "
                        SELECT title, message, date_time
                        FROM notifications
                        WHERE (title LIKE '%SLA%' OR title LIKE '%Escalation%' OR title LIKE '%Breach%')
                        ORDER BY sno DESC LIMIT 4
                    ");
                    if ($dash_sla) {
                        while ($r = mysqli_fetch_assoc($dash_sla)) {
                            preg_match('/#?([A-Za-z0-9_-]+)/', $r['message'], $m_tkt);
                            $t_id = $m_tkt[1] ?? '';
                            $dashboard_events[] = [
                                'type' => 'sla',
                                'icon' => 'ri-alarm-warning-line',
                                'badge_bg' => 'bg-danger-subtle text-danger',
                                'border_color' => '#dc3545',
                                'title' => htmlspecialchars($r['title']),
                                'subtitle' => htmlspecialchars($r['message']),
                                'badge_text' => 'SLA Watchdog',
                                'timestamp' => $r['date_time'],
                                'ticket_id' => $t_id
                            ];
                        }
                    }

                    // Sort descending
                    usort($dashboard_events, function($a, $b) {
                        $ta = !empty($a['timestamp']) ? strtotime($a['timestamp']) : 0;
                        $tb = !empty($b['timestamp']) ? strtotime($b['timestamp']) : 0;
                        return $tb <=> $ta;
                    });
                    $dashboard_events = array_slice($dashboard_events, 0, 7);

                    function format_time_ago_mgr($dt) {
                        if (empty($dt)) return 'Just now';
                        $ts = strtotime($dt);
                        $d = max(0, time() - $ts);
                        if ($d < 60) return 'Just now';
                        if ($d < 3600) return floor($d / 60) . 'm ago';
                        if ($d < 86400) return floor($d / 3600) . 'h ago';
                        return floor($d / 86400) . 'd ago';
                    }
                    ?>
                    <div class="card mt-4" style="background: var(--platform-card-bg); border: 1px solid var(--platform-card-border); box-shadow: var(--platform-card-shadow); border-radius: 12px;">
                        <div class="card-header align-items-center d-flex border-bottom-0 pb-0 pt-4 px-4" style="background:transparent;">
                            <div class="flex-grow-1">
                                <div class="d-flex align-items-center gap-2">
                                    <h5 class="card-title mb-0 fw-bold text-dark">Live Operations Activity Stream</h5>
                                    <span class="badge bg-success-subtle text-success fs-11 px-2 py-1 rounded-pill">
                                        <i class="ri-record-circle-line me-1 text-success"></i> LIVE
                                    </span>
                                </div>
                                <p class="text-muted mb-0 fs-13 mt-1">Cross-system field event timeline: tickets, diagnoses, approvals & SLA alerts.</p>
                            </div>
                        </div>
                        <div class="card-body p-4">
                            <?php if (empty($dashboard_events)) { ?>
                                <div class="text-center py-4 text-muted">
                                    <i class="ri-time-line fs-32 text-muted mb-2 d-block"></i>
                                    No recent operations activity logged yet.
                                </div>
                            <?php } else { ?>
                                <div class="d-flex flex-column gap-3">
                                    <?php foreach ($dashboard_events as $ev) { ?>
                                        <div class="p-3 rounded-3 d-flex align-items-start justify-content-between gap-3" style="border: 1px solid var(--platform-card-border); border-left: 4px solid <?php echo $ev['border_color']; ?>; background: rgba(0,0,0,0.01); transition: background 0.2s ease;">
                                            <div class="d-flex align-items-start gap-3">
                                                <div class="avatar-xs flex-shrink-0 mt-1">
                                                    <span class="avatar-title rounded-circle <?php echo $ev['badge_bg']; ?> fs-14" style="width:34px; height:34px; display:flex; align-items:center; justify-content:center;">
                                                        <i class="<?php echo $ev['icon']; ?>"></i>
                                                    </span>
                                                </div>
                                                <div>
                                                    <div class="d-flex align-items-center gap-2 flex-wrap">
                                                        <span class="fw-bold text-dark fs-13"><?php echo htmlspecialchars($ev['title']); ?></span>
                                                        <span class="badge <?php echo $ev['badge_bg']; ?> fs-11"><?php echo htmlspecialchars($ev['badge_text']); ?></span>
                                                    </div>
                                                    <p class="text-muted fs-12 mb-0 mt-1"><?php echo htmlspecialchars($ev['subtitle']); ?></p>
                                                </div>
                                            </div>
                                            <div class="text-end flex-shrink-0">
                                                <span class="text-muted fs-11 d-block mb-1"><?php echo format_time_ago_mgr($ev['timestamp']); ?></span>
                                                <?php if (!empty($ev['ticket_id'])) { ?>
                                                    <a href="ticket_history.php?ticket_id=<?php echo urlencode($ev['ticket_id']); ?>" class="btn btn-sm btn-light py-0 px-2 fs-11">
                                                        View <i class="ri-arrow-right-s-line align-middle"></i>
                                                    </a>
                                                <?php } ?>
                                            </div>
                                        </div>
                                    <?php } ?>
                                </div>
                            <?php } ?>
                        </div>
                    </div>
                </div>

                <!-- Side Panel Widgets -->
                <div class="col-xl-4 mb-4">
                    <!-- Weekly Performance Index Card (Pill chart style) -->
                    <div class="card mb-4" style="background: var(--platform-card-bg); border: 1px solid var(--platform-card-border); box-shadow: var(--platform-card-shadow); border-radius: 12px;">
                        <div class="card-header align-items-center d-flex border-bottom-0 pb-0 pt-4 px-4" style="background:transparent;">
                            <h5 class="card-title mb-1 fw-bold text-dark">Project Analytics</h5>
                        </div>
                        <div class="card-body p-4">
                            
                            <!-- Custom HTML Pill Chart -->
                            <div class="d-flex justify-content-between align-items-end px-2 mb-4" style="height: 140px; position: relative;">
                                <?php foreach ($days_data as $day) {
                                    $day_pct = $day['created'] > 0 ? round(($day['resolved'] / $day['created']) * 100) : 0;
                                    if ($day['created'] == 0 && $day['resolved'] > 0) $day_pct = 100;
                                    
                                    $has_activity = ($day['created'] > 0 || $day['resolved'] > 0);
                                    
                                    // Scale height between 45px and 120px
                                    $height = $has_activity ? 45 + ($day_pct / 100) * 75 : 100;
                                    
                                    if (!$has_activity) {
                                        // Pattern stripes style for empty days
                                        $capsule_style = 'height: 100px; background: repeating-linear-gradient(45deg, rgba(20, 80, 40, 0.06), rgba(20, 80, 40, 0.06) 6px, transparent 6px, transparent 12px); border: 1px solid rgba(20, 80, 40, 0.2);';
                                        $tooltip_text = 'No tickets';
                                    } else {
                                        // Colors matching screenshot (varying shades of green)
                                        if ($day_pct >= 90) {
                                            $bg_color = '#0f4026'; // dark green
                                        } elseif ($day_pct >= 70) {
                                            $bg_color = '#1f7043'; // medium green
                                        } else {
                                            $bg_color = '#5cbfa4'; // light green-teal
                                        }
                                        $capsule_style = "height: {$height}px; background-color: {$bg_color}; border: 1px solid rgba(0,0,0,0.05);";
                                        $tooltip_text = "{$day_pct}% resolved ({$day['resolved']}/{$day['created']} tkt)";
                                    }
                                ?>
                                    <div class="d-flex flex-column align-items-center position-relative weekly-bar-wrapper" style="flex: 1; cursor: pointer;">
                                        
                                        <!-- Hover Tooltip/Badge -->
                                        <div class="bar-tooltip shadow-sm text-center" style="position: absolute; bottom: 100%; background: #ffffff; border: 1px solid rgba(0,0,0,0.08); border-radius: 6px; padding: 3px 8px; font-size: 10px; font-weight: 600; color: #0f4026; pointer-events: none; z-index: 10; opacity: 0; white-space: nowrap; transition: opacity 0.2s ease, transform 0.2s ease; transform: translateY(5px);">
                                            <?php echo $tooltip_text; ?>
                                        </div>
                                        
                                        <!-- Capsule pill shape -->
                                        <div class="weekly-capsule-pill d-flex flex-column align-items-center" style="width: 32px; border-radius: 30px; transition: all 0.3s ease; position: relative; <?php echo $capsule_style; ?>">
                                            <?php if ($has_activity) { ?>
                                                <!-- White dot indicator on top of active capsule -->
                                                <div style="width: 5px; height: 5px; border-radius: 50%; background: #ffffff; margin-top: 8px; opacity: 0.8;"></div>
                                            <?php } ?>
                                        </div>
                                        
                                        <!-- Label (Single letter representation) -->
                                        <span class="fs-12 text-muted fw-bold mt-2" style="font-size: 11px;"><?php echo substr($day['name'], 0, 1); ?></span>
                                    </div>
                                <?php } ?>
                            </div>

                            <div class="d-flex justify-content-between mt-3 text-center bg-light p-3 rounded-3" style="border: 1px solid rgba(0,0,0,0.02);">
                                <div class="flex-fill border-end">
                                    <h6 class="mb-0 text-muted fs-11 text-uppercase">Weekly Added</h6>
                                    <span class="fs-16 fw-bold text-dark"><?php echo $weekly_created; ?></span>
                                </div>
                                <div class="flex-fill border-end">
                                    <h6 class="mb-0 text-muted fs-11 text-uppercase">Weekly Solved</h6>
                                    <span class="fs-16 fw-bold text-success"><?php echo $weekly_resolved; ?></span>
                                </div>
                                <div class="flex-fill">
                                    <h6 class="mb-0 text-muted fs-11 text-uppercase">Overall Rate</h6>
                                    <span class="fs-16 fw-bold text-success"><?php echo $weekly_resolution_rate; ?>%</span>
                                </div>
                            </div>
                        </div>
                    </div>

                    <style>
                    .weekly-bar-wrapper:hover .bar-tooltip {
                        opacity: 1 !important;
                        transform: translateY(-5px) !important;
                    }
                    .weekly-capsule-pill:hover {
                        transform: scale(1.08);
                        box-shadow: 0 6px 12px rgba(0,0,0,0.1);
                        filter: brightness(1.1);
                    }
                    </style>

                    <!-- Quick Actions Control Center -->
                    <div class="card" style="background: var(--platform-card-bg); border: 1px solid var(--platform-card-border); box-shadow: var(--platform-card-shadow); border-radius: 12px;">
                        <div class="card-header align-items-center d-flex border-bottom-0 pb-0 pt-4 px-4" style="background:transparent;">
                            <h5 class="card-title mb-1 fw-bold text-dark">Control Center</h5>
                        </div>
                        <div class="card-body p-4">
                            <div class="d-flex flex-column gap-3">
                                <a href="ticket_request.php" class="btn btn-primary w-100 p-3 text-start d-flex align-items-center justify-content-between rounded-3">
                                    <div>
                                        <h6 class="text-white mb-1 fw-semibold"><i class="ri-ticket-line me-1 fs-16"></i> Active Workspaces</h6>
                                        <p class="text-white-50 mb-0 fs-11">Manage and assign open tickets</p>
                                    </div>
                                    <i class="ri-arrow-right-s-line fs-20 text-white-50"></i>
                                </a>

                                <a href="ticket.php" class="btn btn-soft-success w-100 p-3 text-start d-flex align-items-center justify-content-between rounded-3">
                                    <div>
                                        <h6 class="text-success mb-1 fw-semibold"><i class="ri-checkbox-circle-line me-1 fs-16"></i> Resolved Archive</h6>
                                        <p class="text-muted mb-0 fs-11">Review history of completed tickets</p>
                                    </div>
                                    <i class="ri-arrow-right-s-line fs-20 text-success"></i>
                                </a>

                                <a href="profile.php" class="btn btn-soft-dark w-100 p-3 text-start d-flex align-items-center justify-content-between rounded-3">
                                    <div>
                                        <h6 class="text-dark mb-1 fw-semibold"><i class="ri-user-settings-line me-1 fs-16"></i> My Settings</h6>
                                        <p class="text-muted mb-0 fs-11">Manage your manager profile details</p>
                                    </div>
                                    <i class="ri-arrow-right-s-line fs-20 text-dark"></i>
                                </a>
                            </div>

                            <hr class="my-4">

                            <div>
                                <h6 class="fw-semibold text-muted text-uppercase fs-11 mb-3">Workspace Help</h6>
                                <div class="p-3 bg-light rounded-3" style="border: 1px solid var(--platform-table-border);">
                                    <p class="text-muted fs-12 mb-0">
                                        As a Manager, you can monitor all customer feedback and assign requests to active staff. Ensure you log appropriate comments when delegating tickets to keep other handlers informed.
                                    </p>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

        </div>
    </div>
</div>

<?php include('footer.php'); ?>