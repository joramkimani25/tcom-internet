-- Database Migration Script for New Customer Registration & Referral System
-- Run this script to update your existing database structure

USE `tonycommgroupltd_db`;

-- First, let's add missing fields to the existing customers table
ALTER TABLE `customers` 
ADD COLUMN IF NOT EXISTS `full_name` VARCHAR(255) DEFAULT NULL AFTER `name`,
ADD COLUMN IF NOT EXISTS `email` VARCHAR(255) DEFAULT NULL AFTER `phone_number`,
ADD COLUMN IF NOT EXISTS `location` VARCHAR(255) DEFAULT NULL AFTER `address`,
ADD COLUMN IF NOT EXISTS `preferred_plan` VARCHAR(100) DEFAULT NULL AFTER `location`,
ADD COLUMN IF NOT EXISTS `referral_code` VARCHAR(50) DEFAULT NULL AFTER `preferred_plan`,
ADD COLUMN IF NOT EXISTS `notes` TEXT DEFAULT NULL AFTER `referral_code`,
ADD COLUMN IF NOT EXISTS `status` ENUM('registered', 'surveyed', 'active', 'suspended', 'cancelled') DEFAULT 'registered' AFTER `notes`,
ADD COLUMN IF NOT EXISTS `two_factor_enabled` TINYINT(1) DEFAULT 0 AFTER `status`,
ADD COLUMN IF NOT EXISTS `email_notifications` TINYINT(1) DEFAULT 1 AFTER `two_factor_enabled`,
ADD COLUMN IF NOT EXISTS `sms_alerts` TINYINT(1) DEFAULT 1 AFTER `email_notifications`,
ADD COLUMN IF NOT EXISTS `usage_warnings` TINYINT(1) DEFAULT 1 AFTER `sms_alerts`;

-- Create referrals table for tracking referral system
CREATE TABLE IF NOT EXISTS `referrals` (
  `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT,
  `referrer_id` bigint(20) UNSIGNED NOT NULL COMMENT 'Customer who made the referral',
  `referred_id` bigint(20) UNSIGNED NOT NULL COMMENT 'Customer who was referred',
  `referral_code` varchar(50) NOT NULL COMMENT 'Referral code used',
  `status` enum('registered','installed','paid') DEFAULT 'registered' COMMENT 'Referral status',
  `referral_amount` decimal(10,2) DEFAULT 500.00 COMMENT 'Amount to be paid for referral',
  `installation_date` datetime DEFAULT NULL COMMENT 'When installation was completed',
  `payment_date` datetime DEFAULT NULL COMMENT 'When referral fee was paid',
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `referrals_referrer_id_foreign` (`referrer_id`),
  KEY `referrals_referred_id_foreign` (`referred_id`),
  KEY `referrals_status_index` (`status`),
  CONSTRAINT `referrals_referrer_id_foreign` FOREIGN KEY (`referrer_id`) REFERENCES `customers` (`id`) ON DELETE CASCADE,
  CONSTRAINT `referrals_referred_id_foreign` FOREIGN KEY (`referred_id`) REFERENCES `customers` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Create notifications table for the dashboard notification system
CREATE TABLE IF NOT EXISTS `notifications` (
  `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT,
  `customer_id` bigint(20) UNSIGNED NOT NULL,
  `title` varchar(255) NOT NULL,
  `message` text NOT NULL,
  `type` enum('info','success','warning','error') DEFAULT 'info',
  `is_read` tinyint(1) DEFAULT 0,
  `action_url` varchar(500) DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `notifications_customer_id_foreign` (`customer_id`),
  KEY `notifications_is_read_index` (`is_read`),
  KEY `notifications_created_at_index` (`created_at`),
  CONSTRAINT `notifications_customer_id_foreign` FOREIGN KEY (`customer_id`) REFERENCES `customers` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Create OTP logs table for enhanced SMS tracking
CREATE TABLE IF NOT EXISTS `otp_logs` (
  `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT,
  `phone_number` varchar(20) NOT NULL,
  `customer_id` bigint(20) UNSIGNED DEFAULT NULL,
  `otp_code` varchar(10) NOT NULL,
  `purpose` enum('login','signup','password_reset') NOT NULL,
  `provider` varchar(50) NOT NULL COMMENT 'SMS provider used',
  `status` enum('sent','delivered','failed') DEFAULT 'sent',
  `message_id` varchar(255) DEFAULT NULL COMMENT 'Provider message ID',
  `provider_response` text DEFAULT NULL COMMENT 'Full provider response',
  `expires_at` timestamp NULL DEFAULT NULL,
  `verified_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `otp_logs_phone_number_index` (`phone_number`),
  KEY `otp_logs_customer_id_foreign` (`customer_id`),
  KEY `otp_logs_expires_at_index` (`expires_at`),
  CONSTRAINT `otp_logs_customer_id_foreign` FOREIGN KEY (`customer_id`) REFERENCES `customers` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Create customer tokens table for loyalty system
CREATE TABLE IF NOT EXISTS `customer_tokens` (
  `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT,
  `customer_id` bigint(20) UNSIGNED NOT NULL,
  `token_type` enum('payment_reward','referral_bonus','loyalty_points') NOT NULL,
  `amount` int(11) NOT NULL COMMENT 'Token amount (in days for free service)',
  `description` varchar(255) NOT NULL,
  `earned_date` date NOT NULL,
  `redeemed_date` date DEFAULT NULL,
  `status` enum('earned','redeemed','expired') DEFAULT 'earned',
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `customer_tokens_customer_id_foreign` (`customer_id`),
  KEY `customer_tokens_status_index` (`status`),
  CONSTRAINT `customer_tokens_customer_id_foreign` FOREIGN KEY (`customer_id`) REFERENCES `customers` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Update customers table to remove unique constraint on phone_number temporarily for migration
-- (We'll handle duplicates in the application logic)
ALTER TABLE `customers` DROP INDEX IF EXISTS `customers_phone_number_unique`;

-- Add new indexes for better performance
ALTER TABLE `customers` 
ADD INDEX IF NOT EXISTS `customers_phone_number_index` (`phone_number`),
ADD INDEX IF NOT EXISTS `customers_status_index` (`status`),
ADD INDEX IF NOT EXISTS `customers_created_at_index` (`created_at`);

-- Insert sample notification data (optional - for testing)
-- You can remove this section if you don't want sample data
INSERT INTO `notifications` (`customer_id`, `title`, `message`, `type`, `created_at`) 
SELECT 
    c.id, 
    'Welcome to TonyComm!', 
    'Thank you for choosing TonyComm for your internet needs. Your service is now active!', 
    'success',
    NOW()
FROM `customers` c 
WHERE c.id NOT IN (SELECT customer_id FROM notifications WHERE title = 'Welcome to TonyComm!')
LIMIT 5;

-- Add comment about referral system
-- Note: Only the referrer (person who made the referral) earns KSh 500 reward
-- The referred customer does not receive any monetary reward

-- Update existing customers status to 'active' if they have services
UPDATE `customers` c 
SET c.status = 'active' 
WHERE c.id IN (
    SELECT DISTINCT s.customer_id 
    FROM `services` s 
    WHERE s.deleted_at IS NULL
) AND c.status = 'registered';

-- Create service pauses table for premium pause/resume functionality
CREATE TABLE IF NOT EXISTS `service_pauses` (
  `id` bigint(20) UNSIGNED NOT NULL AUTO_INCREMENT,
  `service_id` bigint(20) UNSIGNED NOT NULL,
  `customer_id` bigint(20) UNSIGNED NOT NULL,
  `pause_date` datetime NOT NULL,
  `resume_date` datetime DEFAULT NULL,
  `pause_days` int(11) DEFAULT NULL COMMENT 'Total days paused (calculated when resumed)',
  `reason` text DEFAULT NULL,
  `status` enum('active','completed','cancelled') DEFAULT 'active',
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `service_pauses_service_id_foreign` (`service_id`),
  KEY `service_pauses_customer_id_foreign` (`customer_id`),
  KEY `service_pauses_status_index` (`status`),
  CONSTRAINT `service_pauses_service_id_foreign` FOREIGN KEY (`service_id`) REFERENCES `services` (`id`) ON DELETE CASCADE,
  CONSTRAINT `service_pauses_customer_id_foreign` FOREIGN KEY (`customer_id`) REFERENCES `customers` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Add pause-related fields to services table
ALTER TABLE `services` 
ADD COLUMN IF NOT EXISTS `is_paused` tinyint(1) DEFAULT 0 COMMENT 'Whether service is currently paused',
ADD COLUMN IF NOT EXISTS `total_pause_days` int(11) DEFAULT 0 COMMENT 'Total days this service has been paused',
ADD COLUMN IF NOT EXISTS `is_premium` tinyint(1) DEFAULT 0 COMMENT 'Whether this is a premium service (eligible for pause)';

-- Mark existing premium services (price > 3000) as premium
UPDATE `services` s 
JOIN `plans` p ON s.plan_id = p.id 
SET s.is_premium = 1 
WHERE p.price > 3000;

-- Migration completed successfully
-- The following tables have been created/updated:
-- 1. customers (added new fields for registration system)
-- 2. referrals (new table for referral tracking)
-- 3. notifications (new table for dashboard notifications)
-- 4. otp_logs (new table for SMS tracking)
-- 5. customer_tokens (new table for loyalty system)
-- 6. service_pauses (new table for premium pause/resume tracking)

-- Premium Pause System Notes:
-- - Only premium services (price > 3000) are eligible for pause feature
-- - Minimum pause duration is 7 days
-- - Billing date is extended by the number of days paused
-- - Service can be paused/resumed multiple times

SELECT 'Database migration completed successfully!' AS status;