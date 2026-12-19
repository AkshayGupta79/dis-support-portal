-- Manager Panel Upgrades Migration
-- Target DB: dissupport / u323851671_disupdate (MariaDB / MySQL)

ALTER TABLE `ticket` ADD COLUMN `triage_status` enum('pending_accept','accepted','rejected','online_solved','field_visit') NOT NULL DEFAULT 'pending_accept';
ALTER TABLE `ticket` ADD COLUMN `reject_reason` text DEFAULT NULL;
ALTER TABLE `ticket` ADD COLUMN `resolve_reason` text DEFAULT NULL;
ALTER TABLE `ticket` ADD COLUMN `how_resolved` text DEFAULT NULL;
ALTER TABLE `ticket` ADD COLUMN `field_visit_at` datetime DEFAULT NULL;

ALTER TABLE `diagnosis` ADD COLUMN `hardware_category` varchar(80) NOT NULL DEFAULT 'Other';

CREATE TABLE IF NOT EXISTS `manager_rewards_log` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `manager_id` int(11) NOT NULL,
  `ticket_id` varchar(100) NOT NULL DEFAULT '',
  `event_type` varchar(64) NOT NULL,
  `points` int(11) NOT NULL DEFAULT 0,
  `notes` varchar(255) DEFAULT NULL,
  `created_at` datetime NOT NULL DEFAULT current_timestamp(),
  PRIMARY KEY (`id`),
  KEY `idx_mrl_mgr` (`manager_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
