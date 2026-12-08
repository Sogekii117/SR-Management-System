-- ============================================================
-- SR Prints - Phase 1 order and customer workflow.
-- Run once after 004_allocation_engine.sql:
--   mysql -u root < database/migrations/005_order_workflow.sql
--
-- 1. Order item custom specifications can be long, so item notes
--    become TEXT (they are the per-item specification / instruction field).
-- 2. Payments get an optional reference number, a one-time submission
--    token (duplicate-submit protection) and audit fields for void/refund.
-- 3. Order status no longer duplicates production status:
--    existing 'in_production' orders become 'confirmed' and the value
--    is removed from the enum. Production status stays in production_jobs.
-- 4. A due-date index supports due-date filtering/sorting.
-- ============================================================

USE srprints_db;

ALTER TABLE order_items
  MODIFY notes TEXT NULL;

ALTER TABLE payments
  ADD COLUMN reference_number VARCHAR(100) NULL AFTER method,
  ADD COLUMN submission_token VARCHAR(64) NULL AFTER reference_number,
  ADD COLUMN void_reason VARCHAR(255) NULL AFTER is_void,
  ADD COLUMN voided_at DATETIME NULL AFTER void_reason,
  ADD COLUMN voided_by INT UNSIGNED NULL AFTER voided_at,
  ADD UNIQUE KEY uq_payments_token (submission_token),
  ADD CONSTRAINT fk_payments_voided_by FOREIGN KEY (voided_by) REFERENCES users(id) ON DELETE SET NULL;

ALTER TABLE orders
  ADD KEY idx_orders_due (due_date);

UPDATE orders SET status = 'confirmed' WHERE status = 'in_production';
ALTER TABLE orders
  MODIFY status ENUM('pending','confirmed','completed','cancelled') NOT NULL DEFAULT 'pending';
