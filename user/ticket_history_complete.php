<?php include('header.php'); 

$ticket_id = mysqli_real_escape_string($con, $_GET['ticket_id'] ?? '');

// IDOR Tenant Guard: Ensure ticket belongs to current user
$tkt_auth_stmt = $con->prepare("SELECT sno, user_id, status FROM ticket WHERE ticket_id = ? AND user_id = ? LIMIT 1");
$tkt_auth_stmt->bind_param("si", $ticket_id, $u_user_id);
$tkt_auth_stmt->execute();
$tkt_auth_res = $tkt_auth_stmt->get_result();
$current_ticket = $tkt_auth_res->fetch_assoc();
$tkt_auth_stmt->close();

if (!$current_ticket) {
    echo "<div class='main-content'><div class='page-content'><div class='container-fluid'><div class='alert alert-danger'>Access Denied: You do not have permission to view this ticket.</div></div></div></div>";
    include('footer.php');
    exit;
}

// FETCH CHAT
$chat = mysqli_query($con,"
SELECT th.*, 
       m.fname AS m_fname, m.lname AS m_lname,
       u.fname AS u_fname, u.lname AS u_lname
FROM ticket_history th
LEFT JOIN manager m ON th.user_type='Manager' AND th.user_id = m.sno
LEFT JOIN user u ON TRIM(th.user_type)='User' AND th.user_id = u.sno
WHERE th.ticket_id='$ticket_id'
ORDER BY th.sno ASC
");



// FETCH PROBLEMS (ONLY ADMIN APPROVED)
$problem = mysqli_query($con,"
SELECT * FROM ticket_problem 
WHERE ticket_id='$ticket_id' AND admin_status=1
ORDER BY sno DESC
");

?>

<div class="main-content">
<div class="page-content">
<div class="container-fluid">

<div class="row">

<!-- CHAT SECTION -->
<div class="col-md-8">
<div class="card">
<div class="card-header">
<div class="d-flex justify-content-between align-items-center">
    <h5>Ticket Chat (<?php echo $ticket_id; ?>)</h5>
</div>
</div>

<div class="card-body chat-conversation-box" style="height:450px; overflow-y:auto;">

<?php while($c=mysqli_fetch_array($chat)) { 

    if($c['user_type']=='Manager' && !empty($c['m_fname'])){
        $name = $c['m_fname']." ".$c['m_lname'];
    } else if($c['user_type']=='User' && !empty($c['u_fname'])){
        $name = $c['u_fname']." ".$c['u_lname'];
    } else {
        $name = $c['user_type']; // fallback
    }

    // Check if this is current user AND same user_type
    $is_me = ($c['user_id'] == $u_user_id && $c['user_type'] == $user_type);
?>

<div class="chat-message-row <?php echo $is_me ? 'justify-content-end' : 'justify-content-start'; ?>">
    <div class="chat-message-bubble <?php echo $is_me ? 'chat-message-sent' : 'chat-message-received'; ?>">
        <div class="chat-message-sender">
            <?php echo $name; ?> 
            <span class="badge bg-soft-light text-muted ms-1" style="font-size: 9px;"><?php echo $c['user_type']; ?></span>
        </div>
        <div class="chat-message-text"><?php echo $c['message']; ?></div>
        <div class="chat-message-time"><?php echo date('h:i A | d-M', strtotime($c['date_time'])); ?></div>
    </div>
</div>

<?php } ?>

</div>

</div>
</div>

<!-- SIDE PANEL -->
<div class="col-md-4">

    
    <!-- PROBLEMS (ACCORDION) -->
    <div class="card mt-3">
        <div class="card-header">
        <h5 class="mb-0">Ticket Problems</h5>
        </div>
    
        <div class="card-body">
        <?php
        if(mysqli_num_rows($problem) > 0)
        {
            $i=0;
            echo '<div class="accordion" id="problemAccordion">';
        
            while($pr=mysqli_fetch_array($problem))
            {
                $i++;
                $cid = "c".$i;
        ?>
        
        <div class="accordion-item mb-2 border rounded">
        
            <h2 class="accordion-header">
                <button class="accordion-button collapsed" data-bs-toggle="collapse" data-bs-target="#<?php echo $cid; ?>">
                    <div class="d-flex justify-content-between w-100">
                        <b><?php echo $pr['vendor_name']; ?></b>
                        <small class="text-muted"><?php echo $pr['date_time']; ?></small>
                    </div>
                </button>
            </h2>
        
            <div id="<?php echo $cid; ?>" class="accordion-collapse collapse" data-bs-parent="#problemAccordion">
                <div class="accordion-body">
        
                    <span class="badge bg-<?php echo ($pr['vendor_status']==1?'success':'secondary'); ?>">
                        <?php echo ($pr['vendor_status']==1?'Active':'Inactive'); ?>
                    </span>
        
                    <p class="mt-2 mb-0"><?php echo nl2br($pr['vendor_remark']); ?></p>
        
                </div>
            </div>
        
        </div>
        
        <?php } echo '</div>'; }
        else {
            echo "<p class='text-muted'>No problems found</p>";
        }
        ?>
        
        </div>
    </div>

</div>

</div>

</div>
</div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
<script>
function toggleInfo()
{
    var x = document.getElementById("infoBox");
    x.style.display = (x.style.display === "none") ? "block" : "none";
}
</script>
