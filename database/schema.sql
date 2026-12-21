-- BuildBack Database Schema (Strictly 20 Tables)
-- MySQL / MariaDB 10.4+ (UTF8MB4)

CREATE DATABASE IF NOT EXISTS `buildback` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE `buildback`;

SET FOREIGN_KEY_CHECKS = 0;

-- 1. users
CREATE TABLE IF NOT EXISTS `users` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `full_name` VARCHAR(120) NOT NULL,
    `email` VARCHAR(160) NOT NULL,
    `phone` VARCHAR(25) DEFAULT NULL,
    `password_hash` VARCHAR(255) NOT NULL,
    `role` ENUM('admin', 'buyer', 'seller', 'driver') NOT NULL DEFAULT 'buyer',
    `can_buy` TINYINT(1) NOT NULL DEFAULT 1,
    `can_sell` TINYINT(1) NOT NULL DEFAULT 1,
    `profile_photo` VARCHAR(255) DEFAULT NULL,
    `address` VARCHAR(255) DEFAULT NULL,
    `city` VARCHAR(100) DEFAULT NULL,
    `state` VARCHAR(100) DEFAULT NULL,
    `latitude` DECIMAL(10,7) DEFAULT NULL,
    `longitude` DECIMAL(10,7) DEFAULT NULL,
    `bio` TEXT DEFAULT NULL,
    `account_status` ENUM('active', 'pending', 'suspended', 'banned') NOT NULL DEFAULT 'active',
    `email_verified` TINYINT(1) NOT NULL DEFAULT 0,
    `seller_verified` TINYINT(1) NOT NULL DEFAULT 0,
    `driver_verified` TINYINT(1) NOT NULL DEFAULT 0,
    `reset_token` VARCHAR(128) DEFAULT NULL,
    `reset_expires` DATETIME DEFAULT NULL,
    `last_login_at` DATETIME DEFAULT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY `uq_users_email` (`email`),
    INDEX `idx_users_role_status` (`role`, `account_status`),
    INDEX `idx_users_city` (`city`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 2. user_verifications
CREATE TABLE IF NOT EXISTS `user_verifications` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `user_id` INT UNSIGNED NOT NULL,
    `verification_type` ENUM('seller', 'driver') NOT NULL,
    `document_type` VARCHAR(80) NOT NULL,
    `document_number` VARCHAR(100) DEFAULT NULL,
    `document_file` VARCHAR(255) NOT NULL,
    `business_name` VARCHAR(150) DEFAULT NULL,
    `notes` TEXT DEFAULT NULL,
    `status` ENUM('pending', 'approved', 'rejected') NOT NULL DEFAULT 'pending',
    `reviewed_by` INT UNSIGNED DEFAULT NULL,
    `reviewed_at` DATETIME DEFAULT NULL,
    `review_notes` TEXT DEFAULT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT `fk_verif_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_verif_reviewer` FOREIGN KEY (`reviewed_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
    INDEX `idx_verif_status` (`status`, `verification_type`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 3. categories
CREATE TABLE IF NOT EXISTS `categories` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `name` VARCHAR(100) NOT NULL,
    `slug` VARCHAR(120) NOT NULL,
    `description` VARCHAR(255) DEFAULT NULL,
    `icon` VARCHAR(60) DEFAULT 'box',
    `default_unit` VARCHAR(40) DEFAULT 'Units',
    `is_active` TINYINT(1) NOT NULL DEFAULT 1,
    `sort_order` INT NOT NULL DEFAULT 0,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY `uq_categories_name` (`name`),
    UNIQUE KEY `uq_categories_slug` (`slug`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 4. materials
CREATE TABLE IF NOT EXISTS `materials` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `seller_id` INT UNSIGNED NOT NULL,
    `category_id` INT UNSIGNED NOT NULL,
    `title` VARCHAR(180) NOT NULL,
    `slug` VARCHAR(220) NOT NULL,
    `description` TEXT NOT NULL,
    `quantity` DECIMAL(12,2) NOT NULL DEFAULT 1.00,
    `available_stock` DECIMAL(12,2) NOT NULL DEFAULT 1.00,
    `unit` VARCHAR(40) NOT NULL DEFAULT 'Units',
    `expected_price` DECIMAL(12,2) NOT NULL,
    `original_price` DECIMAL(12,2) DEFAULT NULL,
    `material_age_months` INT UNSIGNED DEFAULT NULL,
    `material_condition` ENUM('New', 'Good', 'Average', 'Damaged') NOT NULL DEFAULT 'Good',
    `status` ENUM('Available', 'Reserved', 'Sold', 'Inactive') NOT NULL DEFAULT 'Available',
    `location_address` VARCHAR(255) NOT NULL,
    `locality` VARCHAR(120) DEFAULT NULL,
    `city` VARCHAR(100) NOT NULL,
    `state` VARCHAR(100) DEFAULT NULL,
    `pincode` VARCHAR(15) DEFAULT NULL,
    `latitude` DECIMAL(10,7) DEFAULT NULL,
    `longitude` DECIMAL(10,7) DEFAULT NULL,
    `views_count` INT UNSIGNED NOT NULL DEFAULT 0,
    `is_featured` TINYINT(1) NOT NULL DEFAULT 0,
    `specs_json` JSON DEFAULT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT `fk_materials_seller` FOREIGN KEY (`seller_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_materials_category` FOREIGN KEY (`category_id`) REFERENCES `categories` (`id`) ON DELETE RESTRICT,
    INDEX `idx_materials_status_cat` (`status`, `category_id`),
    INDEX `idx_materials_city` (`city`),
    INDEX `idx_materials_price` (`expected_price`),
    INDEX `idx_materials_condition` (`material_condition`),
    INDEX `idx_materials_geo` (`latitude`, `longitude`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 5. material_images
CREATE TABLE IF NOT EXISTS `material_images` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `material_id` INT UNSIGNED NOT NULL,
    `image_path` VARCHAR(255) NOT NULL,
    `is_primary` TINYINT(1) NOT NULL DEFAULT 0,
    `sort_order` INT NOT NULL DEFAULT 0,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT `fk_mat_img_material` FOREIGN KEY (`material_id`) REFERENCES `materials` (`id`) ON DELETE CASCADE,
    INDEX `idx_mat_img_primary` (`material_id`, `is_primary`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 6. favorites
CREATE TABLE IF NOT EXISTS `favorites` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `user_id` INT UNSIGNED NOT NULL,
    `material_id` INT UNSIGNED NOT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT `fk_fav_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_fav_material` FOREIGN KEY (`material_id`) REFERENCES `materials` (`id`) ON DELETE CASCADE,
    UNIQUE KEY `uq_fav_user_material` (`user_id`, `material_id`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 7. conversations
CREATE TABLE IF NOT EXISTS `conversations` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `material_id` INT UNSIGNED NOT NULL,
    `buyer_id` INT UNSIGNED NOT NULL,
    `seller_id` INT UNSIGNED NOT NULL,
    `last_message_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT `fk_conv_material` FOREIGN KEY (`material_id`) REFERENCES `materials` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_conv_buyer` FOREIGN KEY (`buyer_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_conv_seller` FOREIGN KEY (`seller_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
    UNIQUE KEY `uq_conv_mat_buyer_seller` (`material_id`, `buyer_id`, `seller_id`),
    INDEX `idx_conv_last_msg` (`last_message_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 8. messages
CREATE TABLE IF NOT EXISTS `messages` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `conversation_id` INT UNSIGNED NOT NULL,
    `sender_id` INT UNSIGNED NOT NULL,
    `message_type` ENUM('text', 'image', 'offer', 'counteroffer', 'system') NOT NULL DEFAULT 'text',
    `body` TEXT DEFAULT NULL,
    `attachment_path` VARCHAR(255) DEFAULT NULL,
    `offer_id` INT UNSIGNED DEFAULT NULL,
    `is_read` TINYINT(1) NOT NULL DEFAULT 0,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT `fk_msg_conv` FOREIGN KEY (`conversation_id`) REFERENCES `conversations` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_msg_sender` FOREIGN KEY (`sender_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
    INDEX `idx_msg_conv_read` (`conversation_id`, `is_read`, `created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 9. offers
CREATE TABLE IF NOT EXISTS `offers` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `conversation_id` INT UNSIGNED NOT NULL,
    `material_id` INT UNSIGNED NOT NULL,
    `buyer_id` INT UNSIGNED NOT NULL,
    `seller_id` INT UNSIGNED NOT NULL,
    `offered_by` INT UNSIGNED NOT NULL,
    `quantity` DECIMAL(12,2) NOT NULL DEFAULT 1.00,
    `unit_price` DECIMAL(12,2) NOT NULL,
    `total_price` DECIMAL(12,2) NOT NULL,
    `notes` VARCHAR(255) DEFAULT NULL,
    `status` ENUM('pending', 'countered', 'accepted', 'rejected', 'expired', 'confirmed') NOT NULL DEFAULT 'pending',
    `expires_at` DATETIME NOT NULL,
    `responded_at` DATETIME DEFAULT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT `fk_offer_conv` FOREIGN KEY (`conversation_id`) REFERENCES `conversations` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_offer_material` FOREIGN KEY (`material_id`) REFERENCES `materials` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_offer_buyer` FOREIGN KEY (`buyer_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_offer_seller` FOREIGN KEY (`seller_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_offer_by` FOREIGN KEY (`offered_by`) REFERENCES `users` (`id`) ON DELETE CASCADE,
    INDEX `idx_offer_status_exp` (`status`, `expires_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 10. transactions
CREATE TABLE IF NOT EXISTS `transactions` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `transaction_code` VARCHAR(40) NOT NULL,
    `material_id` INT UNSIGNED NOT NULL,
    `offer_id` INT UNSIGNED DEFAULT NULL,
    `buyer_id` INT UNSIGNED NOT NULL,
    `seller_id` INT UNSIGNED NOT NULL,
    `agreed_quantity` DECIMAL(12,2) NOT NULL,
    `agreed_unit_price` DECIMAL(12,2) NOT NULL,
    `total_amount` DECIMAL(12,2) NOT NULL,
    `payment_method` ENUM('Cash', 'UPI', 'Bank Transfer') DEFAULT 'Cash',
    `payment_status` ENUM('unpaid', 'marked_paid', 'paid') NOT NULL DEFAULT 'unpaid',
    `payment_reference` VARCHAR(120) DEFAULT NULL,
    `paid_at` DATETIME DEFAULT NULL,
    `buyer_confirmed` TINYINT(1) NOT NULL DEFAULT 0,
    `seller_confirmed` TINYINT(1) NOT NULL DEFAULT 0,
    `status` ENUM('pending_confirmation', 'confirmed', 'completed', 'cancelled') NOT NULL DEFAULT 'pending_confirmation',
    `notes` TEXT DEFAULT NULL,
    `confirmed_at` DATETIME DEFAULT NULL,
    `completed_at` DATETIME DEFAULT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY `uq_tx_code` (`transaction_code`),
    CONSTRAINT `fk_tx_material` FOREIGN KEY (`material_id`) REFERENCES `materials` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_tx_offer` FOREIGN KEY (`offer_id`) REFERENCES `offers` (`id`) ON DELETE SET NULL,
    CONSTRAINT `fk_tx_buyer` FOREIGN KEY (`buyer_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_tx_seller` FOREIGN KEY (`seller_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
    INDEX `idx_tx_status` (`status`, `created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 11. drivers
CREATE TABLE IF NOT EXISTS `drivers` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `user_id` INT UNSIGNED NOT NULL,
    `license_number` VARCHAR(80) NOT NULL,
    `license_expiry` DATE DEFAULT NULL,
    `vehicle_type` ENUM('Lorry', 'Mini Truck', 'Pickup Van', 'Tipper', 'Tractor', 'Other') NOT NULL,
    `vehicle_registration` VARCHAR(50) NOT NULL,
    `vehicle_capacity` VARCHAR(60) NOT NULL,
    `vehicle_images` JSON DEFAULT NULL,
    `base_rate` DECIMAL(10,2) DEFAULT NULL,
    `service_area` VARCHAR(150) DEFAULT NULL,
    `availability_status` ENUM('Available', 'Busy', 'Offline') NOT NULL DEFAULT 'Available',
    `rating_avg` DECIMAL(3,2) NOT NULL DEFAULT 0.00,
    `total_deliveries` INT UNSIGNED NOT NULL DEFAULT 0,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY `uq_driver_user` (`user_id`),
    UNIQUE KEY `uq_driver_reg` (`vehicle_registration`),
    CONSTRAINT `fk_driver_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
    INDEX `idx_driver_avail` (`availability_status`, `vehicle_type`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 12. transport_bookings
CREATE TABLE IF NOT EXISTS `transport_bookings` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `booking_code` VARCHAR(40) NOT NULL,
    `transaction_id` INT UNSIGNED DEFAULT NULL,
    `material_id` INT UNSIGNED DEFAULT NULL,
    `requester_id` INT UNSIGNED NOT NULL,
    `driver_id` INT UNSIGNED DEFAULT NULL,
    `pickup_address` VARCHAR(255) NOT NULL,
    `pickup_lat` DECIMAL(10,7) DEFAULT NULL,
    `pickup_lng` DECIMAL(10,7) DEFAULT NULL,
    `delivery_address` VARCHAR(255) NOT NULL,
    `delivery_lat` DECIMAL(10,7) DEFAULT NULL,
    `delivery_lng` DECIMAL(10,7) DEFAULT NULL,
    `material_summary` VARCHAR(255) NOT NULL,
    `estimated_weight` VARCHAR(60) DEFAULT NULL,
    `expected_delivery_date` DATE NOT NULL,
    `proposed_fare` DECIMAL(10,2) NOT NULL,
    `agreed_fare` DECIMAL(10,2) DEFAULT NULL,
    `payment_method` ENUM('Cash', 'UPI', 'Bank Transfer') DEFAULT 'Cash',
    `payment_status` ENUM('unpaid', 'marked_paid', 'paid') NOT NULL DEFAULT 'unpaid',
    `payment_reference` VARCHAR(120) DEFAULT NULL,
    `paid_at` DATETIME DEFAULT NULL,
    `status` ENUM('Requested', 'Accepted', 'On the Way', 'Delivered', 'Cancelled') NOT NULL DEFAULT 'Requested',
    `driver_notes` TEXT DEFAULT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY `uq_booking_code` (`booking_code`),
    CONSTRAINT `fk_tb_tx` FOREIGN KEY (`transaction_id`) REFERENCES `transactions` (`id`) ON DELETE SET NULL,
    CONSTRAINT `fk_tb_mat` FOREIGN KEY (`material_id`) REFERENCES `materials` (`id`) ON DELETE SET NULL,
    CONSTRAINT `fk_tb_req` FOREIGN KEY (`requester_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_tb_drv` FOREIGN KEY (`driver_id`) REFERENCES `drivers` (`id`) ON DELETE SET NULL,
    INDEX `idx_tb_status` (`status`, `expected_delivery_date`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 13. transport_offers
CREATE TABLE IF NOT EXISTS `transport_offers` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `booking_id` INT UNSIGNED NOT NULL,
    `offered_by` INT UNSIGNED NOT NULL,
    `offered_role` ENUM('requester', 'driver') NOT NULL,
    `fare_amount` DECIMAL(10,2) NOT NULL,
    `message` VARCHAR(255) DEFAULT NULL,
    `status` ENUM('pending', 'accepted', 'rejected') NOT NULL DEFAULT 'pending',
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT `fk_to_booking` FOREIGN KEY (`booking_id`) REFERENCES `transport_bookings` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_to_user` FOREIGN KEY (`offered_by`) REFERENCES `users` (`id`) ON DELETE CASCADE,
    INDEX `idx_to_booking` (`booking_id`, `status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 14. reviews
CREATE TABLE IF NOT EXISTS `reviews` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `reviewer_id` INT UNSIGNED NOT NULL,
    `target_user_id` INT UNSIGNED NOT NULL,
    `review_type` ENUM('seller', 'driver') NOT NULL,
    `transaction_id` INT UNSIGNED DEFAULT NULL,
    `booking_id` INT UNSIGNED DEFAULT NULL,
    `rating` TINYINT UNSIGNED NOT NULL,
    `comment` TEXT DEFAULT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT `fk_rev_reviewer` FOREIGN KEY (`reviewer_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_rev_target` FOREIGN KEY (`target_user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_rev_tx` FOREIGN KEY (`transaction_id`) REFERENCES `transactions` (`id`) ON DELETE SET NULL,
    CONSTRAINT `fk_rev_booking` FOREIGN KEY (`booking_id`) REFERENCES `transport_bookings` (`id`) ON DELETE SET NULL,
    INDEX `idx_rev_target` (`target_user_id`, `review_type`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 15. notifications
CREATE TABLE IF NOT EXISTS `notifications` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `user_id` INT UNSIGNED NOT NULL,
    `type` VARCHAR(60) NOT NULL,
    `title` VARCHAR(160) NOT NULL,
    `message` TEXT NOT NULL,
    `link_url` VARCHAR(255) DEFAULT NULL,
    `is_read` TINYINT(1) NOT NULL DEFAULT 0,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT `fk_notif_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
    INDEX `idx_notif_user_read` (`user_id`, `is_read`, `created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 16. complaints
CREATE TABLE IF NOT EXISTS `complaints` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `reporter_id` INT UNSIGNED NOT NULL,
    `complaint_type` ENUM('listing_report', 'user_complaint', 'transport_issue', 'platform_issue') NOT NULL,
    `material_id` INT UNSIGNED DEFAULT NULL,
    `reported_user_id` INT UNSIGNED DEFAULT NULL,
    `reason` VARCHAR(120) NOT NULL,
    `subject` VARCHAR(180) NOT NULL,
    `description` TEXT NOT NULL,
    `evidence_file` VARCHAR(255) DEFAULT NULL,
    `status` ENUM('Open', 'Under Review', 'Resolved', 'Dismissed') NOT NULL DEFAULT 'Open',
    `admin_notes` TEXT DEFAULT NULL,
    `resolved_by` INT UNSIGNED DEFAULT NULL,
    `resolved_at` DATETIME DEFAULT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT `fk_comp_reporter` FOREIGN KEY (`reporter_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_comp_mat` FOREIGN KEY (`material_id`) REFERENCES `materials` (`id`) ON DELETE SET NULL,
    CONSTRAINT `fk_comp_reported` FOREIGN KEY (`reported_user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL,
    CONSTRAINT `fk_comp_resolver` FOREIGN KEY (`resolved_by`) REFERENCES `users` (`id`) ON DELETE SET NULL,
    INDEX `idx_comp_status` (`status`, `complaint_type`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 17. quality_reports
CREATE TABLE IF NOT EXISTS `quality_reports` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `user_id` INT UNSIGNED NOT NULL,
    `material_id` INT UNSIGNED DEFAULT NULL,
    `image_path` VARCHAR(255) NOT NULL,
    `detected_defects` JSON DEFAULT NULL,
    `estimated_condition` ENUM('Good', 'Average', 'Damaged', 'Unavailable') NOT NULL DEFAULT 'Unavailable',
    `quality_score` DECIMAL(5,2) DEFAULT NULL,
    `analysis_summary` TEXT NOT NULL,
    `metrics_json` JSON DEFAULT NULL,
    `analysis_status` ENUM('completed', 'unavailable') NOT NULL DEFAULT 'completed',
    `analyzed_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT `fk_qr_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_qr_mat` FOREIGN KEY (`material_id`) REFERENCES `materials` (`id`) ON DELETE SET NULL,
    INDEX `idx_qr_user` (`user_id`, `analyzed_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 18. user_activity
CREATE TABLE IF NOT EXISTS `user_activity` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `user_id` INT UNSIGNED DEFAULT NULL,
    `session_token` VARCHAR(64) DEFAULT NULL,
    `activity_type` ENUM('view', 'search', 'alert_subscription', 'comparison', 'action') NOT NULL,
    `material_id` INT UNSIGNED DEFAULT NULL,
    `category_id` INT UNSIGNED DEFAULT NULL,
    `search_query` VARCHAR(255) DEFAULT NULL,
    `location_query` VARCHAR(150) DEFAULT NULL,
    `metadata` JSON DEFAULT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT `fk_ua_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_ua_mat` FOREIGN KEY (`material_id`) REFERENCES `materials` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_ua_cat` FOREIGN KEY (`category_id`) REFERENCES `categories` (`id`) ON DELETE SET NULL,
    INDEX `idx_ua_user_type` (`user_id`, `activity_type`, `created_at`),
    INDEX `idx_ua_mat_type` (`material_id`, `activity_type`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 19. price_predictions
CREATE TABLE IF NOT EXISTS `price_predictions` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `user_id` INT UNSIGNED DEFAULT NULL,
    `material_id` INT UNSIGNED DEFAULT NULL,
    `category_id` INT UNSIGNED NOT NULL,
    `reference_price` DECIMAL(12,2) NOT NULL,
    `material_condition` ENUM('New', 'Good', 'Average', 'Damaged') NOT NULL,
    `quantity` DECIMAL(12,2) NOT NULL DEFAULT 1.00,
    `age_months` INT UNSIGNED DEFAULT NULL,
    `location_city` VARCHAR(120) DEFAULT NULL,
    `predicted_price` DECIMAL(12,2) DEFAULT NULL,
    `min_price` DECIMAL(12,2) DEFAULT NULL,
    `max_price` DECIMAL(12,2) DEFAULT NULL,
    `seller_price` DECIMAL(12,2) DEFAULT NULL,
    `training_samples_count` INT UNSIGNED NOT NULL DEFAULT 0,
    `model_r2_score` DECIMAL(6,4) DEFAULT NULL,
    `status` ENUM('predicted', 'insufficient_data') NOT NULL DEFAULT 'predicted',
    `details_json` JSON DEFAULT NULL,
    `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT `fk_pp_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL,
    CONSTRAINT `fk_pp_mat` FOREIGN KEY (`material_id`) REFERENCES `materials` (`id`) ON DELETE SET NULL,
    CONSTRAINT `fk_pp_cat` FOREIGN KEY (`category_id`) REFERENCES `categories` (`id`) ON DELETE CASCADE,
    INDEX `idx_pp_cat` (`category_id`, `created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 20. system_settings
CREATE TABLE IF NOT EXISTS `system_settings` (
    `id` INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    `setting_key` VARCHAR(100) NOT NULL,
    `setting_value` TEXT DEFAULT NULL,
    `setting_group` VARCHAR(60) NOT NULL DEFAULT 'general',
    `description` VARCHAR(255) DEFAULT NULL,
    `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY `uq_sys_key` (`setting_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET FOREIGN_KEY_CHECKS = 1;

