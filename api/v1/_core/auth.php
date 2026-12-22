<?php
/**
 * DIS-Ticket REST API v1 — Bearer Token Auth & Role/Permission Guards
 */
declare(strict_types=1);

require_once __DIR__ . '/../../../includes/rbac_helper.php';

function api_extract_bearer_token(): string {
    $auth = $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '';
    if ($auth === '' && function_exists('apache_request_headers')) {
        $headers = apache_request_headers();
        foreach ($headers as $k => $v) {
            if (strcasecmp($k, 'Authorization') === 0) {
                $auth = $v;
                break;
            }
        }
    }
    if (preg_match('/^\s*Bearer\s+(\S+)\s*$/i', $auth, $m)) {
        return $m[1];
    }
    if (!empty($_GET['token'])) {
        return trim((string)$_GET['token']);
    }
    return '';
}

function api_load_manager_permissions(mysqli $con, int $manager_id, int $base_can_manage_teams = 0): array {
    $perms = [
        'can_diagnose'           => 0,
        'can_assign_tickets'     => 0,
        'can_manage_vendors'     => 0,
        'can_approve_quotations' => 0,
        'can_manage_teams'       => $base_can_manage_teams ? 1 : 0,
        'can_view_reports'       => 0,
        'can_create_tickets'     => 1,
    ];
    $stmt = $con->prepare("
        SELECT MAX(can_diagnose) AS can_diagnose,
               MAX(can_assign_tickets) AS can_assign_tickets,
               MAX(can_manage_vendors) AS can_manage_vendors,
               MAX(can_approve_quotations) AS can_approve_quotations,
               MAX(can_manage_teams) AS can_manage_teams,
               MAX(can_view_reports) AS can_view_reports,
               MAX(can_create_tickets) AS can_create_tickets
        FROM team_member
        WHERE manager_id = ? AND status = 1
    ");
    if ($stmt) {
        $stmt->bind_param('i', $manager_id);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if ($row) {
            foreach ($perms as $k => $v) {
                if (isset($row[$k]) && $row[$k] !== null) {
                    $perms[$k] = max($perms[$k], (int)$row[$k]);
                }
            }
        }
    }
    return $perms;
}

function api_load_manager_effective_permissions(mysqli $con, int $manager_id, int $base_can_manage_teams = 0): array {
    $matrix = resolve_manager_permissions($con, $manager_id, $base_can_manage_teams);
    // Keep Roles strictly Admin-only in Manager APIs
    if (isset($matrix['roles'])) {
        $matrix['roles'] = ['view' => 0, 'create' => 0, 'edit' => 0, 'delete' => 0];
    }
    return $matrix;
}

function api_authenticate(mysqli $con, bool $required = true): ?array {
    $token = api_extract_bearer_token();
    if ($token === '') {
        if ($required) {
            api_error('Missing Bearer authorization token.', 401);
        }
        return null;
    }

    $hash = hash('sha256', $token);
    $stmt = $con->prepare("
        SELECT id, user_type, user_id, expires_at
        FROM api_tokens
        WHERE token_hash = ? AND (expires_at IS NULL OR expires_at > NOW())
        LIMIT 1
    ");
    $stmt->bind_param('s', $hash);
    $stmt->execute();
    $tok = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$tok) {
        if ($required) {
            api_error('Invalid or expired authorization token.', 401);
        }
        return null;
    }

    $role = strtolower((string)$tok['user_type']);
    $uid = (int)$tok['user_id'];
    $tok_id = (int)$tok['id'];

    $upd = $con->prepare("UPDATE api_tokens SET last_used_at = NOW() WHERE id = ?");
    if ($upd) {
        $upd->bind_param('i', $tok_id);
        $upd->execute();
        $upd->close();
    }

    $profile = null;
    $permissions = [];
    $effective_permissions = [];
    $perm_version = 1;

    if ($role === 'user') {
        $q = $con->prepare("SELECT sno, arn, type, fname, lname, email, mobile, profile_image, address, company_name, company_address, amc, other, status, date FROM `user` WHERE sno = ? AND status = 1 LIMIT 1");
        $q->bind_param('i', $uid);
        $q->execute();
        $profile = $q->get_result()->fetch_assoc();
        $q->close();
    } elseif ($role === 'manager') {
        $q = $con->prepare("SELECT sno, arn, fname, lname, email, mobile, status, can_manage_teams, perm_version, profile_image, date FROM `manager` WHERE sno = ? AND status = 1 LIMIT 1");
        $q->bind_param('i', $uid);
        $q->execute();
        $profile = $q->get_result()->fetch_assoc();
        $q->close();
        if ($profile) {
            $perm_version = (int)($profile['perm_version'] ?? 1);
            $permissions = api_load_manager_permissions($con, $uid, (int)$profile['can_manage_teams']);
            $effective_permissions = api_load_manager_effective_permissions($con, $uid, (int)$profile['can_manage_teams']);
            if (!headers_sent()) {
                header('X-Perm-Version: ' . $perm_version);
            }
        }
    } elseif ($role === 'vendor') {
        $q = $con->prepare("SELECT sno, arn, name, email, mobile, profile_image, cemail, address, status, date FROM `admin` WHERE sno = ? AND status = 1 LIMIT 1");
        $q->bind_param('i', $uid);
        $q->execute();
        $profile = $q->get_result()->fetch_assoc();
        $q->close();
    } elseif ($role === 'admin') {
        $q = $con->prepare("SELECT sno, arn, name, email, mobile, profile_image, cemail, address, payment_qr, site_url, status, date FROM `admin` WHERE sno = ? AND status = 0 LIMIT 1");
        $q->bind_param('i', $uid);
        $q->execute();
        $profile = $q->get_result()->fetch_assoc();
        $q->close();
        $permissions = [
            'can_diagnose'           => 1,
            'can_assign_tickets'     => 1,
            'can_manage_vendors'     => 1,
            'can_approve_quotations' => 1,
            'can_manage_teams'       => 1,
            'can_view_reports'       => 1,
            'can_create_tickets'     => 1,
        ];
    }

    if (!$profile) {
        api_error('Account is inactive or no longer exists.', 401);
    }

    return [
        'token_id'              => $tok_id,
        'token_hash'            => $hash,
        'role'                  => $role,
        'user_type'             => ucfirst($role),
        'user_id'               => $uid,
        'profile'               => $profile,
        'permissions'           => $permissions,
        'effective_permissions' => $effective_permissions,
        'perm_version'          => $perm_version,
    ];
}

function api_require_auth(mysqli $con, array $allowed_roles = []): array {
    $actor = api_authenticate($con, true);
    if (!empty($allowed_roles) && !in_array($actor['role'], $allowed_roles, true)) {
        if (function_exists('log_activity')) {
            log_activity($con, $actor['role'], (int)$actor['user_id'], 'unauthorized_403', 'api_role', implode(',', $allowed_roles), null, ['uri' => $_SERVER['REQUEST_URI'] ?? '']);
        }
        api_error('Forbidden: insufficient role privileges.', 403);
    }
    return $actor;
}

function api_require_permission(array $actor, string $perm): void {
    if ($actor['role'] === 'admin') {
        return;
    }
    if (empty($actor['permissions'][$perm])) {
        api_error("Forbidden: missing required permission ({$perm}).", 403);
    }
}

function api_require_perm(mysqli $con, array $actor, string $module, string $action = 'view'): void {
    if ($actor['role'] === 'admin') {
        return;
    }
    if ($actor['role'] !== 'manager' || empty($actor['effective_permissions'][$module][$action])) {
        if (function_exists('log_activity')) {
            log_activity($con, $actor['role'], (int)$actor['user_id'], 'unauthorized_403', 'api_rbac', $module . ':' . $action, null, ['uri' => $_SERVER['REQUEST_URI'] ?? '']);
        }
        api_error("Forbidden: missing permission {$module}.{$action}.", 403);
    }
}
