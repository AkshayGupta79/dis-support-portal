<?php
/**
 * Idempotent Core Schema Bootstrapper for Admin & Shared Core Upgrades.
 * Ensures all required tables and columns exist without breaking legacy MyISAM/InnoDB tables.
 */

declare(strict_types=1);

if (!function_exists('core_ensure_schema')) {
    function core_add_column_if_missing(mysqli $con, string $table, string $column, string $definition): void
    {
        $t = preg_replace('/[^a-zA-Z0-9_]/', '', $table);
        $c = preg_replace('/[^a-zA-Z0-9_]/', '', $column);
        $chk = @mysqli_query($con, "SHOW COLUMNS FROM `{$t}` LIKE '{$c}'");
        if ($chk && mysqli_num_rows($chk) === 0) {
            @mysqli_query($con, "ALTER TABLE `{$t}` ADD COLUMN `{$c}` {$definition}");
        }
    }

    function core_ensure_schema(mysqli $con): void
    {
        static $done = false;
        if ($done) {
            return;
        }
        $done = true;

        try {
            $ddls = [
                "CREATE TABLE IF NOT EXISTS `activity_logs` (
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
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
                "CREATE TABLE IF NOT EXISTS `company_groups` (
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
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
                "CREATE TABLE IF NOT EXISTS `amc_plans` (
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
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
                "CREATE TABLE IF NOT EXISTS `user_amc_subscriptions` (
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
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
                "CREATE TABLE IF NOT EXISTS `ticket_queries` (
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
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
                "CREATE TABLE IF NOT EXISTS `vendor_tickets` (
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
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
                "CREATE TABLE IF NOT EXISTS `ecommerce_orders` (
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
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
                "CREATE TABLE IF NOT EXISTS `payment_transactions` (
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
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
                "CREATE TABLE IF NOT EXISTS `gateway_settings` (
                    `id` int(11) NOT NULL AUTO_INCREMENT,
                    `setting_key` varchar(80) NOT NULL,
                    `setting_value` text DEFAULT NULL,
                    `updated_at` datetime NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp(),
                    PRIMARY KEY (`id`),
                    UNIQUE KEY `uq_gs_key` (`setting_key`)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
                "CREATE TABLE IF NOT EXISTS `ecommerce_order_items` (
                    `id` int(11) NOT NULL AUTO_INCREMENT,
                    `order_id` int(11) NOT NULL,
                    `product_id` int(11) NOT NULL,
                    `quantity` int(11) NOT NULL DEFAULT 1,
                    `unit_price` decimal(10,2) NOT NULL DEFAULT 0.00,
                    `line_total` decimal(10,2) NOT NULL DEFAULT 0.00,
                    PRIMARY KEY (`id`),
                    KEY `idx_eoi_order` (`order_id`)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
                "CREATE TABLE IF NOT EXISTS `manager_rewards_log` (
                    `id` int(11) NOT NULL AUTO_INCREMENT,
                    `manager_id` int(11) NOT NULL,
                    `ticket_id` varchar(100) NOT NULL DEFAULT '',
                    `event_type` varchar(64) NOT NULL,
                    `points` int(11) NOT NULL DEFAULT 0,
                    `status` enum('pending','approved','rejected') NOT NULL DEFAULT 'approved',
                    `notes` varchar(255) DEFAULT NULL,
                    `created_at` datetime NOT NULL DEFAULT current_timestamp(),
                    PRIMARY KEY (`id`),
                    KEY `idx_mrl_mgr` (`manager_id`)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci",
            ];
            foreach ($ddls as $sql) {
                @mysqli_query($con, $sql);
            }

            core_add_column_if_missing($con, 'manager', 'perm_version', 'int(11) NOT NULL DEFAULT 1');
            core_add_column_if_missing($con, 'user', 'company_group_id', 'int(11) DEFAULT NULL');
            core_add_column_if_missing($con, 'user', 'reference_name', 'varchar(150) DEFAULT NULL');
            core_add_column_if_missing($con, 'user', 'kyc_doc_type', 'varchar(40) DEFAULT NULL');
            core_add_column_if_missing($con, 'user', 'kyc_doc_number', 'varchar(80) DEFAULT NULL');
            core_add_column_if_missing($con, 'user', 'kyc_doc_file', 'varchar(255) DEFAULT NULL');
            core_add_column_if_missing($con, 'user', 'kyc_status', "enum('pending','verified','rejected') NOT NULL DEFAULT 'pending'");
            core_add_column_if_missing($con, 'user', 'kyc_verified_by', 'int(11) DEFAULT NULL');
            core_add_column_if_missing($con, 'user', 'kyc_verified_at', 'datetime DEFAULT NULL');

            core_add_column_if_missing($con, 'ticket', 'service_mode', "enum('Online','Call','On-Site','AMC') NOT NULL DEFAULT 'Online'");
            core_add_column_if_missing($con, 'ticket', 'non_amc_charge', 'decimal(10,2) NOT NULL DEFAULT 0.00');
            core_add_column_if_missing($con, 'ticket', 'charge_override', 'decimal(10,2) DEFAULT NULL');
            core_add_column_if_missing($con, 'ticket', 'charge_verified', 'tinyint(1) NOT NULL DEFAULT 0');
            core_add_column_if_missing($con, 'ticket', 'charge_verified_by', 'int(11) DEFAULT NULL');
            core_add_column_if_missing($con, 'ticket', 'charge_verified_at', 'datetime DEFAULT NULL');
            core_add_column_if_missing($con, 'ticket', 'triage_status', "enum('pending_accept','accepted','rejected','online_solved','field_visit') NOT NULL DEFAULT 'pending_accept'");
            core_add_column_if_missing($con, 'ticket', 'reject_reason', 'text DEFAULT NULL');
            core_add_column_if_missing($con, 'ticket', 'resolve_reason', 'text DEFAULT NULL');
            core_add_column_if_missing($con, 'ticket', 'how_resolved', 'text DEFAULT NULL');
            core_add_column_if_missing($con, 'ticket', 'field_visit_at', 'datetime DEFAULT NULL');
            core_add_column_if_missing($con, 'diagnosis', 'hardware_category', "varchar(80) NOT NULL DEFAULT 'Other'");
            core_add_column_if_missing($con, 'vendor_tickets', 'diagnosis_notes', 'text DEFAULT NULL');
            core_add_column_if_missing($con, 'vendor_tickets', 'quote_file', 'varchar(255) DEFAULT NULL');
            core_add_column_if_missing($con, 'ecommerce_orders', 'stock_deducted', 'tinyint(1) NOT NULL DEFAULT 0');
            core_add_column_if_missing($con, 'manager_rewards_log', 'status', "enum('pending','approved','rejected') NOT NULL DEFAULT 'approved'");
            @mysqli_query($con, "ALTER TABLE `ecommerce_orders` MODIFY COLUMN `order_status` enum('pending','confirmed','packed','shipped','delivered','cancelled') NOT NULL DEFAULT 'pending'");

            core_add_column_if_missing($con, 'product', 'category', "varchar(80) NOT NULL DEFAULT 'Other'");
            core_add_column_if_missing($con, 'product', 'stock_qty', 'int(11) NOT NULL DEFAULT 0');
            core_add_column_if_missing($con, 'product', 'is_ecommerce_visible', 'tinyint(1) NOT NULL DEFAULT 1');

            // Seed default AMC plans if empty
            $amc_chk = @mysqli_query($con, "SELECT COUNT(*) AS cnt FROM `amc_plans`");
            if ($amc_chk && ($r = mysqli_fetch_assoc($amc_chk)) && (int)$r['cnt'] === 0) {
                @mysqli_query($con, "INSERT INTO `amc_plans` (plan_name, price, duration_days, call_limit, product_scope, description, status) VALUES
                    ('Standard Annual AMC (4 Calls)', 4000.00, 365, 4, 'All Hardware', '4 on-site/remote support calls per year', 1),
                    ('Enterprise Annual AMC (10 Calls)', 10000.00, 365, 10, 'All Hardware', '10 priority support calls per year', 1)");
            }
        } catch (Throwable $e) {
            // Do not crash portal rendering if DB user lacks DDL privileges
        }
    }

    /**
     * Auto-deduct 1 AMC call when a ticket is closed (supports user's own or company_group pool).
     * Flags expired or 0-remaining-call accounts for AMC Renewal or Single-Amount Call.
     */
    function amc_deduct_call_on_close(mysqli $con, int $user_id, string $ticket_id): array
    {
        core_ensure_schema($con);
        if ($user_id <= 0) {
            return ['deducted' => false, 'status' => 'no_user'];
        }
        // Check active subscription for this user (or company group peers)
        $sub_q = $con->prepare("
            SELECT s.id, s.total_calls, s.used_calls, s.valid_till
            FROM `user_amc_subscriptions` s
            LEFT JOIN `user` u ON u.sno = s.user_id
            LEFT JOIN `user` target ON target.sno = ?
            WHERE s.status = 'active'
              AND (s.user_id = ? OR (target.company_group_id IS NOT NULL AND u.company_group_id = target.company_group_id))
            ORDER BY s.valid_till DESC, s.id DESC
            LIMIT 1
        ");
        if (!$sub_q) {
            return ['deducted' => false, 'status' => 'query_error'];
        }
        $sub_q->bind_param("ii", $user_id, $user_id);
        $sub_q->execute();
        $sub = $sub_q->get_result()->fetch_assoc();
        $sub_q->close();

        if (!$sub) {
            return ['deducted' => false, 'status' => 'no_active_amc'];
        }

        $sid = (int)$sub['id'];
        if ($sub['valid_till'] < date('Y-m-d')) {
            $exp = $con->prepare("UPDATE `user_amc_subscriptions` SET status='expired' WHERE id=?");
            $exp->bind_param("i", $sid);
            $exp->execute();
            $exp->close();
            if (function_exists('addNotification')) {
                addNotification($con, 'User', $user_id, 'AMC Plan Expired', "Your AMC plan expired on {$sub['valid_till']}. Please renew AMC or opt for a Single-Amount Call on ticket {$ticket_id}.", "amc_plans.php");
            }
            return ['deducted' => false, 'status' => 'expired'];
        }

        $used = (int)$sub['used_calls'];
        $total = (int)$sub['total_calls'];
        if ($used >= $total) {
            if (function_exists('addNotification')) {
                addNotification($con, 'User', $user_id, 'AMC Call Limit Reached (0 Left)', "All {$total} AMC calls are used. Please renew AMC or pay Single-Amount Call for ticket {$ticket_id}.", "amc_plans.php");
            }
            return ['deducted' => false, 'status' => 'limit_reached'];
        }

        $upd = $con->prepare("UPDATE `user_amc_subscriptions` SET used_calls = used_calls + 1 WHERE id = ?");
        $upd->bind_param("i", $sid);
        $upd->execute();
        $upd->close();
        $remaining = max(0, $total - ($used + 1));
        if ($remaining === 0 && function_exists('addNotification')) {
            addNotification($con, 'User', $user_id, 'AMC Calls Exhausted (0 Remaining)', "Your last AMC call was used on ticket {$ticket_id}. Renew your AMC plan for future calls.", "amc_plans.php");
        }
        return ['deducted' => true, 'status' => 'deducted', 'remaining' => $remaining];
    }
}
