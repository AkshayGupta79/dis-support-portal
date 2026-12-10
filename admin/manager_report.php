<?php 
include('header.php');

// Strict Admin-Only Security Guard
if (!isset($_SESSION['ADMINits_ecom_b']) || $user_type !== 'Admin') {
    echo "<script>window.location.href='logout.php';</script>";
    exit;
}

// -------------------------------------------------------------
// FILTER HANDLING (Date Presets & Custom Ranges)
// -------------------------------------------------------------
$preset = isset($_GET['preset']) ? trim($_GET['preset']) : 'all';
$selected_manager = isset($_GET['manager_id']) ? trim($_GET['manager_id']) : 'all';

$start_date = isset($_GET['start_date']) ? trim($_GET['start_date']) : '';
$end_date = isset($_GET['end_date']) ? trim($_GET['end_date']) : '';

// Build SQL Date Clauses safely with DATE()
$ticket_date_where = "1=1";
$history_date_where = "1=1";
$problem_date_where = "1=1";

if ($preset === 'today') {
    $ticket_date_where = "DATE(t.date) = CURDATE()";
    $history_date_where = "DATE(th.date_time) = CURDATE()";
    $problem_date_where = "DATE(tp.date_time) = CURDATE()";
} elseif ($preset === 'week') {
    $ticket_date_where = "YEARWEEK(DATE(t.date), 1) = YEARWEEK(CURDATE(), 1)";
    $history_date_where = "YEARWEEK(DATE(th.date_time), 1) = YEARWEEK(CURDATE(), 1)";
    $problem_date_where = "YEARWEEK(DATE(tp.date_time), 1) = YEARWEEK(CURDATE(), 1)";
} elseif ($preset === 'month') {
    $ticket_date_where = "MONTH(DATE(t.date)) = MONTH(CURDATE()) AND YEAR(DATE(t.date)) = YEAR(CURDATE())";
    $history_date_where = "MONTH(DATE(th.date_time)) = MONTH(CURDATE()) AND YEAR(DATE(th.date_time)) = YEAR(CURDATE())";
    $problem_date_where = "MONTH(DATE(tp.date_time)) = MONTH(CURDATE()) AND YEAR(DATE(tp.date_time)) = YEAR(CURDATE())";
} elseif ($preset === 'custom' && !empty($start_date) && !empty($end_date)) {
    $s_esc = mysqli_real_escape_string($con, $start_date);
    $e_esc = mysqli_real_escape_string($con, $end_date);
    $ticket_date_where = "DATE(t.date) >= '$s_esc' AND DATE(t.date) <= '$e_esc'";
    $history_date_where = "DATE(th.date_time) >= '$s_esc' AND DATE(th.date_time) <= '$e_esc'";
    $problem_date_where = "DATE(tp.date_time) >= '$s_esc' AND DATE(tp.date_time) <= '$e_esc'";
}

// Manager Filter Clause
$manager_filter_sql = "";
if ($selected_manager !== 'all' && is_numeric($selected_manager)) {
    $m_esc = intval($selected_manager);
    $manager_filter_sql = " AND sno = $m_esc ";
}

// Fetch Managers
$managers_query = mysqli_query($con, "SELECT * FROM manager WHERE status != '0' $manager_filter_sql ORDER BY fname ASC");

$manager_stats = [];
$total_platform_assigned = 0;
$total_platform_resolved = 0;
$total_platform_active = 0;
$total_platform_replies = 0;
$total_platform_problems = 0;

if ($managers_query) {
    while ($mgr = mysqli_fetch_assoc($managers_query)) {
        $m_id = $mgr['sno'];
        $m_name = trim($mgr['fname'] . ' ' . $mgr['lname']);
        
        // Assigned Tickets Count
        $t_q = mysqli_query($con, "
            SELECT 
                COUNT(*) AS total_assigned,
                SUM(CASE WHEN status = '2' THEN 1 ELSE 0 END) AS resolved_cnt,
                SUM(CASE WHEN status IN ('0','1') THEN 1 ELSE 0 END) AS active_cnt,
                SUM(CASE WHEN status = '3' THEN 1 ELSE 0 END) AS cancelled_cnt,
                AVG(CASE WHEN csat_rating > 0 THEN csat_rating ELSE NULL END) AS avg_csat,
                COUNT(CASE WHEN csat_rating > 0 THEN 1 ELSE NULL END) AS csat_rated_cnt,
                AVG(CASE WHEN status = '2' AND closed_at IS NOT NULL AND closed_at > '1970-01-01' THEN TIMESTAMPDIFF(HOUR, STR_TO_DATE(date, '%Y-%m-%d %H:%i:%s'), closed_at) ELSE NULL END) AS avg_mttr_hours
            FROM ticket t
            WHERE t.assigned_id = '$m_id' AND $ticket_date_where
        ");
        $t_data = mysqli_fetch_assoc($t_q);
        
        $assigned_cnt = (int)($t_data['total_assigned'] ?? 0);
        $resolved_cnt = (int)($t_data['resolved_cnt'] ?? 0);
        $active_cnt   = (int)($t_data['active_cnt'] ?? 0);
        $cancelled_cnt= (int)($t_data['cancelled_cnt'] ?? 0);
        $csat_avg     = $t_data['avg_csat'] !== null ? round((float)$t_data['avg_csat'], 1) : 0.0;
        $csat_cnt     = (int)($t_data['csat_rated_cnt'] ?? 0);
        $mttr_hours   = $t_data['avg_mttr_hours'] !== null ? round((float)$t_data['avg_mttr_hours'], 1) : null;
        
        // Workload Indicator
        if ($active_cnt > 8) {
            $workload = 'Overloaded';
        } elseif ($active_cnt >= 3) {
            $workload = 'Optimal';
        } else {
            $workload = 'Light';
        }
        
        // Resolution Rate %
        $res_rate = $assigned_cnt > 0 ? round(($resolved_cnt / $assigned_cnt) * 100, 1) : 0;
        
        // Manager Chat Replies
        $h_q = mysqli_query($con, "
            SELECT COUNT(*) AS reply_cnt 
            FROM ticket_history th 
            WHERE TRIM(th.user_type) = 'Manager' AND th.user_id = '$m_id' AND $history_date_where
        ");
        $h_data = mysqli_fetch_assoc($h_q);
        $reply_cnt = (int)($h_data['reply_cnt'] ?? 0);
        
        // Vendor Problems Escalated
        $p_q = mysqli_query($con, "
            SELECT COUNT(*) AS prob_cnt 
            FROM ticket_problem tp 
            WHERE tp.user_id = '$m_id' AND $problem_date_where
        ");
        $p_data = mysqli_fetch_assoc($p_q);
        $prob_cnt = (int)($p_data['prob_cnt'] ?? 0);
        
        // Badge Assignment
        if ($res_rate >= 80 && $assigned_cnt >= 3) {
            $badge = ['text' => 'Top Performer', 'class' => 'bg-success-subtle text-success border-success'];
        } elseif ($res_rate >= 50 || $assigned_cnt == 0) {
            $badge = ['text' => 'On Track', 'class' => 'bg-info-subtle text-info border-info'];
        } else {
            $badge = ['text' => 'Action Needed', 'class' => 'bg-warning-subtle text-warning border-warning'];
        }

        $manager_stats[] = [
            'id' => $m_id,
            'name' => $m_name,
            'email' => $mgr['email'],
            'mobile' => $mgr['mobile'],
            'profile_image' => $mgr['profile_image'],
            'assigned' => $assigned_cnt,
            'resolved' => $resolved_cnt,
            'active' => $active_cnt,
            'cancelled' => $cancelled_cnt,
            'rate' => $res_rate,
            'replies' => $reply_cnt,
            'problems' => $prob_cnt,
            'csat_avg' => $csat_avg,
            'csat_cnt' => $csat_cnt,
            'mttr_hours' => $mttr_hours,
            'workload' => $workload,
            'badge' => $badge
        ];
        
        $total_platform_assigned += $assigned_cnt;
        $total_platform_resolved += $resolved_cnt;
        $total_platform_active   += $active_cnt;
        $total_platform_replies  += $reply_cnt;
        $total_platform_problems += $prob_cnt;
    }
}

// Sort managers by resolved tickets DESC for leaderboard rank
usort($manager_stats, function($a, $b) {
    if ($b['resolved'] == $a['resolved']) {
        return $b['rate'] <=> $a['rate'];
    }
    return $b['resolved'] <=> $a['resolved'];
});

$overall_rate = $total_platform_assigned > 0 ? round(($total_platform_resolved / $total_platform_assigned) * 100, 1) : 0;

// All Managers for dropdown
$all_managers_list = mysqli_query($con, "SELECT sno, fname, lname FROM manager WHERE status != '0' ORDER BY fname ASC");

// Latest ticket date in system for info banner
$latest_ticket_q = mysqli_query($con, "SELECT date FROM ticket ORDER BY sno DESC LIMIT 1");
$latest_ticket_row = mysqli_fetch_assoc($latest_ticket_q);
$latest_ticket_date_str = !empty($latest_ticket_row['date']) ? date('F d, Y', strtotime($latest_ticket_row['date'])) : 'August 16, 2026';
?>

<!-- APEXCHARTS CDN -->
<script src="https://cdn.jsdelivr.net/npm/apexcharts"></script>

<style>
@media print {
    #page-topbar, .app-menu, .footer, .btn-print-hide, .filter-card {
        display: none !important;
    }
    .main-content {
        margin-left: 0 !important;
        padding-top: 0 !important;
    }
    .card {
        border: 1px solid #ddd !important;
        box-shadow: none !important;
    }
}

.kpi-card {
    border: none;
    border-radius: 14px;
    background: #ffffff;
    box-shadow: 0 4px 20px rgba(0,0,0,0.04);
    transition: transform 0.2s ease, box-shadow 0.2s ease;
}
.kpi-card:hover {
    transform: translateY(-2px);
    box-shadow: 0 8px 25px rgba(0,0,0,0.08);
}
.kpi-icon-box {
    width: 48px;
    height: 48px;
    border-radius: 12px;
    display: flex;
    align-items: center;
    justify-content: center;
    font-size: 22px;
}
.badge-soft-pill {
    padding: 5px 12px;
    border-radius: 20px;
    font-size: 11px;
    font-weight: 600;
    border: 1px solid transparent;
}
.table-hover tbody tr:hover {
    background-color: rgba(79, 70, 229, 0.03) !important;
}
.manager-avatar {
    width: 42px;
    height: 42px;
    object-fit: cover;
    border-radius: 50%;
    border: 2px solid #e0e7ff;
}
.avatar-placeholder {
    width: 42px;
    height: 42px;
    border-radius: 50%;
    background: linear-gradient(135deg, #6366f1, #4f46e5);
    color: #fff;
    display: flex;
    align-items: center;
    justify-content: center;
    font-weight: 700;
    font-size: 15px;
}
</style>

<div class="main-content">
<div class="page-content">
<div class="container-fluid">

    <!-- PAGE HEADER -->
    <div class="row align-items-center mb-4">
        <div class="col-md-7">
            <div class="d-flex align-items-center gap-2">
                <div class="avatar-sm flex-shrink-0">
                    <span class="avatar-title bg-primary-subtle text-primary rounded-circle fs-20" style="width: 42px; height: 42px;">
                        <i class="ri-bar-chart-grouped-line"></i>
                    </span>
                </div>
                <div>
                    <h4 class="mb-0 fw-bold text-dark" style="font-family: 'Outfit', sans-serif;">Manager Performance Analytics</h4>
                    <p class="text-muted mb-0 fs-13">Admin Portal &bull; Track manager productivity, resolution rates, and ticket metrics</p>
                </div>
            </div>
        </div>
        <div class="col-md-5 text-md-end mt-3 mt-md-0 btn-print-hide">
            <button onclick="window.print()" class="btn btn-light me-2 waves-effect shadow-sm">
                <i class="ri-printer-line me-1 align-bottom"></i> Print Report
            </button>
            <button onclick="exportReportCSV()" class="btn btn-primary waves-effect waves-light shadow-sm" style="background: linear-gradient(135deg, #4f46e5, #7c3aed); border: none;">
                <i class="ri-file-excel-line me-1 align-bottom"></i> Export CSV
            </button>
        </div>
    </div>

    <!-- FILTER BAR CARD -->
    <div class="card filter-card mb-4 border-0 shadow-sm" style="border-radius: 14px;">
        <div class="card-body p-3">
            <form method="GET" action="manager_report.php" id="filterForm" class="row g-3 align-items-end">
                <input type="hidden" name="preset" id="presetVal" value="<?php echo htmlspecialchars($preset); ?>">
                
                <!-- Date Presets -->
                <div class="col-lg-4 col-md-6">
                    <label class="form-label fs-12 fw-semibold text-muted mb-1">DATE PRESET</label>
                    <div class="btn-group w-100" role="group">
                        <button type="button" onclick="applyPreset('all')" class="btn btn-sm btn-outline-primary <?php echo $preset === 'all' ? 'active' : ''; ?>">All Time</button>
                        <button type="button" onclick="applyPreset('today')" class="btn btn-sm btn-outline-primary <?php echo $preset === 'today' ? 'active' : ''; ?>">Today</button>
                        <button type="button" onclick="applyPreset('week')" class="btn btn-sm btn-outline-primary <?php echo $preset === 'week' ? 'active' : ''; ?>">This Week</button>
                        <button type="button" onclick="applyPreset('month')" class="btn btn-sm btn-outline-primary <?php echo $preset === 'month' ? 'active' : ''; ?>">This Month</button>
                    </div>
                </div>

                <!-- Custom Range -->
                <div class="col-lg-4 col-md-6">
                    <label class="form-label fs-12 fw-semibold text-muted mb-1">CUSTOM DATE RANGE</label>
                    <div class="input-group input-group-sm">
                        <input type="date" name="start_date" id="startDateInput" class="form-control" value="<?php echo htmlspecialchars($start_date); ?>" onchange="document.getElementById('presetVal').value='custom';">
                        <span class="input-group-text bg-light text-muted">to</span>
                        <input type="date" name="end_date" id="endDateInput" class="form-control" value="<?php echo htmlspecialchars($end_date); ?>" onchange="document.getElementById('presetVal').value='custom';">
                    </div>
                </div>

                <!-- Manager Dropdown Filter -->
                <div class="col-lg-3 col-md-8">
                    <label class="form-label fs-12 fw-semibold text-muted mb-1">MANAGER</label>
                    <select name="manager_id" class="form-select form-select-sm" onchange="document.getElementById('filterForm').submit();">
                        <option value="all" <?php echo $selected_manager === 'all' ? 'selected' : ''; ?>>All Managers</option>
                        <?php 
                        if ($all_managers_list && mysqli_num_rows($all_managers_list) > 0) {
                            mysqli_data_seek($all_managers_list, 0);
                            while ($m_item = mysqli_fetch_assoc($all_managers_list)) { 
                                $sel = $selected_manager == $m_item['sno'] ? 'selected' : '';
                            ?>
                                <option value="<?php echo $m_item['sno']; ?>" <?php echo $sel; ?>>
                                    <?php echo htmlspecialchars($m_item['fname'] . ' ' . $m_item['lname']); ?>
                                </option>
                            <?php } 
                        } ?>
                    </select>
                </div>

                <!-- Submit / Reset -->
                <div class="col-lg-1 col-md-4 text-end">
                    <button type="submit" class="btn btn-sm btn-primary w-100" onclick="if(document.getElementById('startDateInput').value && document.getElementById('endDateInput').value){ document.getElementById('presetVal').value='custom'; }"><i class="ri-filter-3-line me-1"></i> Apply</button>
                </div>
            </form>
        </div>
    </div>

    <!-- ZERO RESULTS INFO BANNER -->
    <?php if ($total_platform_assigned === 0 && $preset !== 'all') { ?>
    <div class="alert alert-info border-0 shadow-sm d-flex flex-wrap align-items-center justify-content-between mb-4 p-3" style="border-radius: 12px; background: rgba(79, 70, 229, 0.08); color: #3730a3;">
        <div class="d-flex align-items-center gap-2 mb-2 mb-md-0">
            <i class="ri-information-line fs-22 text-primary"></i>
            <div>
                <strong class="fs-13">No ticket activity found for the selected filter period (<?php echo htmlspecialchars($preset === 'custom' ? "$start_date to $end_date" : ucfirst($preset)); ?>)</strong>
                <div class="fs-12 text-muted">The latest registered ticket in the system is from <strong><?php echo $latest_ticket_date_str; ?></strong>.</div>
            </div>
        </div>
        <div>
            <a href="manager_report.php?preset=all" class="btn btn-sm btn-primary waves-effect shadow-sm" style="white-space: nowrap; background: linear-gradient(135deg, #4f46e5, #7c3aed); border: none;">
                <i class="ri-refresh-line me-1"></i> Show All Time Data
            </a>
            <a href="manager_report.php?preset=custom&start_date=2026-08-01&end_date=2026-08-31" class="btn btn-sm btn-soft-primary me-1 ms-1" style="white-space: nowrap;">
                <i class="ri-calendar-line me-1"></i> Show August 2026
            </a>
        </div>
    </div>
    <?php } ?>

    <!-- OVERALL PLATFORM KPI CARDS -->
    <div class="row mb-4">
        <!-- Resolution Rate -->
        <div class="col-xl-3 col-md-6 mb-3">
            <div class="card kpi-card h-100">
                <div class="card-body p-3">
                    <div class="d-flex align-items-center justify-content-between">
                        <div>
                            <p class="text-uppercase fw-semibold text-muted fs-11 mb-1">Platform Resolution Rate</p>
                            <h3 class="fw-bold mb-0 text-dark"><?php echo $overall_rate; ?>%</h3>
                            <small class="text-success fs-11"><i class="ri-checkbox-circle-line me-1"></i><?php echo $total_platform_resolved; ?> of <?php echo $total_platform_assigned; ?> tickets</small>
                        </div>
                        <div class="kpi-icon-box bg-success-subtle text-success">
                            <i class="ri-percent-line"></i>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Total Active Workload -->
        <div class="col-xl-3 col-md-6 mb-3">
            <div class="card kpi-card h-100">
                <div class="card-body p-3">
                    <div class="d-flex align-items-center justify-content-between">
                        <div>
                            <p class="text-uppercase fw-semibold text-muted fs-11 mb-1">Active Workload (Pending)</p>
                            <h3 class="fw-bold mb-0 text-primary"><?php echo $total_platform_active; ?></h3>
                            <small class="text-muted fs-11"><i class="ri-time-line me-1"></i>Open or in-progress tickets</small>
                        </div>
                        <div class="kpi-icon-box bg-primary-subtle text-primary">
                            <i class="ri-inbox-archive-line"></i>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Chat Engagement -->
        <div class="col-xl-3 col-md-6 mb-3">
            <div class="card kpi-card h-100">
                <div class="card-body p-3">
                    <div class="d-flex align-items-center justify-content-between">
                        <div>
                            <p class="text-uppercase fw-semibold text-muted fs-11 mb-1">Manager Chat Activity</p>
                            <h3 class="fw-bold mb-0 text-info"><?php echo $total_platform_replies; ?></h3>
                            <small class="text-muted fs-11"><i class="ri-chat-check-line me-1"></i>Replies sent to candidates</small>
                        </div>
                        <div class="kpi-icon-box bg-info-subtle text-info">
                            <i class="ri-message-3-line"></i>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Vendor Problems -->
        <div class="col-xl-3 col-md-6 mb-3">
            <div class="card kpi-card h-100">
                <div class="card-body p-3">
                    <div class="d-flex align-items-center justify-content-between">
                        <div>
                            <p class="text-uppercase fw-semibold text-muted fs-11 mb-1">Vendor Escalations</p>
                            <h3 class="fw-bold mb-0 text-warning"><?php echo $total_platform_problems; ?></h3>
                            <small class="text-muted fs-11"><i class="ri-alert-line me-1"></i>Issues reported to vendors</small>
                        </div>
                        <div class="kpi-icon-box bg-warning-subtle text-warning">
                            <i class="ri-shield-flash-line"></i>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- CHARTS SECTION -->
    <div class="row mb-4">
        <!-- Workload Comparison Bar Chart -->
        <div class="col-xl-8 mb-3">
            <div class="card border-0 shadow-sm h-100" style="border-radius: 14px;">
                <div class="card-header bg-transparent border-0 pt-3 px-3 pb-0 d-flex justify-content-between align-items-center">
                    <h6 class="card-title mb-0 fw-bold fs-15"><i class="ri-bar-chart-fill me-2 text-primary"></i>Manager Workload Comparison</h6>
                    <span class="badge bg-light text-muted fs-11 fw-normal">Resolved vs Active Tickets</span>
                </div>
                <div class="card-body p-3">
                    <div id="managerWorkloadChart" style="min-height: 300px;"></div>
                </div>
            </div>
        </div>

        <!-- Ticket Share Donut Chart -->
        <div class="col-xl-4 mb-3">
            <div class="card border-0 shadow-sm h-100" style="border-radius: 14px;">
                <div class="card-header bg-transparent border-0 pt-3 px-3 pb-0 d-flex justify-content-between align-items-center">
                    <h6 class="card-title mb-0 fw-bold fs-15"><i class="ri-pie-chart-2-fill me-2 text-info"></i>Ticket Distribution Share</h6>
                    <span class="badge bg-light text-muted fs-11 fw-normal">By Manager</span>
                </div>
                <div class="card-body p-3 d-flex align-items-center justify-content-center">
                    <div id="managerShareChart" style="width: 100%; min-height: 300px;"></div>
                </div>
            </div>
        </div>
    </div>

    <!-- PERFORMANCE LEADERBOARD TABLE -->
    <div class="card border-0 shadow-sm" style="border-radius: 14px;">
        <div class="card-header bg-transparent border-0 pt-3 px-3 pb-2 d-flex justify-content-between align-items-center">
            <div>
                <h6 class="card-title mb-0 fw-bold fs-16"><i class="ri-trophy-line me-2 text-warning"></i>Manager Productivity Leaderboard</h6>
                <p class="text-muted fs-12 mb-0">Detailed breakdown per manager</p>
            </div>
            <span class="badge bg-soft-primary text-primary fs-12 px-3 py-2 rounded-pill"><?php echo count($manager_stats); ?> Managers Listed</span>
        </div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0" id="reportTable">
                    <thead class="table-light">
                        <tr>
                            <th class="ps-3" style="width: 60px;">Rank</th>
                            <th>Manager Details</th>
                            <th class="text-center">Assigned</th>
                            <th class="text-center">Resolved</th>
                            <th class="text-center">Active</th>
                            <th class="text-center">Workload</th>
                            <th class="text-center">Resolution Rate</th>
                            <th class="text-center">CSAT Rating</th>
                            <th class="text-center">Chat Replies</th>
                            <th class="text-center">Vendor Problems</th>
                            <th class="text-center">Status Badge</th>
                            <th class="text-end pe-3 btn-print-hide">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php 
                        if (!empty($manager_stats)) {
                            $rank = 1;
                            foreach ($manager_stats as $m) {
                                $rank_badge = '';
                                if ($rank === 1) $rank_badge = '<span class="badge bg-warning text-dark fs-12 rounded-circle p-2" title="1st Place"><i class="ri-medal-fill"></i> 1</span>';
                                elseif ($rank === 2) $rank_badge = '<span class="badge bg-light text-dark border fs-12 rounded-circle p-2" title="2nd Place"><i class="ri-medal-line"></i> 2</span>';
                                elseif ($rank === 3) $rank_badge = '<span class="badge bg-danger-subtle text-danger fs-12 rounded-circle p-2" title="3rd Place"><i class="ri-award-line"></i> 3</span>';
                                else $rank_badge = '<span class="fw-bold text-muted ms-2">#' . $rank . '</span>';
                        ?>
                        <tr>
                            <!-- Rank -->
                            <td class="ps-3"><?php echo $rank_badge; ?></td>

                            <!-- Manager Info -->
                            <td>
                                <div class="d-flex align-items-center gap-2">
                                    <?php if (!empty($m['profile_image'])) { ?>
                                        <img src="../img/<?php echo htmlspecialchars($m['profile_image']); ?>" class="manager-avatar" alt="">
                                    <?php } else { 
                                        $initials = strtoupper(substr($m['name'], 0, 1));
                                    ?>
                                        <div class="avatar-placeholder"><?php echo $initials; ?></div>
                                    <?php } ?>
                                    <div>
                                        <h6 class="mb-0 fs-14 fw-bold text-dark"><?php echo htmlspecialchars($m['name']); ?></h6>
                                        <small class="text-muted fs-11"><i class="ri-mail-line me-1"></i><?php echo htmlspecialchars($m['email']); ?> &bull; <?php echo htmlspecialchars($m['mobile']); ?></small>
                                    </div>
                                </div>
                            </td>

                            <!-- Assigned -->
                            <td class="text-center fw-bold fs-14"><?php echo $m['assigned']; ?></td>

                            <!-- Resolved -->
                            <td class="text-center">
                                <span class="badge bg-success-subtle text-success fs-13 px-2 py-1"><?php echo $m['resolved']; ?></span>
                            </td>

                            <!-- Active -->
                            <td class="text-center">
                                <span class="badge bg-primary-subtle text-primary fs-13 px-2 py-1"><?php echo $m['active']; ?></span>
                            </td>

                            <!-- Workload -->
                            <td class="text-center">
                                <?php if ($m['workload'] === 'Overloaded') { ?>
                                    <span class="badge bg-danger-subtle text-danger border border-danger fs-11 px-2 py-1" title="High volume of active tickets"><i class="ri-fire-line me-1"></i>Overloaded</span>
                                <?php } elseif ($m['workload'] === 'Optimal') { ?>
                                    <span class="badge bg-info-subtle text-info border border-info fs-11 px-2 py-1" title="Healthy workload balance"><i class="ri-checkbox-circle-line me-1"></i>Optimal</span>
                                <?php } else { ?>
                                    <span class="badge bg-success-subtle text-success border border-success fs-11 px-2 py-1" title="Capacity available"><i class="ri-leaf-line me-1"></i>Light</span>
                                <?php } ?>
                            </td>

                            <!-- Resolution Rate Progress -->
                            <td class="text-center" style="min-width: 140px;">
                                <div class="d-flex align-items-center justify-content-center gap-2">
                                    <span class="fw-bold fs-13 text-dark"><?php echo $m['rate']; ?>%</span>
                                </div>
                                <div class="progress progress-sm mt-1" style="height: 6px;">
                                    <div class="progress-bar bg-<?php echo $m['rate'] >= 80 ? 'success' : ($m['rate'] >= 50 ? 'info' : 'warning'); ?>" role="progressbar" style="width: <?php echo $m['rate']; ?>%"></div>
                                </div>
                            </td>

                            <!-- CSAT Rating -->
                            <td class="text-center">
                                <?php if ($m['csat_cnt'] > 0) { ?>
                                    <span class="badge bg-warning-subtle text-dark border border-warning fs-12 px-2 py-1">
                                        ⭐ <?php echo number_format($m['csat_avg'], 1); ?> <small class="text-muted">(<?php echo $m['csat_cnt']; ?>)</small>
                                    </span>
                                <?php } else { ?>
                                    <span class="text-muted fs-11">Unrated</span>
                                <?php } ?>
                            </td>

                            <!-- Chat Replies -->
                            <td class="text-center fw-semibold text-secondary">
                                <i class="ri-chat-1-line text-info me-1"></i><?php echo $m['replies']; ?>
                            </td>

                            <!-- Vendor Problems -->
                            <td class="text-center fw-semibold text-secondary">
                                <i class="ri-alert-line text-warning me-1"></i><?php echo $m['problems']; ?>
                            </td>

                            <!-- Status Badge -->
                            <td class="text-center">
                                <span class="badge badge-soft-pill <?php echo $m['badge']['class']; ?>">
                                    <?php echo $m['badge']['text']; ?>
                                </span>
                            </td>

                            <!-- Action -->
                            <td class="text-end pe-3 btn-print-hide">
                                <button type="button" class="btn btn-sm btn-soft-primary waves-effect" onclick="openManagerDetails(<?php echo $m['id']; ?>, '<?php echo addslashes($m['name']); ?>')">
                                    <i class="ri-eye-line me-1"></i> View Activity
                                </button>
                            </td>
                        </tr>
                        <?php 
                                $rank++;
                            }
                        } else { 
                        ?>
                        <tr>
                            <td colspan="12" class="text-center py-5">
                                <i class="ri-inbox-archive-line fs-36 text-muted mb-2 d-block"></i>
                                <p class="text-muted mb-0">No manager performance data found for the selected filter.</p>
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

<!-- MANAGER DETAILS MODAL -->
<div class="modal fade" id="managerDetailsModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content" style="border-radius: 14px; border: none;">
            <div class="modal-header text-white" style="background: linear-gradient(135deg, #4f46e5, #7c3aed); border-radius: 14px 14px 0 0;">
                <div class="d-flex align-items-center gap-2">
                    <i class="ri-user-star-line fs-20"></i>
                    <h5 class="modal-title mb-0 text-white" id="modalManagerName">Manager Activity</h5>
                </div>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body p-4" id="modalManagerContent">
                <div class="text-center py-4">
                    <div class="spinner-border text-primary" role="status">
                        <span class="visually-hidden">Loading manager details...</span>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<?php 
// Prepare JS Data for ApexCharts
$chart_names = [];
$chart_resolved = [];
$chart_active = [];
$chart_assigned = [];

foreach ($manager_stats as $m) {
    $chart_names[]    = $m['name'];
    $chart_resolved[] = $m['resolved'];
    $chart_active[]   = $m['active'];
    $chart_assigned[] = $m['assigned'];
}
?>

<script>
// -------------------------------------------------------------
// APEXCHARTS INITIALIZATION
// -------------------------------------------------------------
document.addEventListener("DOMContentLoaded", function () {
    var categories = <?php echo json_encode($chart_names); ?>;
    var seriesResolved = <?php echo json_encode($chart_resolved); ?>;
    var seriesActive = <?php echo json_encode($chart_active); ?>;
    var seriesAssigned = <?php echo json_encode($chart_assigned); ?>;

    var totalTicketsInSeries = seriesAssigned.reduce(function(a, b) { return a + b; }, 0);

    if (totalTicketsInSeries === 0) {
        document.querySelector("#managerWorkloadChart").innerHTML = `
            <div class="text-center py-5">
                <i class="ri-bar-chart-2-line text-muted fs-40 mb-2 d-block" style="opacity: 0.4;"></i>
                <h6 class="text-muted fw-normal mb-1 fs-14">No ticket activity for this date range</h6>
                <small class="text-muted fs-12">Try selecting "All Time" or adjusting your date range.</small>
            </div>
        `;
        document.querySelector("#managerShareChart").innerHTML = `
            <div class="text-center py-5">
                <i class="ri-pie-chart-2-line text-muted fs-40 mb-2 d-block" style="opacity: 0.4;"></i>
                <h6 class="text-muted fw-normal mb-1 fs-14">No chart data available</h6>
                <small class="text-muted fs-12">Ticket distribution requires ticket records.</small>
            </div>
        `;
    } else {
        // 1. Workload Comparison Bar Chart
        var optionsBar = {
            series: [{
                name: 'Resolved Tickets',
                data: seriesResolved
            }, {
                name: 'Active Pending',
                data: seriesActive
            }],
            chart: {
                type: 'bar',
                height: 320,
                toolbar: { show: false }
            },
            plotOptions: {
                bar: {
                    horizontal: false,
                    columnWidth: '45%',
                    endingShape: 'rounded',
                    borderRadius: 4
                },
            },
            dataLabels: { enabled: false },
            stroke: { show: true, width: 2, colors: ['transparent'] },
            colors: ['#10b981', '#4f46e5'],
            xaxis: {
                categories: categories,
                labels: { style: { fontFamily: 'Outfit, sans-serif', fontSize: '12px' } }
            },
            yaxis: {
                title: { text: 'Ticket Count', style: { fontFamily: 'Outfit, sans-serif' } }
            },
            fill: { opacity: 1 },
            tooltip: {
                y: {
                    formatter: function (val) { return val + " tickets"; }
                }
            },
            legend: {
                position: 'top',
                fontFamily: 'Outfit, sans-serif'
            }
        };
        var chartBar = new ApexCharts(document.querySelector("#managerWorkloadChart"), optionsBar);
        chartBar.render();

        // 2. Ticket Distribution Share Donut Chart
        var optionsDonut = {
            series: seriesAssigned,
            chart: {
                type: 'donut',
                height: 320
            },
            labels: categories,
            colors: ['#4f46e5', '#10b981', '#f59e0b', '#06b6d4', '#ec4899', '#8b5cf6'],
            legend: {
                position: 'bottom',
                fontFamily: 'Outfit, sans-serif'
            },
            responsive: [{
                breakpoint: 480,
                options: {
                    chart: { width: 280 },
                    legend: { position: 'bottom' }
                }
            }]
        };
        var chartDonut = new ApexCharts(document.querySelector("#managerShareChart"), optionsDonut);
        chartDonut.render();
    }
});

// -------------------------------------------------------------
// AJAX MANAGER DETAILS MODAL
// -------------------------------------------------------------
function openManagerDetails(managerId, managerName) {
    document.getElementById('modalManagerName').innerText = managerName + " - Ticket Activity Log";
    var modalContent = document.getElementById('modalManagerContent');
    modalContent.innerHTML = `
        <div class="text-center py-4">
            <div class="spinner-border text-primary" role="status">
                <span class="visually-hidden">Loading details...</span>
            </div>
        </div>
    `;

    var bsModal = new bootstrap.Modal(document.getElementById('managerDetailsModal'));
    bsModal.show();

    // Fetch via fetch API
    fetch('get_manager_activity_ajax.php?manager_id=' + managerId)
        .then(response => response.text())
        .then(html => {
            modalContent.innerHTML = html;
        })
        .catch(err => {
            modalContent.innerHTML = '<div class="alert alert-danger mb-0">Failed to load manager activity log.</div>';
        });
}

// -------------------------------------------------------------
// PRESET SWITCHING HELPER
// -------------------------------------------------------------
function applyPreset(presetName) {
    document.getElementById('presetVal').value = presetName;
    if (presetName !== 'custom') {
        document.getElementById('startDateInput').value = '';
        document.getElementById('endDateInput').value = '';
    }
    document.getElementById('filterForm').submit();
}

// -------------------------------------------------------------
// CSV EXPORT FUNCTION
// -------------------------------------------------------------
function exportReportCSV() {
    var table = document.getElementById('reportTable');
    var rows = table.querySelectorAll('tr');
    var csv = [];

    csv.push(['Rank', 'Manager Name', 'Email', 'Mobile', 'Assigned Tickets', 'Resolved Tickets', 'Active Tickets', 'Workload', 'Resolution Rate (%)', 'CSAT Rating', 'Chat Replies', 'Vendor Problems', 'Status'].join(','));

    <?php foreach ($manager_stats as $idx => $m) { ?>
        csv.push([
            <?php echo json_encode('#' . ($idx + 1)); ?>,
            <?php echo json_encode($m['name']); ?>,
            <?php echo json_encode($m['email']); ?>,
            <?php echo json_encode($m['mobile']); ?>,
            <?php echo json_encode($m['assigned']); ?>,
            <?php echo json_encode($m['resolved']); ?>,
            <?php echo json_encode($m['active']); ?>,
            <?php echo json_encode($m['workload']); ?>,
            <?php echo json_encode($m['rate'] . '%'); ?>,
            <?php echo json_encode($m['csat_cnt'] > 0 ? (number_format($m['csat_avg'], 1) . ' (' . $m['csat_cnt'] . ' ratings)') : 'Unrated'); ?>,
            <?php echo json_encode($m['replies']); ?>,
            <?php echo json_encode($m['problems']); ?>,
            <?php echo json_encode($m['badge']['text']); ?>
        ].join(','));
    <?php } ?>

    var csvContent = 'data:text/csv;charset=utf-8,' + csv.join('\n');
    var encodedUri = encodeURI(csvContent);
    var link = document.createElement('a');
    link.setAttribute('href', encodedUri);
    link.setAttribute('download', 'manager_performance_report_' + new Date().toISOString().slice(0,10) + '.csv');
    document.body.appendChild(link);
    link.click();
    document.body.removeChild(link);
}
</script>

<?php include('footer.php'); ?>
