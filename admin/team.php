<?php include('header.php'); 
require_once __DIR__ . '/../includes/rbac_helper.php';
rbac_ensure_seeded($con);

$all_roles = [];
$rq = mysqli_query($con, "SELECT id, role_name FROM `roles` WHERE status = 1 ORDER BY is_system DESC, role_name ASC");
if ($rq) {
    while ($r = mysqli_fetch_assoc($rq)) {
        $all_roles[] = $r;
    }
}

$team_roles_map = [];
$tr_q = mysqli_query($con, "SELECT trm.team_id, r.id AS role_id, r.role_name FROM `team_role_map` trm INNER JOIN `roles` r ON r.id = trm.role_id");
if ($tr_q) {
    while ($tr = mysqli_fetch_assoc($tr_q)) {
        $tid = (int)$tr['team_id'];
        $team_roles_map[$tid]['ids'][] = (int)$tr['role_id'];
        $team_roles_map[$tid]['names'][] = $tr['role_name'];
    }
}

$all_managers = [];
$mgr_q = mysqli_query($con, "SELECT sno, fname, lname, email FROM `manager` WHERE status != '0' ORDER BY fname ASC, lname ASC");
if ($mgr_q) {
    while ($mg = mysqli_fetch_assoc($mgr_q)) {
        $all_managers[] = $mg;
    }
}

$team_members_map = [];
$tmm_q = mysqli_query($con, "SELECT team_id, manager_id FROM `team_member` WHERE status = 1");
if ($tmm_q) {
    while ($tmm = mysqli_fetch_assoc($tmm_q)) {
        $team_members_map[(int)$tmm['team_id']][] = (int)$tmm['manager_id'];
    }
}

// FETCH Teams with member counts
$teams_q = mysqli_query($con, "
    SELECT t.*, 
           COUNT(tm.id) as total_members,
           SUM(CASE WHEN tm.role = 'team_lead' THEN 1 ELSE 0 END) as lead_count
    FROM `team` t
    LEFT JOIN `team_member` tm ON t.id = tm.team_id AND tm.status = 1
    GROUP BY t.id
    ORDER BY t.id DESC
");

// INSERT + UPDATE TEAM
if(isset($_POST['save_team']))
{
    verify_csrf();
    $team_id     = isset($_POST['team_id']) ? intval($_POST['team_id']) : 0;
    $name        = trim($_POST['name']);
    $description = trim($_POST['description']);
    $status      = isset($_POST['status']) ? intval($_POST['status']) : 1;
    $selected_roles = array_values(array_unique(array_filter(array_map('intval', $_POST['team_role_ids'] ?? []), fn($v) => $v > 0)));

    if(empty($name)) {
        echo "<script>alert('Team name is required.');window.location.href='team.php';</script>";
        exit;
    }

    if($team_id == 0) 
    {
        $stmt = $con->prepare("INSERT INTO `team` (name, description, created_by, created_by_type, status, created_at) VALUES (?, ?, ?, 'admin', ?, NOW())");
        $stmt->bind_param("ssii", $name, $description, $u_user_id, $status);
        $stmt->execute();
        $new_tid = (int)$con->insert_id;
        $stmt->close();

        if ($new_tid > 0 && function_exists('ensure_entity_arn')) {
            ensure_entity_arn($con, 'team', $new_tid, ['name' => $name]);
        }
        $team_id = $new_tid;
    } 
    else 
    {
        $stmt = $con->prepare("UPDATE `team` SET name=?, description=?, status=? WHERE id=?");
        $stmt->bind_param("ssii", $name, $description, $status, $team_id);
        $stmt->execute();
        $stmt->close();

        if (function_exists('ensure_entity_arn')) {
            ensure_entity_arn($con, 'team', $team_id, ['name' => $name]);
        }
    }

    if ($team_id > 0) {
        $del_tr = $con->prepare("DELETE FROM `team_role_map` WHERE team_id = ?");
        $del_tr->bind_param("i", $team_id);
        $del_tr->execute();
        $del_tr->close();

        if (!empty($selected_roles)) {
            $admin_id = (int)($u_user_id ?? 1);
            $ins_tr = $con->prepare("INSERT INTO `team_role_map` (team_id, role_id, assigned_by_type, assigned_by_id) VALUES (?, ?, 'Admin', ?)");
            foreach ($selected_roles as $rid) {
                $ins_tr->bind_param("iii", $team_id, $rid, $admin_id);
                $ins_tr->execute();
            }
            $ins_tr->close();
        }

        // Sync multi-manager team members if submitted
        if (isset($_POST['sync_team_managers'])) {
            $selected_mgrs = array_values(array_unique(array_filter(array_map('intval', $_POST['team_manager_ids'] ?? []), fn($v) => $v > 0)));
            $deact_tm = $con->prepare("UPDATE `team_member` SET status = 0 WHERE team_id = ?");
            $deact_tm->bind_param("i", $team_id);
            $deact_tm->execute();
            $deact_tm->close();

            if (!empty($selected_mgrs)) {
                $chk_tm = $con->prepare("SELECT id FROM `team_member` WHERE team_id = ? AND manager_id = ? LIMIT 1");
                $upd_tm = $con->prepare("UPDATE `team_member` SET status = 1 WHERE id = ?");
                $ins_tm = $con->prepare("INSERT INTO `team_member` (team_id, manager_id, role, status, joined_at) VALUES (?, ?, 'member', 1, NOW())");
                foreach ($selected_mgrs as $mid) {
                    $chk_tm->bind_param("ii", $team_id, $mid);
                    $chk_tm->execute();
                    $ex = $chk_tm->get_result()->fetch_assoc();
                    if ($ex) {
                        $tmid = (int)$ex['id'];
                        $upd_tm->bind_param("i", $tmid);
                        $upd_tm->execute();
                    } else {
                        $ins_tm->bind_param("ii", $team_id, $mid);
                        $ins_tm->execute();
                        $new_tmid = (int)$ins_tm->insert_id;
                        if ($new_tmid > 0 && function_exists('ensure_entity_arn')) {
                            ensure_entity_arn($con, 'team_member', $new_tmid, ['role' => 'member']);
                        }
                    }
                }
                $chk_tm->close();
                $upd_tm->close();
                $ins_tm->close();
            }
        }
    }

    echo "<script>window.location.href='team.php';</script>";
    exit;
}

// TOGGLE STATUS
if(isset($_GET['toggle_status']) && isset($_GET['id']))
{
    $tid = intval($_GET['id']);
    $new_st = intval($_GET['toggle_status']);
    $stmt = $con->prepare("UPDATE `team` SET status=? WHERE id=?");
    $stmt->bind_param("ii", $new_st, $tid);
    $stmt->execute();
    $stmt->close();
    echo "<script>window.location.href='team.php';</script>";
    exit;
}

// DELETE TEAM (Safe guard: check active tickets)
if(isset($_GET['delete_id']))
{
    $del_id = intval($_GET['delete_id']);
    $t_chk = mysqli_query($con, "SELECT COUNT(*) FROM `ticket` WHERE team_id=$del_id");
    $active_tkts = mysqli_fetch_row($t_chk)[0];

    if($active_tkts > 0) {
        echo "<script>alert('Cannot delete team: $active_tkts ticket(s) are currently associated with this team.');window.location.href='team.php';</script>";
        exit;
    }

    // Delete members then team
    $stmt_m = $con->prepare("DELETE FROM `team_member` WHERE team_id=?");
    $stmt_m->bind_param("i", $del_id);
    $stmt_m->execute();
    $stmt_m->close();

    $stmt_t = $con->prepare("DELETE FROM `team` WHERE id=?");
    $stmt_t->bind_param("i", $del_id);
    $stmt_t->execute();
    $stmt_t->close();

    echo "<script>window.location.href='team.php';</script>";
    exit;
}
?>

<div class="main-content">
<div class="page-content">
<div class="container-fluid">

    <div class="d-flex align-items-center justify-content-between mb-4">
        <div>
            <h4 class="mb-1" style="font-weight: 700;">Workforce Teams & Groups</h4>
            <p class="text-muted mb-0 fs-13">Organize managers into field engineering and support teams with granular role permissions.</p>
        </div>
        <div>
            <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#teamModal" onclick="openAddTeamModal()">
                <i class="ri-add-line align-bottom me-1"></i> Create New Team
            </button>
        </div>
    </div>

    <div class="row">
        <div class="col-12">
            <div class="card">
                <div class="card-body">
                    <table id="example" class="table table-bordered dt-responsive nowrap table-striped align-middle" style="width:100%">
                        <thead class="table-light">
                            <tr>
                                <th style="width: 50px;">S.No</th>
                                <th>Team Name</th>
                                <th>ARN</th>
                                <th>Description</th>
                                <th>Team Roles</th>
                                <th style="text-align: center;">Members</th>
                                <th style="text-align: center;">Status</th>
                                <th>Created Date</th>
                                <th style="text-align: center; width: 220px;">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                        <?php
                        $i = 1;
                        while($team = mysqli_fetch_assoc($teams_q)) {
                            $is_active = ((int)$team['status'] === 1);
                        ?>
                            <tr>
                                <td><?php echo $i++; ?></td>
                                <td>
                                    <strong><?php echo htmlspecialchars($team['name'], ENT_QUOTES, 'UTF-8'); ?></strong>
                                    <?php if($team['lead_count'] > 0) { ?>
                                        <span class="badge bg-success-subtle text-success fs-11 ms-1"><?php echo $team['lead_count']; ?> Lead(s)</span>
                                    <?php } ?>
                                </td>
                                <td><code class="fs-11 text-muted"><?php echo htmlspecialchars($team['arn'] ?? 'Pending', ENT_QUOTES, 'UTF-8'); ?></code></td>
                                <td><?php echo htmlspecialchars($team['description'] ?? '-', ENT_QUOTES, 'UTF-8'); ?></td>
                                <td>
                                    <?php
                                    $tid_cur = (int)$team['id'];
                                    $t_rnames = $team_roles_map[$tid_cur]['names'] ?? [];
                                    $t_rids = $team_roles_map[$tid_cur]['ids'] ?? [];
                                    if (!empty($t_rnames)) {
                                        foreach ($t_rnames as $trn) {
                                            echo '<span class="badge bg-primary-subtle text-primary me-1 mb-1">' . htmlspecialchars($trn, ENT_QUOTES, 'UTF-8') . '</span>';
                                        }
                                    } else {
                                        echo '<span class="text-muted fs-12">None</span>';
                                    }
                                    ?>
                                </td>
                                <td style="text-align: center;">
                                    <span class="badge bg-primary-subtle text-primary fs-12 px-2 py-1">
                                        <i class="ri-user-star-line me-1"></i><?php echo (int)$team['total_members']; ?> Member(s)
                                    </span>
                                </td>
                                <td style="text-align: center;">
                                    <?php if($is_active) { ?>
                                        <span class="badge bg-success">Active</span>
                                    <?php } else { ?>
                                        <span class="badge bg-danger">Inactive</span>
                                    <?php } ?>
                                </td>
                                <td><?php echo date('d-M-Y', strtotime($team['created_at'])); ?></td>
                                <td style="text-align: center;">
                                    <!-- Manage Members -->
                                    <a class="btn btn-sm btn-primary" href="team_member.php?team_id=<?php echo $team['id']; ?>" title="Assign & Manage Members">
                                        <i class="ri-user-settings-line me-1"></i> Members
                                    </a>
                                    <!-- Edit Team -->
                                    <?php $t_mids = $team_members_map[(int)$team['id']] ?? []; ?>
                                    <button class="btn btn-sm btn-info" onclick='openEditTeamModal(<?php echo $team['id']; ?>, <?php echo json_encode($team['name']); ?>, <?php echo json_encode($team['description'] ?? ''); ?>, <?php echo (int)$team['status']; ?>, <?php echo json_encode($t_rids); ?>, <?php echo json_encode($t_mids); ?>)'>
                                        <i class="ri-edit-line"></i>
                                    </button>
                                    <!-- Toggle Status -->
                                    <?php if($is_active) { ?>
                                        <a class="btn btn-sm btn-warning" href="team.php?toggle_status=0&id=<?php echo $team['id']; ?>" title="Deactivate Team" onclick="return confirm('Deactivate this team?');">
                                            <i class="ri-pause-circle-line"></i>
                                        </a>
                                    <?php } else { ?>
                                        <a class="btn btn-sm btn-success" href="team.php?toggle_status=1&id=<?php echo $team['id']; ?>" title="Activate Team">
                                            <i class="ri-play-circle-line"></i>
                                        </a>
                                    <?php } ?>
                                    <!-- Delete Team -->
                                    <a class="btn btn-sm btn-danger" href="team.php?delete_id=<?php echo $team['id']; ?>" title="Delete Team" onclick="return confirm('Are you sure you want to permanently delete this team?');">
                                        <i class="ri-delete-bin-line"></i>
                                    </a>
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
</div>

<!-- ADD / EDIT TEAM MODAL -->
<div class="modal fade" id="teamModal" tabindex="-1" aria-labelledby="teamModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <form method="POST">
                <?php echo csrf_field(); ?>
                <input type="hidden" name="team_id" id="modal_team_id" value="0">
                <div class="modal-header">
                    <h5 class="modal-title" id="teamModalLabel">Create New Team</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-3">
                        <label for="modal_team_name" class="form-label">Team Name <span class="text-danger">*</span></label>
                        <input type="text" class="form-control" id="modal_team_name" name="name" required placeholder="e.g. North Zone Field Engineers">
                    </div>
                    <div class="mb-3">
                        <label for="modal_team_desc" class="form-label">Description / Scope</label>
                        <textarea class="form-control" id="modal_team_desc" name="description" rows="3" placeholder="e.g. Handles on-site hardware diagnosis, RAM/disk replacement, and client visits in North Region"></textarea>
                    </div>
                    <div class="mb-3">
                        <label for="modal_team_status" class="form-label">Status</label>
                        <select class="form-select" id="modal_team_status" name="status">
                            <option value="1">Active</option>
                            <option value="0">Inactive</option>
                        </select>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold">Assign Roles to Team (Inherited by all members)</label>
                        <div class="border rounded p-2 bg-light" style="max-height:140px; overflow-y:auto;">
                            <div class="row g-2">
                                <?php foreach ($all_roles as $rl) { ?>
                                    <div class="col-md-6">
                                        <div class="form-check">
                                            <input class="form-check-input team-role-chk" type="checkbox" name="team_role_ids[]" value="<?php echo (int)$rl['id']; ?>" id="team_role_<?php echo (int)$rl['id']; ?>">
                                            <label class="form-check-label" for="team_role_<?php echo (int)$rl['id']; ?>">
                                                <?php echo htmlspecialchars($rl['role_name'], ENT_QUOTES, 'UTF-8'); ?>
                                            </label>
                                        </div>
                                    </div>
                                <?php } ?>
                            </div>
                        </div>
                    </div>
                    <div class="mb-2">
                        <input type="hidden" name="sync_team_managers" value="1">
                        <label class="form-label fw-semibold">Add / Manage Team Managers (Multiple Allowed)</label>
                        <div class="border rounded p-2 bg-light" style="max-height:160px; overflow-y:auto;">
                            <div class="row g-2">
                                <?php foreach ($all_managers as $mg) { ?>
                                    <div class="col-md-6">
                                        <div class="form-check">
                                            <input class="form-check-input team-mgr-chk" type="checkbox" name="team_manager_ids[]" value="<?php echo (int)$mg['sno']; ?>" id="team_mgr_<?php echo (int)$mg['sno']; ?>">
                                            <label class="form-check-label fs-12" for="team_mgr_<?php echo (int)$mg['sno']; ?>">
                                                <?php echo htmlspecialchars(trim($mg['fname'] . ' ' . $mg['lname']), ENT_QUOTES, 'UTF-8'); ?>
                                            </label>
                                        </div>
                                    </div>
                                <?php } ?>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" name="save_team" class="btn btn-primary" id="modal_submit_btn">Save Team</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
function openAddTeamModal() {
    document.getElementById('teamModalLabel').innerText = 'Create New Team';
    document.getElementById('modal_team_id').value = '0';
    document.getElementById('modal_team_name').value = '';
    document.getElementById('modal_team_desc').value = '';
    document.getElementById('modal_team_status').value = '1';
    document.getElementById('modal_submit_btn').innerText = 'Create Team';
    document.querySelectorAll('.team-role-chk').forEach(function(el) { el.checked = false; });
    document.querySelectorAll('.team-mgr-chk').forEach(function(el) { el.checked = false; });
}

function openEditTeamModal(id, name, desc, status, roleIds, memberIds) {
    document.getElementById('teamModalLabel').innerText = 'Edit Team Details';
    document.getElementById('modal_team_id').value = id;
    document.getElementById('modal_team_name').value = name;
    document.getElementById('modal_team_desc').value = desc;
    document.getElementById('modal_team_status').value = status;
    document.getElementById('modal_submit_btn').innerText = 'Update Team';
    document.querySelectorAll('.team-role-chk').forEach(function(el) {
        el.checked = Array.isArray(roleIds) && roleIds.indexOf(parseInt(el.value)) !== -1;
    });
    document.querySelectorAll('.team-mgr-chk').forEach(function(el) {
        el.checked = Array.isArray(memberIds) && memberIds.indexOf(parseInt(el.value)) !== -1;
    });
    var myModal = new bootstrap.Modal(document.getElementById('teamModal'));
    myModal.show();
}
</script>

<?php include('footer.php'); ?>
