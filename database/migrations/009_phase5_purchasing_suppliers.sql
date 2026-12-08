-- ============================================================
-- SR Prints - Phase 5: purchasing, suppliers and supplier payments.
-- Run once after 008_inventory_automation.sql:
--   mysql -u root < database/migrations/009_phase5_purchasing_suppliers.sql
--
-- Extends the EXISTING purchasing, receiving, inventory and money tables.
-- No purchase order, receipt, stock ledger or accounting system is duplicated.
-- Existing purchase orders, receipts, stock movements and financial
-- transactions are preserved untouched.
-- ============================================================

USE srprints_db;

-- ----------------------------------------------------------------
-- Purchase order header: charges, discount and workflow timestamps.
-- total_amount stays the final payable total. subtotal is the sum of
-- the line totals and is recalculated by the application.
-- ----------------------------------------------------------------
ALTER TABLE purchase_orders
  ADD COLUMN subtotal DECIMAL(12,2) NOT NULL DEFAULT 0.00 AFTER total_amount,
  ADD COLUMN shipping_cost DECIMAL(12,2) NOT NULL DEFAULT 0.00 AFTER subtotal,
  ADD COLUMN discount_amount DECIMAL(12,2) NOT NULL DEFAULT 0.00 AFTER shipping_cost,
  ADD COLUMN placed_at DATETIME NULL AFTER notes,
  ADD COLUMN cancelled_at DATETIME NULL AFTER placed_at,
  ADD COLUMN cancelled_reason VARCHAR(255) NULL AFTER cancelled_at,
  ADD KEY idx_po_expected (expected_date);

-- Existing totals were line totals only; keep them as the subtotal.
UPDATE purchase_orders SET subtotal = total_amount;

-- ----------------------------------------------------------------
-- Purchase order items: immutable snapshots so later material renames,
-- unit changes or conversion changes never rewrite purchase history.
-- Legacy rows keep NULL and are resolved at read time; they are never
-- guessed in SQL.
-- ----------------------------------------------------------------
ALTER TABLE purchase_order_items
  ADD COLUMN material_name_snapshot VARCHAR(150) NULL AFTER material_id,
  ADD COLUMN unit_factor DECIMAL(18,6) NULL AFTER unit_id,
  ADD COLUMN stock_quantity DECIMAL(18,3) NULL AFTER quantity_ordered,
  ADD COLUMN stock_unit_cost DECIMAL(18,6) NULL AFTER unit_cost;

UPDATE purchase_order_items poi
  JOIN materials m ON m.id = poi.material_id
  SET poi.material_name_snapshot = m.name
  WHERE poi.material_name_snapshot IS NULL;

-- ----------------------------------------------------------------
-- Supplier <-> material relationships. A material may have many
-- suppliers and a supplier may provide many materials.
-- ----------------------------------------------------------------
CREATE TABLE supplier_materials (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  supplier_id INT UNSIGNED NOT NULL,
  material_id INT UNSIGNED NOT NULL,
  supplier_material_name VARCHAR(150) NULL,
  last_price DECIMAL(12,4) NULL,
  purchase_unit_id INT UNSIGNED NULL,
  notes VARCHAR(255) NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_supplier_material (supplier_id, material_id),
  KEY idx_sm_material (material_id),
  KEY fk_sm_unit (purchase_unit_id),
  CONSTRAINT fk_sm_supplier FOREIGN KEY (supplier_id) REFERENCES suppliers(id) ON DELETE CASCADE,
  CONSTRAINT fk_sm_material FOREIGN KEY (material_id) REFERENCES materials(id) ON DELETE CASCADE,
  CONSTRAINT fk_sm_unit FOREIGN KEY (purchase_unit_id) REFERENCES units(id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- ----------------------------------------------------------------
-- Supplier payments. Each payment creates exactly ONE financial
-- transaction (type supplier_payment). Receiving never creates money.
-- Payments are voided, never deleted, so history is preserved.
-- ----------------------------------------------------------------
CREATE TABLE supplier_payments (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  supplier_id INT UNSIGNED NOT NULL,
  purchase_order_id INT UNSIGNED NULL,
  account_id INT UNSIGNED NOT NULL,
  amount DECIMAL(14,2) NOT NULL,
  payment_date DATE NOT NULL,
  payment_method VARCHAR(40) NULL,
  reference VARCHAR(100) NULL,
  notes VARCHAR(255) NULL,
  financial_transaction_id INT UNSIGNED NULL,
  submission_token VARCHAR(64) NULL,
  is_void TINYINT(1) NOT NULL DEFAULT 0,
  void_reason VARCHAR(255) NULL,
  voided_at DATETIME NULL,
  voided_by INT UNSIGNED NULL,
  created_by INT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_supplier_payment_token (submission_token),
  KEY idx_sp_supplier (supplier_id),
  KEY idx_sp_po (purchase_order_id),
  KEY idx_sp_account (account_id),
  KEY fk_sp_tx (financial_transaction_id),
  KEY fk_sp_user (created_by),
  KEY fk_sp_voided_by (voided_by),
  CONSTRAINT fk_sp_supplier FOREIGN KEY (supplier_id) REFERENCES suppliers(id) ON DELETE RESTRICT,
  CONSTRAINT fk_sp_po FOREIGN KEY (purchase_order_id) REFERENCES purchase_orders(id) ON DELETE SET NULL,
  CONSTRAINT fk_sp_account FOREIGN KEY (account_id) REFERENCES financial_accounts(id) ON DELETE RESTRICT,
  CONSTRAINT fk_sp_tx FOREIGN KEY (financial_transaction_id) REFERENCES financial_transactions(id) ON DELETE SET NULL,
  CONSTRAINT fk_sp_user FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL,
  CONSTRAINT fk_sp_voided_by FOREIGN KEY (voided_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;
