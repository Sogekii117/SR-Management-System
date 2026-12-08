-- ============================================================
-- SR Prints - Money allocation engine.
-- Run once after 003_supplier_online_links.sql:
--   mysql -u root < database/migrations/004_allocation_engine.sql
--
-- Extends the EXISTING allocation_categories / allocation_records tables.
-- Existing allocation records are preserved and treated as manual
-- allocations (direction 'in', record_type 'manual', status 'applied').
-- ============================================================

USE srprints_db;

CREATE TABLE allocation_rules (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  allocation_category_id INT UNSIGNED NOT NULL,
  method ENUM('percentage','fixed','target') NOT NULL,
  value_amount DECIMAL(14,2) NOT NULL DEFAULT 0.00,
  target_balance DECIMAL(14,2) NULL,
  max_allocation DECIMAL(14,2) NULL,
  priority INT UNSIGNED NOT NULL DEFAULT 100,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  notes VARCHAR(255) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY idx_rules_category (allocation_category_id),
  KEY idx_rules_priority (priority),
  CONSTRAINT fk_rules_category FOREIGN KEY (allocation_category_id) REFERENCES allocation_categories(id) ON DELETE CASCADE
) ENGINE=InnoDB;

ALTER TABLE allocation_records
  ADD COLUMN financial_transaction_id INT UNSIGNED NULL AFTER source_account_id,
  ADD COLUMN allocation_rule_id INT UNSIGNED NULL AFTER financial_transaction_id,
  ADD COLUMN reverses_id INT UNSIGNED NULL AFTER allocation_rule_id,
  ADD COLUMN direction ENUM('in','out') NOT NULL DEFAULT 'in' AFTER amount,
  ADD COLUMN record_type ENUM('auto','manual','spend','reassignment','reversal') NOT NULL DEFAULT 'manual' AFTER direction,
  ADD COLUMN status ENUM('applied','partial','skipped','reversed') NOT NULL DEFAULT 'applied' AFTER record_type,
  ADD KEY idx_alloc_tx (financial_transaction_id),
  ADD KEY idx_alloc_rule (allocation_rule_id),
  ADD CONSTRAINT fk_alloc_tx FOREIGN KEY (financial_transaction_id) REFERENCES financial_transactions(id) ON DELETE SET NULL,
  ADD CONSTRAINT fk_alloc_rule FOREIGN KEY (allocation_rule_id) REFERENCES allocation_rules(id) ON DELETE SET NULL,
  ADD CONSTRAINT fk_alloc_reverses FOREIGN KEY (reverses_id) REFERENCES allocation_records(id) ON DELETE SET NULL;

-- Allocation base settings (owners can change these in the Allocation screen).
INSERT IGNORE INTO settings (setting_key, setting_value) VALUES
  ('allocation_reserve_percent', '0'),
  ('allocation_reserve_amount', '0');
