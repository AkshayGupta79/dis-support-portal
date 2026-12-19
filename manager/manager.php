<?php
include('header.php');
require_perm('managers', 'view');

$modules = rbac_modules();

// Fetch active roles + their permissions to enforce anti-escalation
$all_roles = [];
$rq = mysqli_query($con, "SELECT id, role_name, is_system FROM `roles` WHERE status = 1 ORDER BY is_system DESC, role_name ASC");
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

// INSERT / UPDATE MANAGER + DIRECT ROLES
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_manager'])) {
    verify_csrf();
    $id = trim((string)($_POST['manager_id'] ?? ''));
    require_perm('managers', $id === '' ? 'create' : 'edit');

    $fname = trim((string)($_POST['fname'] ?? ''));
    $lname = trim((string)($_POST['lname'] ?? ''));
    $email = trim((string)($_POST['email'] ?? ''));
    $raw_mobile = trim((string)($_POST['mobile'] ?? ''));
    $mobile = sanitize_and_validate_mobile($raw_mobile);
    if (!$mobile) {
        die("<script>alert('Invalid mobile number format.');window.location.href='manager.php';</script>");
    }
    $password = trim((string)($_POST['password'] ?? ''));
    $selected_roles = array_values(array_unique(array_filter(array_map('intval', $_POST['role_ids'] ?? []), fn($v) => $v > 0)));

    if ($id === '') {
        $hashed_pwd = password_hash($password !== '' ? $password : bin2hex(random_bytes(8)), PASSWORD_DEFAULT);
        $stmt = $con->prepare("INSERT INTO manager (fname, lname, email, mobile, password, can_manage_teams, status, date) VALUES (?, ?, ?, ?, ?, 0, '1', NOW())");
        $stmt->bind_param("sssss", $fname, $lname, $email, $mobile, $hashed_pwd);
        $stmt->execute();
        $target_mid = (int)$con->insert_id;
        $stmt->close();
        if ($target_mid > 0 && function_exists('ensure_entity_arn')) {
            ensure_entity_arn($con, 'manager', $target_mid, ['name' => trim($fname . ' ' . $lname)]);
        }
    } else {
        $target_mid = (int)$id;
        if ($password !== '') {
            $hashed_pwd = password_hash($password, PASSWORD_DEFAULT);
            $stmt = $con->prepare("UPDATE manager SET fname=?, lname=?, email=?, mobile=?, password=? WHERE sno=?");
            $stmt->bind_param("sssssi", $fname, $lname, $email, $mobile, $hashed_pwd, $target_mid);
        } else {
            $stmt = $con->prepare("UPDATE manager SET fname=?, lname=?, email=?, mobile=? WHERE sno=?");
            $stmt->bind_param("ssssi", $fname, $lname, $email, $mobile, $target_mid);
        }
        $stmt->execute();
        $stmt->close();
    }

    // Anti-escalation: cannot modify own roles; can only assign roles within own permission scope
    if ($target_mid > 0 && $target_mid !== $u_user_id) {
        $del = $con->prepare("DELETE FROM `manager_role_map` WHERE manager_id = ?");
        $del->bind_param("i", $target_mid);
        $del->execute();
        $del->close();

        if (!empty($selected_roles)) {
            $ins = $con->prepare("INSERT INTO `manager_role_map` (manager_id, role_id, assigned_by_type, assigned_by_id) VALUES (?, ?, 'Manager', ?)");
            foreach ($selected_roles as $rid) {
                if (isset($all_roles[$rid]) && $all_roles[$rid]['can_assign']) {
                    $ins->bind_param("iii", $target_mid, $rid, $u_user_id);
                    $ins->execute();
                }
            }
            $ins->close();
        }
    }

    echo "<script>window.location.href='manager.php';</script>";
    exit;
}

// SAVE INLINE POLICIES (Allow / Deny / Inherit)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_inline_policy'])) {
    verify_csrf();
    require_perm('managers', 'edit');
    $target_mid = (int)($_POST['policy_manager_id'] ?? 0);
    if ($target_mid <= 0 || $target_mid === $u_user_id) {
        echo "<script>alert('You cannot modify your own inline policies.');window.location.href='manager.php';</script>";
        exit;
    }

    $posted_pol = $_POST['inline_pol'] ?? [];
    mysqli_begin_transaction($con);
    try {
        $del = $con->prepare("DELETE FROM `manager_inline_policies` WHERE manager_id = ?");
        $del->bind_param("i", $target_mid);
        $del->execute();
        $del->close();

        $ins = $con->prepare("INSERT INTO `manager_inline_policies` (manager_id, module_key, view_policy, create_policy, edit_policy, delete_policy, updated_by_type, updated_by_id) VALUES (?, ?, ?, ?, ?, ?, 'Manager', ?)");
        foreach ($modules as $mod_key => $meta) {
            $vp = (int)($posted_pol[$mod_key]['view'] ?? 0);
            $cp = (int)($posted_pol[$mod_key]['create'] ?? 0);
            $ep = (int)($posted_pol[$mod_key]['edit'] ?? 0);
            $dp = (int)($posted_pol[$mod_key]['delete'] ?? 0);

            // Anti-escalation: delegated manager cannot set Allow (1) for permissions they don't hold; Deny (-1) is always allowed
            if ($vp === 1 && !has_perm($mod_key, 'view'))   $vp = 0;
            if ($cp === 1 && !has_perm($mod_key, 'create')) $cp = 0;
            if ($ep === 1 && !has_perm($mod_key, 'edit'))   $ep = 0;
            if ($dp === 1 && !has_perm($mod_key, 'delete')) $dp = 0;

            $vp = in_array($vp, [-1, 0, 1], true) ? $vp : 0;
            $cp = in_array($cp, [-1, 0, 1], true) ? $cp : 0;
            $ep = in_array($ep, [-1, 0, 1], true) ? $ep : 0;
            $dp = in_array($dp, [-1, 0, 1], true) ? $dp : 0;

            if ($vp !== 0 || $cp !== 0 || $ep !== 0 || $dp !== 0) {
                $ins->bind_param("isiiiii", $target_mid, $mod_key, $vp, $cp, $ep, $dp, $u_user_id);
                $ins->execute();
            }
        }
        $ins->close();
        mysqli_commit($con);
    } catch (Throwable $ex) {
        mysqli_rollback($con);
    }
    echo "<script>window.location.href='manager.php?policy_saved=1';</script>";
    exit;
}

// DELETE MANAGER (POST + CSRF)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_manager_id'])) {
    verify_csrf();
    require_perm('managers', 'delete');
    $del_id = (int)$_POST['delete_manager_id'];
    if ($del_id > 0 && $del_id !== $u_user_id) {
        $stmt = $con->prepare("DELETE FROM `manager` WHERE sno = ?");
        $stmt->bind_param("i", $del_id);
        $stmt->execute();
        $stmt->close();
    }
    echo "<script>window.location.href='manager.php';</script>";
    exit;
}

// Batch fetch Managers
$managers = [];
$cat = mysqli_query($con, "SELECT * FROM `manager` WHERE status!='0' ORDER BY sno DESC");
if ($cat) {
    while ($row = mysqli_fetch_assoc($cat)) {
        $mid = (int)$row['sno'];
        $row['direct_role_ids'] = [];
        $row['direct_role_names'] = [];
        $row['team_names'] = [];
        $row['inline_map'] = [];
        $row['inline_allow_cnt'] = 0;
        $row['inline_deny_cnt'] = 0;
        $managers[$mid] = $row;
    }
}
$mrm_q = mysqli_query($con, "SELECT mrm.manager_id, r.id AS role_id, r.role_name FROM `manager_role_map` mrm INNER JOIN `roles` r ON r.id = mrm.role_id");
if ($mrm_q) {
    while ($mr = mysqli_fetch_assoc($mrm_q)) {
        $mid = (int)$mr['manager_id'];
        if (isset($managers[$mid])) {
            $managers[$mid]['direct_role_ids'][] = (int)$mr['role_id'];
            $managers[$mid]['direct_role_names'][] = $mr['role_name'];
        }
    }
}
$tm_q = mysqli_query($con, "SELECT tm.manager_id, t.name AS team_name FROM `team_member` tm INNER JOIN `team` t ON t.id = tm.team_id WHERE tm.status = 1 AND t.status = 1");
if ($tm_q) {
    while ($tm = mysqli_fetch_assoc($tm_q)) {
        $mid = (int)$tm['manager_id'];
        if (isset($managers[$mid])) {
            $managers[$mid]['team_names'][] = $tm['team_name'];
        }
    }
}
$ip_q = mysqli_query($con, "SELECT * FROM `manager_inline_policies`");
if ($ip_q) {
    while ($ip = mysqli_fetch_assoc($ip_q)) {
        $mid = (int)$ip['manager_id'];
        if (isset($managers[$mid])) {
            $managers[$mid]['inline_map'][$ip['module_key']] = [
                'view'   => (int)$ip['view_policy'],
                'create' => (int)$ip['create_policy'],
                'edit'   => (int)$ip['edit_policy'],
                'delete' => (int)$ip['delete_policy'],
            ];
            foreach (['view_policy', 'create_policy', 'edit_policy', 'delete_policy'] as $col) {
                if ((int)$ip[$col] === 1) $managers[$mid]['inline_allow_cnt']++;
                if ((int)$ip[$col] === -1) $managers[$mid]['inline_deny_cnt']++;
            }
        }
    }
}
?>

<div class="main-content">
<div class="page-content">
<div class="container-fluid">

<div class="d-flex align-items-center justify-content-between mb-3">
    <div>
        <h4 class="mb-1 fw-bold">Manage Managers &amp; Inline Policies</h4>
        <p class="text-muted mb-0 fs-13">Assign Roles and apply per-manager Allow/Deny restrictions (cannot modify your own permissions).</p>
    </div>
    <div>
        <?php if (has_perm('roles', 'view')) { ?>
            <a href="roles.php" class="btn btn-outline-primary me-2"><i class="ri-shield-keyhole-line me-1"></i> Roles</a>
        <?php } ?>
        <?php if (has_perm('managers', 'create')) { ?>
            <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#managerModal" onclick="openAddModal()">Add Manager</button>
        <?php } ?>
    </div>
</div>

<?php if (isset($_GET['policy_saved'])) { ?>
    <div class="alert alert-success alert-dismissible fade show">Inline policy updated.<button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>
<?php } ?>

<div class="card">
<div class="card-body">
<table id="example" class="table table-bordered dt-responsive nowrap table-striped align-middle" style="width:100%">
<thead>
<tr>
<th>Action</th>
<th>S.No</th>
<th>Name</th>
<th>Email / Mobile</th>
<th>Direct Roles</th>
<th>Teams</th>
<th>Inline Policy</th>
<th>Date</th>
</tr>
</thead>
<tbody>
<?php $i = 1; foreach ($managers as $mid => $row) {
    $is_self = ($mid === $u_user_id);
    $edit_payload = htmlspecialchars(json_encode([
        'id' => $mid, 'fname' => $row['fname'], 'lname' => $row['lname'],
        'email' => $row['email'], 'mobile' => $row['mobile'], 'role_ids' => $row['direct_role_ids'],
    ]), ENT_QUOTES, 'UTF-8');
    $policy_payload = htmlspecialchars(json_encode([
        'id' => $mid, 'name' => trim($row['fname'] . ' ' . $row['lname']), 'inline' => $row['inline_map'],
    ]), ENT_QUOTES, 'UTF-8');
?>
<tr>
<td>
    <?php if (!$is_self && has_perm('managers', 'edit')) { ?>
        <button type="button" class="btn btn-sm btn-info" onclick='openEditModal(<?php echo $edit_payload; ?>)'>Edit</button>
        <button type="button" class="btn btn-sm btn-dark" onclick='openPolicyModal(<?php echo $policy_payload; ?>)'><i class="ri-shield-user-line"></i> Policy</button>
    <?php } elseif ($is_self) { ?>
        <span class="badge bg-secondary-subtle text-secondary">You</span>
    <?php } ?>
    <?php if (!$is_self && has_perm('managers', 'delete')) { ?>
        <form method="POST" class="d-inline" onsubmit="return confirm('Delete this manager?');">
            <?php echo csrf_field(); ?>
            <input type="hidden" name="delete_manager_id" value="<?php echo $mid; ?>">
            <button type="submit" class="btn btn-sm btn-danger">Delete</button>
        </form>
    <?php } ?>
</td>
<td><?php echo $i++; ?></td>
<td><strong><?php echo htmlspecialchars($row['fname'] . ' ' . $row['lname'], ENT_QUOTES, 'UTF-8'); ?></strong></td>
<td>
    <div><?php echo htmlspecialchars($row['email'], ENT_QUOTES, 'UTF-8'); ?></div>
    <small class="text-muted"><?php echo htmlspecialchars($row['mobile'], ENT_QUOTES, 'UTF-8'); ?></small>
</td>
<td>
    <?php if (!empty($row['direct_role_names'])) {
        foreach ($row['direct_role_names'] as $rn) echo '<span class="badge bg-primary-subtle text-primary me-1 mb-1">' . htmlspecialchars($rn, ENT_QUOTES, 'UTF-8') . '</span>';
    } else { echo '<span class="text-muted fs-12">None</span>'; } ?>
</td>
<td>
    <?php if (!empty($row['team_names'])) {
        foreach ($row['team_names'] as $tn) echo '<span class="badge bg-info-subtle text-info me-1 mb-1">' . htmlspecialchars($tn, ENT_QUOTES, 'UTF-8') . '</span>';
    } else { echo '<span class="text-muted fs-12">No Team</span>'; } ?>
</td>
<td>
    <?php if ($row['inline_allow_cnt'] > 0) echo '<span class="badge bg-success-subtle text-success me-1">+' . $row['inline_allow_cnt'] . ' Allow</span>'; ?>
    <?php if ($row['inline_deny_cnt'] > 0) echo '<span class="badge bg-danger-subtle text-danger">-' . $row['inline_deny_cnt'] . ' Deny</span>'; ?>
    <?php if ($row['inline_allow_cnt'] === 0 && $row['inline_deny_cnt'] === 0) echo '<span class="text-muted fs-12">Inherit</span>'; ?>
</td>
<td><?php echo htmlspecialchars((string)$row['date'], ENT_QUOTES, 'UTF-8'); ?></td>
</tr>
<?php } ?>
</tbody>
</table>
</div>
</div>

</div>
</div>
</div>

<!-- ADD / EDIT MANAGER MODAL -->
<div class="modal fade" id="managerModal" tabindex="-1">
<div class="modal-dialog modal-lg">
<form method="POST">
<?php echo csrf_field(); ?>
<div class="modal-content">
<div class="modal-header">
<h5 class="modal-title" id="modalTitle">Add Manager</h5>
<button type="button" class="btn-close" data-bs-dismiss="modal"></button>
</div>
<div class="modal-body">
<input type="hidden" name="manager_id" id="manager_id">
<div class="row g-2">
    <div class="col-md-6"><input type="text" name="fname" id="fname" class="form-control" placeholder="First Name *" required></div>
    <div class="col-md-6"><input type="text" name="lname" id="lname" class="form-control" placeholder="Last Name *" required></div>
    <div class="col-md-6"><input type="email" name="email" id="email" class="form-control" placeholder="Email *" required></div>
    <div class="col-md-6"><input type="tel" name="mobile" id="mobile" class="form-control" placeholder="Mobile *" required></div>
    <div class="col-md-12"><input type="password" name="password" id="password" class="form-control" placeholder="Password (leave blank on edit to keep existing)"></div>
</div>
<div class="mt-3">
    <label class="form-label fw-semibold">Assign Direct Roles</label>
    <div class="border rounded p-2 bg-light" style="max-height:170px; overflow-y:auto;">
        <div class="row g-2">
            <?php foreach ($all_roles as $rid => $rl) { ?>
                <div class="col-md-6">
                    <div class="form-check">
                        <input class="form-check-input mgr-role-chk" type="checkbox" name="role_ids[]" value="<?php echo $rid; ?>" id="mgr_role_<?php echo $rid; ?>" <?php echo $rl['can_assign'] ? '' : 'disabled title="Contains permissions you do not hold"'; ?>>
                        <label class="form-check-label" for="mgr_role_<?php echo $rid; ?>">
                            <?php echo htmlspecialchars($rl['role_name'], ENT_QUOTES, 'UTF-8'); ?>
                        </label>
                    </div>
                </div>
            <?php } ?>
        </div>
    </div>
</div>
</div>
<div class="modal-footer">
<button type="submit" name="save_manager" class="btn btn-success">Save Manager</button>
</div>
</div>
</form>
</div>
</div>

<!-- INLINE POLICY MODAL -->
<div class="modal fade" id="inlinePolicyModal" tabindex="-1">
<div class="modal-dialog modal-xl modal-dialog-scrollable">
<form method="POST" class="modal-content">
<?php echo csrf_field(); ?>
<input type="hidden" name="policy_manager_id" id="policy_manager_id" value="0">
<div class="modal-header">
    <div>
        <h5 class="modal-title mb-0" id="policyModalTitle">Inline Policy Overrides</h5>
        <small class="text-muted">Explicit <strong>Deny</strong> always overrides Roles &amp; Teams.</small>
    </div>
    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
</div>
<div class="modal-body">
    <div class="table-responsive">
        <table class="table table-bordered table-sm align-middle mb-0">
            <thead class="table-light">
                <tr><th>Module</th><th class="text-center">View</th><th class="text-center">Create</th><th class="text-center">Edit</th><th class="text-center">Delete</th></tr>
            </thead>
            <tbody>
            <?php foreach ($modules as $mod_key => $meta) { ?>
                <tr>
                    <td class="fw-medium"><?php echo htmlspecialchars($meta['label'], ENT_QUOTES, 'UTF-8'); ?></td>
                    <?php foreach (['view', 'create', 'edit', 'delete'] as $act) { ?>
                        <td class="text-center">
                            <?php if (in_array($act, $meta['actions'], true)) { ?>
                                <select class="form-select form-select-sm ip-sel"
                                        id="ip_<?php echo htmlspecialchars($mod_key . '_' . $act, ENT_QUOTES, 'UTF-8'); ?>"
                                        name="inline_pol[<?php echo htmlspecialchars($mod_key, ENT_QUOTES, 'UTF-8'); ?>][<?php echo $act; ?>]">
                                    <option value="0">Inherit</option>
                                    <?php if (has_perm($mod_key, $act)) { ?><option value="1">Allow</option><?php } ?>
                                    <option value="-1">Deny</option>
                                </select>
                            <?php } else { ?><span class="text-muted">—</span><?php } ?>
                        </td>
                    <?php } ?>
                </tr>
            <?php } ?>
            </tbody>
        </table>
    </div>
</div>
<div class="modal-footer">
    <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
    <button type="submit" name="save_inline_policy" class="btn btn-primary">Save Inline Policy</button>
</div>
</form>
</div>
</div>

<script>
function openAddModal() {
    document.getElementById('modalTitle').innerText = "Add Manager";
    document.getElementById('manager_id').value = '';
    document.getElementById('fname').value = '';
    document.getElementById('lname').value = '';
    document.getElementById('email').value = '';
    document.getElementById('mobile').value = '';
    document.getElementById('password').value = '';
    document.querySelectorAll('.mgr-role-chk').forEach(function(el) { el.checked = false; });
}
function openEditModal(data) {
    document.getElementById('modalTitle').innerText = "Edit Manager";
    document.getElementById('manager_id').value = data.id;
    document.getElementById('fname').value = data.fname || '';
    document.getElementById('lname').value = data.lname || '';
    document.getElementById('email').value = data.email || '';
    document.getElementById('mobile').value = data.mobile || '';
    document.getElementById('password').value = '';
    document.querySelectorAll('.mgr-role-chk').forEach(function(el) {
        el.checked = Array.isArray(data.role_ids) && data.role_ids.indexOf(parseInt(el.value)) !== -1;
    });
    new bootstrap.Modal(document.getElementById('managerModal')).show();
}
function openPolicyModal(data) {
    document.getElementById('policy_manager_id').value = data.id;
    document.getElementById('policyModalTitle').innerText = "Inline Policy Overrides: " + data.name;
    document.querySelectorAll('.ip-sel').forEach(function(el) { el.value = '0'; });
    if (data.inline) {
        Object.keys(data.inline).forEach(function(mod) {
            ['view', 'create', 'edit', 'delete'].forEach(function(act) {
                var el = document.getElementById('ip_' + mod + '_' + act);
                if (el && data.inline[mod][act] !== undefined) el.value = String(data.inline[mod][act]);
            });
        });
    }
    new bootstrap.Modal(document.getElementById('inlinePolicyModal')).show();
}
</script>

<?php include('footer.php'); ?>
