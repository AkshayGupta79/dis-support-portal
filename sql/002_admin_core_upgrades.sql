-- Admin Panel & Shared Core Upgrades Migration
-- Target DB: dissupport / u323851671_disupdate (MariaDB / MySQL)

CREATE TABLE IF NOT EXISTS `activity_logs` (
  `id` bigint(20) NOT NULL AUTO_INCREMENT,
  `actor_role` varchar(30) NOT NULL,
  `actor_id` int(11) NOT NULL DEFAULT 0,
  `action` varchar(100) NOT NULL,
  `entity_type` varchar(64) NOT NULL DEFAULT '',
  `entity_id` varchar(64) NOT NULL DEFAULT '',
  `old_data_json` longtext DEFAULT NULL,
  `new_data_json` longtext DEFAULT NULL,
  `ip_address` varchar(64) NOT NULL DEFAULT '',
  `user_agent` varchar(255) NOT NULL DEFAULT '',
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_al_role_actor` (`actor_role`, `actor_id`),
  KEY `idx_al_action` (`action`),
  KEY `idx_al_created` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Add perm_version to manager for immediate RBAC invalidation
-- (Run conditionally in PHP or check column before altering)
ALTER TABLE `manager` ADD COLUMN `perm_version` int(11) NOT NULL DEFAULT 1;

-- Company / Organization Grouping & Direct User Reference + KYC
CREATE TABLE IF NOT EXISTS `company_groups` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `company_name` varchar(180) NOT NULL,
  `company_address` text DEFAULT NULL,
  `gst_number` varchar(40) DEFAULT NULL,
  `contact_person` varchar(120) DEFAULT NULL,
  `contact_mobile` varchar(30) DEFAULT NULL,
  `status` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_cg_name` (`company_name`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE `user` ADD COLUMN `company_group_id` int(11) DEFAULT NULL;
ALTER TABLE `user` ADD COLUMN `reference_name` varchar(150) DEFAULT NULL;
ALTER TABLE `user` ADD COLUMN `kyc_doc_type` varchar(40) DEFAULT NULL;
ALTER TABLE `user` ADD COLUMN `kyc_doc_number` varchar(80) DEFAULT NULL;
ALTER TABLE `user` ADD COLUMN `kyc_doc_file` varchar(255) DEFAULT NULL;
ALTER TABLE `user` ADD COLUMN `kyc_status` enum('pending','verified','rejected') NOT NULL DEFAULT 'pending';
ALTER TABLE `user` ADD COLUMN `kyc_verified_by` int(11) DEFAULT NULL;
ALTER TABLE `user` ADD COLUMN `kyc_verified_at` datetime DEFAULT NULL;

-- Configurable AMC Engine & Pay-Per-Call Pricing
CREATE TABLE IF NOT EXISTS `amc_plans` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `plan_name` varchar(150) NOT NULL,
  `price` decimal(10,2) NOT NULL DEFAULT 0.00,
  `duration_days` int(11) NOT NULL DEFAULT 365,
  `call_limit` int(11) NOT NULL DEFAULT 4,
  `product_scope` varchar(255) DEFAULT 'All Hardware',
  `description` text DEFAULT NULL,
  `status` tinyint(1) NOT NULL DEFAULT 1,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `user_amc_subscriptions` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `user_id` int(11) NOT NULL,
  `plan_id` int(11) NOT NULL,
  `total_calls` int(11) NOT NULL DEFAULT 4,
  `used_calls` int(11) NOT NULL DEFAULT 0,
  `valid_from` date NOT NULL,
  `valid_till` date NOT NULL,
  `product_scope` varchar(255) DEFAULT 'All Hardware',
  `status` enum('active','expired','cancelled') NOT NULL DEFAULT 'active',
  `assigned_by` int(11) NOT NULL DEFAULT 1,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_uas_user` (`user_id`),
  KEY `idx_uas_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE `ticket` ADD COLUMN `service_mode` enum('Online','Call','On-Site','AMC') NOT NULL DEFAULT 'Online';
ALTER TABLE `ticket` ADD COLUMN `non_amc_charge` decimal(10,2) NOT NULL DEFAULT 0.00;
ALTER TABLE `ticket` ADD COLUMN `charge_override` decimal(10,2) DEFAULT NULL;
ALTER TABLE `ticket` ADD COLUMN `charge_verified` tinyint(1) NOT NULL DEFAULT 0;
ALTER TABLE `ticket` ADD COLUMN `charge_verified_by` int(11) DEFAULT NULL;
ALTER TABLE `ticket` ADD COLUMN `charge_verified_at` datetime DEFAULT NULL;

-- Structured Ticket Sub-Queries & Back-Office Verification
CREATE TABLE IF NOT EXISTS `ticket_queries` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `ticket_id` varchar(100) NOT NULL,
  `query_type` enum('part_purchase','service_charge','repair_intake','courtesy_zero') NOT NULL,
  `amount` decimal(10,2) NOT NULL DEFAULT 0.00,
  `status` enum('pending_quote','pending_payment','paid','verified','courtesy_verified') NOT NULL DEFAULT 'pending_quote',
  `raised_by` varchar(120) NOT NULL DEFAULT '',
  `verified_by` int(11) DEFAULT NULL,
  `notes` text DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_tq_ticket` (`ticket_id`),
  KEY `idx_tq_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Linked Vendor Tickets & 6-Stage Flow Tracker
CREATE TABLE IF NOT EXISTS `vendor_tickets` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `ticket_id` varchar(100) NOT NULL,
  `vendor_id` int(11) NOT NULL,
  `issue_summary` text NOT NULL,
  `eta_date` date DEFAULT NULL,
  `repair_cost` decimal(10,2) NOT NULL DEFAULT 0.00,
  `status` enum('assigned','diagnosed_quoted','ok_signal_sent','in_repair','completed_sent_to_office','received_at_office') NOT NULL DEFAULT 'assigned',
  `created_by` int(11) NOT NULL DEFAULT 1,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_vt_ticket` (`ticket_id`),
  KEY `idx_vt_vendor` (`vendor_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Hardware E-Commerce, Orders & Payment Gateway
ALTER TABLE `product` ADD COLUMN `category` varchar(80) NOT NULL DEFAULT 'Other';
ALTER TABLE `product` ADD COLUMN `stock_qty` int(11) NOT NULL DEFAULT 0;
ALTER TABLE `product` ADD COLUMN `is_ecommerce_visible` tinyint(1) NOT NULL DEFAULT 1;

CREATE TABLE IF NOT EXISTS `ecommerce_orders` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `order_number` varchar(64) NOT NULL,
  `user_id` int(11) NOT NULL,
  `product_id` int(11) NOT NULL,
  `quantity` int(11) NOT NULL DEFAULT 1,
  `unit_price` decimal(10,2) NOT NULL DEFAULT 0.00,
  `total_amount` decimal(10,2) NOT NULL DEFAULT 0.00,
  `payment_status` enum('pending','paid','failed','refunded') NOT NULL DEFAULT 'pending',
  `order_status` enum('pending','confirmed','shipped','delivered','cancelled') NOT NULL DEFAULT 'pending',
  `shipping_address` text DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_eo_number` (`order_number`),
  KEY `idx_eo_user` (`user_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `payment_transactions` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `reference_type` varchar(40) NOT NULL DEFAULT 'order',
  `reference_id` varchar(80) NOT NULL,
  `user_id` int(11) NOT NULL DEFAULT 0,
  `gateway` varchar(40) NOT NULL DEFAULT 'razorpay',
  `gateway_txn_id` varchar(120) DEFAULT NULL,
  `amount` decimal(10,2) NOT NULL DEFAULT 0.00,
  `status` enum('initiated','success','failed','refunded') NOT NULL DEFAULT 'initiated',
  `payload_json` text DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_pt_ref` (`reference_type`, `reference_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS `gateway_settings` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `setting_key` varchar(80) NOT NULL,
  `setting_value` text DEFAULT NULL,
  `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_gs_key` (`setting_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
