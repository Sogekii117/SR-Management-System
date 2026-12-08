-- ============================================================
-- SR Prints Management System - Phase 0 database install
-- MySQL / MariaDB, InnoDB, utf8mb4
-- Usage:  mysql -u root < database/install.sql
-- ============================================================

CREATE DATABASE IF NOT EXISTS srprints_db
  CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE srprints_db;

SET FOREIGN_KEY_CHECKS = 0;

DROP TABLE IF EXISTS activity_logs;
DROP TABLE IF EXISTS settings;
DROP TABLE IF EXISTS users;

DROP TABLE IF EXISTS allocation_records;
DROP TABLE IF EXISTS allocation_categories;
DROP TABLE IF EXISTS financial_transactions;
DROP TABLE IF EXISTS account_transfers;
DROP TABLE IF EXISTS financial_accounts;

DROP TABLE IF EXISTS debt_payments;
DROP TABLE IF EXISTS debts;

DROP TABLE IF EXISTS profit_distributions;
DROP TABLE IF EXISTS owner_withdrawals;
DROP TABLE IF EXISTS capital_contributions;
DROP TABLE IF EXISTS ownership_shares;
DROP TABLE IF EXISTS owners;

DROP TABLE IF EXISTS purchase_receipt_items;
DROP TABLE IF EXISTS purchase_receipts;
DROP TABLE IF EXISTS purchase_order_items;
DROP TABLE IF EXISTS purchase_orders;
DROP TABLE IF EXISTS suppliers;

DROP TABLE IF EXISTS stock_reservations;
DROP TABLE IF EXISTS material_stock_movements;
DROP TABLE IF EXISTS materials;
DROP TABLE IF EXISTS material_categories;
DROP TABLE IF EXISTS units;

DROP TABLE IF EXISTS production_jobs;
DROP TABLE IF EXISTS payments;
DROP TABLE IF EXISTS order_items;
DROP TABLE IF EXISTS orders;
DROP TABLE IF EXISTS sales_channels;
DROP TABLE IF EXISTS products;
DROP TABLE IF EXISTS product_categories;
DROP TABLE IF EXISTS customers;

SET FOREIGN_KEY_CHECKS = 1;

-- ---------- Users / auth ----------
CREATE TABLE users (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(120) NOT NULL,
  username VARCHAR(60) NOT NULL,
  email VARCHAR(190) NULL,
  password_hash VARCHAR(255) NOT NULL,
  role ENUM('owner','admin','staff') NOT NULL DEFAULT 'owner',
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  last_login_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_users_username (username),
  UNIQUE KEY uq_users_email (email)
) ENGINE=InnoDB;

CREATE TABLE activity_logs (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NULL,
  action VARCHAR(60) NOT NULL,
  entity_type VARCHAR(60) NULL,
  entity_id BIGINT UNSIGNED NULL,
  details TEXT NULL,
  ip_address VARCHAR(45) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_logs_user (user_id),
  KEY idx_logs_entity (entity_type, entity_id),
  KEY idx_logs_created (created_at),
  CONSTRAINT fk_logs_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE settings (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  setting_key VARCHAR(100) NOT NULL,
  setting_value TEXT NULL,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_settings_key (setting_key)
) ENGINE=InnoDB;

-- ---------- Customers ----------
CREATE TABLE customers (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(150) NOT NULL,
  contact_number VARCHAR(40) NULL,
  email VARCHAR(190) NULL,
  address VARCHAR(255) NULL,
  notes TEXT NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY idx_customers_name (name)
) ENGINE=InnoDB;

-- ---------- Products ----------
CREATE TABLE product_categories (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(100) NOT NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_product_category_name (name)
) ENGINE=InnoDB;

CREATE TABLE products (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  category_id INT UNSIGNED NULL,
  name VARCHAR(150) NOT NULL,
  description TEXT NULL,
  pricing_method ENUM('fixed','per_piece','per_sheet','dimension','custom') NOT NULL DEFAULT 'fixed',
  base_price DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY idx_products_category (category_id),
  KEY idx_products_active (is_active),
  CONSTRAINT fk_products_category FOREIGN KEY (category_id) REFERENCES product_categories(id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- ---------- Orders ----------
CREATE TABLE sales_channels (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(100) NOT NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  UNIQUE KEY uq_sales_channel_name (name)
) ENGINE=InnoDB;

CREATE TABLE orders (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  order_number VARCHAR(30) NOT NULL,
  customer_id INT UNSIGNED NULL,
  sales_channel_id INT UNSIGNED NULL,
  order_date DATE NOT NULL,
  due_date DATE NULL,
  status ENUM('pending','confirmed','in_production','completed','cancelled') NOT NULL DEFAULT 'pending',
  notes TEXT NULL,
  subtotal DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  discount DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  total_amount DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  amount_paid DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  created_by INT UNSIGNED NULL,
  cancelled_at DATETIME NULL,
  cancel_reason VARCHAR(255) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_orders_number (order_number),
  KEY idx_orders_customer (customer_id),
  KEY idx_orders_status (status),
  KEY idx_orders_date (order_date),
  CONSTRAINT fk_orders_customer FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE SET NULL,
  CONSTRAINT fk_orders_channel FOREIGN KEY (sales_channel_id) REFERENCES sales_channels(id) ON DELETE SET NULL,
  CONSTRAINT fk_orders_user FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE order_items (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  order_id INT UNSIGNED NOT NULL,
  product_id INT UNSIGNED NULL,
  product_name VARCHAR(150) NOT NULL,          -- historical snapshot
  pricing_method VARCHAR(30) NOT NULL DEFAULT 'fixed', -- snapshot
  quantity DECIMAL(12,3) NOT NULL DEFAULT 1.000,
  calculated_unit_price DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  final_unit_price DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  line_discount DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  line_total DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  notes VARCHAR(255) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_items_order (order_id),
  KEY idx_items_product (product_id),
  CONSTRAINT fk_items_order FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE,
  CONSTRAINT fk_items_product FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- Customer payments against an order
CREATE TABLE payments (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  order_id INT UNSIGNED NOT NULL,
  amount DECIMAL(12,2) NOT NULL,
  method VARCHAR(40) NOT NULL DEFAULT 'cash',
  account_id INT UNSIGNED NULL,
  financial_transaction_id INT UNSIGNED NULL,
  paid_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  notes VARCHAR(255) NULL,
  created_by INT UNSIGNED NULL,
  is_void TINYINT(1) NOT NULL DEFAULT 0,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_payments_order (order_id),
  CONSTRAINT fk_payments_order FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE,
  CONSTRAINT fk_payments_user FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- ---------- Production ----------
CREATE TABLE production_jobs (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  job_reference VARCHAR(30) NOT NULL,
  order_item_id INT UNSIGNED NOT NULL,
  product_id INT UNSIGNED NULL,
  quantity DECIMAL(12,3) NOT NULL DEFAULT 1.000,
  status ENUM('not_started','in_progress','completed','on_hold') NOT NULL DEFAULT 'not_started',
  start_date DATE NULL,
  completion_date DATE NULL,
  notes TEXT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_production_reference (job_reference),
  KEY idx_production_item (order_item_id),
  KEY idx_production_status (status),
  CONSTRAINT fk_production_item FOREIGN KEY (order_item_id) REFERENCES order_items(id) ON DELETE CASCADE,
  CONSTRAINT fk_production_product FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- ---------- Materials / inventory ----------
CREATE TABLE units (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(50) NOT NULL,
  abbreviation VARCHAR(10) NOT NULL,
  UNIQUE KEY uq_units_name (name)
) ENGINE=InnoDB;

CREATE TABLE material_categories (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(100) NOT NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  UNIQUE KEY uq_material_category_name (name)
) ENGINE=InnoDB;

CREATE TABLE materials (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  category_id INT UNSIGNED NULL,
  unit_id INT UNSIGNED NULL,
  name VARCHAR(150) NOT NULL,
  min_stock DECIMAL(12,3) NOT NULL DEFAULT 0.000,
  cost_per_unit DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY idx_materials_category (category_id),
  CONSTRAINT fk_materials_category FOREIGN KEY (category_id) REFERENCES material_categories(id) ON DELETE SET NULL,
  CONSTRAINT fk_materials_unit FOREIGN KEY (unit_id) REFERENCES units(id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- Stock is derived from movements (never edited directly as the source of truth)
CREATE TABLE material_stock_movements (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  material_id INT UNSIGNED NOT NULL,
  movement_type ENUM('initial','purchase_receipt','production_consumption','adjustment','return','damage') NOT NULL,
  direction ENUM('in','out') NOT NULL,
  quantity DECIMAL(12,3) NOT NULL,
  unit_cost DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  reference_type VARCHAR(40) NULL,
  reference_id BIGINT UNSIGNED NULL,
  notes VARCHAR(255) NULL,
  created_by INT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_movements_material (material_id),
  KEY idx_movements_ref (reference_type, reference_id),
  KEY idx_movements_created (created_at),
  CONSTRAINT fk_movements_material FOREIGN KEY (material_id) REFERENCES materials(id) ON DELETE RESTRICT,
  CONSTRAINT fk_movements_user FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE stock_reservations (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  material_id INT UNSIGNED NOT NULL,
  production_job_id INT UNSIGNED NULL,
  quantity DECIMAL(12,3) NOT NULL,
  status ENUM('reserved','consumed','released') NOT NULL DEFAULT 'reserved',
  notes VARCHAR(255) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_reservations_material (material_id),
  CONSTRAINT fk_reservations_material FOREIGN KEY (material_id) REFERENCES materials(id) ON DELETE CASCADE,
  CONSTRAINT fk_reservations_job FOREIGN KEY (production_job_id) REFERENCES production_jobs(id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- ---------- Purchasing ----------
CREATE TABLE suppliers (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(150) NOT NULL,
  contact_person VARCHAR(120) NULL,
  phone VARCHAR(40) NULL,
  email VARCHAR(190) NULL,
  address VARCHAR(255) NULL,
  notes TEXT NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE purchase_orders (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  po_number VARCHAR(30) NOT NULL,
  supplier_id INT UNSIGNED NULL,
  order_date DATE NOT NULL,
  expected_date DATE NULL,
  status ENUM('draft','ordered','partial','received','cancelled') NOT NULL DEFAULT 'draft',
  total_amount DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  notes TEXT NULL,
  created_by INT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_po_number (po_number),
  KEY idx_po_supplier (supplier_id),
  KEY idx_po_status (status),
  CONSTRAINT fk_po_supplier FOREIGN KEY (supplier_id) REFERENCES suppliers(id) ON DELETE SET NULL,
  CONSTRAINT fk_po_user FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE purchase_order_items (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  purchase_order_id INT UNSIGNED NOT NULL,
  material_id INT UNSIGNED NOT NULL,
  quantity_ordered DECIMAL(12,3) NOT NULL,
  quantity_received DECIMAL(12,3) NOT NULL DEFAULT 0.000,
  unit_cost DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  line_total DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  KEY idx_poi_po (purchase_order_id),
  CONSTRAINT fk_poi_po FOREIGN KEY (purchase_order_id) REFERENCES purchase_orders(id) ON DELETE CASCADE,
  CONSTRAINT fk_poi_material FOREIGN KEY (material_id) REFERENCES materials(id) ON DELETE RESTRICT
) ENGINE=InnoDB;

CREATE TABLE purchase_receipts (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  purchase_order_id INT UNSIGNED NOT NULL,
  supplier_id INT UNSIGNED NULL,
  received_date DATE NOT NULL,
  notes VARCHAR(255) NULL,
  created_by INT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_receipts_po (purchase_order_id),
  CONSTRAINT fk_receipts_po FOREIGN KEY (purchase_order_id) REFERENCES purchase_orders(id) ON DELETE CASCADE,
  CONSTRAINT fk_receipts_supplier FOREIGN KEY (supplier_id) REFERENCES suppliers(id) ON DELETE SET NULL,
  CONSTRAINT fk_receipts_user FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE purchase_receipt_items (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  purchase_receipt_id INT UNSIGNED NOT NULL,
  purchase_order_item_id INT UNSIGNED NOT NULL,
  material_id INT UNSIGNED NOT NULL,
  quantity DECIMAL(12,3) NOT NULL,
  unit_cost DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  stock_movement_id BIGINT UNSIGNED NULL,
  KEY idx_receipt_items_receipt (purchase_receipt_id),
  CONSTRAINT fk_receipt_items_receipt FOREIGN KEY (purchase_receipt_id) REFERENCES purchase_receipts(id) ON DELETE CASCADE,
  CONSTRAINT fk_receipt_items_poi FOREIGN KEY (purchase_order_item_id) REFERENCES purchase_order_items(id) ON DELETE CASCADE,
  CONSTRAINT fk_receipt_items_material FOREIGN KEY (material_id) REFERENCES materials(id) ON DELETE RESTRICT,
  CONSTRAINT fk_receipt_items_movement FOREIGN KEY (stock_movement_id) REFERENCES material_stock_movements(id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- ---------- Finance ----------
CREATE TABLE financial_accounts (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(100) NOT NULL,
  type ENUM('cash','gcash','maya','bank','other') NOT NULL DEFAULT 'cash',
  opening_balance DECIMAL(14,2) NOT NULL DEFAULT 0.00,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_account_name (name)
) ENGINE=InnoDB;

-- Every money movement lives here. Transfers are two rows sharing transfer_group_id.
CREATE TABLE financial_transactions (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  account_id INT UNSIGNED NOT NULL,
  transaction_type ENUM(
    'income','expense','customer_payment','supplier_payment','debt_payment',
    'owner_contribution','owner_withdrawal','profit_distribution',
    'transfer_in','transfer_out','adjustment'
  ) NOT NULL,
  amount DECIMAL(14,2) NOT NULL,
  reference_type VARCHAR(40) NULL,
  reference_id BIGINT UNSIGNED NULL,
  transfer_group_id VARCHAR(40) NULL,
  description VARCHAR(255) NULL,
  transaction_date DATE NOT NULL,
  created_by INT UNSIGNED NULL,
  is_void TINYINT(1) NOT NULL DEFAULT 0,
  void_reason VARCHAR(255) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_tx_account (account_id),
  KEY idx_tx_type (transaction_type),
  KEY idx_tx_ref (reference_type, reference_id),
  KEY idx_tx_date (transaction_date),
  KEY idx_tx_transfer (transfer_group_id),
  CONSTRAINT fk_tx_account FOREIGN KEY (account_id) REFERENCES financial_accounts(id) ON DELETE RESTRICT,
  CONSTRAINT fk_tx_user FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- Optional explicit transfer header (transactions remain the ledger)
CREATE TABLE account_transfers (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  transfer_group_id VARCHAR(40) NOT NULL,
  from_account_id INT UNSIGNED NOT NULL,
  to_account_id INT UNSIGNED NOT NULL,
  amount DECIMAL(14,2) NOT NULL,
  transfer_date DATE NOT NULL,
  notes VARCHAR(255) NULL,
  created_by INT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_transfer_group (transfer_group_id),
  CONSTRAINT fk_transfer_from FOREIGN KEY (from_account_id) REFERENCES financial_accounts(id) ON DELETE RESTRICT,
  CONSTRAINT fk_transfer_to FOREIGN KEY (to_account_id) REFERENCES financial_accounts(id) ON DELETE RESTRICT
) ENGINE=InnoDB;

-- ---------- Money allocation (internal designation only) ----------
CREATE TABLE allocation_categories (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(100) NOT NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  UNIQUE KEY uq_allocation_category (name)
) ENGINE=InnoDB;

CREATE TABLE allocation_records (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  allocation_category_id INT UNSIGNED NOT NULL,
  amount DECIMAL(14,2) NOT NULL,
  source_account_id INT UNSIGNED NULL,   -- informational only; does NOT change balance
  allocation_date DATE NOT NULL,
  notes VARCHAR(255) NULL,
  created_by INT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_alloc_category (allocation_category_id),
  CONSTRAINT fk_alloc_category FOREIGN KEY (allocation_category_id) REFERENCES allocation_categories(id) ON DELETE RESTRICT,
  CONSTRAINT fk_alloc_account FOREIGN KEY (source_account_id) REFERENCES financial_accounts(id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- ---------- Debts ----------
CREATE TABLE debts (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  creditor_name VARCHAR(150) NOT NULL,
  original_amount DECIMAL(14,2) NOT NULL,
  outstanding_balance DECIMAL(14,2) NOT NULL,
  debt_date DATE NOT NULL,
  due_date DATE NULL,
  status ENUM('active','paid','overdue','cancelled') NOT NULL DEFAULT 'active',
  purchase_order_id INT UNSIGNED NULL,
  notes TEXT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY idx_debts_status (status),
  CONSTRAINT fk_debts_po FOREIGN KEY (purchase_order_id) REFERENCES purchase_orders(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE debt_payments (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  debt_id INT UNSIGNED NOT NULL,
  amount DECIMAL(14,2) NOT NULL,
  account_id INT UNSIGNED NULL,
  financial_transaction_id INT UNSIGNED NULL,
  paid_at DATE NOT NULL,
  notes VARCHAR(255) NULL,
  created_by INT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_debt_payments_debt (debt_id),
  CONSTRAINT fk_debt_payments_debt FOREIGN KEY (debt_id) REFERENCES debts(id) ON DELETE CASCADE,
  CONSTRAINT fk_debt_payments_account FOREIGN KEY (account_id) REFERENCES financial_accounts(id) ON DELETE SET NULL,
  CONSTRAINT fk_debt_payments_tx FOREIGN KEY (financial_transaction_id) REFERENCES financial_transactions(id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- ---------- Ownership ----------
CREATE TABLE owners (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id INT UNSIGNED NULL,
  name VARCHAR(150) NOT NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_owner_user (user_id),
  CONSTRAINT fk_owners_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE ownership_shares (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  owner_id INT UNSIGNED NOT NULL,
  share_percent DECIMAL(6,3) NOT NULL,
  effective_date DATE NOT NULL,
  notes VARCHAR(255) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_shares_owner (owner_id),
  CONSTRAINT fk_shares_owner FOREIGN KEY (owner_id) REFERENCES owners(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE capital_contributions (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  owner_id INT UNSIGNED NOT NULL,
  amount DECIMAL(14,2) NOT NULL,
  contribution_date DATE NOT NULL,
  account_id INT UNSIGNED NULL,
  financial_transaction_id INT UNSIGNED NULL,
  notes VARCHAR(255) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_contrib_owner (owner_id),
  CONSTRAINT fk_contrib_owner FOREIGN KEY (owner_id) REFERENCES owners(id) ON DELETE CASCADE,
  CONSTRAINT fk_contrib_account FOREIGN KEY (account_id) REFERENCES financial_accounts(id) ON DELETE SET NULL,
  CONSTRAINT fk_contrib_tx FOREIGN KEY (financial_transaction_id) REFERENCES financial_transactions(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE owner_withdrawals (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  owner_id INT UNSIGNED NOT NULL,
  amount DECIMAL(14,2) NOT NULL,
  withdrawal_date DATE NOT NULL,
  account_id INT UNSIGNED NULL,
  financial_transaction_id INT UNSIGNED NULL,
  notes VARCHAR(255) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_withdraw_owner (owner_id),
  CONSTRAINT fk_withdraw_owner FOREIGN KEY (owner_id) REFERENCES owners(id) ON DELETE CASCADE,
  CONSTRAINT fk_withdraw_account FOREIGN KEY (account_id) REFERENCES financial_accounts(id) ON DELETE SET NULL,
  CONSTRAINT fk_withdraw_tx FOREIGN KEY (financial_transaction_id) REFERENCES financial_transactions(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE profit_distributions (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  owner_id INT UNSIGNED NOT NULL,
  amount DECIMAL(14,2) NOT NULL,
  period_label VARCHAR(60) NULL,
  distribution_date DATE NOT NULL,
  account_id INT UNSIGNED NULL,
  financial_transaction_id INT UNSIGNED NULL,
  notes VARCHAR(255) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_dist_owner (owner_id),
  CONSTRAINT fk_dist_owner FOREIGN KEY (owner_id) REFERENCES owners(id) ON DELETE CASCADE,
  CONSTRAINT fk_dist_account FOREIGN KEY (account_id) REFERENCES financial_accounts(id) ON DELETE SET NULL,
  CONSTRAINT fk_dist_tx FOREIGN KEY (financial_transaction_id) REFERENCES financial_transactions(id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- ============================================================
-- Seed reference data
-- ============================================================
INSERT INTO settings (setting_key, setting_value) VALUES
  ('business_name','SR Prints'),
  ('business_address',''),
  ('business_phone',''),
  ('business_email',''),
  ('currency_symbol','₱'),
  ('installed_at', NOW());

INSERT INTO sales_channels (name) VALUES
  ('Facebook/Messenger'), ('Walk-in'), ('Other');

INSERT INTO product_categories (name) VALUES
  ('Printing'), ('Photocopy'), ('Lamination'), ('Tarpaulin'), ('Other');

INSERT INTO material_categories (name) VALUES
  ('Paper'), ('Ink'), ('Vinyl'), ('Laminate'), ('Other');

INSERT INTO units (name, abbreviation) VALUES
  ('Piece','pc'), ('Sheet','sht'), ('Roll','roll'), ('Milliliter','ml'),
  ('Kilogram','kg'), ('Pack','pk'), ('Square Meter','sqm'), ('Liter','L');

INSERT INTO financial_accounts (name, type, opening_balance) VALUES
  ('Cash on Hand','cash',0.00),
  ('GCash','gcash',0.00),
  ('Maya','maya',0.00),
  ('Bank Account','bank',0.00);

INSERT INTO allocation_categories (name) VALUES
  ('Inventory'), ('Operating Expenses'), ('Debt Payments'),
  ('Savings'), ('Emergency Fund'), ('Owner Funds');

-- No users/owners are seeded. Create them through the Setup screen
-- (srprints/index.php?r=auth/setup) so no credentials live in source code.
