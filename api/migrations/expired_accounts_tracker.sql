-- ============================================
// Comprehensive Daily Billing Tracker Tables
// ============================================
// Tracks ALL customer accounts based on bill_to dates
// Status: active, expired, expiring_soon
// Takes daily snapshots of all accounts for historical tracking

CREATE TABLE IF NOT EXISTS billing_change_tracker (
  id INT AUTO_INCREMENT PRIMARY KEY,
  customer_id INT NOT NULL,
  service_id INT NOT NULL,
  previous_bill_to DATE NULL,           -- Previous billing date
  current_bill_to DATE NOT NULL,        -- Current billing date
  change_type ENUM('new', 'extended', 'reduced', 'status_change', 'unchanged') DEFAULT 'unchanged',
  days_extended INT DEFAULT 0,          -- How many days billing was extended
  detected_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  change_date DATE DEFAULT (CURRENT_DATE),

  -- Indexes for performance
  INDEX idx_customer_service (customer_id, service_id),
  INDEX idx_change_date (change_date),
  INDEX idx_change_type (change_type),
  INDEX idx_detected_at (detected_at)
);

-- Table to store daily snapshots of ALL accounts (not just expired)
CREATE TABLE IF NOT EXISTS expired_accounts_snapshot (
  id INT AUTO_INCREMENT PRIMARY KEY,
  snapshot_date DATE NOT NULL,
  customer_id INT NOT NULL,
  service_id INT NOT NULL,
  bill_to DATE NOT NULL,
  days_overdue INT DEFAULT 0,           -- Negative for overdue, positive for days until expiry
  price DECIMAL(10,2),
  plan_name VARCHAR(255),
  account_status ENUM('active', 'expired', 'expiring_soon', 'disabled') DEFAULT 'active',
  recorded_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,

  -- Indexes
  INDEX idx_snapshot_date (snapshot_date),
  INDEX idx_customer_service (customer_id, service_id),
  INDEX idx_account_status (account_status),
  UNIQUE KEY unique_snapshot_customer_service (snapshot_date, customer_id, service_id)
);