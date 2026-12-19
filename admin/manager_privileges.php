<?php
include('header.php');
require_once __DIR__ . '/../includes/rbac_helper.php';
require_once __DIR__ . '/../includes/activity_helper.php';
rbac_ensure_seeded($con);

$modules = rbac_modules();

// Fetch all managers
$managers = [];
$mq = mysqli_query($con, "SELECT sno, fname, lname, email, mobile, status, can_manage_teams FROM `manager` ORDER BY status DESC, fname ASC, lname ASC");
if ($mq) {
    while ($m = mysqli_fetch_assoc($mq)) {
        $managers[] = $m;
    }
}

$selected_id = isset($_GET['manager_id']) ? (int)$_GET['manager_id'] : 0;
if ($selected_id <= 0 && !empty($managers)) {
    $selected_id = (int)$managers[0]['sno'];
}

$selected_mgr = null;
foreach ($managers as $m) {
    if ((int)$m['sno'] === $selected_id) {
        $selected_mgr = $m;
        break;
    }
}

// Fetch all active roles
$all_roles = [];
$rq = mysqli_query($con, "SELECT id, role_name, description, is_system FROM `roles` WHERE status = 1 ORDER BY is_system DESC, role_name ASC");
if ($rq) {
    while ($r = mysqli_fetch_assoc($rq)) {
        $all_roles[] = $r;
    }
}

// Fetch all active teams + their assigned roles
$all_teams = [];
$tq = mysqli_query($con, "SELECT id, name, description FROM `team` WHERE status = 1 ORDER BY name ASC");
if ($tq) {
    while ($t = mysqli_fetch_assoc($tq)) {
        $t['roles'] = [];
        $all_teams[(int)$t['id']] = $t;
    }
}
$trq = mysqli_query($con, "SELECT trm.team_id, r.id AS role_id, r.role_name FROM `team_role_map` trm INNER JOIN `roles` r ON r.id = trm.role_id AND r.status = 1");
if ($trq) {
    while ($tr = mysqli_fetch_assoc($trq)) {
        $tid = (int)$tr['team_id'];
        if (isset($all_teams[$tid])) {
            $all_teams[$tid]['roles'][] = $tr['role_name'];
        }
    }
}

// Handle POST Actions
if ($_SERVER['REQUEST_METHOD'] === 'POST' && $selected_mgr !== null) {
    verify_csrf();
    $target_mid = (int)$_POST['manager_id'];
    $admin_id = (int)($u_user_id ?? 1);

    if ($target_mid !== $selected_id) {
        echo "<script>alert('Invalid manager selection.');window.location.href='manager_privileges.php';</script>";
        exit;
    }

    // 1. Save Direct Roles
    if (isset($_POST['save_direct_roles'])) {
        $role_ids = array_values(array_unique(array_filter(array_map('intval', $_POST['role_ids'] ?? []), fn($v) => $v > 0)));
        mysqli_begin_transaction($con);
        try {
            $del = $con->prepare("DELETE FROM `manager_role_map` WHERE manager_id = ?");
            $del->bind_param("i", $target_mid);
            $del->execute();
            $del->close();

            if (!empty($role_ids)) {
                $ins = $con->prepare("INSERT INTO `manager_role_map` (manager_id, role_id, assigned_by_type, assigned_by_id) VALUES (?, ?, 'Admin', ?)");
                foreach ($role_ids as $rid) {
                    $ins->bind_param("iii", $target_mid, $rid, $admin_id);
                    $ins->execute();
                }
                $ins->close();
            }
            mysqli_commit($con);
            rbac_bump_manager_perm_version($con, $target_mid);
            log_activity($con, 'Admin', $admin_id, 'rbac_direct_roles_updated', 'manager', $target_mid, null, ['role_ids' => $role_ids]);
            echo "<script>window.location.href='manager_privileges.php?manager_id={$target_mid}&saved=direct';</script>";
            exit;
        } catch (Throwable $ex) {
            mysqli_rollback($con);
            echo "<script>alert('Failed to update direct roles.');window.location.href='manager_privileges.php?manager_id={$target_mid}';</script>";
            exit;
        }
    }

    // 2. Grant Restricted Admin Preset Role
    if (isset($_POST['grant_restricted_admin'])) {
        mysqli_begin_transaction($con);
        try {
            $preset_name = 'Restricted Admin (Delegated)';
            $chk = $con->prepare("SELECT id FROM `roles` WHERE role_name = ? LIMIT 1");
            $chk->bind_param("s", $preset_name);
            $chk->execute();
            $existing = $chk->get_result()->fetch_assoc();
            $chk->close();

            if ($existing) {
                $preset_rid = (int)$existing['id'];
            } else {
                $desc = 'Operational Admin-parity privileges with system-critical restrictions (cannot edit Roles, Managers, or delete core records).';
                $cr = $con->prepare("INSERT INTO `roles` (role_name, description, is_system, status, created_by_type, created_by_id) VALUES (?, ?, 0, 1, 'Admin', ?)");
                $cr->bind_param("ssi", $preset_name, $desc, $admin_id);
                $cr->execute();
                $preset_rid = (int)$cr->insert_id;
                $cr->close();

                $matrix = rbac_restricted_admin_matrix();
                $rp = $con->prepare("INSERT INTO `role_permissions` (role_id, module_key, can_view, can_create, can_edit, can_delete) VALUES (?, ?, ?, ?, ?, ?)");
                foreach ($matrix as $mod_key => $acts) {
                    if ($acts['view'] || $acts['create'] || $acts['edit'] || $acts['delete']) {
                        $rp->bind_param("isiiii", $preset_rid, $mod_key, $acts['view'], $acts['create'], $acts['edit'], $acts['delete']);
                        $rp->execute();
                    }
                }
                $rp->close();
            }

            $ins = $con->prepare("INSERT IGNORE INTO `manager_role_map` (manager_id, role_id, assigned_by_type, assigned_by_id) VALUES (?, ?, 'Admin', ?)");
            $ins->bind_param("iii", $target_mid, $preset_rid, $admin_id);
            $ins->execute();
            $ins->close();

            mysqli_commit($con);
            rbac_bump_manager_perm_version($con, $target_mid);
            log_activity($con, 'Admin', $admin_id, 'rbac_restricted_admin_granted', 'manager', $target_mid, null, ['preset_role_id' => $preset_rid]);
            echo "<script>window.location.href='manager_privileges.php?manager_id={$target_mid}&saved=restricted_admin';</script>";
            exit;
        } catch (Throwable $ex) {
            mysqli_rollback($con);
            echo "<script>alert('Failed to apply Restricted Admin preset.');window.location.href='manager_privileges.php?manager_id={$target_mid}';</script>";
            exit;
        }
    }

    // 3. Save Team Memberships
    if (isset($_POST['save_manager_teams'])) {
        $team_ids = array_values(array_unique(array_filter(array_map('intval', $_POST['team_ids'] ?? []), fn($v) => $v > 0)));
        mysqli_begin_transaction($con);
        try {
            // Deactivate all existing memberships for this manager, then activate/insert selected
            $deact = $con->prepare("UPDATE `team_member` SET status = 0 WHERE manager_id = ?");
            $deact->bind_param("i", $target_mid);
            $deact->execute();
            $deact->close();

            if (!empty($team_ids)) {
                $chk = $con->prepare("SELECT id FROM `team_member` WHERE team_id = ? AND manager_id = ? LIMIT 1");
                $upd = $con->prepare("UPDATE `team_member` SET status = 1 WHERE id = ?");
                $ins = $con->prepare("INSERT INTO `team_member` (team_id, manager_id, role, status, joined_at) VALUES (?, ?, 'member', 1, NOW())");

                foreach ($team_ids as $tid) {
                    if (!isset($all_teams[$tid])) continue;
                    $chk->bind_param("ii", $tid, $target_mid);
                    $chk->execute();
                    $row = $chk->get_result()->fetch_assoc();
                    if ($row) {
                        $tmid = (int)$row['id'];
                        $upd->bind_param("i", $tmid);
                        $upd->execute();
                    } else {
                        $ins->bind_param("ii", $tid, $target_mid);
                        $ins->execute();
                        $new_tmid = (int)$ins->insert_id;
                        if ($new_tmid > 0 && function_exists('ensure_entity_arn')) {
                            ensure_entity_arn($con, 'team_member', $new_tmid, ['role' => 'member']);
                        }
                    }
                }
                $chk->close();
                $upd->close();
                $ins->close();
            }
            mysqli_commit($con);
            rbac_bump_manager_perm_version($con, $target_mid);
            log_activity($con, 'Admin', $admin_id, 'rbac_teams_updated', 'manager', $target_mid, null, ['team_ids' => $team_ids]);
            echo "<script>window.location.href='manager_privileges.php?manager_id={$target_mid}&saved=teams';</script>";
            exit;
        } catch (Throwable $ex) {
            mysqli_rollback($con);
            echo "<script>alert('Failed to update team memberships.');window.location.href='manager_privileges.php?manager_id={$target_mid}';</script>";
            exit;
        }
    }

    // 4. Save Inline Policies
    if (isset($_POST['save_inline_policies'])) {
        $posted = $_POST['inline'] ?? [];
        mysqli_begin_transaction($con);
        try {
            $del = $con->prepare("DELETE FROM `manager_inline_policies` WHERE manager_id = ?");
            $del->bind_param("i", $target_mid);
            $del->execute();
            $del->close();

            $ins = $con->prepare("INSERT INTO `manager_inline_policies` (manager_id, module_key, view_policy, create_policy, edit_policy, delete_policy, updated_by_type, updated_by_id) VALUES (?, ?, ?, ?, ?, ?, 'Admin', ?)");
            foreach ($modules as $mod_key => $meta) {
                $acts = $meta['actions'];
                $v = in_array('view', $acts, true) ? max(-1, min(1, (int)($posted[$mod_key]['view'] ?? 0))) : 0;
                $c = in_array('create', $acts, true) ? max(-1, min(1, (int)($posted[$mod_key]['create'] ?? 0))) : 0;
                $e = in_array('edit', $acts, true) ? max(-1, min(1, (int)($posted[$mod_key]['edit'] ?? 0))) : 0;
                $d = in_array('delete', $acts, true) ? max(-1, min(1, (int)($posted[$mod_key]['delete'] ?? 0))) : 0;
                if ($v !== 0 || $c !== 0 || $e !== 0 || $d !== 0) {
                    $ins->bind_param("isiiiii", $target_mid, $mod_key, $v, $c, $e, $d, $admin_id);
                    $ins->execute();
                }
            }
            $ins->close();
            mysqli_commit($con);
            rbac_bump_manager_perm_version($con, $target_mid);
            log_activity($con, 'Admin', $admin_id, 'rbac_inline_policy_updated', 'manager', $target_mid, null, $posted);
            echo "<script>window.location.href='manager_privileges.php?manager_id={$target_mid}&saved=inline';</script>";
            exit;
        } catch (Throwable $ex) {
            mysqli_rollback($con);
            echo "<script>alert('Failed to update inline policies.');window.location.href='manager_privileges.php?manager_id={$target_mid}';</script>";
            exit;
        }
    }
}

$resolved = null;
if ($selected_mgr !== null) {
    $resolved = resolve_manager_permissions_detailed($con, (int)$selected_mgr['sno'], (int)$selected_mgr['can_manage_teams']);
}
$saved_flag = $_GET['saved'] ?? '';
?>

<div class="main-content">
<div class="page-content">
<div class="container-fluid">

    <div class="row mb-3">
        <div class="col-12 d-flex flex-wrap justify-content-between align-items-center gap-2">
            <div>
                <h4 class="mb-1 fw-bold">Manager Privileges &amp; Access Console</h4>
                <p class="text-muted mb-0 fs-13">Manage Direct Permissions, Team Permissions, Inline Allow/Deny Overrides, and Restricted Admin Delegation in one place.</p>
            </div>
            <div class="d-flex gap-2">
                <a href="manager.php" class="btn btn-outline-secondary btn-sm"><i class="ri-user-star-line me-1"></i> Manage Managers</a>
                <a href="team.php" class="btn btn-outline-primary btn-sm"><i class="ri-group-line me-1"></i> Manage Teams</a>
                <a href="roles.php" class="btn btn-outline-dark btn-sm"><i class="ri-shield-keyhole-line me-1"></i> Roles Matrix</a>
            </div>
        </div>
    </div>

    <?php if ($saved_flag !== ''): ?>
        <div class="alert alert-success alert-dismissible fade show" role="alert">
            <i class="ri-checkbox-circle-line me-1"></i>
            <?php
            if ($saved_flag === 'direct') echo 'Direct Roles updated successfully.';
            elseif ($saved_flag === 'restricted_admin') echo 'Restricted Admin (Delegated) privileges applied successfully.';
            elseif ($saved_flag === 'teams') echo 'Team memberships and inherited team privileges updated.';
            elseif ($saved_flag === 'inline') echo 'Inline Allow/Deny policies saved successfully.';
            ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php endif; ?>

    <!-- How 3-Layer Permissions Work -->
    <div class="card border-info border-opacity-25 mb-3">
        <div class="card-body py-2 px-3 bg-info-subtle bg-opacity-25">
            <div class="row g-2 align-items-center fs-12">
                <div class="col-md-4"><strong>1. Direct Permissions:</strong> Roles assigned directly to this manager (Union).</div>
                <div class="col-md-4"><strong>2. Team Permissions:</strong> Roles inherited from all active teams this manager belongs to (Union).</div>
                <div class="col-md-4"><strong>3. Inline Permissions:</strong> Per-module override — <span class="badge bg-success">Allow</span> grants, <span class="badge bg-danger">Deny</span> always blocks.</div>
            </div>
        </div>
    </div>

    <!-- Manager Selector -->
    <div class="card mb-3">
        <div class="card-body">
            <form method="GET" class="row g-2 align-items-end">
                <div class="col-md-6">
                    <label class="form-label fw-semibold">Select Manager / Member</label>
                    <select name="manager_id" class="form-select" onchange="this.form.submit()">
                        <?php foreach ($managers as $m): ?>
                            <option value="<?php echo (int)$m['sno']; ?>" <?php echo ((int)$m['sno'] === $selected_id) ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars(trim($m['fname'] . ' ' . $m['lname']) . ' (' . $m['email'] . ')'); ?>
                                <?php echo ((int)$m['status'] === 0) ? ' [Inactive]' : ''; ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <?php if ($selected_mgr !== null): ?>
                <div class="col-md-6 d-flex flex-wrap gap-2 justify-content-md-end">
                    <span class="badge bg-primary-subtle text-primary fs-12 py-2 px-3">Direct Roles: <?php echo count($resolved['direct_roles']); ?></span>
                    <span class="badge bg-info-subtle text-info fs-12 py-2 px-3">Active Teams: <?php echo count($resolved['teams']); ?></span>
                    <?php
                    $override_cnt = 0;
                    foreach ($resolved['inline'] as $mod => $acts) {
                        foreach ($acts as $v) { if ($v !== 0) $override_cnt++; }
                    }
                    ?>
                    <span class="badge bg-warning-subtle text-warning fs-12 py-2 px-3">Inline Overrides: <?php echo $override_cnt; ?></span>
                </div>
                <?php endif; ?>
            </form>
        </div>
    </div>

    <?php if ($selected_mgr !== null && $resolved !== null): ?>
    <div class="row g-3">
        <!-- Left Column: Direct Roles & Team Memberships -->
        <div class="col-lg-5">
            <!-- Direct Privileges Card -->
            <div class="card mb-3">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <h5 class="card-title mb-0"><i class="ri-user-settings-line me-1 text-primary"></i> 1. Direct Privileges</h5>
                    <form method="POST" class="m-0" onsubmit="return confirm('Grant Restricted Admin (Delegated) preset to this manager?');">
                        <?php echo csrf_field(); ?>
                        <input type="hidden" name="manager_id" value="<?php echo $selected_id; ?>">
                        <button type="submit" name="grant_restricted_admin" class="btn btn-sm btn-soft-warning" title="Grants operational Admin parity while keeping Roles, Managers, and Deletes restricted">
                            <i class="ri-shield-star-line me-1"></i> + Restricted Admin
                        </button>
                    </form>
                </div>
                <div class="card-body">
                    <form method="POST">
                        <?php echo csrf_field(); ?>
                        <input type="hidden" name="manager_id" value="<?php echo $selected_id; ?>">
                        <div class="list-group mb-3" style="max-height: 260px; overflow-y: auto;">
                            <?php foreach ($all_roles as $r):
                                $rid = (int)$r['id'];
                                $checked = isset($resolved['direct_roles'][$rid]);
                            ?>
                            <label class="list-group-item d-flex align-items-start gap-2 cursor-pointer">
                                <input class="form-check-input mt-1" type="checkbox" name="role_ids[]" value="<?php echo $rid; ?>" <?php echo $checked ? 'checked' : ''; ?>>
                                <div>
                                    <div class="fw-semibold fs-13">
                                        <?php echo htmlspecialchars($r['role_name']); ?>
                                        <?php if ((int)$r['is_system'] === 1): ?><span class="badge bg-danger-subtle text-danger ms-1">System</span><?php endif; ?>
                                    </div>
                                    <?php if (!empty($r['description'])): ?>
                                        <div class="text-muted fs-11"><?php echo htmlspecialchars($r['description']); ?></div>
                                    <?php endif; ?>
                                </div>
                            </label>
                            <?php endforeach; ?>
                        </div>
                        <button type="submit" name="save_direct_roles" class="btn btn-primary w-100">Save Direct Roles</button>
                    </form>
                </div>
            </div>

            <!-- Team Privileges Card -->
            <div class="card">
                <div class="card-header d-flex justify-content-between align-items-center">
                    <h5 class="card-title mb-0"><i class="ri-group-line me-1 text-info"></i> 2. Team Memberships</h5>
                    <a href="team.php" class="btn btn-sm btn-soft-info">Edit Team Roles</a>
                </div>
                <div class="card-body">
                    <form method="POST">
                        <?php echo csrf_field(); ?>
                        <input type="hidden" name="manager_id" value="<?php echo $selected_id; ?>">
                        <?php if (empty($all_teams)): ?>
                            <p class="text-muted fs-13">No active teams found. <a href="team.php">Create a team first</a>.</p>
                        <?php else: ?>
                            <div class="list-group mb-3" style="max-height: 260px; overflow-y: auto;">
                                <?php foreach ($all_teams as $tid => $t):
                                    $in_team = isset($resolved['teams'][$tid]);
                                ?>
                                <label class="list-group-item d-flex align-items-start gap-2 cursor-pointer">
                                    <input class="form-check-input mt-1" type="checkbox" name="team_ids[]" value="<?php echo $tid; ?>" <?php echo $in_team ? 'checked' : ''; ?>>
                                    <div class="flex-grow-1">
                                        <div class="d-flex justify-content-between">
                                            <span class="fw-semibold fs-13"><?php echo htmlspecialchars($t['name']); ?></span>
                                            <a href="team_member.php?team_id=<?php echo $tid; ?>" class="fs-11 text-decoration-underline">Members</a>
                                        </div>
                                        <div class="mt-1">
                                            <?php if (!empty($t['roles'])): ?>
                                                <?php foreach ($t['roles'] as $rn): ?>
                                                    <span class="badge bg-info-subtle text-info me-1"><?php echo htmlspecialchars($rn); ?></span>
                                                <?php endforeach; ?>
                                            <?php else: ?>
                                                <span class="text-muted fs-11">No roles assigned to this team</span>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                </label>
                                <?php endforeach; ?>
                            </div>
                            <button type="submit" name="save_manager_teams" class="btn btn-info text-white w-100">Save Team Memberships</button>
                        <?php endif; ?>
                    </form>
                </div>
            </div>
        </div>

        <!-- Right Column: Inline Policies & Live Effective Matrix -->
        <div class="col-lg-7">
            <!-- Inline Policies Card -->
            <div class="card mb-3">
                <div class="card-header">
                    <h5 class="card-title mb-0"><i class="ri-equalizer-line me-1 text-warning"></i> 3. Inline Permissions (Override Direct &amp; Team)</h5>
                </div>
                <div class="card-body">
                    <form method="POST">
                        <?php echo csrf_field(); ?>
                        <input type="hidden" name="manager_id" value="<?php echo $selected_id; ?>">
                        <div class="table-responsive" style="max-height: 400px; overflow-y: auto;">
                            <table class="table table-sm table-bordered align-middle mb-0">
                                <thead class="table-light sticky-top">
                                    <tr>
                                        <th>Module</th>
                                        <th class="text-center">View</th>
                                        <th class="text-center">Create</th>
                                        <th class="text-center">Edit</th>
                                        <th class="text-center">Delete</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($modules as $mod_key => $meta): ?>
                                    <tr>
                                        <td class="fw-medium fs-12"><?php echo htmlspecialchars($meta['label']); ?></td>
                                        <?php foreach (['view', 'create', 'edit', 'delete'] as $act): ?>
                                        <td class="text-center">
                                            <?php if (in_array($act, $meta['actions'], true)):
                                                $val = (int)($resolved['inline'][$mod_key][$act] ?? 0);
                                            ?>
                                                <select name="inline[<?php echo htmlspecialchars($mod_key); ?>][<?php echo $act; ?>]" class="form-select form-select-sm <?php echo $val === 1 ? 'border-success text-success fw-semibold' : ($val === -1 ? 'border-danger text-danger fw-semibold' : ''); ?>">
                                                    <option value="0" <?php echo $val === 0 ? 'selected' : ''; ?>>Inherit</option>
                                                    <option value="1" <?php echo $val === 1 ? 'selected' : ''; ?>>Allow</option>
                                                    <option value="-1" <?php echo $val === -1 ? 'selected' : ''; ?>>Deny</option>
                                                </select>
                                            <?php else: ?>
                                                <span class="text-muted fs-11">—</span>
                                            <?php endif; ?>
                                        </td>
                                        <?php endforeach; ?>
                                    </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                        <div class="mt-3 text-end">
                            <button type="submit" name="save_inline_policies" class="btn btn-warning">Save Inline Overrides</button>
                        </div>
                    </form>
                </div>
            </div>

            <!-- Live Effective Permissions Breakdown -->
            <div class="card">
                <div class="card-header">
                    <h5 class="card-title mb-0"><i class="ri-shield-check-line me-1 text-success"></i> Effective Permissions Breakdown</h5>
                </div>
                <div class="card-body">
                    <div class="table-responsive" style="max-height: 360px; overflow-y: auto;">
                        <table class="table table-sm table-hover align-middle mb-0 fs-12">
                            <thead class="table-light sticky-top">
                                <tr>
                                    <th>Module</th>
                                    <th>Allowed Actions &amp; Source</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($modules as $mod_key => $meta): ?>
                                <tr>
                                    <td class="fw-semibold" style="width: 30%;"><?php echo htmlspecialchars($meta['label']); ?></td>
                                    <td>
                                        <div class="d-flex flex-wrap gap-1">
                                            <?php foreach ($meta['actions'] as $act):
                                                $eff = (int)($resolved['effective'][$mod_key][$act] ?? 0);
                                                $srcs = $resolved['sources'][$mod_key][$act] ?? [];
                                                $src_text = !empty($srcs) ? implode(', ', $srcs) : 'Not granted';
                                            ?>
                                                <span class="badge <?php echo $eff === 1 ? 'bg-success-subtle text-success' : 'bg-light text-muted border'; ?>" title="<?php echo htmlspecialchars($src_text); ?>">
                                                    <?php echo strtoupper($act); ?>: <?php echo $eff === 1 ? 'YES' : 'NO'; ?>
                                                    <?php if (!empty($srcs)): ?>
                                                        <small class="opacity-75">(<?php echo htmlspecialchars($src_text); ?>)</small>
                                                    <?php endif; ?>
                                                </span>
                                            <?php endforeach; ?>
                                        </div>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <?php endif; ?>

</div>
</div>
</div>

<?php include('footer.php'); ?>
