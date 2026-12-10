<?php include('header.php'); ?>

<?php
// FETCH tickets + manager name + call_type
$cat = mysqli_query($con, "
    SELECT t.*, m.fname, m.lname,
           u.fname AS owner_fname, u.lname AS owner_lname, u.company_name AS owner_company,
           ct.id as call_type_id, ct.name as call_type_name, ct.color as call_type_color, ct.icon as call_type_icon
    FROM ticket t 
    LEFT JOIN manager m ON t.assigned_id = m.sno
    LEFT JOIN user u ON t.user_id = u.sno
    LEFT JOIN call_type ct ON t.call_type_id = ct.id
    WHERE t.status='2' 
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

    <div class="d-flex justify-content-between align-items-center mb-4">
        <h4 class="mb-0">Resolved Tickets</h4>
    </div>

<div class="card">
<div class="card-body">

<div class="table-responsive">
    <table id="example" class="table table-bordered dt-responsive nowrap table-striped align-middle" style="width:100%">
    <thead>
    <tr>
    <th>Action</th>
    <th>S.No</th>
    <th>Ticket ID</th>
    <th>Client / Owner</th>
    <th>Date</th>
    <th>Status</th>
    <th>Activity Count</th>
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
        <?php if (!empty($row['owner_fname'])) { ?>
            <strong><?php echo htmlspecialchars($row['owner_fname'] . ' ' . $row['owner_lname']); ?></strong>
            <?php if (!empty($row['owner_company'])) { echo '<br><small class="text-muted">' . htmlspecialchars($row['owner_company']) . '</small>'; } ?>
        <?php } else { ?>
            <span class="text-muted italic">N/A</span>
        <?php } ?>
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
    
    <td>
        <span class="badge bg-light text-dark fs-12 border"><?php echo $log_count; ?> Activities</span>
    </td>
    
    </tr>

    <!-- Collapsible logs container row -->
    <tr id="logs-row-<?php echo $row['sno']; ?>" class="bg-light-subtle" style="display: none;">
        <td colspan="7">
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

</div>
</div>

</div>
</div>
</div>

<script>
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
</script>

<?php include('footer.php'); ?>