<?php
/**
 * GET/POST/PUT/DELETE /api/v1/admin/teams.php
 * Teams & Team Members (7 granular capability flags) CRUD.
 */
declare(strict_types=1);

require_once __DIR__ . '/../_core/bootstrap.php';

$method = api_require_method(['GET', 'POST', 'PUT', 'DELETE']);
$actor = api_require_auth($con, ['admin', 'manager']);

if ($method === 'GET') {
    $team_id = api_int('team_id', 0);
    if ($team_id > 0) {
        $ts = $con->prepare("SELECT * FROM team WHERE id = ? LIMIT 1");
        $ts->bind_param('i', $team_id);
        $ts->execute();
        $team = $ts->get_result()->fetch_assoc();
        $ts->close();
        if (!$team) {
            api_error('Team not found.', 404);
        }

        $ms = $con->prepare("
            SELECT tm.*, m.fname, m.lname, m.email, m.mobile, m.status AS manager_status
            FROM team_member tm
            LEFT JOIN manager m ON tm.manager_id = m.sno
            WHERE tm.team_id = ?
            ORDER BY tm.id ASC
        ");
        $ms->bind_param('i', $team_id);
        $ms->execute();
        $members = $ms->get_result()->fetch_all(MYSQLI_ASSOC);
        $ms->close();

        api_ok(['team' => $team, 'members' => $members], 'Team roster loaded.');
    }

    if ($actor['role'] === 'manager' && empty($actor['permissions']['can_manage_teams'])) {
        $ms = $con->prepare("
            SELECT t.* FROM team t
            INNER JOIN team_member tm ON t.id = tm.team_id
            WHERE tm.manager_id = ? AND tm.status = 1 AND t.status = 1
            ORDER BY t.id DESC
        ");
        $ms->bind_param('i', $actor['user_id']);
        $ms->execute();
        $teams = $ms->get_result()->fetch_all(MYSQLI_ASSOC);
        $ms->close();
    } else {
        $res = mysqli_query($con, "
            SELECT t.*, COUNT(tm.id) AS member_count
            FROM team t
            LEFT JOIN team_member tm ON tm.team_id = t.id AND tm.status = 1
            GROUP BY t.id
            ORDER BY t.id DESC
        ");
        $teams = $res ? mysqli_fetch_all($res, MYSQLI_ASSOC) : [];
    }
    api_ok($teams, 'Teams loaded.');
}

api_require_permission($actor, 'can_manage_teams');
$action = strtolower(api_str('action'));

if ($action === 'save_member') {
    $team_id = api_int('team_id', 0);
    $manager_id = api_int('manager_id', 0);
    $member_id = api_int('member_id', 0);
    $role = api_str('role', 'member');
    $c_diag = api_int('can_diagnose', 0) ? 1 : 0;
    $c_assign = api_int('can_assign_tickets', 0) ? 1 : 0;
    $c_vend = api_int('can_manage_vendors', 0) ? 1 : 0;
    $c_quot = api_int('can_approve_quotations', 0) ? 1 : 0;
    $c_team = api_int('can_manage_teams', 0) ? 1 : 0;
    $c_rep = api_int('can_view_reports', 0) ? 1 : 0;
    $c_crt = api_int('can_create_tickets', 1) ? 1 : 0;

    if ($team_id <= 0 || $manager_id <= 0) {
        api_error('team_id and manager_id are required.', 422);
    }

    if ($member_id > 0) {
        $u = $con->prepare("UPDATE team_member SET role=?, can_diagnose=?, can_assign_tickets=?, can_manage_vendors=?, can_approve_quotations=?, can_manage_teams=?, can_view_reports=?, can_create_tickets=? WHERE id=? AND team_id=?");
        $u->bind_param('siiiiiiiii', $role, $c_diag, $c_assign, $c_vend, $c_quot, $c_team, $c_rep, $c_crt, $member_id, $team_id);
        $u->execute();
        $u->close();
        api_ok(['id' => $member_id], 'Team member updated.');
    }

    $ins = $con->prepare("INSERT INTO team_member (team_id, manager_id, role, can_diagnose, can_assign_tickets, can_manage_vendors, can_approve_quotations, can_manage_teams, can_view_reports, can_create_tickets, status, joined_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1, NOW())");
    $ins->bind_param('iisiiiiiii', $team_id, $manager_id, $role, $c_diag, $c_assign, $c_vend, $c_quot, $c_team, $c_rep, $c_crt);
    $ins->execute();
    $new_id = (int)$con->insert_id;
    $ins->close();
    $arn = ensure_entity_arn($con, 'team_member', $new_id, ['role' => $role]);
    api_created(['id' => $new_id, 'arn' => $arn], 'Team member added.');
}

if ($action === 'remove_member') {
    $team_id = api_int('team_id', 0);
    $member_id = api_int('member_id', 0);
    $d = $con->prepare("DELETE FROM team_member WHERE id = ? AND team_id = ?");
    $d->bind_param('ii', $member_id, $team_id);
    $d->execute();
    $d->close();
    api_ok(['id' => $member_id], 'Team member removed.');
}

if ($method === 'DELETE') {
    $team_id = api_int('id', api_int('team_id', 0));
    if ($team_id <= 0) {
        api_error('Valid team id is required.', 422);
    }
    $chk = $con->prepare("SELECT COUNT(*) AS cnt FROM ticket WHERE team_id = ?");
    $chk->bind_param('i', $team_id);
    $chk->execute();
    $cnt = (int)($chk->get_result()->fetch_assoc()['cnt'] ?? 0);
    $chk->close();
    if ($cnt > 0) {
        api_error('Cannot delete team with assigned tickets.', 409);
    }
    $con->begin_transaction();
    try {
        $d1 = $con->prepare("DELETE FROM team_member WHERE team_id = ?");
        $d1->bind_param('i', $team_id);
        $d1->execute();
        $d1->close();
        $d2 = $con->prepare("DELETE FROM team WHERE id = ?");
        $d2->bind_param('i', $team_id);
        $d2->execute();
        $d2->close();
        $con->commit();
    } catch (\Throwable $e) {
        $con->rollback();
        throw $e;
    }
    api_ok(['id' => $team_id], 'Team deleted.');
}

$team_id = api_int('id', api_int('team_id', 0));
$name = api_str('name');
$description = api_str('description');
$status = api_int('status', 1) ? 1 : 0;

if ($name === '') {
    api_error('Team name is required.', 422);
}

if ($team_id > 0) {
    $u = $con->prepare("UPDATE team SET name = ?, description = ?, status = ?, updated_at = NOW() WHERE id = ?");
    $u->bind_param('ssii', $name, $description, $status, $team_id);
    $u->execute();
    $u->close();
    api_ok(['id' => $team_id], 'Team updated.');
}

$cby = $actor['user_id'];
$cbt = $actor['role'];
$ins = $con->prepare("INSERT INTO team (name, description, created_by, created_by_type, status, created_at, updated_at) VALUES (?, ?, ?, ?, ?, NOW(), NOW())");
$ins->bind_param('ssisi', $name, $description, $cby, $cbt, $status);
$ins->execute();
$new_id = (int)$con->insert_id;
$ins->close();
$arn = ensure_entity_arn($con, 'team', $new_id, ['name' => $name]);

if ($actor['role'] === 'manager') {
    $ms = $con->prepare("INSERT INTO team_member (team_id, manager_id, role, can_diagnose, can_assign_tickets, can_manage_vendors, can_approve_quotations, can_manage_teams, can_view_reports, can_create_tickets, status, joined_at) VALUES (?, ?, 'team_lead', 1, 1, 1, 1, 1, 1, 1, 1, NOW())");
    $ms->bind_param('ii', $new_id, $cby);
    $ms->execute();
    $ms->close();
}

api_created(['id' => $new_id, 'arn' => $arn], 'Team created.');
