<?php
/**
 * Shared RBAC, 3-Layer Permission Resolution & CSRF Helper
 *
 * Precedence:
 *   1. Base Union = Direct Roles (manager_role_map)
 *                   OR Team Roles (team_member -> team_role_map)
 *                   OR Legacy team_member / manager flags
 *   2. Inline Policy Override (manager_inline_policies):
 *      - Explicit Deny (-1) ALWAYS wins -> 0
 *      - Explicit Allow (1) -> 1
 *      - Inherit (0) -> Base Union
 */

declare(strict_types=1);

/**
 * Canonical registry of all RBAC-controlled modules and their supported actions.
 */
function rbac_modules(): array
{
    return [
        'tickets' => [
            'label' => 'Tickets & Requests',
            'actions' => ['view', 'create', 'edit', 'delete'],
        ],
        'diagnosis' => [
            'label' => 'Field Diagnosis',
            'actions' => ['view', 'create', 'edit', 'delete'],
        ],
        'gate_pass' => [
            'label' => 'Gate Passes',
            'actions' => ['view'],
        ],
        'users' => [
            'label' => 'Clients / Users',
            'actions' => ['view', 'create', 'edit', 'delete'],
        ],
        'vendors' => [
            'label' => 'Vendors',
            'actions' => ['view', 'create', 'edit', 'delete'],
        ],
        'vendor_problems' => [
            'label' => 'Vendor Problems & Requests',
            'actions' => ['view', 'create', 'edit', 'delete'],
        ],
        'products' => [
            'label' => 'Products & Services',
            'actions' => ['view', 'create', 'edit', 'delete'],
        ],
        'teams' => [
            'label' => 'Teams / Groups',
            'actions' => ['view', 'create', 'edit', 'delete'],
        ],
        'team_members' => [
            'label' => 'Team Members & Team Roles',
            'actions' => ['view', 'create', 'edit', 'delete'],
        ],
        'call_types' => [
            'label' => 'Call Types',
            'actions' => ['view', 'create', 'edit', 'delete'],
        ],
        'promocodes' => [
            'label' => 'Promo Codes',
            'actions' => ['view', 'create', 'edit', 'delete'],
        ],
        'managers' => [
            'label' => 'Managers & Inline Policies',
            'actions' => ['view', 'create', 'edit', 'delete'],
        ],
        'roles' => [
            'label' => 'Roles & Permissions',
            'actions' => ['view', 'create', 'edit', 'delete'],
        ],
        'reports' => [
            'label' => 'Manager Reports & Activity',
            'actions' => ['view'],
        ],
        'contactus' => [
            'label' => 'Contact Us Inquiries',
            'actions' => ['view', 'delete'],
        ],
        'admin_chat' => [
            'label' => 'Admin Direct Chat',
            'actions' => ['view', 'create'],
        ],
        'amc_plans' => [
            'label' => 'AMC Plans & Subscriptions',
            'actions' => ['view', 'create', 'edit'],
        ],
        'orders' => [
            'label' => 'Hardware E-Commerce Orders',
            'actions' => ['view', 'create', 'edit'],
        ],
        'verify_payments' => [
            'label' => 'Back-Office Payment & Charge Verify',
            'actions' => ['view', 'edit'],
        ],
    ];
}

/**
 * Empty permission matrix initialized to 0.
 */
function rbac_empty_matrix(): array
{
    $matrix = [];
    foreach (rbac_modules() as $mod => $meta) {
        $matrix[$mod] = [
            'view' => 0,
            'create' => 0,
            'edit' => 0,
            'delete' => 0,
        ];
    }
    return $matrix;
}

/**
 * Restricted Admin preset matrix for delegated managers:
 * Grants operational Admin parity while keeping system-critical privilege modules
 * ('roles', 'managers') and destructive deletes restricted unless explicitly overridden.
 */
function rbac_restricted_admin_matrix(): array
{
    $matrix = rbac_empty_matrix();
    $operational = [
        'tickets'         => ['view' => 1, 'create' => 1, 'edit' => 1, 'delete' => 0],
        'diagnosis'       => ['view' => 1, 'create' => 1, 'edit' => 1, 'delete' => 0],
        'gate_pass'       => ['view' => 1, 'create' => 0, 'edit' => 0, 'delete' => 0],
        'users'           => ['view' => 1, 'create' => 1, 'edit' => 1, 'delete' => 0],
        'vendors'         => ['view' => 1, 'create' => 1, 'edit' => 1, 'delete' => 0],
        'vendor_problems' => ['view' => 1, 'create' => 1, 'edit' => 1, 'delete' => 0],
        'products'        => ['view' => 1, 'create' => 1, 'edit' => 1, 'delete' => 0],
        'teams'           => ['view' => 1, 'create' => 1, 'edit' => 1, 'delete' => 0],
        'team_members'    => ['view' => 1, 'create' => 1, 'edit' => 1, 'delete' => 0],
        'call_types'      => ['view' => 1, 'create' => 1, 'edit' => 1, 'delete' => 0],
        'promocodes'      => ['view' => 1, 'create' => 1, 'edit' => 1, 'delete' => 0],
        'reports'         => ['view' => 1, 'create' => 0, 'edit' => 0, 'delete' => 0],
        'contactus'       => ['view' => 1, 'create' => 0, 'edit' => 0, 'delete' => 0],
        'admin_chat'      => ['view' => 1, 'create' => 1, 'edit' => 0, 'delete' => 0],
    ];
    foreach ($operational as $mod => $acts) {
        if (isset($matrix[$mod])) {
            $matrix[$mod] = $acts;
        }
    }
    return $matrix;
}

/**
 * Ensure RBAC tables exist and default roles are seeded (idempotent).
 */
function rbac_ensure_seeded(mysqli $con): void
{
    static $done = false;
    if ($done) {
        return;
    }
    $done = true;

    try {
        $check = mysqli_query($con, "SHOW TABLES LIKE 'roles'");
        if (!$check || mysqli_num_rows($check) === 0) {
            $ddl = [
                "CREATE TABLE IF NOT EXISTS `roles` (
                    `id` int(11) NOT NULL AUTO_INCREMENT,
                    `role_name` varchar(100) NOT NULL,
                    `description` text DEFAULT NULL,
                    `is_system` tinyint(1) NOT NULL DEFAULT 0,
                    `status` tinyint(1) NOT NULL DEFAULT 1,
                    `created_by_type` enum('Admin','Manager') NOT NULL DEFAULT 'Admin',
                    `created_by_id` int(11) NOT NULL DEFAULT 1,
                    `created_at` datetime NOT NULL DEFAULT current_timestamp(),
                    `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
                    PRIMARY KEY (`id`),
                    UNIQUE KEY `uq_role_name` (`role_name`),
                    KEY `idx_roles_status` (`status`)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
                "CREATE TABLE IF NOT EXISTS `role_permissions` (
                    `id` int(11) NOT NULL AUTO_INCREMENT,
                    `role_id` int(11) NOT NULL,
                    `module_key` varchar(64) NOT NULL,
                    `can_view` tinyint(1) NOT NULL DEFAULT 0,
                    `can_create` tinyint(1) NOT NULL DEFAULT 0,
                    `can_edit` tinyint(1) NOT NULL DEFAULT 0,
                    `can_delete` tinyint(1) NOT NULL DEFAULT 0,
                    PRIMARY KEY (`id`),
                    UNIQUE KEY `uq_role_module` (`role_id`, `module_key`)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
                "CREATE TABLE IF NOT EXISTS `manager_role_map` (
                    `id` int(11) NOT NULL AUTO_INCREMENT,
                    `manager_id` int(200) NOT NULL,
                    `role_id` int(11) NOT NULL,
                    `assigned_by_type` enum('Admin','Manager') NOT NULL DEFAULT 'Admin',
                    `assigned_by_id` int(11) NOT NULL DEFAULT 1,
                    `assigned_at` datetime NOT NULL DEFAULT current_timestamp(),
                    PRIMARY KEY (`id`),
                    UNIQUE KEY `uq_manager_role` (`manager_id`, `role_id`),
                    KEY `idx_mrm_role` (`role_id`)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
                "CREATE TABLE IF NOT EXISTS `team_role_map` (
                    `id` int(11) NOT NULL AUTO_INCREMENT,
                    `team_id` int(11) NOT NULL,
                    `role_id` int(11) NOT NULL,
                    `assigned_by_type` enum('Admin','Manager') NOT NULL DEFAULT 'Admin',
                    `assigned_by_id` int(11) NOT NULL DEFAULT 1,
                    `assigned_at` datetime NOT NULL DEFAULT current_timestamp(),
                    PRIMARY KEY (`id`),
                    UNIQUE KEY `uq_team_role` (`team_id`, `role_id`),
                    KEY `idx_trm_role` (`role_id`)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
                "CREATE TABLE IF NOT EXISTS `manager_inline_policies` (
                    `id` int(11) NOT NULL AUTO_INCREMENT,
                    `manager_id` int(200) NOT NULL,
                    `module_key` varchar(64) NOT NULL,
                    `view_policy` tinyint(2) NOT NULL DEFAULT 0,
                    `create_policy` tinyint(2) NOT NULL DEFAULT 0,
                    `edit_policy` tinyint(2) NOT NULL DEFAULT 0,
                    `delete_policy` tinyint(2) NOT NULL DEFAULT 0,
                    `updated_by_type` enum('Admin','Manager') NOT NULL DEFAULT 'Admin',
                    `updated_by_id` int(11) NOT NULL DEFAULT 1,
                    `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
                    PRIMARY KEY (`id`),
                    UNIQUE KEY `uq_mip_manager_module` (`manager_id`, `module_key`)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
            ];
            foreach ($ddl as $sql_ddl) {
                mysqli_query($con, $sql_ddl);
            }
        }
    } catch (Throwable $e) {
        return;
    }

    $res = @mysqli_query($con, "SELECT COUNT(*) AS cnt FROM `roles`");
    if ($res && ($row = mysqli_fetch_assoc($res)) && (int)$row['cnt'] === 0) {
        $modules = array_keys(rbac_modules());

        // 1. Super Manager (system role with full CRUD everywhere)
        $stmt = $con->prepare("INSERT INTO `roles` (role_name, description, is_system, status, created_by_type, created_by_id) VALUES (?, ?, 1, 1, 'Admin', 1)");
        if ($stmt) {
            $name = 'Super Manager';
            $desc = 'Full administrative parity across all modules (system role).';
            $stmt->bind_param("ss", $name, $desc);
            if ($stmt->execute()) {
                $super_id = (int)$stmt->insert_id;
                $rp = $con->prepare("INSERT INTO `role_permissions` (role_id, module_key, can_view, can_create, can_edit, can_delete) VALUES (?, ?, 1, 1, 1, 1)");
                if ($rp) {
                    foreach ($modules as $mod) {
                        $rp->bind_param("is", $super_id, $mod);
                        $rp->execute();
                    }
                    $rp->close();
                }
            }
            $stmt->close();
        }

        // 2. Standard preset roles
        $presets = [
            'Support Executive' => [
                'desc' => 'Handles customer tickets, diagnosis viewing, gate passes, users, and admin chat.',
                'perms' => [
                    'tickets' => [1, 1, 1, 0],
                    'diagnosis' => [1, 0, 0, 0],
                    'gate_pass' => [1, 0, 0, 0],
                    'users' => [1, 1, 0, 0],
                    'products' => [1, 0, 0, 0],
                    'admin_chat' => [1, 1, 0, 0],
                ],
            ],
            'Field Engineer' => [
                'desc' => 'Performs field diagnosis, views assigned tickets and gate passes.',
                'perms' => [
                    'tickets' => [1, 0, 1, 0],
                    'diagnosis' => [1, 1, 1, 0],
                    'gate_pass' => [1, 0, 0, 0],
                    'admin_chat' => [1, 1, 0, 0],
                ],
            ],
            'Vendor & Catalog Manager' => [
                'desc' => 'Manages vendors, vendor problem requests, and product catalog.',
                'perms' => [
                    'tickets' => [1, 0, 0, 0],
                    'vendors' => [1, 1, 1, 1],
                    'vendor_problems' => [1, 1, 1, 1],
                    'products' => [1, 1, 1, 1],
                    'admin_chat' => [1, 1, 0, 0],
                ],
            ],
            'Team & Operations Lead' => [
                'desc' => 'Manages teams, team members, tickets, and views manager reports.',
                'perms' => [
                    'tickets' => [1, 1, 1, 0],
                    'diagnosis' => [1, 1, 1, 0],
                    'gate_pass' => [1, 0, 0, 0],
                    'teams' => [1, 1, 1, 0],
                    'team_members' => [1, 1, 1, 1],
                    'reports' => [1, 0, 0, 0],
                    'admin_chat' => [1, 1, 0, 0],
                ],
            ],
        ];

        $ins_role = $con->prepare("INSERT INTO `roles` (role_name, description, is_system, status, created_by_type, created_by_id) VALUES (?, ?, 0, 1, 'Admin', 1)");
        $ins_rp = $con->prepare("INSERT INTO `role_permissions` (role_id, module_key, can_view, can_create, can_edit, can_delete) VALUES (?, ?, ?, ?, ?, ?)");
        if ($ins_role && $ins_rp) {
            foreach ($presets as $rname => $rdata) {
                $rdesc = $rdata['desc'];
                $ins_role->bind_param("ss", $rname, $rdesc);
                if ($ins_role->execute()) {
                    $rid = (int)$ins_role->insert_id;
                    foreach ($rdata['perms'] as $mod => $flags) {
                        $v = (int)$flags[0];
                        $c = (int)$flags[1];
                        $e = (int)$flags[2];
                        $d = (int)$flags[3];
                        $ins_rp->bind_param("isiiii", $rid, $mod, $v, $c, $e, $d);
                        $ins_rp->execute();
                    }
                }
            }
            $ins_role->close();
            $ins_rp->close();
        }
    }
}

/**
 * Resolve 3-layer effective permissions for a manager.
 *
 * Returns:
 *   [
 *     'effective' => [module => ['view'=>0|1, 'create'=>0|1, 'edit'=>0|1, 'delete'=>0|1]],
 *     'base'      => [...],
 *     'inline'    => [module => ['view'=>-1|0|1, 'create'=>-1|0|1, 'edit'=>-1|0|1, 'delete'=>-1|0|1]],
 *     'roles'     => [role_id => role_name, ...],
 *     'teams'     => [team_id => team_name, ...],
 *   ]
 */
function resolve_manager_permissions(mysqli $con, int $manager_id, int $legacy_can_manage_teams = 0): array
{
    rbac_ensure_seeded($con);

    $base = rbac_empty_matrix();
    $inline = [];
    foreach (rbac_modules() as $mod => $meta) {
        $inline[$mod] = ['view' => 0, 'create' => 0, 'edit' => 0, 'delete' => 0];
    }
    $roles = [];
    $teams = [];

    // 1. Direct Roles (manager_role_map -> roles -> role_permissions)
    $sql_direct = "
        SELECT r.id AS role_id, r.role_name, rp.module_key, rp.can_view, rp.can_create, rp.can_edit, rp.can_delete
        FROM `manager_role_map` mrm
        INNER JOIN `roles` r ON r.id = mrm.role_id AND r.status = 1
        LEFT JOIN `role_permissions` rp ON rp.role_id = r.id
        WHERE mrm.manager_id = ?
    ";
    $stmt = @$con->prepare($sql_direct);
    if ($stmt) {
        $stmt->bind_param("i", $manager_id);
        $stmt->execute();
        $res = $stmt->get_result();
        while ($row = $res->fetch_assoc()) {
            $roles[(int)$row['role_id']] = $row['role_name'];
            $mod = (string)($row['module_key'] ?? '');
            if ($mod !== '' && isset($base[$mod])) {
                if ((int)$row['can_view'] === 1)   $base[$mod]['view'] = 1;
                if ((int)$row['can_create'] === 1) $base[$mod]['create'] = 1;
                if ((int)$row['can_edit'] === 1)   $base[$mod]['edit'] = 1;
                if ((int)$row['can_delete'] === 1) $base[$mod]['delete'] = 1;
            }
        }
        $stmt->close();
    }

    // 2. Team Roles (team_member -> team -> team_role_map -> roles -> role_permissions)
    // Flat team structure: managers can belong to multiple teams, no nested teams.
    $sql_team = "
        SELECT t.id AS team_id, t.name AS team_name, r.id AS role_id, r.role_name,
               rp.module_key, rp.can_view, rp.can_create, rp.can_edit, rp.can_delete
        FROM `team_member` tm
        INNER JOIN `team` t ON t.id = tm.team_id AND t.status = 1
        LEFT JOIN `team_role_map` trm ON trm.team_id = t.id
        LEFT JOIN `roles` r ON r.id = trm.role_id AND r.status = 1
        LEFT JOIN `role_permissions` rp ON rp.role_id = r.id
        WHERE tm.manager_id = ? AND tm.status = 1
    ";
    $stmt = @$con->prepare($sql_team);
    if ($stmt) {
        $stmt->bind_param("i", $manager_id);
        $stmt->execute();
        $res = $stmt->get_result();
        while ($row = $res->fetch_assoc()) {
            $teams[(int)$row['team_id']] = $row['team_name'];
            if (!empty($row['role_id'])) {
                $roles[(int)$row['role_id']] = $row['role_name'];
            }
            $mod = (string)($row['module_key'] ?? '');
            if ($mod !== '' && isset($base[$mod])) {
                if ((int)$row['can_view'] === 1)   $base[$mod]['view'] = 1;
                if ((int)$row['can_create'] === 1) $base[$mod]['create'] = 1;
                if ((int)$row['can_edit'] === 1)   $base[$mod]['edit'] = 1;
                if ((int)$row['can_delete'] === 1) $base[$mod]['delete'] = 1;
            }
        }
        $stmt->close();
    }

    // 3. Legacy team_member & manager.can_manage_teams compatibility
    if ($legacy_can_manage_teams === 1) {
        $base['teams']['view'] = 1;
        $base['teams']['create'] = 1;
        $base['teams']['edit'] = 1;
        $base['team_members']['view'] = 1;
        $base['team_members']['create'] = 1;
        $base['team_members']['edit'] = 1;
        $base['team_members']['delete'] = 1;
    }

    $tm_stmt = @$con->prepare("SELECT * FROM `team_member` WHERE manager_id = ? AND status = 1");
    if ($tm_stmt) {
        $tm_stmt->bind_param("i", $manager_id);
        $tm_stmt->execute();
        $tm_res = $tm_stmt->get_result();
        while ($tp = $tm_res->fetch_assoc()) {
            if (!empty($tp['can_diagnose'])) {
                $base['diagnosis']['view'] = 1;
                $base['diagnosis']['create'] = 1;
                $base['diagnosis']['edit'] = 1;
            }
            if (!empty($tp['can_assign_tickets'])) {
                $base['tickets']['view'] = 1;
                $base['tickets']['edit'] = 1;
            }
            if (!empty($tp['can_manage_vendors'])) {
                $base['vendors']['view'] = 1;
                $base['vendors']['create'] = 1;
                $base['vendors']['edit'] = 1;
                $base['vendor_problems']['view'] = 1;
                $base['vendor_problems']['edit'] = 1;
            }
            if (!empty($tp['can_manage_teams'])) {
                $base['teams']['view'] = 1;
                $base['teams']['create'] = 1;
                $base['teams']['edit'] = 1;
                $base['team_members']['view'] = 1;
                $base['team_members']['create'] = 1;
                $base['team_members']['edit'] = 1;
            }
            if (!empty($tp['can_view_reports'])) {
                $base['reports']['view'] = 1;
            }
            if (!empty($tp['can_create_tickets'])) {
                $base['tickets']['view'] = 1;
                $base['tickets']['create'] = 1;
            }
        }
        $tm_stmt->close();
    }

    // 4. Inline Policies (Explicit Allow=1 / Explicit Deny=-1 / Inherit=0)
    $ip_stmt = @$con->prepare("SELECT module_key, view_policy, create_policy, edit_policy, delete_policy FROM `manager_inline_policies` WHERE manager_id = ?");
    if ($ip_stmt) {
        $ip_stmt->bind_param("i", $manager_id);
        $ip_stmt->execute();
        $ip_res = $ip_stmt->get_result();
        while ($row = $ip_res->fetch_assoc()) {
            $mod = (string)$row['module_key'];
            if (isset($inline[$mod])) {
                $inline[$mod] = [
                    'view'   => (int)$row['view_policy'],
                    'create' => (int)$row['create_policy'],
                    'edit'   => (int)$row['edit_policy'],
                    'delete' => (int)$row['delete_policy'],
                ];
            }
        }
        $ip_stmt->close();
    }

    // 5. Compute Effective Matrix (Deny wins -> Allow -> Base Union)
    $effective = rbac_empty_matrix();
    foreach (rbac_modules() as $mod => $meta) {
        foreach (['view', 'create', 'edit', 'delete'] as $act) {
            $pol = $inline[$mod][$act] ?? 0;
            if ($pol === -1) {
                $effective[$mod][$act] = 0; // Explicit Deny always wins
            } elseif ($pol === 1) {
                $effective[$mod][$act] = 1; // Explicit Allow
            } else {
                $effective[$mod][$act] = $base[$mod][$act];
            }
        }
    }

    return [
        'effective' => $effective,
        'base'      => $base,
        'inline'    => $inline,
        'roles'     => $roles,
        'teams'     => $teams,
    ];
}

/**
 * Detailed permission resolver returning source attribution for every (module, action):
 * Direct Roles, Team Roles, Legacy flags, and Inline Allow/Deny overrides.
 */
function resolve_manager_permissions_detailed(mysqli $con, int $manager_id, int $legacy_can_manage_teams = 0): array
{
    $resolved = resolve_manager_permissions($con, $manager_id, $legacy_can_manage_teams);
    $sources = [];
    foreach (rbac_modules() as $mod => $meta) {
        $sources[$mod] = ['view' => [], 'create' => [], 'edit' => [], 'delete' => []];
    }
    $direct_roles = [];
    $team_roles = [];

    $stmt = @$con->prepare("
        SELECT r.id AS role_id, r.role_name, rp.module_key, rp.can_view, rp.can_create, rp.can_edit, rp.can_delete
        FROM `manager_role_map` mrm
        INNER JOIN `roles` r ON r.id = mrm.role_id AND r.status = 1
        LEFT JOIN `role_permissions` rp ON rp.role_id = r.id
        WHERE mrm.manager_id = ?
    ");
    if ($stmt) {
        $stmt->bind_param("i", $manager_id);
        $stmt->execute();
        $res = $stmt->get_result();
        while ($row = $res->fetch_assoc()) {
            $direct_roles[(int)$row['role_id']] = $row['role_name'];
            $mod = (string)($row['module_key'] ?? '');
            if ($mod !== '' && isset($sources[$mod])) {
                foreach (['view' => 'can_view', 'create' => 'can_create', 'edit' => 'can_edit', 'delete' => 'can_delete'] as $act => $col) {
                    if ((int)$row[$col] === 1) {
                        $sources[$mod][$act][] = 'Direct: ' . $row['role_name'];
                    }
                }
            }
        }
        $stmt->close();
    }

    $stmt2 = @$con->prepare("
        SELECT t.id AS team_id, t.name AS team_name, r.id AS role_id, r.role_name,
               rp.module_key, rp.can_view, rp.can_create, rp.can_edit, rp.can_delete
        FROM `team_member` tm
        INNER JOIN `team` t ON t.id = tm.team_id AND t.status = 1
        LEFT JOIN `team_role_map` trm ON trm.team_id = t.id
        LEFT JOIN `roles` r ON r.id = trm.role_id AND r.status = 1
        LEFT JOIN `role_permissions` rp ON rp.role_id = r.id
        WHERE tm.manager_id = ? AND tm.status = 1
    ");
    if ($stmt2) {
        $stmt2->bind_param("i", $manager_id);
        $stmt2->execute();
        $res2 = $stmt2->get_result();
        while ($row = $res2->fetch_assoc()) {
            $tid = (int)$row['team_id'];
            if (!isset($team_roles[$tid])) {
                $team_roles[$tid] = ['name' => $row['team_name'], 'roles' => []];
            }
            if (!empty($row['role_id'])) {
                $team_roles[$tid]['roles'][(int)$row['role_id']] = $row['role_name'];
            }
            $mod = (string)($row['module_key'] ?? '');
            if ($mod !== '' && isset($sources[$mod])) {
                foreach (['view' => 'can_view', 'create' => 'can_create', 'edit' => 'can_edit', 'delete' => 'can_delete'] as $act => $col) {
                    if ((int)$row[$col] === 1) {
                        $sources[$mod][$act][] = 'Team (' . $row['team_name'] . '): ' . $row['role_name'];
                    }
                }
            }
        }
        $stmt2->close();
    }

    foreach (rbac_modules() as $mod => $meta) {
        foreach (['view', 'create', 'edit', 'delete'] as $act) {
            $sources[$mod][$act] = array_values(array_unique($sources[$mod][$act]));
            $pol = $resolved['inline'][$mod][$act] ?? 0;
            if ($pol === -1) {
                $sources[$mod][$act][] = 'Inline Deny';
            } elseif ($pol === 1) {
                $sources[$mod][$act][] = 'Inline Allow';
            } elseif (($resolved['base'][$mod][$act] ?? 0) === 1 && empty($sources[$mod][$act])) {
                $sources[$mod][$act][] = 'Legacy Flag';
            }
        }
    }

    $resolved['sources'] = $sources;
    $resolved['direct_roles'] = $direct_roles;
    $resolved['team_roles'] = $team_roles;
    return $resolved;
}

/**
 * Increment perm_version on manager(s) so active sessions immediately reflect RBAC changes.
 */
function rbac_bump_manager_perm_version(mysqli $con, int $manager_id = 0): void
{
    try {
        $chk = @mysqli_query($con, "SHOW COLUMNS FROM `manager` LIKE 'perm_version'");
        if (!$chk || mysqli_num_rows($chk) === 0) {
            return;
        }
        if ($manager_id > 0) {
            $stmt = $con->prepare("UPDATE `manager` SET perm_version = perm_version + 1 WHERE sno = ?");
            if ($stmt) {
                $stmt->bind_param("i", $manager_id);
                $stmt->execute();
                $stmt->close();
            }
        } else {
            @mysqli_query($con, "UPDATE `manager` SET perm_version = perm_version + 1");
        }
    } catch (Throwable $e) {
        // Ignore if column not yet migrated
    }
}

/**
 * Check if current manager has a specific permission.
 */
function has_perm(string $module, string $action = 'view'): bool
{
    global $rbac_effective;
    if (!isset($rbac_effective[$module][$action])) {
        return false;
    }
    return (int)$rbac_effective[$module][$action] === 1;
}

/**
 * Enforce permission on page or action. Redirects or returns 403 JSON for AJAX.
 */
function require_perm(string $module, string $action = 'view', bool $is_ajax = false): void
{
    if (has_perm($module, $action)) {
        return;
    }
    global $con, $u_user_id;
    if (isset($con) && $con instanceof mysqli) {
        require_once __DIR__ . '/activity_helper.php';
        log_activity($con, 'Manager', (int)($u_user_id ?? 0), 'unauthorized_403', $module, $action, null, ['script' => $_SERVER['SCRIPT_NAME'] ?? '']);
    }
    if ($is_ajax) {
        if (!headers_sent()) {
            http_response_code(403);
            header('Content-Type: application/json');
        }
        echo json_encode(['success' => false, 'message' => 'Access denied: missing permission (' . $module . '.' . $action . ').']);
        exit;
    }
    if (!headers_sent()) {
        http_response_code(403);
    }
    echo "<div class='container mt-5'><div class='alert alert-danger shadow-sm'>"
       . "<h5 class='mb-1'><i class='fa fa-lock'></i> Access Denied</h5>"
       . "<p class='mb-2'>You do not have permission to perform <strong>" . htmlspecialchars($action, ENT_QUOTES, 'UTF-8') . "</strong> on <strong>" . htmlspecialchars($module, ENT_QUOTES, 'UTF-8') . "</strong>.</p>"
       . "<a href='index.php' class='btn btn-sm btn-outline-danger'>Back to Dashboard</a>"
       . "</div></div>";
    if (file_exists(__DIR__ . '/../manager/footer.php') && strpos($_SERVER['SCRIPT_NAME'] ?? '', '/manager/') !== false) {
        include __DIR__ . '/../manager/footer.php';
    }
    exit;
}

/**
 * Generate or return session CSRF token.
 */
function csrf_token(): string
{
    if (session_status() === PHP_SESSION_NONE) {
        @session_start();
    }
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return (string)$_SESSION['csrf_token'];
}

/**
 * Hidden CSRF input helper.
 */
function csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . htmlspecialchars(csrf_token(), ENT_QUOTES, 'UTF-8') . '">';
}

/**
 * Verify CSRF token from POST or header.
 */
function verify_csrf(bool $die_on_fail = true): bool
{
    $session_tok = $_SESSION['csrf_token'] ?? '';
    $req_tok = $_POST['csrf_token'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
    $valid = ($session_tok !== '' && is_string($req_tok) && hash_equals($session_tok, $req_tok));
    if (!$valid && $die_on_fail) {
        http_response_code(403);
        die('Invalid or expired security token (CSRF). Please refresh and try again.');
    }
    return $valid;
}
