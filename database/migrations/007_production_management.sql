-- ============================================================
-- SR Prints - Phase 3 production management.
-- Run once after 006_product_pricing.sql:
--   mysql -u root < database/migrations/007_production_management.sql
--
-- Extends the EXISTING production_jobs table. No duplicate job or
-- status system is created.
-- ============================================================

USE srprints_db;

ALTER TABLE production_jobs
  ADD COLUMN expected_date DATE NULL AFTER completion_date,
  ADD COLUMN assigned_to INT UNSIGNED NULL AFTER expected_date,
  ADD CONSTRAINT fk_production_assigned FOREIGN KEY (assigned_to) REFERENCES users(id) ON DELETE SET NULL;

-- One production job per order item. Fails loudly if an old database still
-- has duplicates; resolve them manually rather than deleting history.
ALTER TABLE production_jobs
  DROP INDEX idx_production_item,
  ADD UNIQUE KEY uq_production_item (order_item_id);

-- Backfill expected completion from the order due date where available.
UPDATE production_jobs pj
JOIN order_items oi ON oi.id = pj.order_item_id
JOIN orders o ON o.id = oi.order_id
SET pj.expected_date = o.due_date
WHERE pj.expected_date IS NULL AND pj.status <> 'completed' AND o.due_date IS NOT NULL;

-- Append-only production notes (never overwrite earlier notes).
CREATE TABLE production_job_notes (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  production_job_id INT UNSIGNED NOT NULL,
  note TEXT NOT NULL,
  created_by INT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_job_notes_job (production_job_id),
  CONSTRAINT fk_job_notes_job FOREIGN KEY (production_job_id) REFERENCES production_jobs(id) ON DELETE CASCADE,
  CONSTRAINT fk_job_notes_user FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;
