-- ============================================
-- Add admin dashboard cross-reference columns
-- to support_tickets table
-- ============================================
-- These store the corresponding ticket ID and
-- number from the admin PHP dashboard so we can
-- sync replies and status changes.
-- ============================================

ALTER TABLE support_tickets
  ADD COLUMN admin_ticket_id INT DEFAULT NULL COMMENT 'ID in admin dashboard tickets table',
  ADD COLUMN admin_ticket_number VARCHAR(50) DEFAULT NULL COMMENT 'Number like #123 in admin dashboard';
