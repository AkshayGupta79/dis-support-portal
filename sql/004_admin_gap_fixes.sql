-- Admin Gap-Fix Migration: ecommerce_order_items, packed status, stock_deducted, reward approval status
CREATE TABLE IF NOT EXISTS `ecommerce_order_items` (
  `id` int(11) NOT NULL AUTO_INCREMENT,
  `order_id` int(11) NOT NULL,
  `product_id` int(11) NOT NULL,
  `quantity` int(11) NOT NULL DEFAULT 1,
  `unit_price` decimal(10,2) NOT NULL DEFAULT 0.00,
  `line_total` decimal(10,2) NOT NULL DEFAULT 0.00,
  PRIMARY KEY (`id`),
  KEY `idx_eoi_order` (`order_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE `ecommerce_orders` MODIFY COLUMN `order_status` enum('pending','confirmed','packed','shipped','delivered','cancelled') NOT NULL DEFAULT 'pending';
ALTER TABLE `ecommerce_orders` ADD COLUMN `stock_deducted` tinyint(1) NOT NULL DEFAULT 0;
ALTER TABLE `manager_rewards_log` ADD COLUMN `status` enum('pending','approved','rejected') NOT NULL DEFAULT 'approved';
