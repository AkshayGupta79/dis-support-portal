<?php include('header.php'); 
require_once __DIR__ . '/../includes/rbac_helper.php';
rbac_ensure_seeded($con);

$team_id = isset($_GET['team_id']) ? intval($_GET['team_id']) : 0;
if($team_id <= 0) {
    echo "<script>window.location.href='team.php';</script>";
    exit;
}

// Fetch Team Details
$t_stmt = $con->prepare("SELECT * FROM `team` WHERE id = ?");
$t_stmt->bind_param("i", $team_id);
$t_stmt->execute();
$team = $t_stmt->get_result()->fetch_assoc();
$t_stmt->close();

if(!$team) {
    echo "<script>alert('Team not found.');window.location.href='team.php';</script>";
    exit;
}

// Fetch Current Members in Team
$members_stmt = $con->prepare("
    SELECT tm.*, m.fname, m.lname, m.email, m.mobile, m.status as manager_account_status
    FROM `team_member` tm
    INNER JOIN `manager` m ON tm.manager_id = m.sno
    WHERE tm.team_id = ?
    ORDER BY (tm.role = 'team_lead') DESC, tm.id ASC
");
$members_stmt->bind_param("i", $team_id);
$members_stmt->execute();
$members_q = $members_stmt->get_result();

// Fetch All Active Managers NOT in this team for the Add Member dropdown
$avail_stmt = $con->prepare("
    SELECT m.sno, m.fname, m.lname, m.email, m.mobile
    FROM `manager` m
    WHERE m.status != '0' 
      AND m.sno NOT IN (SELECT manager_id FROM `team_member` WHERE team_id = ?)
    ORDER BY m.fname ASC
");
$avail_stmt->bind_param("i", $team_id);
$avail_stmt->execute();
$avail_managers_q = $avail_stmt->get_result();

// ADD OR UPDATE MEMBER
if(isset($_POST['save_member']))
{
    verify_csrf();
    $member_row_id          = isset($_POST['member_row_id']) ? intval($_POST['member_row_id']) : 0;
    $manager_id             = isset($_POST['manager_id']) ? intval($_POST['manager_id']) : 0;
    $manager_ids            = array_values(array_unique(array_filter(array_map('intval', $_POST['manager_ids'] ?? []), fn($v) => $v > 0)));
    if ($manager_id > 0 && empty($manager_ids)) {
        $manager_ids = [$manager_id];
    }
    $role                   = trim($_POST['role'] ?? 'field_engineer');
    $can_diagnose           = isset($_POST['can_diagnose']) ? 1 : 0;
    $can_assign_tickets     = isset($_POST['can_assign_tickets']) ? 1 : 0;
    $can_manage_vendors     = isset($_POST['can_manage_vendors']) ? 1 : 0;
    $can_approve_quotations = isset($_POST['can_approve_quotations']) ? 1 : 0;
    $can_manage_teams       = isset($_POST['can_manage_teams']) ? 1 : 0;
    $can_view_reports       = isset($_POST['can_view_reports']) ? 1 : 0;
    $can_create_tickets     = isset($_POST['can_create_tickets']) ? 1 : 0;

    if($member_row_id == 0) 
    {
        // Add one or multiple managers
        if(empty($manager_ids)) {
            echo "<script>alert('Please select at least one manager to add.');window.location.href='team_member.php?team_id=$team_id';</script>";
            exit;
        }

        $ins_stmt = $con->prepare("
            INSERT INTO `team_member` 
            (team_id, manager_id, role, can_diagnose, can_assign_tickets, can_manage_vendors, can_approve_quotations, can_manage_teams, can_view_reports, can_create_tickets, status, joined_at)
            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1, NOW())
        ");
        foreach ($manager_ids as $mid_add) {
            $ins_stmt->bind_param("iisiiiiiii", $team_id, $mid_add, $role, $can_diagnose, $can_assign_tickets, $can_manage_vendors, $can_approve_quotations, $can_manage_teams, $can_view_reports, $can_create_tickets);
            $ins_stmt->execute();
            $new_tmid = (int)$con->insert_id;
            if($new_tmid > 0 && function_exists('ensure_entity_arn')) {
                ensure_entity_arn($con, 'team_member', $new_tmid, ['role' => $role]);
            }
        }
        $ins_stmt->close();
    }
    else
    {
        // Update existing member permissions
        $upd_stmt = $con->prepare("
            UPDATE `team_member` SET 
                role = ?,
                can_diagnose = ?,
                can_assign_tickets = ?,
                can_manage_vendors = ?,
                can_approve_quotations = ?,
                can_manage_teams = ?,
                can_view_reports = ?,
                can_create_tickets = ?
            WHERE id = ? AND team_id = ?
        ");
        $upd_stmt->bind_param("siiiiiiiii", $role, $can_diagnose, $can_assign_tickets, $can_manage_vendors, $can_approve_quotations, $can_manage_teams, $can_view_reports, $can_create_tickets, $member_row_id, $team_id);
        $upd_stmt->execute();
        $upd_stmt->close();

        if(function_exists('ensure_entity_arn')) {
            ensure_entity_arn($con, 'team_member', $member_row_id, ['role' => $role]);
        }
    }

    echo "<script>window.location.href='team_member.php?team_id=$team_id';</script>";
    exit;
}

// REMOVE MEMBER
if(isset($_GET['remove_member_id']))
{
    $rm_id = intval($_GET['remove_member_id']);
    $del_stmt = $con->prepare("DELETE FROM `team_member` WHERE id = ? AND team_id = ?");
    $del_stmt->bind_param("ii", $rm_id, $team_id);
    $del_stmt->execute();
    $del_stmt->close();

    echo "<script>window.location.href='team_member.php?team_id=$team_id';</script>";
    exit;
}
?>

<div class="main-content">
<div class="page-content">
<div class="container-fluid">

    <div class="d-flex align-items-center justify-content-between mb-4">
        <div>
            <div class="d-flex align-items-center gap-2">
                <a href="team.php" class="btn btn-sm btn-light border"><i class="ri-arrow-left-line"></i> Back to Teams</a>
                <h4 class="mb-0" style="font-weight: 700;"><?php echo htmlspecialchars($team['name'], ENT_QUOTES, 'UTF-8'); ?></h4>
                <span class="badge bg-primary-subtle text-primary">Team Members</span>
            </div>
            <p class="text-muted mb-0 mt-1 fs-13"><?php echo htmlspecialchars($team['description'] ?? 'No description provided.', ENT_QUOTES, 'UTF-8'); ?></p>
        </div>
        <div>
            <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#memberModal" onclick="openAddMemberModal()">
                <i class="ri-user-add-line align-bottom me-1"></i> Add Member to Team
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
                                <th>Manager / Engineer</th>
                                <th>Contact Details</th>
                                <th style="text-align: center;">Team Role</th>
                                <th>Active Capability Flags</th>
                                <th>Joined Date</th>
                                <th style="text-align: center; width: 140px;">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                        <?php
                        $i = 1;
                        while($mem = $members_q->fetch_assoc()) {
                            $role_badge = 'bg-secondary';
                            $role_title = ucfirst(str_replace('_', ' ', $mem['role']));
                            if($mem['role'] === 'team_lead') $role_badge = 'bg-success';
                            elseif($mem['role'] === 'field_engineer') $role_badge = 'bg-info';
                            elseif($mem['role'] === 'backend_operator') $role_badge = 'bg-warning text-dark';
                        ?>
                            <tr>
                                <td><?php echo $i++; ?></td>
                                <td>
                                    <strong><?php echo htmlspecialchars($mem['fname'] . ' ' . $mem['lname'], ENT_QUOTES, 'UTF-8'); ?></strong>
                                    <div class="fs-11 text-muted">ID: #<?php echo $mem['manager_id']; ?> | <code class="fs-10"><?php echo htmlspecialchars($mem['arn'] ?? '', ENT_QUOTES, 'UTF-8'); ?></code></div>
                                </td>
                                <td>
                                    <div><i class="ri-mail-line me-1 text-muted"></i><?php echo htmlspecialchars($mem['email'], ENT_QUOTES, 'UTF-8'); ?></div>
                                    <div><i class="ri-phone-line me-1 text-muted"></i><?php echo htmlspecialchars($mem['mobile'], ENT_QUOTES, 'UTF-8'); ?></div>
                                </td>
                                <td style="text-align: center;">
                                    <span class="badge <?php echo $role_badge; ?> px-2 py-1 fs-12"><?php echo $role_title; ?></span>
                                </td>
                                <td>
                                    <div class="d-flex flex-wrap gap-1">
                                        <?php if($mem['can_diagnose']) { ?>
                                            <span class="badge bg-primary-subtle text-primary fs-11" title="Can fill diagnosis form on-site"><i class="ri-stethoscope-line me-1"></i>Diagnose</span>
                                        <?php } ?>
                                        <?php if($mem['can_assign_tickets']) { ?>
                                            <span class="badge bg-info-subtle text-info fs-11" title="Can assign tickets"><i class="ri-user-shared-line me-1"></i>Assign</span>
                                        <?php } ?>
                                        <?php if($mem['can_manage_vendors']) { ?>
                                            <span class="badge bg-warning-subtle text-warning fs-11" title="Can escalate to vendor"><i class="ri-store-2-line me-1"></i>Vendors</span>
                                        <?php } ?>
                                        <?php if($mem['can_approve_quotations']) { ?>
                                            <span class="badge bg-success-subtle text-success fs-11" title="Can approve quotations"><i class="ri-check-double-line me-1"></i>Quotes</span>
                                        <?php } ?>
                                        <?php if($mem['can_manage_teams']) { ?>
                                            <span class="badge bg-danger-subtle text-danger fs-11" title="Can manage team members"><i class="ri-shield-user-line me-1"></i>Team Admin</span>
                                        <?php } ?>
                                        <?php if($mem['can_create_tickets']) { ?>
                                            <span class="badge bg-secondary-subtle text-secondary fs-11" title="Can create calls on-site"><i class="ri-add-circle-line me-1"></i>Create Call</span>
                                        <?php } ?>
                                    </div>
                                </td>
                                <td><?php echo date('d-M-Y', strtotime($mem['joined_at'])); ?></td>
                                <td style="text-align: center;">
                                    <!-- Direct & Inline Privileges -->
                                    <a class="btn btn-sm btn-primary" href="manager_privileges.php?manager_id=<?php echo (int)$mem['manager_id']; ?>" title="Direct &amp; Inline Privileges">
                                        <i class="ri-shield-user-line"></i>
                                    </a>
                                    <!-- Edit Permissions -->
                                    <button class="btn btn-sm btn-info" onclick='openEditMemberModal(<?php echo json_encode($mem); ?>)'>
                                        <i class="ri-edit-line"></i>
                                    </button>
                                    <!-- Remove -->
                                    <a class="btn btn-sm btn-danger" href="team_member.php?team_id=<?php echo $team_id; ?>&remove_member_id=<?php echo $mem['id']; ?>" onclick="return confirm('Remove this member from the team?');">
                                        <i class="ri-user-unfollow-line"></i>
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

<!-- ADD / EDIT MEMBER MODAL -->
<div class="modal fade" id="memberModal" tabindex="-1" aria-labelledby="memberModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content">
            <form method="POST">
                <?php echo csrf_field(); ?>
                <input type="hidden" name="member_row_id" id="modal_member_row_id" value="0">
                <div class="modal-header">
                    <h5 class="modal-title" id="memberModalLabel">Add Member to Team</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <!-- Manager Selection (Visible only when adding; multiple allowed) -->
                    <div class="mb-3" id="manager_select_group">
                        <label for="modal_manager_ids" class="form-label">Select Manager(s) / Staff Member(s) <span class="text-danger">*</span></label>
                        <select class="form-select" id="modal_manager_ids" name="manager_ids[]" multiple size="5">
                            <?php 
                            mysqli_data_seek($avail_managers_q, 0);
                            while($av = $avail_managers_q->fetch_assoc()) { 
                            ?>
                                <option value="<?php echo $av['sno']; ?>"><?php echo htmlspecialchars($av['fname'] . ' ' . $av['lname'] . ' (' . $av['email'] . ')', ENT_QUOTES, 'UTF-8'); ?></option>
                            <?php } ?>
                        </select>
                        <div class="form-text fs-11">Hold Ctrl/Cmd (or tap) to select multiple managers at once.</div>
                    </div>

                    <!-- Role Dropdown -->
                    <div class="mb-3">
                        <label for="modal_role" class="form-label">Team Role <span class="text-danger">*</span></label>
                        <select class="form-select" id="modal_role" name="role" onchange="applyRolePresets(this.value)">
                            <option value="field_engineer">Field Engineer (On-site diagnostic technician)</option>
                            <option value="team_lead">Team Lead (Full supervisory & assignment control)</option>
                            <option value="backend_operator">Backend Operator (Call center / dispatch / quotations)</option>
                            <option value="member">General Member (Basic call creation)</option>
                        </select>
                    </div>

                    <!-- Granular Capability Checkboxes -->
                    <label class="form-label fw-semibold">Granular Capabilities & Permissions</label>
                    <div class="row g-2 p-3 border rounded bg-light">
                        <div class="col-md-6">
                            <div class="form-check form-switch">
                                <input class="form-check-input" type="checkbox" name="can_diagnose" id="chk_can_diagnose" value="1">
                                <label class="form-check-label" for="chk_can_diagnose">
                                    <strong>Can Diagnose Calls</strong>
                                    <div class="fs-12 text-muted">Fill on-site diagnosis, upload photos, request parts</div>
                                </label>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="form-check form-switch">
                                <input class="form-check-input" type="checkbox" name="can_assign_tickets" id="chk_can_assign_tickets" value="1">
                                <label class="form-check-label" for="chk_can_assign_tickets">
                                    <strong>Can Assign Calls</strong>
                                    <div class="fs-12 text-muted">Dispatch tickets to field engineers within team</div>
                                </label>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="form-check form-switch">
                                <input class="form-check-input" type="checkbox" name="can_manage_vendors" id="chk_can_manage_vendors" value="1">
                                <label class="form-check-label" for="chk_can_manage_vendors">
                                    <strong>Can Manage Vendors</strong>
                                    <div class="fs-12 text-muted">Escalate repair problems and parts requests to vendors</div>
                                </label>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="form-check form-switch">
                                <input class="form-check-input" type="checkbox" name="can_approve_quotations" id="chk_can_approve_quotations" value="1">
                                <label class="form-check-label" for="chk_can_approve_quotations">
                                    <strong>Can Approve Quotations</strong>
                                    <div class="fs-12 text-muted">Perform Level-1 manager audit on vendor estimates</div>
                                </label>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="form-check form-switch">
                                <input class="form-check-input" type="checkbox" name="can_manage_teams" id="chk_can_manage_teams" value="1">
                                <label class="form-check-label" for="chk_can_manage_teams">
                                    <strong>Can Manage Team Members</strong>
                                    <div class="fs-12 text-muted">Add/remove colleagues and modify roles in this team</div>
                                </label>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="form-check form-switch">
                                <input class="form-check-input" type="checkbox" name="can_create_tickets" id="chk_can_create_tickets" value="1" checked>
                                <label class="form-check-label" for="chk_can_create_tickets">
                                    <strong>Can Create Calls On-Site</strong>
                                    <div class="fs-12 text-muted">Open fresh tickets on behalf of clients while in the field</div>
                                </label>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="form-check form-switch">
                                <input class="form-check-input" type="checkbox" name="can_view_reports" id="chk_can_view_reports" value="1">
                                <label class="form-check-label" for="chk_can_view_reports">
                                    <strong>Can View Team Reports</strong>
                                    <div class="fs-12 text-muted">View team performance and audit logs</div>
                                </label>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-light" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" name="save_member" class="btn btn-primary" id="modal_member_submit_btn">Add to Team</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
function applyRolePresets(role) {
    if(role === 'team_lead') {
        document.getElementById('chk_can_diagnose').checked = true;
        document.getElementById('chk_can_assign_tickets').checked = true;
        document.getElementById('chk_can_manage_vendors').checked = true;
        document.getElementById('chk_can_approve_quotations').checked = true;
        document.getElementById('chk_can_manage_teams').checked = true;
        document.getElementById('chk_can_create_tickets').checked = true;
        document.getElementById('chk_can_view_reports').checked = true;
    } else if(role === 'field_engineer') {
        document.getElementById('chk_can_diagnose').checked = true;
        document.getElementById('chk_can_assign_tickets').checked = false;
        document.getElementById('chk_can_manage_vendors').checked = false;
        document.getElementById('chk_can_approve_quotations').checked = false;
        document.getElementById('chk_can_manage_teams').checked = false;
        document.getElementById('chk_can_create_tickets').checked = true;
        document.getElementById('chk_can_view_reports').checked = false;
    } else if(role === 'backend_operator') {
        document.getElementById('chk_can_diagnose').checked = false;
        document.getElementById('chk_can_assign_tickets').checked = true;
        document.getElementById('chk_can_manage_vendors').checked = true;
        document.getElementById('chk_can_approve_quotations').checked = true;
        document.getElementById('chk_can_manage_teams').checked = false;
        document.getElementById('chk_can_create_tickets').checked = true;
        document.getElementById('chk_can_view_reports').checked = true;
    } else {
        document.getElementById('chk_can_diagnose').checked = false;
        document.getElementById('chk_can_assign_tickets').checked = false;
        document.getElementById('chk_can_manage_vendors').checked = false;
        document.getElementById('chk_can_approve_quotations').checked = false;
        document.getElementById('chk_can_manage_teams').checked = false;
        document.getElementById('chk_can_create_tickets').checked = true;
        document.getElementById('chk_can_view_reports').checked = false;
    }
}

function openAddMemberModal() {
    document.getElementById('memberModalLabel').innerText = 'Add Member to Team';
    document.getElementById('modal_member_row_id').value = '0';
    document.getElementById('manager_select_group').style.display = 'block';
    document.getElementById('modal_manager_id').value = '';
    document.getElementById('modal_role').value = 'field_engineer';
    applyRolePresets('field_engineer');
    document.getElementById('modal_member_submit_btn').innerText = 'Add to Team';
}

function openEditMemberModal(data) {
    document.getElementById('memberModalLabel').innerText = 'Edit Member Capabilities (' + data.fname + ' ' + data.lname + ')';
    document.getElementById('modal_member_row_id').value = data.id;
    document.getElementById('manager_select_group').style.display = 'none';
    document.getElementById('modal_role').value = data.role;
    document.getElementById('chk_can_diagnose').checked = (parseInt(data.can_diagnose) === 1);
    document.getElementById('chk_can_assign_tickets').checked = (parseInt(data.can_assign_tickets) === 1);
    document.getElementById('chk_can_manage_vendors').checked = (parseInt(data.can_manage_vendors) === 1);
    document.getElementById('chk_can_approve_quotations').checked = (parseInt(data.can_approve_quotations) === 1);
    document.getElementById('chk_can_manage_teams').checked = (parseInt(data.can_manage_teams) === 1);
    document.getElementById('chk_can_create_tickets').checked = (parseInt(data.can_create_tickets) === 1);
    document.getElementById('chk_can_view_reports').checked = (parseInt(data.can_view_reports) === 1);
    document.getElementById('modal_member_submit_btn').innerText = 'Update Capabilities';
    var myModal = new bootstrap.Modal(document.getElementById('memberModal'));
    myModal.show();
}
</script>

<?php include('footer.php'); ?>
