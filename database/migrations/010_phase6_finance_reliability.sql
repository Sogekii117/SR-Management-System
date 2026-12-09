-- ============================================================
-- SR Prints - Phase 6 finance reliability.
-- Run once after 009_phase5_purchasing_suppliers.sql:
--   mysql -u root < database/migrations/010_phase6_finance_reliability.sql
--
-- Adds audit and duplicate-submission fields to the EXISTING money
-- ledger, transfer header and allocation records. No row is deleted
-- or recalculated; all existing records stay in place with NULL values.
-- ============================================================

USE srprints_db;

ALTER TABLE financial_transactions
  ADD COLUMN submission_token VARCHAR(64) NULL AFTER created_by,
  ADD COLUMN voided_by INT UNSIGNED NULL AFTER void_reason,
  ADD COLUMN voided_at DATETIME NULL AFTER voided_by,
  ADD UNIQUE KEY uq_tx_submission_token (submission_token),
  ADD KEY fk_tx_voided_by (voided_by),
  ADD CONSTRAINT fk_tx_voided_by FOREIGN KEY (voided_by) REFERENCES users(id) ON DELETE SET NULL;

ALTER TABLE account_transfers
  ADD COLUMN submission_token VARCHAR(64) NULL AFTER transfer_group_id,
  ADD UNIQUE KEY uq_transfer_submission_token (submission_token);

ALTER TABLE allocation_records
  ADD COLUMN submission_token VARCHAR(64) NULL AFTER reverses_id,
  ADD UNIQUE KEY uq_alloc_submission_token (submission_token);
