#!/bin/bash
mysql -u tcom -p'Tcom@2026!' tcom_app << 'EOF'
CREATE TABLE IF NOT EXISTS plan_change_requests (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  customer_id BIGINT UNSIGNED NOT NULL,
  service_id BIGINT UNSIGNED NOT NULL,
  current_plan_id BIGINT UNSIGNED NOT NULL,
  new_plan_id BIGINT UNSIGNED NOT NULL,
  current_price DECIMAL(10,2) NOT NULL,
  new_price DECIMAL(10,2) NOT NULL,
  prorate_amount DECIMAL(10,2) NOT NULL DEFAULT 0,
  days_remaining INT NOT NULL DEFAULT 0,
  change_type ENUM('upgrade','downgrade') NOT NULL,
  status ENUM('pending_payment','paid','processing','completed','failed','cancelled') NOT NULL DEFAULT 'pending_payment',
  checkout_request_id VARCHAR(255) DEFAULT NULL,
  merchant_request_id VARCHAR(255) DEFAULT NULL,
  mpesa_receipt VARCHAR(255) DEFAULT NULL,
  mpesa_phone VARCHAR(20) DEFAULT NULL,
  credit_amount DECIMAL(10,2) DEFAULT 0 COMMENT 'Credit given for downgrade',
  notes TEXT DEFAULT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  completed_at TIMESTAMP NULL,
  INDEX idx_customer (customer_id),
  INDEX idx_checkout (checkout_request_id),
  INDEX idx_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
EOF
echo "Table created successfully"
