<?php
include('header.php');
require_perm('team_members', 'view');

$team_id = isset($_GET['team_id']) ? (int)$_GET['team_id'] : 0;
if ($team_id <= 0) {
    echo "<script>window.location.href='team.php';</script>";
    exit;
}

$t_stmt = $con->prepare("SELECT * FROM `team` WHERE id = ? LIMIT 1");
$t_stmt->bind_param("i", $team_id);
$t_stmt->execute();
$team = $t_stmt->get_result()->fetch_assoc();
$t_stmt->close();

if (!$team) {
    echo "<script>alert('Team not found.');window.location.href='team.php';</script>";
    exit;
}

// Fetch active roles (with anti-escalation check)
$all_roles = [];
$rq = mysqli_query($con, "SELECT id, role_name FROM `roles` WHERE status = 1 ORDER BY is_system DESC, role_name ASC");
if ($rq) {
    while ($r = mysqli_fetch_assoc($rq)) {
        $r['can_assign'] = true;
        $all_roles[(int)$r['id']] = $r;
    }
}
$rp_q = mysqli_query($con, "SELECT * FROM `role_permissions`");
if ($rp_q) {
    while ($rp = mysqli_fetch_assoc($rp_q)) {
        $rid = (int)$rp['role_id'];
        if (!isset($all_roles[$rid])) continue;
        $mk = $rp['module_key'];
        if (((int)$rp['can_view'] === 1 && !has_perm($mk, 'view')) ||
            ((int)$rp['can_create'] === 1 && !has_perm($mk, 'create')) ||
            ((int)$rp['can_edit'] === 1 && !has_perm($mk, 'edit')) ||
            ((int)$rp['can_delete'] === 1 && !has_perm($mk, 'delete'))) {
            $all_roles[$rid]['can_assign'] = false;
        }
    }
}

// SAVE TEAM ROLES (team_role_map)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_team_roles'])) {
    verify_csrf();
    require_perm('team_members', 'edit');
    $selected_roles = array_values(array_unique(array_filter(array_map('intval', $_POST['team_role_ids'] ?? []), fn($v) => $v > 0)));

    $del = $con->prepare("DELETE FROM `team_role_map` WHERE team_id = ?");
    $del->bind_param("i", $team_id);
    $del->execute();
    $del->close();

    if (!empty($selected_roles)) {
        $ins = $con->prepare("INSERT INTO `team_role_map` (team_id, role_id, assigned_by_type, assigned_by_id) VALUES (?, ?, 'Manager', ?)");
        foreach ($selected_roles as $rid) {
            if (isset($all_roles[$rid]) && $all_roles[$rid]['can_assign']) {
                $ins->bind_param("iii", $team_id, $rid, $u_user_id);
                $ins->execute();
            }
        }
        $ins->close();
    }
    echo "<script>window.location.href='team_member.php?team_id=$team_id&roles_saved=1';</script>";
    exit;
}

// ADD MEMBER TO TEAM (Flat rule: only Managers can be members; a team cannot belong to another team)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['add_member'])) {
    verify_csrf();
    require_perm('team_members', 'create');
    $manager_id = (int)($_POST['manager_id'] ?? 0);
    $role = trim((string)($_POST['role'] ?? 'field_engineer'));
    if ($manager_id > 0) {
        $ins = $con->prepare("INSERT IGNORE INTO `team_member` (team_id, manager_id, role, status, joined_at) VALUES (?, ?, ?, 1, NOW())");
        $ins->bind_param("iis", $team_id, $manager_id, $role);
        $ins->execute();
        $ins->close();
    }
    echo "<script>window.location.href='team_member.php?team_id=$team_id';</script>";
    exit;
}

// REMOVE MEMBER
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['remove_member_id'])) {
    verify_csrf();
    require_perm('team_members', 'delete');
    $rem_id = (int)$_POST['remove_member_id'];
    if ($rem_id > 0) {
        $del = $con->prepare("DELETE FROM `team_member` WHERE id = ? AND team_id = ?");
        $del->bind_param("ii", $rem_id, $team_id);
        $del->execute();
        $del->close();
    }
    echo "<script>window.location.href='team_member.php?team_id=$team_id';</script>";
    exit;
}

// Fetch current team roles
$current_team_role_ids = [];
$tr_stmt = $con->prepare("SELECT role_id FROM `team_role_map` WHERE team_id = ?");
$tr_stmt->bind_param("i", $team_id);
$tr_stmt->execute();
$tr_res = $tr_stmt->get_result();
while ($tr = $tr_res->fetch_assoc()) {
    $current_team_role_ids[] = (int)$tr['role_id'];
}
$tr_stmt->close();

// Fetch team members
$mem_stmt = $con->prepare("
    SELECT tm.*, m.fname, m.lname, m.email, m.mobile
    FROM `team_member` tm
    INNER JOIN `manager` m ON tm.manager_id = m.sno
    WHERE tm.team_id = ?
    ORDER BY (tm.role = 'team_lead') DESC, tm.id DESC
");
$mem_stmt->bind_param("i", $team_id);
$mem_stmt->execute();
$members = $mem_stmt->get_result();

// Fetch available managers not yet in this team
$avail_stmt = $con->prepare("
    SELECT sno, fname, lname, email
    FROM `manager`
    WHERE status = 1 AND sno NOT IN (SELECT manager_id FROM `team_member` WHERE team_id = ?)
    ORDER BY fname ASC
");
$avail_stmt->bind_param("i", $team_id);
$avail_stmt->execute();
$avail_mgrs = $avail_stmt->get_result();
?>

<div class="main-content">
<div class="page-content">
<div class="container-fluid">

    <div class="d-flex align-items-center justify-content-between mb-4">
        <div>
            <h4 class="mb-1 fw-bold">Team Members &amp; Roles: <?php echo htmlspecialchars($team['name'], ENT_QUOTES, 'UTF-8'); ?></h4>
            <p class="text-muted mb-0 fs-13">Managers can belong to multiple teams. Teams cannot belong to other teams.</p>
        </div>
        <a href="team.php" class="btn btn-light"><i class="ri-arrow-left-line me-1"></i> Back to Teams</a>
    </div>

    <?php if (isset($_GET['roles_saved'])) { ?>
        <div class="alert alert-success alert-dismissible fade show">Team roles updated.<button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>
    <?php } ?>

    <div class="row g-4">
        <!-- Team Roles Card -->
        <div class="col-lg-5">
            <div class="card h-100">
                <div class="card-header fw-bold">Assign Roles to Team (Inherited by All Members)</div>
                <div class="card-body">
                    <form method="POST">
                        <?php echo csrf_field(); ?>
                        <?php foreach ($all_roles as $rid => $rl) {
                            $checked = in_array($rid, $current_team_role_ids, true) ? 'checked' : '';
                            $disabled = $rl['can_assign'] ? '' : 'disabled title="Contains permissions you do not hold"';
                        ?>
                            <div class="form-check mb-2">
                                <input class="form-check-input" type="checkbox" name="team_role_ids[]" value="<?php echo $rid; ?>" id="tr_<?php echo $rid; ?>" <?php echo $checked . ' ' . $disabled; ?>>
                                <label class="form-check-label" for="tr_<?php echo $rid; ?>">
                                    <?php echo htmlspecialchars($rl['role_name'], ENT_QUOTES, 'UTF-8'); ?>
                                </label>
                            </div>
                        <?php } ?>
                        <?php if (has_perm('team_members', 'edit')) { ?>
                            <button type="submit" name="save_team_roles" class="btn btn-primary btn-sm mt-2">Save Team Roles</button>
                        <?php } ?>
                    </form>
                </div>
            </div>
        </div>

        <!-- Add Member Card -->
        <div class="col-lg-7">
            <?php if (has_perm('team_members', 'create')) { ?>
            <div class="card mb-3">
                <div class="card-header fw-bold">Add Manager to Team</div>
                <div class="card-body">
                    <form method="POST" class="row g-2 align-items-end">
                        <?php echo csrf_field(); ?>
                        <div class="col-md-6">
                            <label class="form-label">Select Manager</label>
                            <select name="manager_id" class="form-select" required>
                                <option value="">-- Choose Manager --</option>
                                <?php while ($am = $avail_mgrs->fetch_assoc()) { ?>
                                    <option value="<?php echo (int)$am['sno']; ?>">
                                        <?php echo htmlspecialchars($am['fname'] . ' ' . $am['lname'] . ' (' . $am['email'] . ')', ENT_QUOTES, 'UTF-8'); ?>
                                    </option>
                                <?php } ?>
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Team Position</label>
                            <select name="role" class="form-select">
                                <option value="field_engineer">Field Engineer</option>
                                <option value="support_agent">Support Agent</option>
                                <option value="team_lead">Team Lead</option>
                            </select>
                        </div>
                        <div class="col-md-2">
                            <button type="submit" name="add_member" class="btn btn-success w-100">Add</button>
                        </div>
                    </form>
                </div>
            </div>
            <?php } ?>

            <div class="card">
                <div class="card-header fw-bold">Current Team Members</div>
                <div class="card-body">
                    <table class="table table-bordered table-sm align-middle mb-0">
                        <thead class="table-light">
                            <tr><th>Name</th><th>Email</th><th>Position</th><th class="text-center">Action</th></tr>
                        </thead>
                        <tbody>
                        <?php while ($m = $members->fetch_assoc()) { ?>
                            <tr>
                                <td><strong><?php echo htmlspecialchars($m['fname'] . ' ' . $m['lname'], ENT_QUOTES, 'UTF-8'); ?></strong></td>
                                <td><?php echo htmlspecialchars($m['email'], ENT_QUOTES, 'UTF-8'); ?></td>
                                <td><span class="badge bg-info-subtle text-info"><?php echo htmlspecialchars(ucfirst(str_replace('_', ' ', $m['role'])), ENT_QUOTES, 'UTF-8'); ?></span></td>
                                <td class="text-center">
                                    <?php if (has_perm('team_members', 'delete')) { ?>
                                        <form method="POST" class="d-inline" onsubmit="return confirm('Remove member from team?');">
                                            <?php echo csrf_field(); ?>
                                            <input type="hidden" name="remove_member_id" value="<?php echo (int)$m['id']; ?>">
                                            <button type="submit" class="btn btn-sm btn-danger"><i class="ri-delete-bin-line"></i></button>
                                        </form>
                                    <?php } ?>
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

<?php include('footer.php'); ?>
