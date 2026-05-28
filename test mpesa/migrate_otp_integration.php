<?php
/**
 * Database Migration Script for OTP Integration
 * Run this script to add OTP tracking capabilities to your database
 */

require_once 'config/database.php';

try {
    // Add columns to customers table to track first-time login and OTP verification
    $alterCustomersTable = "
        ALTER TABLE customers 
        ADD COLUMN IF NOT EXISTS first_login_completed TINYINT(1) DEFAULT 0,
        ADD COLUMN IF NOT EXISTS phone_verified TINYINT(1) DEFAULT 0,
        ADD COLUMN IF NOT EXISTS verification_date TIMESTAMP NULL,
        ADD COLUMN IF NOT EXISTS created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        ADD COLUMN IF NOT EXISTS updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
    ";
    
    echo "Adding columns to customers table...\n";
    $pdo->exec($alterCustomersTable);
    echo "✅ Customers table updated successfully\n";
    
    // Create OTP logs table for tracking OTP attempts and debugging
    $createOTPLogsTable = "
        CREATE TABLE IF NOT EXISTS otp_logs (
            id INT AUTO_INCREMENT PRIMARY KEY,
            phone_number VARCHAR(20) NOT NULL,
            customer_id INT NULL,
            otp_code VARCHAR(10) NOT NULL,
            purpose ENUM('signup', 'password_reset', 'verification') DEFAULT 'signup',
            provider VARCHAR(20) NOT NULL DEFAULT 'mobitech',
            status ENUM('sent', 'verified', 'expired', 'failed') DEFAULT 'sent',
            attempts INT DEFAULT 0,
            sent_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            verified_at TIMESTAMP NULL,
            expires_at TIMESTAMP NULL,
            message_id VARCHAR(100) NULL,
            provider_response JSON NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            INDEX idx_phone (phone_number),
            INDEX idx_customer (customer_id),
            INDEX idx_status (status),
            INDEX idx_expires (expires_at),
            FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE SET NULL
        )
    ";
    
    echo "Creating OTP logs table...\n";
    $pdo->exec($createOTPLogsTable);
    echo "✅ OTP logs table created successfully\n";
    
    // Create SMS provider settings table
    $createSMSSettingsTable = "
        CREATE TABLE IF NOT EXISTS sms_settings (
            id INT AUTO_INCREMENT PRIMARY KEY,
            provider_name VARCHAR(50) NOT NULL UNIQUE,
            is_active TINYINT(1) DEFAULT 1,
            priority INT DEFAULT 1,
            api_key VARCHAR(255) NULL,
            api_url VARCHAR(255) NULL,
            sender_name VARCHAR(50) NULL,
            username VARCHAR(100) NULL,
            settings JSON NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        )
    ";
    
    echo "Creating SMS settings table...\n";
    $pdo->exec($createSMSSettingsTable);
    echo "✅ SMS settings table created successfully\n";
    
    // Insert default SMS provider configurations
    $insertMobiTechConfig = "
        INSERT INTO sms_settings (provider_name, is_active, priority, api_key, api_url, sender_name, settings)
        VALUES (
            'mobitech',
            1,
            1,
            'cc2bee9087862f43f7e11e9c1b33b8316f58c8d2d5067739ca35e9c08e8a7b88',
            'https://app.mobitechtechnologies.com/sms/sendsms',
            'FULL_CIRCLE',
            '{\"service_id\": 0, \"response_type\": \"json\"}'
        )
        ON DUPLICATE KEY UPDATE
        api_key = VALUES(api_key),
        api_url = VALUES(api_url),
        sender_name = VALUES(sender_name),
        settings = VALUES(settings)
    ";
    
    $pdo->exec($insertMobiTechConfig);
    echo "✅ MobiTech SMS configuration inserted\n";
    
    $insertAfricasTalkingConfig = "
        INSERT INTO sms_settings (provider_name, is_active, priority, api_url, settings)
        VALUES (
            'africas_talking',
            0,
            2,
            'https://api.africastalking.com/version1/messaging',
            '{\"sandbox\": true}'
        )
        ON DUPLICATE KEY UPDATE
        api_url = VALUES(api_url),
        settings = VALUES(settings)
    ";
    
    $pdo->exec($insertAfricasTalkingConfig);
    echo "✅ Africa's Talking SMS configuration inserted\n";
    
    // Update existing customers to mark them as verified if they have passwords
    $updateExistingCustomers = "
        UPDATE customers 
        SET 
            first_login_completed = 1,
            phone_verified = 1,
            verification_date = created_at
        WHERE password IS NOT NULL AND password != ''
    ";
    
    $result = $pdo->exec($updateExistingCustomers);
    echo "✅ Updated {$result} existing customers with passwords as verified\n";
    
    echo "\n🎉 Database migration completed successfully!\n";
    echo "\nSummary of changes:\n";
    echo "- Added tracking columns to customers table\n";
    echo "- Created otp_logs table for OTP tracking\n";
    echo "- Created sms_settings table for provider configuration\n";
    echo "- Configured MobiTech and Africa's Talking providers\n";
    echo "- Marked existing customers with passwords as verified\n";
    
} catch (Exception $e) {
    echo "❌ Migration failed: " . $e->getMessage() . "\n";
    echo "Stack trace:\n" . $e->getTraceAsString() . "\n";
    exit(1);
}
?>