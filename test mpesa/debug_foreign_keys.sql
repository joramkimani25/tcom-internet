-- Step-by-step Foreign Key Setup for Plan Change Requests
-- Run these commands one by one to identify which specific constraint is failing

-- Step 1: Verify the internet_plans table exists and has data
SELECT COUNT(*) as plan_count FROM internet_plans;
SELECT id, name FROM internet_plans ORDER BY id;

-- Step 2: Verify the plan_change_requests table exists  
SHOW CREATE TABLE plan_change_requests;

-- Step 3: Check if there's any existing data in plan_change_requests
SELECT COUNT(*) as request_count FROM plan_change_requests;

-- Step 4: Clear any existing data (optional, only if you want a fresh start)
-- TRUNCATE TABLE plan_change_requests;

-- Step 5: Try adding foreign keys one by one
-- Uncomment and run each one individually:

-- Foreign key for current_plan_id -> internet_plans.id
ALTER TABLE plan_change_requests 
ADD CONSTRAINT fk_pcr_current_plan FOREIGN KEY (current_plan_id) REFERENCES internet_plans(id) ON DELETE RESTRICT;

-- Foreign key for requested_plan_id -> internet_plans.id  
ALTER TABLE plan_change_requests 
ADD CONSTRAINT fk_pcr_requested_plan FOREIGN KEY (requested_plan_id) REFERENCES internet_plans(id) ON DELETE RESTRICT;

-- Foreign key for customer_id -> customers.id (only if customers table exists)
ALTER TABLE plan_change_requests 
ADD CONSTRAINT fk_pcr_customer FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE CASCADE;

-- Foreign key for service_id -> services.id (only if services table exists)
ALTER TABLE plan_change_requests 
ADD CONSTRAINT fk_pcr_service FOREIGN KEY (service_id) REFERENCES services(id) ON DELETE CASCADE;

-- Step 6: Verify constraints were created successfully
SELECT 
    CONSTRAINT_NAME, 
    TABLE_NAME, 
    COLUMN_NAME, 
    REFERENCED_TABLE_NAME, 
    REFERENCED_COLUMN_NAME 
FROM INFORMATION_SCHEMA.KEY_COLUMN_USAGE 
WHERE TABLE_SCHEMA = DATABASE() 
AND TABLE_NAME = 'plan_change_requests' 
AND REFERENCED_TABLE_NAME IS NOT NULL;