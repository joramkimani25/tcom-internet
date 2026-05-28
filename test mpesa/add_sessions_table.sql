-- Add user_sessions table for real session management
-- Run this SQL to add session tracking to your database

USE `tonycommgroupltd_db`;

-- Create user_sessions table
CREATE TABLE IF NOT EXISTS `user_sessions` (
  `session_id` varchar(128) NOT NULL COMMENT 'PHP session ID',
  `customer_id` bigint(20) UNSIGNED NOT NULL COMMENT 'Customer who owns this session',
  `ip_address` varchar(45) DEFAULT NULL COMMENT 'IP address of the session',
  `user_agent` text DEFAULT NULL COMMENT 'Full user agent string',
  `device_type` varchar(50) DEFAULT 'Desktop' COMMENT 'Device type (Desktop, Mobile, Tablet)',
  `browser` varchar(100) DEFAULT 'Unknown' COMMENT 'Browser name and version',
  `platform` varchar(100) DEFAULT 'Unknown' COMMENT 'Operating system',
  `location` varchar(255) DEFAULT NULL COMMENT 'Approximate location from IP',
  `is_current` tinyint(1) DEFAULT 0 COMMENT 'Whether this is the current active session',
  `last_activity` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP COMMENT 'Last activity time',
  `login_time` timestamp NOT NULL DEFAULT CURRENT_TIMESTAMP COMMENT 'When this session was created',
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`session_id`),
  KEY `user_sessions_customer_id_foreign` (`customer_id`),
  KEY `user_sessions_last_activity_index` (`last_activity`),
  KEY `user_sessions_ip_address_index` (`ip_address`),
  CONSTRAINT `user_sessions_customer_id_foreign` FOREIGN KEY (`customer_id`) REFERENCES `customers` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci COMMENT='Track active user sessions for security';

-- Add indexes for performance
ALTER TABLE `user_sessions`
ADD INDEX `idx_customer_active` (`customer_id`, `last_activity`),
ADD INDEX `idx_cleanup` (`last_activity`);

-- Clean up any existing test data
DELETE FROM `user_sessions` WHERE 1=1;

SELECT 'User sessions table created successfully!' as Result;