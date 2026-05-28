#!/bin/bash
mysql -u tcom -p'Tcom@2026!' tcom_app << 'EOF'

-- Tokens earned from full payments
CREATE TABLE IF NOT EXISTS loyalty_tokens (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  customer_id BIGINT UNSIGNED NOT NULL,
  service_id BIGINT UNSIGNED NOT NULL,
  payment_id BIGINT UNSIGNED DEFAULT NULL COMMENT 'Remote payments.id',
  invoice_id BIGINT UNSIGNED DEFAULT NULL COMMENT 'Remote invoices.id',
  payment_amount DECIMAL(10,2) NOT NULL,
  plan_price DECIMAL(10,2) NOT NULL,
  tokens_earned INT NOT NULL DEFAULT 1,
  reason VARCHAR(255) DEFAULT 'Full monthly payment',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_customer (customer_id),
  UNIQUE KEY uk_payment (payment_id) COMMENT 'Prevent double-awarding same payment'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Token redemptions (extends billing date)
CREATE TABLE IF NOT EXISTS token_redemptions (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  customer_id BIGINT UNSIGNED NOT NULL,
  service_id BIGINT UNSIGNED NOT NULL,
  tokens_used INT NOT NULL,
  old_bill_to DATETIME NOT NULL,
  new_bill_to DATETIME NOT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_customer (customer_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

EOF
echo "Loyalty tables created successfully"
