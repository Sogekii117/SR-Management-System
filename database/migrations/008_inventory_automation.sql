-- ============================================================
-- SR Prints - Phase 4 inventory and material automation.
-- Run once after 007_production_management.sql:
--   mysql -u root < database/migrations/008_inventory_automation.sql
--
-- Extends the EXISTING ledger, reservation, issue and receipt tables.
-- No duplicate stock balance or issue system is created.
-- ============================================================

USE srprints_db;

-- Duplicate-submission protection for material issues and purchase receipts.
ALTER TABLE production_material_issues
  ADD COLUMN submission_token VARCHAR(64) NULL AFTER created_by,
  ADD UNIQUE KEY uq_issue_token (submission_token);

ALTER TABLE purchase_receipts
  ADD COLUMN submission_token VARCHAR(64) NULL AFTER created_by,
  ADD UNIQUE KEY uq_receipt_token (submission_token);

-- Reservation audit timestamp (status history stays in the row's status/notes).
ALTER TABLE stock_reservations
  ADD COLUMN updated_at DATETIME NULL DEFAULT NULL AFTER created_at;

-- Optional link from a correcting movement back to the movement it reverses.
ALTER TABLE material_stock_movements
  ADD COLUMN reversal_of_id BIGINT UNSIGNED NULL AFTER reference_id,
  ADD KEY idx_movements_reversal (reversal_of_id),
  ADD CONSTRAINT fk_movements_reversal FOREIGN KEY (reversal_of_id)
      REFERENCES material_stock_movements(id) ON DELETE SET NULL;

-- Append-only reconciliation history (corrections reverse, never overwrite).
CREATE TABLE production_material_reconciliations (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  production_job_id INT UNSIGNED NOT NULL,
  requirement_id INT UNSIGNED NOT NULL,
  issued_quantity DECIMAL(14,3) NOT NULL,
  consumed_quantity DECIMAL(14,3) NOT NULL DEFAULT 0.000,
  returned_quantity DECIMAL(14,3) NOT NULL DEFAULT 0.000,
  wastage_quantity DECIMAL(14,3) NOT NULL DEFAULT 0.000,
  notes VARCHAR(255) NULL,
  return_movement_id BIGINT UNSIGNED NULL,
  status ENUM('applied','reversed') NOT NULL DEFAULT 'applied',
  reversed_at DATETIME NULL,
  reversed_by INT UNSIGNED NULL,
  reverse_movement_id BIGINT UNSIGNED NULL,
  created_by INT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_recon_job (production_job_id),
  KEY idx_recon_req (requirement_id),
  KEY fk_recon_return_mv (return_movement_id),
  KEY fk_recon_reverse_mv (reverse_movement_id),
  KEY fk_recon_user (created_by),
  KEY fk_recon_reversed_by (reversed_by),
  CONSTRAINT fk_recon_job FOREIGN KEY (production_job_id) REFERENCES production_jobs(id) ON DELETE CASCADE,
  CONSTRAINT fk_recon_req FOREIGN KEY (requirement_id) REFERENCES order_item_material_requirements(id) ON DELETE CASCADE,
  CONSTRAINT fk_recon_return_mv FOREIGN KEY (return_movement_id) REFERENCES material_stock_movements(id) ON DELETE SET NULL,
  CONSTRAINT fk_recon_reverse_mv FOREIGN KEY (reverse_movement_id) REFERENCES material_stock_movements(id) ON DELETE SET NULL,
  CONSTRAINT fk_recon_user FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL,
  CONSTRAINT fk_recon_reversed_by FOREIGN KEY (reversed_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;
