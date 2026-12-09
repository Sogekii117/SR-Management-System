-- ============================================================
-- SR Prints - optional searchable order name.
-- Run once after 010_phase6_finance_reliability.sql:
--   mysql -u root < database/migrations/011_order_name.sql
--
-- Existing orders stay valid with a NULL name and keep using their
-- generated order number everywhere.
-- ============================================================

USE srprints_db;

ALTER TABLE orders
  ADD COLUMN order_name VARCHAR(150) NULL AFTER order_number;
