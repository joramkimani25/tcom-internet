-- ============================================
-- KRA Sidecar Schema (audit-grade, payment-first)
-- ============================================
-- Mirrors the core business entities of the main system while keeping
-- a cleaner, audit-safe KRA subsystem.

CREATE DATABASE IF NOT EXISTS tcom_kra CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE tcom_kra;

CREATE TABLE IF NOT EXISTS kra_customers (
  id BIGINT AUTO_INCREMENT PRIMARY KEY,
  main_customer_id BIGINT NULL,
  customer_code VARCHAR(64) NOT NULL,
  full_name VARCHAR(255) NOT NULL,
  phone_number VARCHAR(32) NOT NULL,
  email VARCHAR(255) NULL,
  status ENUM('active', 'inactive', 'archived') NOT NULL DEFAULT 'active',
  source_payload JSON NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uk_kra_customers_code (customer_code),
  UNIQUE KEY uk_kra_customers_phone_code (phone_number, customer_code),
  KEY idx_kra_customers_main_customer (main_customer_id),
  KEY idx_kra_customers_status (status)
);

CREATE TABLE IF NOT EXISTS kra_service_accounts (
  id BIGINT AUTO_INCREMENT PRIMARY KEY,
  kra_customer_id BIGINT NOT NULL,
  main_service_id BIGINT NULL,
  service_code VARCHAR(64) NOT NULL,
  service_name VARCHAR(255) NOT NULL,
  billing_type_label VARCHAR(64) NULL,
  billing_cycle_label VARCHAR(64) NULL,
  current_price DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  service_status ENUM('active', 'expired', 'disabled', 'unknown') NOT NULL DEFAULT 'unknown',
  bill_to DATE NULL,
  source_payload JSON NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uk_kra_service_accounts_code (service_code),
  KEY idx_kra_service_accounts_customer (kra_customer_id),
  KEY idx_kra_service_accounts_main_service (main_service_id),
  KEY idx_kra_service_accounts_status_billto (service_status, bill_to),
  CONSTRAINT fk_kra_service_accounts_customer FOREIGN KEY (kra_customer_id) REFERENCES kra_customers(id)
);

CREATE TABLE IF NOT EXISTS kra_staff_users (
  id BIGINT AUTO_INCREMENT PRIMARY KEY,
  main_user_id BIGINT NULL,
  full_name VARCHAR(255) NOT NULL,
  email VARCHAR(255) NOT NULL,
  role_code VARCHAR(64) NOT NULL,
  status ENUM('active', 'disabled') NOT NULL DEFAULT 'active',
  last_login_at TIMESTAMP NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uk_kra_staff_users_email (email),
  KEY idx_kra_staff_users_role_status (role_code, status)
);

CREATE TABLE IF NOT EXISTS kra_invoice_sequences (
  id BIGINT AUTO_INCREMENT PRIMARY KEY,
  sequence_key VARCHAR(64) NOT NULL,
  last_number BIGINT NOT NULL DEFAULT 0,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uk_kra_invoice_sequences_key (sequence_key)
);

CREATE TABLE IF NOT EXISTS kra_invoices (
  id BIGINT AUTO_INCREMENT PRIMARY KEY,
  kra_customer_id BIGINT NOT NULL,
  kra_service_account_id BIGINT NULL,
  main_payment_id BIGINT NULL,
  invoice_number VARCHAR(64) NOT NULL,
  invoice_date DATETIME NOT NULL,
  invoice_month CHAR(7) NOT NULL,
  currency_code CHAR(3) NOT NULL DEFAULT 'KES',
  subtotal_amount DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  tax_amount DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  total_amount DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  invoice_status ENUM('issued', 'cancelled', 'credited', 'fully_paid', 'partially_paid') NOT NULL DEFAULT 'issued',
  issued_after_payment TINYINT(1) NOT NULL DEFAULT 1,
  issued_by_staff_id BIGINT NULL,
  source_reference VARCHAR(128) NULL,
  metadata JSON NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uk_kra_invoices_number (invoice_number),
  KEY idx_kra_invoices_customer_month (kra_customer_id, invoice_month),
  KEY idx_kra_invoices_main_payment (main_payment_id),
  KEY idx_kra_invoices_status_date (invoice_status, invoice_date),
  CONSTRAINT fk_kra_invoices_customer FOREIGN KEY (kra_customer_id) REFERENCES kra_customers(id),
  CONSTRAINT fk_kra_invoices_service FOREIGN KEY (kra_service_account_id) REFERENCES kra_service_accounts(id),
  CONSTRAINT fk_kra_invoices_staff FOREIGN KEY (issued_by_staff_id) REFERENCES kra_staff_users(id)
);

CREATE TABLE IF NOT EXISTS kra_invoice_lines (
  id BIGINT AUTO_INCREMENT PRIMARY KEY,
  kra_invoice_id BIGINT NOT NULL,
  line_number INT NOT NULL,
  item_code VARCHAR(64) NULL,
  description VARCHAR(255) NOT NULL,
  quantity DECIMAL(12,2) NOT NULL DEFAULT 1.00,
  unit_price DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  line_amount DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  tax_amount DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uk_kra_invoice_lines_position (kra_invoice_id, line_number),
  CONSTRAINT fk_kra_invoice_lines_invoice FOREIGN KEY (kra_invoice_id) REFERENCES kra_invoices(id)
);

CREATE TABLE IF NOT EXISTS kra_payment_receipts (
  id BIGINT AUTO_INCREMENT PRIMARY KEY,
  kra_customer_id BIGINT NOT NULL,
  main_payment_id BIGINT NULL,
  main_invoice_id BIGINT NULL,
  mpesa_receipt_number VARCHAR(64) NULL,
  payer_phone_number VARCHAR(32) NOT NULL,
  receipt_date DATETIME NOT NULL,
  receipt_month CHAR(7) NOT NULL,
  amount DECIMAL(12,2) NOT NULL,
  payment_channel VARCHAR(32) NOT NULL DEFAULT 'mpesa',
  payment_status ENUM('confirmed', 'pending', 'reversed', 'failed') NOT NULL DEFAULT 'confirmed',
  source_payload JSON NULL,
  source_payload_hash CHAR(64) NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uk_kra_payment_receipts_main_payment (main_payment_id),
  UNIQUE KEY uk_kra_payment_receipts_mpesa_receipt (mpesa_receipt_number),
  KEY idx_kra_payment_receipts_customer_month (kra_customer_id, receipt_month),
  KEY idx_kra_payment_receipts_date (receipt_date),
  KEY idx_kra_payment_receipts_hash (source_payload_hash),
  CONSTRAINT fk_kra_payment_receipts_customer FOREIGN KEY (kra_customer_id) REFERENCES kra_customers(id)
);

CREATE TABLE IF NOT EXISTS kra_payment_allocations (
  id BIGINT AUTO_INCREMENT PRIMARY KEY,
  kra_payment_receipt_id BIGINT NOT NULL,
  kra_invoice_id BIGINT NOT NULL,
  allocated_amount DECIMAL(12,2) NOT NULL,
  allocation_status ENUM('allocated', 'reversed') NOT NULL DEFAULT 'allocated',
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_kra_payment_allocations_invoice (kra_invoice_id),
  CONSTRAINT fk_kra_payment_allocations_receipt FOREIGN KEY (kra_payment_receipt_id) REFERENCES kra_payment_receipts(id),
  CONSTRAINT fk_kra_payment_allocations_invoice FOREIGN KEY (kra_invoice_id) REFERENCES kra_invoices(id)
);

CREATE TABLE IF NOT EXISTS kra_credit_notes (
  id BIGINT AUTO_INCREMENT PRIMARY KEY,
  kra_invoice_id BIGINT NOT NULL,
  note_number VARCHAR(64) NOT NULL,
  reason_code VARCHAR(64) NOT NULL,
  reason_text VARCHAR(255) NOT NULL,
  note_amount DECIMAL(12,2) NOT NULL,
  created_by_staff_id BIGINT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uk_kra_credit_notes_number (note_number),
  KEY idx_kra_credit_notes_invoice (kra_invoice_id),
  CONSTRAINT fk_kra_credit_notes_invoice FOREIGN KEY (kra_invoice_id) REFERENCES kra_invoices(id),
  CONSTRAINT fk_kra_credit_notes_staff FOREIGN KEY (created_by_staff_id) REFERENCES kra_staff_users(id)
);

CREATE TABLE IF NOT EXISTS kra_debit_notes (
  id BIGINT AUTO_INCREMENT PRIMARY KEY,
  kra_invoice_id BIGINT NOT NULL,
  note_number VARCHAR(64) NOT NULL,
  reason_code VARCHAR(64) NOT NULL,
  reason_text VARCHAR(255) NOT NULL,
  note_amount DECIMAL(12,2) NOT NULL,
  created_by_staff_id BIGINT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uk_kra_debit_notes_number (note_number),
  KEY idx_kra_debit_notes_invoice (kra_invoice_id),
  CONSTRAINT fk_kra_debit_notes_invoice FOREIGN KEY (kra_invoice_id) REFERENCES kra_invoices(id),
  CONSTRAINT fk_kra_debit_notes_staff FOREIGN KEY (created_by_staff_id) REFERENCES kra_staff_users(id)
);

CREATE TABLE IF NOT EXISTS kra_financial_events (
  id BIGINT AUTO_INCREMENT PRIMARY KEY,
  entity_type VARCHAR(64) NOT NULL,
  entity_id BIGINT NOT NULL,
  event_type VARCHAR(64) NOT NULL,
  event_payload JSON NOT NULL,
  actor_staff_id BIGINT NULL,
  source_system VARCHAR(32) NOT NULL DEFAULT 'kRA_sidecar',
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_kra_financial_events_entity (entity_type, entity_id),
  KEY idx_kra_financial_events_type_date (event_type, created_at),
  CONSTRAINT fk_kra_financial_events_staff FOREIGN KEY (actor_staff_id) REFERENCES kra_staff_users(id)
);

CREATE TABLE IF NOT EXISTS kra_entity_versions (
  id BIGINT AUTO_INCREMENT PRIMARY KEY,
  entity_type VARCHAR(64) NOT NULL,
  entity_id BIGINT NOT NULL,
  version_number INT NOT NULL,
  snapshot_payload JSON NOT NULL,
  changed_by_staff_id BIGINT NULL,
  changed_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uk_kra_entity_versions_seq (entity_type, entity_id, version_number),
  KEY idx_kra_entity_versions_changed_at (changed_at),
  CONSTRAINT fk_kra_entity_versions_staff FOREIGN KEY (changed_by_staff_id) REFERENCES kra_staff_users(id)
);

CREATE TABLE IF NOT EXISTS kra_sync_outbox (
  id BIGINT AUTO_INCREMENT PRIMARY KEY,
  event_key VARCHAR(128) NOT NULL,
  event_type VARCHAR(64) NOT NULL,
  aggregate_type VARCHAR(64) NOT NULL,
  aggregate_id BIGINT NOT NULL,
  payload JSON NOT NULL,
  sync_status ENUM('pending', 'processing', 'synced', 'failed') NOT NULL DEFAULT 'pending',
  attempt_count INT NOT NULL DEFAULT 0,
  next_attempt_at TIMESTAMP NULL,
  last_error TEXT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uk_kra_sync_outbox_event_key (event_key),
  KEY idx_kra_sync_outbox_status_attempt (sync_status, next_attempt_at)
);

CREATE TABLE IF NOT EXISTS kra_sync_dead_letter (
  id BIGINT AUTO_INCREMENT PRIMARY KEY,
  outbox_event_key VARCHAR(128) NOT NULL,
  event_type VARCHAR(64) NOT NULL,
  payload JSON NOT NULL,
  failure_reason TEXT NOT NULL,
  failed_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  replayed_at TIMESTAMP NULL,
  KEY idx_kra_sync_dead_letter_failed_at (failed_at),
  UNIQUE KEY uk_kra_sync_dead_letter_event (outbox_event_key)
);

CREATE TABLE IF NOT EXISTS kra_reconciliation_runs (
  id BIGINT AUTO_INCREMENT PRIMARY KEY,
  run_type ENUM('nightly', 'manual') NOT NULL,
  run_status ENUM('running', 'completed', 'failed') NOT NULL DEFAULT 'running',
  source_window_start DATETIME NULL,
  source_window_end DATETIME NULL,
  matched_count INT NOT NULL DEFAULT 0,
  mismatch_count INT NOT NULL DEFAULT 0,
  notes TEXT NULL,
  started_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  finished_at TIMESTAMP NULL,
  KEY idx_kra_reconciliation_runs_status (run_status, started_at)
);

CREATE TABLE IF NOT EXISTS kra_reconciliation_items (
  id BIGINT AUTO_INCREMENT PRIMARY KEY,
  kra_reconciliation_run_id BIGINT NOT NULL,
  entity_type VARCHAR(64) NOT NULL,
  source_entity_id BIGINT NULL,
  sidecar_entity_id BIGINT NULL,
  issue_type VARCHAR(64) NOT NULL,
  issue_payload JSON NULL,
  resolution_status ENUM('open', 'resolved', 'ignored') NOT NULL DEFAULT 'open',
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  resolved_at TIMESTAMP NULL,
  KEY idx_kra_reconciliation_items_issue (issue_type, resolution_status),
  CONSTRAINT fk_kra_reconciliation_items_run FOREIGN KEY (kra_reconciliation_run_id) REFERENCES kra_reconciliation_runs(id)
);

INSERT INTO kra_invoice_sequences (sequence_key, last_number)
VALUES ('KRA_INVOICE', 0)
ON DUPLICATE KEY UPDATE last_number = last_number;