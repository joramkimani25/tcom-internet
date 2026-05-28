-- ============================================
-- TCOM App — Add ISP-specific ticket categories
-- Run on tcom_app database (78.159.111.191)
-- ============================================

-- Expand the category ENUM to include ISP-specific types
ALTER TABLE support_tickets
  MODIFY COLUMN category ENUM(
    'connectivity', 'billing', 'account', 'technical', 'general',
    'no_internet', 'slow_speeds', 'wifi_help', 'password_change',
    'router_issue', 'installation'
  ) DEFAULT 'general';

-- Verify the change
DESCRIBE support_tickets;
