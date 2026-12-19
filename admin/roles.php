<?php
include('header.php');
require_once __DIR__ . '/../includes/rbac_helper.php';
require_once __DIR__ . '/../includes/activity_helper.php';
rbac_ensure_seeded($con);

$modules = rbac_modules();

// Handle Save Role (Create or Update)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['save_role'])) {
    verify_csrf();
    $role_id   = isset($_POST['role_id']) ? (int)$_POST['role_id'] : 0;
    $role_name = trim((string)($_POST['role_name'] ?? ''));
    $desc      = trim((string)($_POST['description'] ?? ''));
    $status    = isset($_POST['status']) ? ((int)$_POST['status'] === 1 ? 1 : 0) : 1;
    $posted_perms = $_POST['perms'] ?? [];

    if ($role_name === '') {
        echo "<script>alert('Role name is required.');window.location.href='roles.php';</script>";
        exit;
    }

    mysqli_begin_transaction($con);
    try {
        if ($role_id === 0) {
            $stmt = $con->prepare("INSERT INTO `roles` (role_name, description, is_system, status, created_by_type, created_by_id) VALUES (?, ?, 0, ?, 'Admin', ?)");
            $admin_id = (int)($u_user_id ?? 1);
            $stmt->bind_param("ssii", $role_name, $desc, $status, $admin_id);
            $stmt->execute();
            $role_id = (int)$stmt->insert_id;
            $stmt->close();
        } else {
            $stmt = $con->prepare("UPDATE `roles` SET role_name = ?, description = ?, status = ? WHERE id = ?");
            $stmt->bind_param("ssii", $role_name, $desc, $status, $role_id);
            $stmt->execute();
            $stmt->close();
        }

        $del = $con->prepare("DELETE FROM `role_permissions` WHERE role_id = ?");
        $del->bind_param("i", $role_id);
        $del->execute();
        $del->close();

        $ins = $con->prepare("INSERT INTO `role_permissions` (role_id, module_key, can_view, can_create, can_edit, can_delete) VALUES (?, ?, ?, ?, ?, ?)");
        foreach ($modules as $mod_key => $meta) {
            $allowed_actions = $meta['actions'];
            $v = (in_array('view', $allowed_actions, true) && !empty($posted_perms[$mod_key]['view'])) ? 1 : 0;
            $c = (in_array('create', $allowed_actions, true) && !empty($posted_perms[$mod_key]['create'])) ? 1 : 0;
            $e = (in_array('edit', $allowed_actions, true) && !empty($posted_perms[$mod_key]['edit'])) ? 1 : 0;
            $d = (in_array('delete', $allowed_actions, true) && !empty($posted_perms[$mod_key]['delete'])) ? 1 : 0;
            if ($v || $c || $e || $d) {
                $ins->bind_param("isiiii", $role_id, $mod_key, $v, $c, $e, $d);
                $ins->execute();
            }
        }
        $ins->close();

        mysqli_commit($con);
        rbac_bump_manager_perm_version($con, 0);
        log_activity($con, 'Admin', (int)($u_user_id ?? 1), 'rbac_role_saved', 'roles', $role_id, null, ['role_name' => $role_name]);
        echo "<script>window.location.href='roles.php?saved=1';</script>";
        exit;
    } catch (Throwable $ex) {
        mysqli_rollback($con);
        echo "<script>alert('Failed to save role. Role name may already exist.');window.location.href='roles.php';</script>";
        exit;
    }
}

// Handle Delete Role (POST + CSRF)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_role_id'])) {
    verify_csrf();
    $del_id = (int)$_POST['delete_role_id'];
    if ($del_id > 0) {
        $chk = $con->prepare("SELECT is_system FROM `roles` WHERE id = ?");
        $chk->bind_param("i", $del_id);
        $chk->execute();
        $res = $chk->get_result()->fetch_assoc();
        $chk->close();
        if ($res && (int)$res['is_system'] === 1) {
            echo "<script>alert('System roles cannot be deleted.');window.location.href='roles.php';</script>";
            exit;
        }
        $del = $con->prepare("DELETE FROM `roles` WHERE id = ? AND is_system = 0");
        $del->bind_param("i", $del_id);
        $del->execute();
        $del->close();
    }
    echo "<script>window.location.href='roles.php?deleted=1';</script>";
    exit;
}

// Fetch all roles with manager/team counts and permission maps
$roles_list = [];
$rq = mysqli_query($con, "
    SELECT r.*,
           (SELECT COUNT(*) FROM `manager_role_map` mrm WHERE mrm.role_id = r.id) AS manager_count,
           (SELECT COUNT(*) FROM `team_role_map` trm WHERE trm.role_id = r.id) AS team_count
    FROM `roles` r
    ORDER BY r.is_system DESC, r.id DESC
");
if ($rq) {
    while ($r = mysqli_fetch_assoc($rq)) {
        $r['perms'] = [];
        $roles_list[(int)$r['id']] = $r;
    }
}
$pq = mysqli_query($con, "SELECT * FROM `role_permissions`");
if ($pq) {
    while ($p = mysqli_fetch_assoc($pq)) {
        $rid = (int)$p['role_id'];
        if (isset($roles_list[$rid])) {
            $roles_list[$rid]['perms'][$p['module_key']] = [
                'view'   => (int)$p['can_view'],
                'create' => (int)$p['can_create'],
                'edit'   => (int)$p['can_edit'],
                'delete' => (int)$p['can_delete'],
            ];
        }
    }
}
?>

<div class="main-content">
<div class="page-content">
<div class="container-fluid">

    <div class="d-flex align-items-center justify-content-between mb-4">
        <div>
            <h4 class="mb-1" style="font-weight: 700;">Roles &amp; Permission Matrix</h4>
            <p class="text-muted mb-0 fs-13">Create reusable roles with granular View, Create, Edit &amp; Delete permissions. Assign roles to individual Managers or Teams.</p>
        </div>
        <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#roleModal" onclick="openAddRoleModal()">
            <i class="ri-shield-keyhole-line me-1"></i> Create New Role
        </button>
    </div>

    <?php if (isset($_GET['saved'])) { ?>
        <div class="alert alert-success alert-dismissible fade show" role="alert">
            Role &amp; permissions saved successfully.
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php } elseif (isset($_GET['deleted'])) { ?>
        <div class="alert alert-info alert-dismissible fade show" role="alert">
            Role deleted.
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
    <?php } ?>

    <div class="card">
        <div class="card-body">
            <table id="example" class="table table-bordered dt-responsive nowrap table-striped align-middle" style="width:100%">
                <thead class="table-light">
                    <tr>
                        <th style="width:50px;">S.No</th>
                        <th>Role Name</th>
                        <th>Description</th>
                        <th class="text-center">Assigned To</th>
                        <th class="text-center">Modules Enabled</th>
                        <th class="text-center">Status</th>
                        <th class="text-center" style="width:170px;">Actions</th>
                    </tr>
                </thead>
                <tbody>
                <?php
                $i = 1;
                foreach ($roles_list as $rid => $role) {
                    $enabled_mods = 0;
                    foreach ($role['perms'] as $mk => $acts) {
                        if ($acts['view'] || $acts['create'] || $acts['edit'] || $acts['delete']) {
                            $enabled_mods++;
                        }
                    }
                    $role_json = htmlspecialchars(json_encode($role), ENT_QUOTES, 'UTF-8');
                ?>
                    <tr>
                        <td><?php echo $i++; ?></td>
                        <td>
                            <strong><?php echo htmlspecialchars($role['role_name'], ENT_QUOTES, 'UTF-8'); ?></strong>
                            <?php if ((int)$role['is_system'] === 1) { ?>
                                <span class="badge bg-dark-subtle text-dark ms-1">System</span>
                            <?php } ?>
                        </td>
                        <td><?php echo htmlspecialchars($role['description'] ?? '-', ENT_QUOTES, 'UTF-8'); ?></td>
                        <td class="text-center">
                            <span class="badge bg-primary-subtle text-primary me-1"><?php echo (int)$role['manager_count']; ?> Manager(s)</span>
                            <span class="badge bg-info-subtle text-info"><?php echo (int)$role['team_count']; ?> Team(s)</span>
                        </td>
                        <td class="text-center">
                            <span class="badge bg-secondary-subtle text-secondary"><?php echo $enabled_mods; ?> / <?php echo count($modules); ?></span>
                        </td>
                        <td class="text-center">
                            <?php if ((int)$role['status'] === 1) { ?>
                                <span class="badge bg-success">Active</span>
                            <?php } else { ?>
                                <span class="badge bg-danger">Inactive</span>
                            <?php } ?>
                        </td>
                        <td class="text-center">
                            <button type="button" class="btn btn-sm btn-info" onclick='openEditRoleModal(<?php echo $role_json; ?>)'>
                                <i class="ri-edit-line"></i> Edit
                            </button>
                            <?php if ((int)$role['is_system'] === 0) { ?>
                                <form method="POST" class="d-inline" onsubmit="return confirm('Delete this role? All manager/team assignments for it will also be removed.');">
                                    <?php echo csrf_field(); ?>
                                    <input type="hidden" name="delete_role_id" value="<?php echo $rid; ?>">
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

<!-- Role Modal -->
<div class="modal fade" id="roleModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-scrollable">
        <form method="POST" class="modal-content">
            <?php echo csrf_field(); ?>
            <input type="hidden" name="role_id" id="modal_role_id" value="0">
            <div class="modal-header">
                <h5 class="modal-title" id="roleModalTitle">Create New Role</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="row g-3 mb-3">
                    <div class="col-md-5">
                        <label class="form-label">Role Name <span class="text-danger">*</span></label>
                        <input type="text" name="role_name" id="modal_role_name" class="form-control" required placeholder="e.g. Senior Support Manager">
                    </div>
                    <div class="col-md-5">
                        <label class="form-label">Description</label>
                        <input type="text" name="description" id="modal_role_desc" class="form-control" placeholder="Short summary of this role's scope">
                    </div>
                    <div class="col-md-2">
                        <label class="form-label">Status</label>
                        <select name="status" id="modal_role_status" class="form-select">
                            <option value="1">Active</option>
                            <option value="0">Inactive</option>
                        </select>
                    </div>
                </div>

                <div class="d-flex justify-content-between align-items-center mb-2">
                    <h6 class="mb-0 fw-bold">Module Permissions Matrix</h6>
                    <div>
                        <button type="button" class="btn btn-sm btn-outline-warning" onclick="applyRestrictedAdminPreset()">Restricted Admin Preset</button>
                        <button type="button" class="btn btn-sm btn-outline-success" onclick="toggleAllPerms(true)">Select All</button>
                        <button type="button" class="btn btn-sm btn-outline-secondary" onclick="toggleAllPerms(false)">Clear All</button>
                    </div>
                </div>

                <div class="table-responsive">
                    <table class="table table-bordered table-sm align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>Module</th>
                                <th class="text-center">View / Read</th>
                                <th class="text-center">Create / Add</th>
                                <th class="text-center">Edit / Update</th>
                                <th class="text-center">Delete</th>
                                <th class="text-center">Row</th>
                            </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($modules as $mod_key => $meta) {
                            $acts = $meta['actions'];
                        ?>
                            <tr>
                                <td class="fw-medium"><?php echo htmlspecialchars($meta['label'], ENT_QUOTES, 'UTF-8'); ?></td>
                                <?php foreach (['view', 'create', 'edit', 'delete'] as $act) { ?>
                                    <td class="text-center">
                                        <?php if (in_array($act, $acts, true)) { ?>
                                            <input type="checkbox"
                                                   class="form-check-input perm-chk perm-row-<?php echo htmlspecialchars($mod_key, ENT_QUOTES, 'UTF-8'); ?>"
                                                   id="perm_<?php echo htmlspecialchars($mod_key . '_' . $act, ENT_QUOTES, 'UTF-8'); ?>"
                                                   name="perms[<?php echo htmlspecialchars($mod_key, ENT_QUOTES, 'UTF-8'); ?>][<?php echo $act; ?>]"
                                                   value="1">
                                        <?php } else { ?>
                                            <span class="text-muted">—</span>
                                        <?php } ?>
                                    </td>
                                <?php } ?>
                                <td class="text-center">
                                    <button type="button" class="btn btn-xs btn-outline-primary py-0 px-2" onclick="toggleRowPerms('<?php echo htmlspecialchars($mod_key, ENT_QUOTES, 'UTF-8'); ?>')">All</button>
                                </td>
                            </tr>
                        <?php } ?>
                        </tbody>
                    </table>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" name="save_role" class="btn btn-primary">Save Role</button>
            </div>
        </form>
    </div>
</div>

<script>
var restrictedAdminPreset = <?php echo json_encode(rbac_restricted_admin_matrix()); ?>;
function applyRestrictedAdminPreset() {
    toggleAllPerms(false);
    Object.keys(restrictedAdminPreset).forEach(function(mod) {
        ['view', 'create', 'edit', 'delete'].forEach(function(act) {
            var el = document.getElementById('perm_' + mod + '_' + act);
            if (el && parseInt(restrictedAdminPreset[mod][act]) === 1) {
                el.checked = true;
            }
        });
    });
}
function toggleAllPerms(state) {
    document.querySelectorAll('.perm-chk').forEach(function(el) { el.checked = state; });
}
function toggleRowPerms(modKey) {
    var chks = document.querySelectorAll('.perm-row-' + modKey);
    var allChecked = Array.from(chks).every(function(el) { return el.checked; });
    chks.forEach(function(el) { el.checked = !allChecked; });
}
function openAddRoleModal() {
    document.getElementById('roleModalTitle').innerText = 'Create New Role';
    document.getElementById('modal_role_id').value = '0';
    document.getElementById('modal_role_name').value = '';
    document.getElementById('modal_role_desc').value = '';
    document.getElementById('modal_role_status').value = '1';
    toggleAllPerms(false);
}
function openEditRoleModal(role) {
    document.getElementById('roleModalTitle').innerText = 'Edit Role: ' + role.role_name;
    document.getElementById('modal_role_id').value = role.id;
    document.getElementById('modal_role_name').value = role.role_name || '';
    document.getElementById('modal_role_desc').value = role.description || '';
    document.getElementById('modal_role_status').value = String(role.status);
    toggleAllPerms(false);
    if (role.perms) {
        Object.keys(role.perms).forEach(function(mod) {
            ['view', 'create', 'edit', 'delete'].forEach(function(act) {
                var el = document.getElementById('perm_' + mod + '_' + act);
                if (el && parseInt(role.perms[mod][act]) === 1) {
                    el.checked = true;
                }
            });
        });
    }
    new bootstrap.Modal(document.getElementById('roleModal')).show();
}
</script>

<?php include('footer.php'); ?>
