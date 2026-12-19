<?php include('header.php');
require_perm('tickets', 'view');
?>

<?php
// FETCH tickets + manager name based on filter type
$type = isset($_GET['type']) ? mysqli_real_escape_string($con, $_GET['type']) : 'my';

$where_clause = "t.status = '2'";
if ($type == 'my') {
    $where_clause = "t.status = '2' AND t.assigned_id = '$u_user_id'";
}

$cat = mysqli_query($con, "
    SELECT t.*, m.fname, m.lname,
           u.fname AS u_fname, u.lname AS u_lname, u.email AS u_email, u.mobile AS u_mobile, u.company_name AS u_company_name, u.address AS u_address,
           ct.id as call_type_id, ct.name as call_type_name, ct.color as call_type_color, ct.icon as call_type_icon
    FROM ticket t 
    LEFT JOIN manager m ON t.assigned_id = m.sno
    LEFT JOIN user u ON t.user_id = u.sno
    LEFT JOIN call_type ct ON t.call_type_id = ct.id
    WHERE $where_clause
    ORDER BY t.sno DESC
");

$tickets = [];
while ($t = mysqli_fetch_assoc($cat)) {
    $t_id = $t['ticket_id'];
    $tickets[$t_id] = $t;
    $tickets[$t_id]['logs'] = [];
}

if (count($tickets) > 0) {
    // FETCH all activity logs for these tickets
    $ticket_ids_str = "'" . implode("','", array_map(function($val) use ($con) {
        return mysqli_real_escape_string($con, $val);
    }, array_keys($tickets))) . "'";
    
    $logs_q = mysqli_query($con, "
        SELECT th.*, 
               m.fname AS m_fname, m.lname AS m_lname,
               u.fname AS u_fname, u.lname AS u_lname,
               a.name AS a_username
        FROM ticket_history th
        LEFT JOIN manager m ON TRIM(th.user_type)='Manager' AND th.user_id = m.sno
        LEFT JOIN user u ON TRIM(th.user_type)='User' AND th.user_id = u.sno
        LEFT JOIN admin a ON TRIM(th.user_type)='Admin' AND th.user_id = a.sno
        WHERE th.ticket_id IN ($ticket_ids_str)
        ORDER BY th.sno DESC
    ");
    
    if ($logs_q) {
        while ($l = mysqli_fetch_assoc($logs_q)) {
            $tid = $l['ticket_id'];
            if (isset($tickets[$tid])) {
                $tickets[$tid]['logs'][] = $l;
            }
        }
    }
}
?>

<div class="main-content">
<div class="page-content">
<div class="container-fluid">

<h4>Manage Tickets</h4>

<div class="card">
<div class="card-body">

<ul class="nav nav-pills mb-4 bg-light p-1 rounded" id="pills-tab" role="tablist" style="width: fit-content;">
  <li class="nav-item">
    <a class="nav-link py-2 px-3 fw-semibold <?php echo $type == 'my' ? 'active btn-primary text-white' : 'text-muted'; ?>" href="?type=my">
        <i class="ri-user-star-line align-middle me-1"></i> My Resolved Tickets
    </a>
  </li>
  <li class="nav-item">
    <a class="nav-link py-2 px-3 fw-semibold <?php echo $type == 'all' ? 'active btn-primary text-white' : 'text-muted'; ?>" href="?type=all">
        <i class="ri-ticket-line align-middle me-1"></i> All Resolved Tickets
    </a>
  </li>
</ul>

<div class="desktop-only-table">
<table id="example" class="table table-bordered dt-responsive nowrap table-striped align-middle" style="width:100%">
<thead>
<tr>
<th>Action</th>
<th>S.No</th>
<th>Ticket ID</th>
<th>Client / User</th>
<th>Date</th>
<th>Status</th>
</tr>
</thead>

<tbody>
<?php
$i=1;
foreach($tickets as $ticket_id => $row)
{
    $log_count = count($row['logs']);
?>
<tr class="ticket-row" id="ticket-row-<?php echo $row['sno']; ?>">

<td>
    <button type="button" id="toggle-btn-<?php echo $row['sno']; ?>" class="btn btn-sm btn-soft-primary me-1" onclick="toggleLogs(<?php echo $row['sno']; ?>)">
        <i class="ri-add-line"></i> View Logs
    </button>
    <a class="btn btn-sm btn-warning" href="ticket_history_complete.php?ticket_id=<?php echo urlencode($row["ticket_id"]); ?>">
        <i class="ri-chat-voice-line align-middle"></i> Chat History
    </a>
</td>

<td><?php echo $i++; ?></td>
<td><strong><?php echo htmlspecialchars($row['ticket_id']); ?></strong></td>
<td>
    <strong><?php echo htmlspecialchars($row['u_fname'] . ' ' . $row['u_lname']); ?></strong>
    <?php if (!empty($row['u_company_name'])) { ?>
        <br><small class="text-muted"><?php echo htmlspecialchars($row['u_company_name']); ?></small>
    <?php } ?>
    <br>
    <button type="button" class="btn btn-link btn-sm p-0 fs-12 text-primary fw-medium" onclick="openClientModal(<?php echo h(json_encode($row)); ?>)">
        <i class="ri-information-line align-middle"></i> View Details
    </button>
</td>
<td><?php echo htmlspecialchars($row['date']); ?></td>

<td>
<?php 
if(!empty($row['call_type_name'])) {
    echo "<span class='badge mb-1' style='background-color:".htmlspecialchars($row['call_type_color'])."; color:#fff;'><i class='".htmlspecialchars($row['call_type_icon'])." me-1'></i>".htmlspecialchars($row['call_type_name'])."</span><br>";
}

if($row['status']==0) 
{
    echo "<span class='badge bg-danger-subtle text-danger'>Pending</span>";
}
else 
{
    if ($row['assigned_id'] == -1) {
        echo "<span class='badge bg-danger-subtle text-danger'>Admin</span>";
    } else {
        echo "<span class='badge bg-success-subtle text-success'>".$row['fname']." ".$row['lname']."</span>";
    }
}
?>
</td>

</tr>

<!-- Collapsible logs container row -->
<tr id="logs-row-<?php echo $row['sno']; ?>" class="bg-light-subtle" style="display: none;">
    <td colspan="6">
        <div class="p-3">
            <h6 class="text-primary fw-semibold mb-3"><i class="ri-history-line align-middle me-1"></i> Activity Timeline for <?php echo htmlspecialchars($row['ticket_id']); ?></h6>
            
            <div class="timeline-container ps-4" style="border-left: 2px solid rgba(124, 58, 237, 0.2); position: relative; margin-left: 15px;">
                <?php if ($log_count > 0) { ?>
                    <?php foreach ($row['logs'] as $log) { 
                        $utype = trim($log['user_type']);
                        $actor = 'System';
                        if ($utype == 'Admin') $actor = $log['a_username'] ?: 'Admin';
                        elseif ($utype == 'Manager') $actor = $log['m_fname'] . ' ' . $log['m_lname'];
                        elseif ($utype == 'User') $actor = $log['u_fname'] . ' ' . $log['u_lname'];
                        
                        $dot_color = 'var(--vz-secondary)';
                        if ($utype == 'Admin') $dot_color = 'var(--vz-danger, #ef4444)';
                        elseif ($utype == 'Manager') $dot_color = 'var(--vz-primary, #4f46e5)';
                        elseif ($utype == 'User') $dot_color = 'var(--vz-success, #22c55e)';
                    ?>
                        <div class="timeline-item mb-4" style="position: relative;">
                            <!-- Bullet indicator node -->
                            <div style="position: absolute; left: -23px; top: 3px; width: 10px; height: 10px; border-radius: 50%; background-color: <?php echo $dot_color; ?>; box-shadow: 0 0 0 4px rgba(124, 58, 237, 0.15);"></div>
                            
                            <div class="d-flex justify-content-between align-items-center mb-1">
                                <div class="d-flex align-items-center gap-2">
                                    <strong class="fs-13 text-dark"><?php echo htmlspecialchars($actor); ?></strong>
                                    <span class="badge bg-light text-muted border text-uppercase" style="font-size: 9px; padding: 2px 6px;"><?php echo htmlspecialchars($utype); ?></span>
                                </div>
                                <small class="text-muted"><i class="ri-time-line align-middle"></i> <?php echo date('Y-m-d H:i', strtotime($log['date_time'])); ?></small>
                            </div>
                            <div class="p-2 rounded bg-white border border-light text-dark fs-13" style="box-shadow: 0 1px 3px rgba(0,0,0,0.02);">
                                <?php echo htmlspecialchars($log['message']); ?>
                            </div>
                        </div>
                    <?php } ?>
                <?php } else { ?>
                    <p class="text-muted mb-0 italic">No activity logs recorded for this ticket.</p>
                <?php } ?>
            </div>
        </div>
    </td>
</tr>

<?php } ?>
</tbody>

</table>
</div>

<!-- Mobile-Optimized Swipeable Ticket Cards Slider -->
<div class="ticket-slider-wrapper">
    <?php
    $total_tickets = count($tickets);
    if ($total_tickets > 0) {
        $sno_index = 1;
    ?>
        <div class="ticket-slider-container">
            <?php foreach($tickets as $ticket_id => $row) { 
                $log_count = count($row['logs']);
                $status_val = $row['status'];
                $assigned_id = $row['assigned_id'];
                $assigned_name = $assigned_id == 0 ? "Unassigned" : ($assigned_id == -1 ? "Admin" : $row["fname"]." ".$row["lname"]);
            ?>
                <div class="ticket-slide-card">
                    <span class="badge bg-success-subtle text-success card-badge" style="font-size: 11px; padding: 5px 10px; border-radius: 6px;">
                        Resolved
                    </span>
                    
                    <div class="card-sno">TICKET #<?php echo $sno_index++; ?></div>
                    <div class="card-id"><?php echo htmlspecialchars($row['ticket_id']); ?></div>
                    
                    <div class="card-info-row">
                        <span class="card-info-label">Client / User</span>
                        <span class="card-info-value">
                            <a href="javascript:void(0);" onclick="openClientModal(<?php echo h(json_encode($row)); ?>)" class="text-primary fw-bold">
                                <?php echo htmlspecialchars($row['u_fname'] . ' ' . $row['u_lname']); ?> <i class="ri-information-line align-middle"></i>
                            </a>
                        </span>
                    </div>
                    
                    <div class="card-info-row">
                        <span class="card-info-label">Created Date</span>
                        <span class="card-info-value"><?php echo htmlspecialchars($row['date']); ?></span>
                    </div>
                    
                    <div class="card-info-row">
                        <span class="card-info-label">Assigned Agent</span>
                        <span class="card-info-value">
                            <?php echo htmlspecialchars($assigned_name); ?>
                        </span>
                    </div>

                    <!-- Collapsible mobile timeline activities -->
                    <div id="mobile-logs-container-<?php echo $row['sno']; ?>" class="mobile-logs-timeline bg-light-subtle rounded p-2 mt-3" style="display: none; max-height: 250px; overflow-y: auto;">
                        <h6 class="fs-12 text-primary mb-2 fw-semibold"><i class="ri-history-line"></i> Activity Timeline</h6>
                        <?php if ($log_count > 0) { ?>
                            <?php foreach ($row['logs'] as $log) { 
                                $utype = trim($log['user_type']);
                                $actor = 'System';
                                if ($utype == 'Admin') $actor = $log['a_username'] ?: 'Admin';
                                elseif ($utype == 'Manager') $actor = $log['m_fname'] . ' ' . $log['m_lname'];
                                elseif ($utype == 'User') $actor = $log['u_fname'] . ' ' . $log['u_lname'];
                            ?>
                                <div class="border-bottom border-light pb-2 mb-2 fs-12">
                                    <div class="d-flex justify-content-between text-muted mb-1" style="font-size: 10px;">
                                        <span><strong><?php echo htmlspecialchars($actor); ?></strong> (<?php echo htmlspecialchars($utype); ?>)</span>
                                        <span><?php echo date('m-d H:i', strtotime($log['date_time'])); ?></span>
                                    </div>
                                    <div class="text-dark"><?php echo htmlspecialchars($log['message']); ?></div>
                                </div>
                            <?php } ?>
                        <?php } else { ?>
                            <p class="text-muted mb-0 italic fs-11">No activities found.</p>
                        <?php } ?>
                    </div>
                    
                    <div class="card-actions">
                        <button class="btn btn-soft-primary btn-sm w-100" id="mobile-toggle-btn-<?php echo $row['sno']; ?>" onclick="toggleMobileLogs(<?php echo $row['sno']; ?>)">
                            <i class="ri-add-line align-middle me-1"></i> View Logs
                        </button>
                        <a class="btn btn-warning btn-sm w-100" href="ticket_history_complete.php?ticket_id=<?php echo urlencode($row["ticket_id"]); ?>">
                            <i class="ri-chat-voice-line align-middle me-1"></i> Chat History
                        </a>
                    </div>
                </div>
            <?php } ?>
        </div>
        
        <!-- Dots indicators -->
        <div class="ticket-slider-dots">
            <?php for ($k = 0; $k < $total_tickets; $k++) { ?>
                <div class="ticket-slider-dot <?php echo $k === 0 ? 'active' : ''; ?>" data-index="<?php echo $k; ?>"></div>
            <?php } ?>
        </div>
    <?php } else { ?>
        <div class="text-center p-4">
            <i class="ri-ticket-2-line text-muted fs-36 mb-2"></i>
            <p class="text-muted mb-0">No completed tickets found.</p>
        </div>
    <?php } ?>
</div>

<style>
/* CSS for Responsive Swipeable Slider on Mobile */
.ticket-slider-wrapper {
    display: none;
}

@media (max-width: 767.98px) {
    .desktop-only-table {
        display: none !important;
    }
    
    .ticket-slider-wrapper {
        display: block;
        padding: 8px 0;
    }
    
    .ticket-slider-container {
        display: flex;
        overflow-x: auto;
        scroll-snap-type: x mandatory;
        gap: 16px;
        padding: 10px 16px 20px 16px;
        -webkit-overflow-scrolling: touch;
        scroll-behavior: smooth;
        scrollbar-width: none; /* Firefox */
    }
    
    .ticket-slider-container::-webkit-scrollbar {
        display: none; /* Chrome, Safari */
    }
    
    .ticket-slide-card {
        scroll-snap-align: center;
        flex: 0 0 88%;
        max-width: 320px;
        background: var(--vz-card-bg-custom, rgba(255, 255, 255, 0.95));
        backdrop-filter: blur(12px);
        -webkit-backdrop-filter: blur(12px);
        border: 1px solid rgba(226, 232, 240, 0.8);
        border-radius: 16px;
        padding: 20px;
        box-shadow: 0 10px 25px -5px rgba(0, 0, 0, 0.05), 0 8px 10px -6px rgba(0, 0, 0, 0.05);
        display: flex;
        flex-direction: column;
        justify-content: space-between;
        position: relative;
    }
    
    .ticket-slide-card .card-badge {
        position: absolute;
        top: 18px;
        right: 20px;
    }
    
    .ticket-slide-card .card-sno {
        font-size: 11px;
        font-weight: 700;
        color: #94a3b8;
        margin-bottom: 4px;
        letter-spacing: 0.5px;
        font-family: 'Outfit', sans-serif !important;
    }
    
    .ticket-slide-card .card-id {
        font-size: 15px;
        font-weight: 700;
        color: #1e293b;
        margin-bottom: 16px;
        font-family: 'Outfit', sans-serif !important;
        word-break: break-all;
    }
    
    .ticket-slide-card .card-info-row {
        display: flex;
        justify-content: space-between;
        margin-bottom: 8px;
        font-size: 13px;
        font-family: 'Outfit', sans-serif !important;
    }
    
    .ticket-slide-card .card-info-label {
        color: #64748b;
    }
    
    .ticket-slide-card .card-info-value {
        font-weight: 600;
        color: #334155;
    }
    
    .ticket-slide-card .card-actions {
        display: grid;
        grid-template-columns: 1fr;
        gap: 10px;
        margin-top: 18px;
    }
    
    .ticket-slide-card .card-actions .btn {
        padding: 8px 12px;
        font-size: 12px;
        font-weight: 600;
        border-radius: 8px;
        font-family: 'Outfit', sans-serif !important;
        display: flex;
        align-items: center;
        justify-content: center;
        gap: 4px;
    }
    
    .ticket-slider-dots {
        display: flex;
        justify-content: center;
        gap: 6px;
        margin-top: 10px;
    }
    
    .ticket-slider-dot {
        width: 8px;
        height: 8px;
        border-radius: 50%;
        background: #cbd5e1;
        transition: all 0.3s ease;
        cursor: pointer;
    }
    
    .ticket-slider-dot.active {
        background: var(--vz-primary, #4f46e5);
        width: 20px;
        border-radius: 4px;
    }
}
</style>

<script>
document.addEventListener('DOMContentLoaded', function() {
    var containers = document.querySelectorAll('.ticket-slider-container');
    containers.forEach(function(container) {
        var wrapper = container.closest('.ticket-slider-wrapper');
        var dots = wrapper.querySelectorAll('.ticket-slider-dot');
        
        container.addEventListener('scroll', function() {
            var scrollLeft = container.scrollLeft;
            var card = container.querySelector('.ticket-slide-card');
            if (!card) return;
            var cardWidth = card.offsetWidth + 16; 
            var activeIndex = Math.round(scrollLeft / cardWidth);
            
            dots.forEach(function(dot, idx) {
                if (idx === activeIndex) {
                    dot.classList.add('active');
                } else {
                    dot.classList.remove('active');
                }
            });
        });
        
        dots.forEach(function(dot, idx) {
            dot.addEventListener('click', function() {
                var card = container.children[idx];
                if (card) {
                    container.scrollTo({
                        left: card.offsetLeft - 16,
                        behavior: 'smooth'
                    });
                }
            });
        });
    });
});

function openClientModal(clientData)
{
    document.getElementById('client_detail_name').textContent = clientData.u_fname + ' ' + clientData.u_lname;
    document.getElementById('client_detail_company').textContent = clientData.u_company_name ? clientData.u_company_name : 'N/A';
    document.getElementById('client_detail_email').textContent = clientData.u_email ? clientData.u_email : 'N/A';
    document.getElementById('client_detail_mobile').textContent = clientData.u_mobile ? clientData.u_mobile : 'N/A';
    
    var address = clientData.u_address || '';
    var addressEl = document.getElementById('client_detail_address');
    if (address && address !== 'N/A') {
        addressEl.innerText = address + ' ';
        addressEl.href = 'https://www.google.com/maps/search/?api=1&query=' + encodeURIComponent(address);
        addressEl.innerHTML += '<i class="ri-map-pin-line align-middle ms-1"></i>';
        addressEl.style.pointerEvents = 'auto';
    } else {
        addressEl.innerText = 'N/A';
        addressEl.removeAttribute('href');
        addressEl.style.pointerEvents = 'none';
    }
    
    var modalEl = document.getElementById('ClientDetailsModal');
    document.body.appendChild(modalEl); // Move to body to prevent backdrop/blur issues
    var modal = new bootstrap.Modal(modalEl);
    modal.show();
}

function toggleLogs(sno) {
    var row = document.getElementById('logs-row-' + sno);
    var btn = document.getElementById('toggle-btn-' + sno);
    if (row.style.display === 'none') {
        row.style.display = 'table-row';
        btn.innerHTML = '<i class="ri-subtract-line"></i> Hide Logs';
        btn.classList.replace('btn-soft-primary', 'btn-soft-danger');
    } else {
        row.style.display = 'none';
        btn.innerHTML = '<i class="ri-add-line"></i> View Logs';
        btn.classList.replace('btn-soft-danger', 'btn-soft-primary');
    }
}

function toggleMobileLogs(sno) {
    var container = document.getElementById('mobile-logs-container-' + sno);
    var btn = document.getElementById('mobile-toggle-btn-' + sno);
    if (container.style.display === 'none') {
        container.style.display = 'block';
        btn.innerHTML = '<i class="ri-subtract-line align-middle me-1"></i> Hide Logs';
        btn.classList.replace('btn-soft-primary', 'btn-soft-danger');
    } else {
        container.style.display = 'none';
        btn.innerHTML = '<i class="ri-add-line align-middle me-1"></i> View Logs';
        btn.classList.replace('btn-soft-danger', 'btn-soft-primary');
    }
}
</script>

<!-- CLIENT DETAILS MODAL -->
<div class="modal fade" id="ClientDetailsModal">
<div class="modal-dialog">
<div class="modal-content">
    <div class="modal-header">
        <h5 class="modal-title"><i class="ri-user-search-line align-middle me-1"></i> Client Details</h5>
        <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
    </div>
    <div class="modal-body p-4">
        <table class="table table-sm table-borderless mb-0">
            <tbody>
                <tr style="border-bottom: 1px solid rgba(226, 232, 240, 0.5);">
                    <td class="fw-semibold text-muted text-uppercase py-2" style="font-size: 11px; width: 35%;">Client Name:</td>
                    <td id="client_detail_name" class="fw-bold text-dark py-2"></td>
                </tr>
                <tr style="border-bottom: 1px solid rgba(226, 232, 240, 0.5);">
                    <td class="fw-semibold text-muted text-uppercase py-2" style="font-size: 11px;">Company:</td>
                    <td id="client_detail_company" class="py-2"></td>
                </tr>
                <tr style="border-bottom: 1px solid rgba(226, 232, 240, 0.5);">
                    <td class="fw-semibold text-muted text-uppercase py-2" style="font-size: 11px;">Email Address:</td>
                    <td id="client_detail_email" class="py-2"></td>
                </tr>
                <tr style="border-bottom: 1px solid rgba(226, 232, 240, 0.5);">
                    <td class="fw-semibold text-muted text-uppercase py-2" style="font-size: 11px;">Mobile:</td>
                    <td id="client_detail_mobile" class="py-2"></td>
                </tr>
                <tr>
                    <td class="fw-semibold text-muted text-uppercase py-2" style="font-size: 11px;">Address:</td>
                    <td class="py-2"><a id="client_detail_address" href="#" target="_blank" class="text-primary fw-bold"></a></td>
                </tr>
            </tbody>
        </table>
    </div>
    <div class="modal-footer">
        <button type="button" class="btn btn-light" data-bs-dismiss="modal">Close</button>
    </div>
</div>
</div>
</div>

</div>
</div>
</div>

<?php include('footer.php'); ?>