<?php include('header.php');

// Handle deletion of single notification
if (isset($_GET['delete_id'])) {
    $did = mysqli_real_escape_string($con, $_GET['delete_id']);
    mysqli_query($con, "DELETE FROM notifications WHERE sno='$did' AND user_type='$user_type' AND user_id='$u_user_id'");
    echo "<script>window.location.href='notifications.php';</script>";
    exit;
}

// Handle clear all
if (isset($_GET['clear_all'])) {
    mysqli_query($con, "DELETE FROM notifications WHERE user_type='$user_type' AND user_id='$u_user_id'");
    echo "<script>window.location.href='notifications.php';</script>";
    exit;
}

// Fetch filter
$filter = isset($_GET['filter']) ? $_GET['filter'] : 'all';
$where = "user_type='$user_type' AND user_id='$u_user_id'";
if ($filter == 'unread') {
    $where .= " AND is_read='0'";
} elseif ($filter == 'read') {
    $where .= " AND is_read='1'";
}

$notifs = mysqli_query($con, "SELECT * FROM notifications WHERE $where ORDER BY sno DESC");
?>

<div class="main-content">
    <div class="page-content">
        <div class="container-fluid">

            <!-- Title Section -->
            <div class="d-flex align-items-center mb-4">
                <div class="flex-grow-1">
                    <h4 class="mb-1" style="font-weight: 700; font-family: 'Outfit', sans-serif !important;">Notification Center</h4>
                    <p class="text-muted mb-0 fs-13">View and manage all system alerts and updates.</p>
                </div>
                <div class="flex-shrink-0">
                    <a href="?clear_all=1" class="btn btn-outline-danger btn-sm" style="border-radius: 8px;" onclick="return confirm('Are you sure you want to delete all notifications?');">
                        <i class="ri-delete-bin-line align-middle me-1"></i> Clear All History
                    </a>
                </div>
            </div>

            <!-- Content -->
            <div class="row">
                <div class="col-xxl-9 col-lg-12">
                    <!-- Filters -->
                    <div class="card mb-3 border-0 shadow-sm" style="border-radius: 12px;">
                        <div class="card-body p-3">
                            <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
                                <div class="d-flex gap-2">
                                    <a href="notifications.php?filter=all" class="btn btn-sm <?php echo $filter=='all'?'btn-primary':'btn-light'; ?>" style="border-radius:8px;">All</a>
                                    <a href="notifications.php?filter=unread" class="btn btn-sm <?php echo $filter=='unread'?'btn-primary':'btn-light'; ?>" style="border-radius:8px;">Unread</a>
                                    <a href="notifications.php?filter=read" class="btn btn-sm <?php echo $filter=='read'?'btn-primary':'btn-light'; ?>" style="border-radius:8px;">Read</a>
                                </div>
                                <?php if ($unread_count > 0) { ?>
                                <a href="?mark_all_read=1" class="btn btn-sm btn-soft-primary" style="border-radius:8px;">
                                    <i class="ri-check-double-line me-1"></i> Mark All as Read
                                </a>
                                <?php } ?>
                            </div>
                        </div>
                    </div>

                    <!-- Notification List -->
                    <div class="card border-0 shadow-sm" style="border-radius: 12px;">
                        <div class="card-body p-0" id="notification-container">
                            <?php if (mysqli_num_rows($notifs) > 0) { ?>
                                <div class="list-group list-group-flush">
                                    <?php while ($notif = mysqli_fetch_array($notifs)) {
                                        $is_unread = $notif['is_read'] == 0;
                                        // Pick icon based on title keywords
                                        $ntitle = strtolower($notif['title']);
                                        if (strpos($ntitle,'assign') !== false) $nicon = 'ri-user-received-2-line';
                                        elseif (strpos($ntitle,'message') !== false || strpos($ntitle,'chat') !== false) $nicon = 'ri-message-3-line';
                                        elseif (strpos($ntitle,'closed') !== false || strpos($ntitle,'close') !== false) $nicon = 'ri-checkbox-circle-line';
                                        elseif (strpos($ntitle,'problem') !== false || strpos($ntitle,'vendor') !== false) $nicon = 'ri-alert-line';
                                        elseif (strpos($ntitle,'new ticket') !== false || strpos($ntitle,'registered') !== false) $nicon = 'ri-ticket-2-line';
                                        elseif (strpos($ntitle,'remark') !== false) $nicon = 'ri-file-text-line';
                                        else $nicon = 'ri-notification-3-line';
                                    ?>
                                    <div class="list-group-item list-group-item-action d-flex align-items-start gap-3 p-3 border-bottom border-light" 
                                         style="transition: background-color 0.2s; <?php echo $is_unread ? 'background-color: rgba(79, 70, 229, 0.04);' : ''; ?>">
                                        <div class="flex-shrink-0">
                                            <span class="avatar-title rounded-circle <?php echo $is_unread ? 'bg-primary text-white' : 'bg-light text-primary'; ?>" 
                                                  style="width: 40px; height: 40px; display: flex; align-items: center; justify-content: center; font-size: 18px;">
                                                <i class="<?php echo $nicon; ?>"></i>
                                            </span>
                                        </div>
                                        <div class="flex-grow-1">
                                            <div class="d-flex justify-content-between align-items-center mb-1">
                                                <h6 class="mb-0 <?php echo $is_unread ? 'fw-bold text-primary' : 'fw-semibold text-dark'; ?> fs-14" style="font-family: 'Outfit', sans-serif !important;"><?php echo htmlspecialchars($notif['title']); ?></h6>
                                                <small class="text-muted fs-11"><i class="ri-time-line me-1"></i><?php echo date('h:i A, d M Y', strtotime($notif['date_time'])); ?></small>
                                            </div>
                                            <p class="mb-2 text-muted fs-13" style="line-height:1.5; font-family: 'Outfit', sans-serif !important;"><?php echo htmlspecialchars($notif['message']); ?></p>
                                            <div class="d-flex gap-2">
                                                <a href="read_notification.php?id=<?php echo $notif['sno']; ?>&redirect=<?php echo urlencode($notif['link']); ?>" class="btn btn-sm btn-soft-primary fs-11 py-1" style="border-radius: 6px;">
                                                    <i class="ri-eye-line me-1 align-middle"></i> View Details
                                                </a>
                                                <a href="?delete_id=<?php echo $notif['sno']; ?>" class="btn btn-sm btn-light text-danger fs-11 py-1" style="border-radius: 6px;" onclick="return confirm('Are you sure you want to delete this notification?');">
                                                    <i class="ri-delete-bin-line align-middle"></i>
                                                </a>
                                            </div>
                                        </div>
                                    </div>
                                    <?php } ?>
                                </div>
                            <?php } else { ?>
                                <div class="text-center py-5">
                                    <i class="ri-notification-off-line fs-48 text-muted mb-3 d-block"></i>
                                    <h5 class="text-dark fw-bold" style="font-family: 'Outfit', sans-serif !important;">No Notifications Found</h5>
                                    <p class="text-muted fs-13 mb-0">There are no notifications matching your current filter.</p>
                                </div>
                            <?php } ?>
                        </div>
                    </div>
                </div>
            </div>

        </div>
    </div>
</div>


<!-- AUTO REFRESH SCRIPT -->
<script>
    document.addEventListener("DOMContentLoaded", function() {
        let isFetching = false;
        // Run every 5 seconds (5000 milliseconds)
        setInterval(async function() {
            if (isFetching) return;
            isFetching = true;
            try {
                // Fetch the current page URL (preserves unread/read filters)
                const response = await fetch(window.location.href);
                const htmlText = await response.text();
                
                // Parse the fetched HTML
                const parser = new DOMParser();
                const doc = parser.parseFromString(htmlText, 'text/html');
                
                // Get the updated notification container from the fetched page
                const newContent = doc.getElementById('notification-container');
                const currentContainer = document.getElementById('notification-container');
                
                // Swap the old content with the new content seamlessly
                if (newContent && currentContainer) {
                    currentContainer.innerHTML = newContent.innerHTML;
                }
            } catch (error) {
                console.error("Error refreshing notifications:", error);
            } finally {
                isFetching = false;
            }
        }, 5000);
    });
</script>


<?php include('footer.php'); ?>
