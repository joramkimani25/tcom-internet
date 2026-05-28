-- Create Internet Plans Table and Plan Change Management (Updated for existing DB structure)
-- This script sets up the complete plan system for TonyComm

-- Internet Plans Table (separate from existing 'plans' table which is for routers)
CREATE TABLE IF NOT EXISTS internet_plans (
    id BIGINT(20) UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    speed_mbps INT NOT NULL,
    monthly_price DECIMAL(10,2) NOT NULL,
    description TEXT,
    features JSON,
    is_active BOOLEAN DEFAULT TRUE,
    is_premium BOOLEAN DEFAULT FALSE,
    sort_order INT DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_speed (speed_mbps),
    INDEX idx_price (monthly_price),
    INDEX idx_active (is_active)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Insert TonyComm Internet Plans
INSERT INTO internet_plans (name, speed_mbps, monthly_price, description, features, is_active, is_premium, sort_order) VALUES
('Basic 5Mbps', 5, 1500.00, 'Perfect for basic browsing and light streaming', 
 '["Up to 5 devices", "Basic support", "99% uptime guarantee", "Email notifications"]', 
 TRUE, FALSE, 1),

('Standard 7Mbps', 7, 2000.00, 'Great for small families and home offices', 
 '["Up to 8 devices", "Standard support", "99.5% uptime guarantee", "SMS & Email notifications", "Basic QoS"]', 
 TRUE, FALSE, 2),

('Fast 10Mbps', 10, 2400.00, 'Ideal for streaming and multiple users', 
 '["Up to 12 devices", "Priority support", "99.7% uptime guarantee", "SMS & Email notifications", "Advanced QoS", "Free installation"]', 
 TRUE, TRUE, 3),

('Super 12Mbps', 12, 2600.00, 'Perfect for heavy users and small businesses', 
 '["Up to 15 devices", "Priority support", "99.8% uptime guarantee", "All notifications", "Premium QoS", "Free installation", "Service pause feature"]', 
 TRUE, TRUE, 4),

('Premium 15Mbps', 15, 3000.00, 'High-speed for demanding applications', 
 '["Up to 20 devices", "Premium support 24/7", "99.9% uptime guarantee", "All notifications", "Premium QoS", "Free installation", "Service pause feature", "Priority troubleshooting"]', 
 TRUE, TRUE, 5),

('Ultra 20Mbps', 20, 4500.00, 'Ultimate speed for power users and businesses', 
 '["Unlimited devices", "Dedicated support 24/7", "99.95% uptime guarantee", "All notifications", "Enterprise QoS", "Free installation", "Service pause feature", "Priority troubleshooting", "Backup connection", "Custom configuration"]', 
 TRUE, TRUE, 6);

-- Plan Change Requests Table (Create without foreign keys first)
CREATE TABLE IF NOT EXISTS plan_change_requests (
    id BIGINT(20) UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    customer_id BIGINT(20) UNSIGNED NOT NULL,
    service_id BIGINT(20) UNSIGNED NOT NULL,
    current_plan_id BIGINT(20) UNSIGNED NOT NULL,
    requested_plan_id BIGINT(20) UNSIGNED NOT NULL,
    change_type ENUM('upgrade', 'downgrade') NOT NULL,
    request_date TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    effective_date DATE,
    status ENUM('pending', 'approved', 'processing', 'completed', 'cancelled') DEFAULT 'pending',
    admin_notes TEXT,
    customer_notes TEXT,
    prorated_amount DECIMAL(10,2) DEFAULT 0,
    processed_by BIGINT(20) UNSIGNED NULL,
    processed_at TIMESTAMP NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_customer (customer_id),
    INDEX idx_service (service_id),
    INDEX idx_status (status),
    INDEX idx_request_date (request_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Add foreign key constraints after table creation
-- Note: Run each section separately if you encounter issues

-- Drop existing constraints if they exist (ignore errors if they don't exist)
ALTER TABLE plan_change_requests DROP FOREIGN KEY IF EXISTS fk_pcr_customer;
ALTER TABLE plan_change_requests DROP FOREIGN KEY IF EXISTS fk_pcr_service;  
ALTER TABLE plan_change_requests DROP FOREIGN KEY IF EXISTS fk_pcr_current_plan;
ALTER TABLE plan_change_requests DROP FOREIGN KEY IF EXISTS fk_pcr_requested_plan;

-- Clear any existing data that might cause constraint violations
TRUNCATE TABLE plan_change_requests;

-- Try adding foreign key constraints one by one
-- If any of these fail, comment them out and run the rest

-- Add customer foreign key
-- ALTER TABLE plan_change_requests 
-- ADD CONSTRAINT fk_pcr_customer FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE CASCADE;

-- Add service foreign key  
-- ALTER TABLE plan_change_requests 
-- ADD CONSTRAINT fk_pcr_service FOREIGN KEY (service_id) REFERENCES services(id) ON DELETE CASCADE;

-- Add plan foreign keys (these reference the internet_plans table we just created)
-- Run these only after internet_plans is successfully created and populated
-- ALTER TABLE plan_change_requests 
-- ADD CONSTRAINT fk_pcr_current_plan FOREIGN KEY (current_plan_id) REFERENCES internet_plans(id) ON DELETE RESTRICT;

-- ALTER TABLE plan_change_requests 
-- ADD CONSTRAINT fk_pcr_requested_plan FOREIGN KEY (requested_plan_id) REFERENCES internet_plans(id) ON DELETE RESTRICT;

-- Add plan_id column to services table if it doesn't exist
-- First drop existing constraint if it exists
ALTER TABLE services DROP FOREIGN KEY IF EXISTS fk_services_internet_plan;

-- Add columns if they don't exist (MySQL will ignore if they already exist)
ALTER TABLE services 
ADD COLUMN IF NOT EXISTS plan_internet_id BIGINT(20) UNSIGNED NULL AFTER plan_id,
ADD COLUMN IF NOT EXISTS plan_speed_mbps INT DEFAULT 0 AFTER plan_internet_id,
ADD COLUMN IF NOT EXISTS plan_name VARCHAR(100) DEFAULT 'Custom Plan' AFTER plan_speed_mbps;

-- Add the constraint
ALTER TABLE services 
ADD CONSTRAINT fk_services_internet_plan FOREIGN KEY (plan_internet_id) REFERENCES internet_plans(id) ON DELETE SET NULL;

-- Update existing services with plan information (matching by price)
UPDATE services s 
INNER JOIN internet_plans p ON s.price = p.monthly_price 
SET s.plan_internet_id = p.id, 
    s.plan_speed_mbps = p.speed_mbps,
    s.plan_name = p.name
WHERE s.plan_internet_id IS NULL;

-- For services without matching plans, assign based on price ranges
UPDATE services 
SET plan_internet_id = 1, plan_speed_mbps = 5, plan_name = 'Basic 5Mbps'
WHERE price <= 1500 AND plan_internet_id IS NULL;

UPDATE services 
SET plan_internet_id = 2, plan_speed_mbps = 7, plan_name = 'Standard 7Mbps'
WHERE price > 1500 AND price <= 2000 AND plan_internet_id IS NULL;

UPDATE services 
SET plan_internet_id = 3, plan_speed_mbps = 10, plan_name = 'Fast 10Mbps'
WHERE price > 2000 AND price <= 2400 AND plan_internet_id IS NULL;

UPDATE services 
SET plan_internet_id = 4, plan_speed_mbps = 12, plan_name = 'Super 12Mbps'
WHERE price > 2400 AND price <= 2600 AND plan_internet_id IS NULL;

UPDATE services 
SET plan_internet_id = 5, plan_speed_mbps = 15, plan_name = 'Premium 15Mbps'
WHERE price > 2600 AND price <= 3000 AND plan_internet_id IS NULL;

UPDATE services 
SET plan_internet_id = 6, plan_speed_mbps = 20, plan_name = 'Ultra 20Mbps'
WHERE price > 3000 AND plan_internet_id IS NULL;

-- Create indexes for better performance
CREATE INDEX IF NOT EXISTS idx_services_plan_internet_id ON services(plan_internet_id);
CREATE INDEX IF NOT EXISTS idx_services_price ON services(price);