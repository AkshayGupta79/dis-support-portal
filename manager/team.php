<?php include('header.php'); 
if (!has_perm('teams', 'view') && !has_perm('team_members', 'view')) {
    require_perm('teams', 'view');
}

$can_manage_any_team = (has_perm('teams', 'create') || has_perm('teams', 'edit'));

// FETCH Teams that this manager belongs to (or all active teams if global team admin)
if($can_manage_any_team) {
    $teams_q = mysqli_query($con, "
        SELECT t.*, 
               COUNT(tm.id) as total_members,
               SUM(CASE WHEN tm.manager_id = $u_user_id THEN 1 ELSE 0 END) as is_member
        FROM `team` t
        LEFT JOIN `team_member` tm ON t.id = tm.team_id AND tm.status = 1
        WHERE t.status = 1
        GROUP BY t.id
        ORDER BY t.name ASC
    ");
} else {
    $teams_q = mysqli_query($con, "
        SELECT t.*, 
               COUNT(tm2.id) as total_members,
               1 as is_member
        FROM `team` t
        INNER JOIN `team_member` tm ON t.id = tm.team_id AND tm.manager_id = $u_user_id AND tm.status = 1
        LEFT JOIN `team_member` tm2 ON t.id = tm2.team_id AND tm2.status = 1
        WHERE t.status = 1
        GROUP BY t.id
        ORDER BY t.name ASC
    ");
}

// IF MANAGER HAS TEAM ADMIN PRIVILEGE: HANDLE CREATE / EDIT TEAM
if(isset($_POST['save_team']))
{
    $team_id     = isset($_POST['team_id']) ? intval($_POST['team_id']) : 0;
    require_perm('teams', $team_id === 0 ? 'create' : 'edit');
    $name        = trim($_POST['name']);
    $description = trim($_POST['description']);

    if(!empty($name)) {
        if($team_id == 0) {
            $stmt = $con->prepare("INSERT INTO `team` (name, description, created_by, created_by_type, status, created_at) VALUES (?, ?, ?, 'manager', 1, NOW())");
            $stmt->bind_param("ssi", $name, $description, $u_user_id);
            $stmt->execute();
            $new_tid = (int)$con->insert_id;
            $stmt->close();

            // Auto-add creator as team_lead
            $ins_tm = $con->prepare("INSERT INTO `team_member` (team_id, manager_id, role, can_diagnose, can_assign_tickets, can_manage_vendors, can_approve_quotations, can_manage_teams, can_view_reports, can_create_tickets, status, joined_at) VALUES (?, ?, 'team_lead', 1, 1, 1, 1, 1, 1, 1, 1, NOW())");
            $ins_tm->bind_param("ii", $new_tid, $u_user_id);
            $ins_tm->execute();
            $ins_tm->close();

            if($new_tid > 0 && function_exists('ensure_entity_arn')) {
                ensure_entity_arn($con, 'team', $new_tid, ['name' => $name]);
            }
        } else {
            $stmt = $con->prepare("UPDATE `team` SET name=?, description=? WHERE id=?");
            $stmt->bind_param("ssi", $name, $description, $team_id);
            $stmt->execute();
            $stmt->close();

            if(function_exists('ensure_entity_arn')) {
                ensure_entity_arn($con, 'team', $team_id, ['name' => $name]);
            }
        }
    }
    echo "<script>window.location.href='team.php';</script>";
    exit;
}
?>

<div class="main-content">
<div class="page-content">
<div class="container-fluid">

    <div class="d-flex align-items-center justify-content-between mb-4">
        <div>
            <h4 class="mb-1" style="font-weight: 700;">My Workforce Teams & Groups</h4>
            <p class="text-muted mb-0 fs-13">View your team assignments, regional dispatch squads, and colleague capabilities.</p>
        </div>
        <div>
            <?php if($can_manage_any_team) { ?>
                <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#managerTeamModal" onclick="openAddTeamModal()">
                    <i class="ri-add-line align-bottom me-1"></i> Create New Team
                </button>
            <?php } ?>
        </div>
    </div>

    <div class="row">
        <?php 
        $has_teams = false;
        while($team = mysqli_fetch_assoc($teams_q)) { 
            $has_teams = true;
            $tid = (int)$team['id'];
            // Fetch team members list for card display
            $mem_stmt = $con->prepare("
                SELECT tm.*, m.fname, m.lname, m.email, m.mobile
                FROM `team_member` tm
                INNER JOIN `manager` m ON tm.manager_id = m.sno
                WHERE tm.team_id = ? AND tm.status = 1
                ORDER BY (tm.role = 'team_lead') DESC, tm.id ASC
            ");
            $mem_stmt->bind_param("i", $tid);
            $mem_stmt->execute();
            $members_res = $mem_stmt->get_result();
        ?>
            <div class="col-xl-6 col-lg-12 mb-4">
                <div class="card h-100 border shadow-none">
                    <div class="card-header d-flex justify-content-between align-items-center bg-light-subtle py-3">
                        <div>
                            <h5 class="card-title mb-0 fw-bold"><?php echo htmlspecialchars($team['name'], ENT_QUOTES, 'UTF-8'); ?></h5>
                            <span class="fs-12 text-muted">ARN: <code class="fs-11"><?php echo htmlspecialchars($team['arn'] ?? 'Pending', ENT_QUOTES, 'UTF-8'); ?></code></span>
                        </div>
                        <div class="d-flex align-items-center gap-2">
                            <span class="badge bg-primary fs-12 px-2 py-1">
                                <i class="ri-user-star-line me-1"></i><?php echo (int)$team['total_members']; ?> Member(s)
                            </span>
                            <?php if (has_perm('team_members', 'view')) { ?>
                                <a href="team_member.php?team_id=<?php echo (int)$team['id']; ?>" class="btn btn-sm btn-outline-primary">
                                    <i class="ri-user-settings-line me-1"></i> Members &amp; Roles
                                </a>
                            <?php } ?>
                        </div>
                    </div>
                    <div class="card-body">
                        <p class="text-muted fs-13 mb-3"><?php echo htmlspecialchars($team['description'] ?: 'General field engineering & customer support team.', ENT_QUOTES, 'UTF-8'); ?></p>

                        <h6 class="fs-12 text-uppercase text-muted fw-semibold mb-2">Team Roster & Roles</h6>
                        <div class="list-group list-group-flush border-top border-bottom mb-3">
                            <?php 
                            if($members_res->num_rows === 0) {
                                echo "<div class='text-muted fs-12 py-2'>No active members assigned yet.</div>";
                            }
                            while($m = $members_res->fetch_assoc()) { 
                                $is_me = ($m['manager_id'] == $u_user_id);
                                $role_badge = ($m['role'] === 'team_lead') ? 'bg-success' : (($m['role'] === 'field_engineer') ? 'bg-info' : 'bg-secondary');
                                $role_name = ucfirst(str_replace('_', ' ', $m['role']));
                            ?>
                                <div class="list-group-item d-flex justify-content-between align-items-center px-0 py-2">
                                    <div>
                                        <strong><?php echo htmlspecialchars($m['fname'] . ' ' . $m['lname'], ENT_QUOTES, 'UTF-8'); ?></strong>
                                        <?php if($is_me) { ?><span class="badge bg-primary-subtle text-primary fs-10 ms-1">You</span><?php } ?>
                                        <div class="fs-11 text-muted">
                                            <i class="ri-phone-line me-1"></i><?php echo htmlspecialchars($m['mobile'], ENT_QUOTES, 'UTF-8'); ?> 
                                            &bull; <i class="ri-mail-line ms-1 me-1"></i><?php echo htmlspecialchars($m['email'], ENT_QUOTES, 'UTF-8'); ?>
                                        </div>
                                    </div>
                                    <div class="text-end">
                                        <span class="badge <?php echo $role_badge; ?> fs-11 px-2"><?php echo $role_name; ?></span>
                                        <div class="d-flex gap-1 justify-content-end mt-1">
                                            <?php if($m['can_diagnose']) { ?><span class="badge bg-light text-primary border fs-10" title="Field Diagnosis"><i class="ri-stethoscope-line"></i></span><?php } ?>
                                            <?php if($m['can_assign_tickets']) { ?><span class="badge bg-light text-info border fs-10" title="Call Assignment"><i class="ri-user-shared-line"></i></span><?php } ?>
                                            <?php if($m['can_manage_vendors']) { ?><span class="badge bg-light text-warning border fs-10" title="Vendor Management"><i class="ri-store-2-line"></i></span><?php } ?>
                                        </div>
                                    </div>
                                </div>
                            <?php } ?>
                        </div>
                    </div>
                </div>
            </div>
        <?php } 
        if(!$has_teams) {
        ?>
            <div class="col-12">
                <div class="card p-5 text-center">
                    <i class="ri-group-line fs-1 text-muted mb-3"></i>
                    <h5>No Teams Assigned</h5>
                    <p class="text-muted">You are not currently assigned to any team. Contact an Administrator to join a squad.</p>
                </div>
            </div>
        <?php } ?>
    </div>

</div>
</div>
</div>

<!-- MODAL FOR MANAGER TEAM CREATION (IF PRIVILEGED) -->
<?php if($can_manage_any_team) { ?>
<div class="modal fade" id="managerTeamModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <form method="POST">
                <input type="hidden" name="team_id" id="mgr_team_id" value="0">
                <div class="modal-header">
                    <h5 class="modal-title" id="mgrTeamModalLabel">Create New Team</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label class="form-label">Team Name <span class="text-danger">*</span></label>
                        <input type="text" class="form-control" name="name" required placeholder="e.g. South Delhi Diagnostic Squad">
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Description</label>
                        <textarea class="form-control" name="description" rows="3" placeholder="Brief scope and region handled by this team"></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" name="save_team" class="btn btn-primary">Create Team</button>
                </div>
            </form>
        </div>
    </div>
</div>
<script>
function openAddTeamModal() {
    document.getElementById('mgr_team_id').value = '0';
}
</script>
<?php } ?>

<?php include('footer.php'); ?>
