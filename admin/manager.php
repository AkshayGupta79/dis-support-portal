<?php
include('header.php');
require_once __DIR__ . '/../includes/rbac_helper.php';
rbac_ensure_seeded($con);

$modules = rbac_modules();

// Fetch active roles for dropdown/checkboxes
$all_roles = [];
$rq = mysqli_query($con, "SELECT id, role_name FROM `roles` WHERE status = 1 ORDER BY is_system DESC, role_name ASC");
if ($rq) {
    while ($r = mysqli_fetch_assoc($rq)) {
        $all_roles[] = $r;
    }
}

// INSERT + UPDATE MANAGER + DIRECT ROLES
if (isset($_POST['save_manager'])) {
    verify_csrf();
    $id = trim((string)($_POST['manager_id'] ?? ''));
    $fname = trim((string)($_POST['fname'] ?? ''));
    $lname = trim((string)($_POST['lname'] ?? ''));
    $email = trim((string)($_POST['email'] ?? ''));
    $raw_mobile = trim((string)($_POST['mobile'] ?? ''));
    $mobile = sanitize_and_validate_mobile($raw_mobile);
    if (!$mobile) {
        die("<script>alert('Invalid mobile number format.');window.location.href='$url_file_name';</script>");
    }
    $password = trim((string)($_POST['password'] ?? ''));
    $can_manage_teams = isset($_POST['can_manage_teams']) ? 1 : 0;
    $selected_roles = array_map('intval', $_POST['role_ids'] ?? []);
    $selected_roles = array_values(array_unique(array_filter($selected_roles, fn($v) => $v > 0)));

    if ($id === '') {
        $hashed_pwd = password_hash($password !== '' ? $password : bin2hex(random_bytes(8)), PASSWORD_DEFAULT);
        $stmt = $con->prepare("INSERT INTO manager (fname, lname, email, mobile, password, can_manage_teams, status, date) VALUES (?, ?, ?, ?, ?, ?, '1', NOW())");
        $stmt->bind_param("sssssi", $fname, $lname, $email, $mobile, $hashed_pwd, $can_manage_teams);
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
            $stmt = $con->prepare("UPDATE manager SET fname=?, lname=?, email=?, mobile=?, password=?, can_manage_teams=? WHERE sno=?");
            $stmt->bind_param("sssssii", $fname, $lname, $email, $mobile, $hashed_pwd, $can_manage_teams, $target_mid);
        } else {
            $stmt = $con->prepare("UPDATE manager SET fname=?, lname=?, email=?, mobile=?, can_manage_teams=? WHERE sno=?");
            $stmt->bind_param("ssssii", $fname, $lname, $email, $mobile, $can_manage_teams, $target_mid);
        }
        $stmt->execute();
        $stmt->close();
    }

    if ($target_mid > 0) {
        $del = $con->prepare("DELETE FROM `manager_role_map` WHERE manager_id = ?");
        $del->bind_param("i", $target_mid);
        $del->execute();
        $del->close();

        if (!empty($selected_roles)) {
            $admin_id = (int)($u_user_id ?? 1);
            $ins = $con->prepare("INSERT INTO `manager_role_map` (manager_id, role_id, assigned_by_type, assigned_by_id) VALUES (?, ?, 'Admin', ?)");
            foreach ($selected_roles as $rid) {
                $ins->bind_param("iii", $target_mid, $rid, $admin_id);
                $ins->execute();
            }
            $ins->close();
        }
    }

    echo "<script>window.location.href='$url_file_name';</script>";
    exit;
}

// SAVE INLINE POLICIES FOR A MANAGER
if (isset($_POST['save_inline_policy'])) {
    verify_csrf();
    $target_mid = (int)($_POST['policy_manager_id'] ?? 0);
    $posted_pol = $_POST['inline_pol'] ?? [];
    $admin_id = (int)($u_user_id ?? 1);

    if ($target_mid > 0) {
        mysqli_begin_transaction($con);
        try {
            $del = $con->prepare("DELETE FROM `manager_inline_policies` WHERE manager_id = ?");
            $del->bind_param("i", $target_mid);
            $del->execute();
            $del->close();

            $ins = $con->prepare("INSERT INTO `manager_inline_policies` (manager_id, module_key, view_policy, create_policy, edit_policy, delete_policy, updated_by_type, updated_by_id) VALUES (?, ?, ?, ?, ?, ?, 'Admin', ?)");
            foreach ($modules as $mod_key => $meta) {
                $vp = (int)($posted_pol[$mod_key]['view'] ?? 0);
                $cp = (int)($posted_pol[$mod_key]['create'] ?? 0);
                $ep = (int)($posted_pol[$mod_key]['edit'] ?? 0);
                $dp = (int)($posted_pol[$mod_key]['delete'] ?? 0);
                // Clamp to -1, 0, 1
                $vp = in_array($vp, [-1, 0, 1], true) ? $vp : 0;
                $cp = in_array($cp, [-1, 0, 1], true) ? $cp : 0;
                $ep = in_array($ep, [-1, 0, 1], true) ? $ep : 0;
                $dp = in_array($dp, [-1, 0, 1], true) ? $dp : 0;

                if ($vp !== 0 || $cp !== 0 || $ep !== 0 || $dp !== 0) {
                    $ins->bind_param("isiiiii", $target_mid, $mod_key, $vp, $cp, $ep, $dp, $admin_id);
                    $ins->execute();
                }
            }
            $ins->close();
            mysqli_commit($con);
        } catch (Throwable $ex) {
            mysqli_rollback($con);
        }
    }
    echo "<script>window.location.href='$url_file_name?policy_saved=1';</script>";
    exit;
}

// TOGGLE TEAM ADMIN PRIVILEGE
if (isset($_GET['toggle_team_admin']) && isset($_GET['id'])) {
    $id = (int)$_GET['id'];
    $new_st = (int)$_GET['toggle_team_admin'] === 1 ? 1 : 0;
    $stmt = $con->prepare("UPDATE `manager` SET can_manage_teams=? WHERE sno=?");
    $stmt->bind_param("ii", $new_st, $id);
    $stmt->execute();
    $stmt->close();
    echo "<script>window.location.href='$url_file_name';</script>";
    exit;
}

// BLOCK / UNBLOCK
if (isset($_GET['b_status']) && isset($_GET['id'])) {
    $id = (int)$_GET['id'];
    $b_status = trim((string)$_GET['b_status']);
    $stmt = $con->prepare("UPDATE `manager` SET status=? WHERE sno=?");
    $stmt->bind_param("si", $b_status, $id);
    $stmt->execute();
    $stmt->close();
    echo "<script>window.location.href='$url_file_name';</script>";
    exit;
}

// DELETE
if (isset($_GET['did'])) {
    $did = (int)$_GET['did'];
    $stmt = $con->prepare("DELETE FROM `manager` WHERE sno=?");
    $stmt->bind_param("i", $did);
    $stmt->execute();
    $stmt->close();
    echo "<script>window.location.href='$url_file_name';</script>";
    exit;
}

// Batch fetch Managers + Direct Roles + Teams + Inline Policy counts
$managers = [];
$cat = mysqli_query($con, "SELECT * FROM `manager` WHERE status!='0' ORDER BY sno DESC");
if ($cat) {
    while ($row = mysqli_fetch_assoc($cat)) {
        $mid = (int)$row['sno'];
        $row['direct_role_ids'] = [];
        $row['direct_role_names'] = [];
        $row['inline_allow_cnt'] = 0;
        $row['inline_deny_cnt'] = 0;
        $row['inline_map'] = [];
        $row['team_names'] = [];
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
        <h4 class="mb-1">Manage Managers</h4>
        <p class="text-muted mb-0 fs-13">Assign multiple Roles and configure per-manager Inline Allow/Deny Policies.</p>
    </div>
    <div>
        <a href="roles.php" class="btn btn-outline-primary me-2"><i class="ri-shield-keyhole-line me-1"></i> Manage Roles</a>
        <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#managerModal" onclick="openAddModal()">Add Manager</button>
    </div>
</div>

<?php if (isset($_GET['policy_saved'])) { ?>
    <div class="alert alert-success alert-dismissible fade show">Inline policy updated for manager.<button type="button" class="btn-close" data-bs-dismiss="alert"></button></div>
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
<th>Team Admin?</th>
<th>Date</th>
</tr>
</thead>

<tbody>
<?php
$i = 1;
foreach ($managers as $mid => $row) {
    $status = $row['status'];
    $is_team_admin = ((int)($row['can_manage_teams'] ?? 0) === 1);
    $edit_payload = htmlspecialchars(json_encode([
        'id' => $mid,
        'fname' => $row['fname'],
        'lname' => $row['lname'],
        'email' => $row['email'],
        'mobile' => $row['mobile'],
        'can_manage_teams' => $is_team_admin ? 1 : 0,
        'role_ids' => $row['direct_role_ids'],
    ]), ENT_QUOTES, 'UTF-8');
    $policy_payload = htmlspecialchars(json_encode([
        'id' => $mid,
        'name' => trim($row['fname'] . ' ' . $row['lname']),
        'inline' => $row['inline_map'],
    ]), ENT_QUOTES, 'UTF-8');
?>
<tr>
<td>
    <a class="btn btn-sm btn-primary" href="manager_privileges.php?manager_id=<?php echo $mid; ?>" title="Full Privileges &amp; Effective Breakdown">
        <i class="ri-shield-check-line"></i> Privileges
    </a>
    <button type="button" class="btn btn-sm btn-info" onclick='openEditModal(<?php echo $edit_payload; ?>)'>Edit</button>
    <button type="button" class="btn btn-sm btn-dark" onclick='openPolicyModal(<?php echo $policy_payload; ?>)' title="Inline Allow/Deny Overrides">
        <i class="ri-shield-user-line"></i> Policy
    </button>
    <?php if ($status == '1') { ?>
        <a class="btn btn-sm btn-warning" href="<?php echo htmlspecialchars($url_file_name, ENT_QUOTES, 'UTF-8'); ?>?b_status=2&id=<?php echo $mid; ?>">Block</a>
    <?php } else { ?>
        <a class="btn btn-sm btn-success" href="<?php echo htmlspecialchars($url_file_name, ENT_QUOTES, 'UTF-8'); ?>?b_status=1&id=<?php echo $mid; ?>">Unblock</a>
    <?php } ?>
    <a class="btn btn-sm btn-danger" href="<?php echo htmlspecialchars($url_file_name, ENT_QUOTES, 'UTF-8'); ?>?did=<?php echo $mid; ?>" onclick="return confirm('Delete this manager?');">Delete</a>
</td>
<td><?php echo $i++; ?></td>
<td><strong><?php echo htmlspecialchars($row['fname'] . ' ' . $row['lname'], ENT_QUOTES, 'UTF-8'); ?></strong></td>
<td>
    <div><?php echo htmlspecialchars($row['email'], ENT_QUOTES, 'UTF-8'); ?></div>
    <small class="text-muted"><?php echo htmlspecialchars($row['mobile'], ENT_QUOTES, 'UTF-8'); ?></small>
</td>
<td>
    <?php if (!empty($row['direct_role_names'])) {
        foreach ($row['direct_role_names'] as $rn) { ?>
            <span class="badge bg-primary-subtle text-primary me-1 mb-1"><?php echo htmlspecialchars($rn, ENT_QUOTES, 'UTF-8'); ?></span>
    <?php } } else { ?>
        <span class="text-muted fs-12">None</span>
    <?php } ?>
</td>
<td>
    <?php if (!empty($row['team_names'])) {
        foreach ($row['team_names'] as $tn) { ?>
            <span class="badge bg-info-subtle text-info me-1 mb-1"><?php echo htmlspecialchars($tn, ENT_QUOTES, 'UTF-8'); ?></span>
    <?php } } else { ?>
        <span class="text-muted fs-12">No Team</span>
    <?php } ?>
</td>
<td>
    <?php if ($row['inline_allow_cnt'] > 0) { ?>
        <span class="badge bg-success-subtle text-success me-1">+<?php echo $row['inline_allow_cnt']; ?> Allow</span>
    <?php } ?>
    <?php if ($row['inline_deny_cnt'] > 0) { ?>
        <span class="badge bg-danger-subtle text-danger">-<?php echo $row['inline_deny_cnt']; ?> Deny</span>
    <?php } ?>
    <?php if ($row['inline_allow_cnt'] === 0 && $row['inline_deny_cnt'] === 0) { ?>
        <span class="text-muted fs-12">Inherit</span>
    <?php } ?>
</td>
<td style="text-align: center;">
    <?php if ($is_team_admin) { ?>
        <a href="<?php echo htmlspecialchars($url_file_name, ENT_QUOTES, 'UTF-8'); ?>?toggle_team_admin=0&id=<?php echo $mid; ?>" class="badge bg-danger-subtle text-danger fs-12 px-2 py-1">
            <i class="ri-shield-user-line me-1"></i>Yes
        </a>
    <?php } else { ?>
        <a href="<?php echo htmlspecialchars($url_file_name, ENT_QUOTES, 'UTF-8'); ?>?toggle_team_admin=1&id=<?php echo $mid; ?>" class="badge bg-light text-muted border fs-12 px-2 py-1">No</a>
    <?php } ?>
</td>
<td><?php echo htmlspecialchars($row['date'], ENT_QUOTES, 'UTF-8'); ?></td>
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
    <div class="col-md-6">
        <div class="input-group">
            <input type="tel" name="mobile" id="mobile" class="form-control" placeholder="Mobile *" data-contact-picker="true" autocomplete="tel" required>
            <button type="button" class="btn btn-primary btn-contact-picker" title="Select from Phone Contacts">
                <i class="ri-contacts-book-2-line me-1"></i> Contacts
            </button>
        </div>
    </div>
    <div class="col-md-12"><input type="password" name="password" id="password" class="form-control" placeholder="Password (leave blank on edit to keep existing)"></div>
</div>

<div class="mt-3">
    <label class="form-label fw-semibold">Assign Direct Roles (Multiple Allowed)</label>
    <div class="border rounded p-2 bg-light" style="max-height:170px; overflow-y:auto;">
        <div class="row g-2">
            <?php foreach ($all_roles as $rl) { ?>
                <div class="col-md-6">
                    <div class="form-check">
                        <input class="form-check-input mgr-role-chk" type="checkbox" name="role_ids[]" value="<?php echo (int)$rl['id']; ?>" id="mgr_role_<?php echo (int)$rl['id']; ?>">
                        <label class="form-check-label" for="mgr_role_<?php echo (int)$rl['id']; ?>">
                            <?php echo htmlspecialchars($rl['role_name'], ENT_QUOTES, 'UTF-8'); ?>
                        </label>
                    </div>
                </div>
            <?php } ?>
        </div>
    </div>
</div>

<div class="form-check form-switch p-2 border rounded bg-light mt-3">
    <input class="form-check-input ms-0 me-2" type="checkbox" name="can_manage_teams" id="modal_can_manage_teams" value="1">
    <label class="form-check-label fw-semibold" for="modal_can_manage_teams">
        Global Team Admin Privilege (Legacy Flag)
        <div class="fs-12 text-muted fw-normal">Also grants team management access</div>
    </label>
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
        <small class="text-muted">Explicit <strong>Deny</strong> always overrides Role &amp; Team permissions. <strong>Allow</strong> grants access even if not in Roles/Teams.</small>
    </div>
    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
</div>
<div class="modal-body">
    <div class="table-responsive">
        <table class="table table-bordered table-sm align-middle mb-0">
            <thead class="table-light">
                <tr>
                    <th>Module</th>
                    <th class="text-center">View</th>
                    <th class="text-center">Create</th>
                    <th class="text-center">Edit</th>
                    <th class="text-center">Delete</th>
                </tr>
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
                                    <option value="1">Allow</option>
                                    <option value="-1">Deny</option>
                                </select>
                            <?php } else { ?>
                                <span class="text-muted">—</span>
                            <?php } ?>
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
    document.getElementById('modal_can_manage_teams').checked = false;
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
    document.getElementById('modal_can_manage_teams').checked = (parseInt(data.can_manage_teams) === 1);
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
                if (el && data.inline[mod][act] !== undefined) {
                    el.value = String(data.inline[mod][act]);
                }
            });
        });
    }
    new bootstrap.Modal(document.getElementById('inlinePolicyModal')).show();
}
</script>

<script src="../assets/js/contact-picker.js"></script>
<?php include('footer.php'); ?>
