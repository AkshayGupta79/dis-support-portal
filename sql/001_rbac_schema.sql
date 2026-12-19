-- RBAC Schema for Multi-Role, Flat Multi-Team, and Inline Allow/Deny Policies
-- Target DB: dissupport (MariaDB / MySQL InnoDB)

CREATE TABLE IF NOT EXISTS `roles` (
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
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `role_permissions` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `role_id` int(11) NOT NULL,
  `module_key` varchar(64) NOT NULL,
  `can_view` tinyint(1) NOT NULL DEFAULT 0,
  `can_create` tinyint(1) NOT NULL DEFAULT 0,
  `can_edit` tinyint(1) NOT NULL DEFAULT 0,
  `can_delete` tinyint(1) NOT NULL DEFAULT 0,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_role_module` (`role_id`, `module_key`),
  CONSTRAINT `fk_rp_role` FOREIGN KEY (`role_id`) REFERENCES `roles`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `manager_role_map` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `manager_id` int(200) NOT NULL,
  `role_id` int(11) NOT NULL,
  `assigned_by_type` enum('Admin','Manager') NOT NULL DEFAULT 'Admin',
  `assigned_by_id` int(11) NOT NULL DEFAULT 1,
  `assigned_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_manager_role` (`manager_id`, `role_id`),
  KEY `idx_mrm_role` (`role_id`),
  CONSTRAINT `fk_mrm_manager` FOREIGN KEY (`manager_id`) REFERENCES `manager`(`sno`) ON DELETE CASCADE,
  CONSTRAINT `fk_mrm_role` FOREIGN KEY (`role_id`) REFERENCES `roles`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `team_role_map` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `team_id` int(11) NOT NULL,
  `role_id` int(11) NOT NULL,
  `assigned_by_type` enum('Admin','Manager') NOT NULL DEFAULT 'Admin',
  `assigned_by_id` int(11) NOT NULL DEFAULT 1,
  `assigned_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_team_role` (`team_id`, `role_id`),
  KEY `idx_trm_role` (`role_id`),
  CONSTRAINT `fk_trm_team` FOREIGN KEY (`team_id`) REFERENCES `team`(`id`) ON DELETE CASCADE,
  CONSTRAINT `fk_trm_role` FOREIGN KEY (`role_id`) REFERENCES `roles`(`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `manager_inline_policies` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `manager_id` int(200) NOT NULL,
  `module_key` varchar(64) NOT NULL,
  `view_policy` tinyint(2) NOT NULL DEFAULT 0 COMMENT '0=Inherit, 1=Allow, -1=Deny',
  `create_policy` tinyint(2) NOT NULL DEFAULT 0 COMMENT '0=Inherit, 1=Allow, -1=Deny',
  `edit_policy` tinyint(2) NOT NULL DEFAULT 0 COMMENT '0=Inherit, 1=Allow, -1=Deny',
  `delete_policy` tinyint(2) NOT NULL DEFAULT 0 COMMENT '0=Inherit, 1=Allow, -1=Deny',
  `updated_by_type` enum('Admin','Manager') NOT NULL DEFAULT 'Admin',
  `updated_by_id` int(11) NOT NULL DEFAULT 1,
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_mip_manager_module` (`manager_id`, `module_key`),
  CONSTRAINT `fk_mip_manager` FOREIGN KEY (`manager_id`) REFERENCES `manager`(`sno`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
