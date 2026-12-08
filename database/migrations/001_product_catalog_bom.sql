-- ============================================================
-- SR Prints - Product catalog, variants, recipes (BOM),
-- unit conversion, material requirements, reservations and issues.
-- Run once after database/install.sql:
--   mysql -u root < database/migrations/001_product_catalog_bom.sql
-- ============================================================

USE srprints_db;

ALTER TABLE products
  ADD COLUMN image_path VARCHAR(255) NULL AFTER description;

-- ---------- Variants ----------
CREATE TABLE product_variants (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  product_id INT UNSIGNED NOT NULL,
  name VARCHAR(120) NOT NULL,
  dimensions VARCHAR(120) NULL,
  unit_id INT UNSIGNED NULL,
  selling_price DECIMAL(12,2) NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY idx_variants_product (product_id),
  KEY idx_variants_active (is_active),
  CONSTRAINT fk_variants_product FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE,
  CONSTRAINT fk_variants_unit FOREIGN KEY (unit_id) REFERENCES units(id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- ---------- Unit conversion (1 from_unit = factor to_unit) ----------
CREATE TABLE unit_conversions (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  from_unit_id INT UNSIGNED NOT NULL,
  to_unit_id INT UNSIGNED NOT NULL,
  factor DECIMAL(18,6) NOT NULL,
  notes VARCHAR(255) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_conversion (from_unit_id, to_unit_id),
  CONSTRAINT fk_conversion_from FOREIGN KEY (from_unit_id) REFERENCES units(id) ON DELETE CASCADE,
  CONSTRAINT fk_conversion_to FOREIGN KEY (to_unit_id) REFERENCES units(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ---------- Recipes (one active recipe per product OR variant) ----------
CREATE TABLE product_recipes (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  product_id INT UNSIGNED NOT NULL,
  product_variant_id INT UNSIGNED NULL,
  name VARCHAR(120) NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  notes VARCHAR(255) NULL,
  variant_scope INT UNSIGNED AS (COALESCE(product_variant_id, 0)) STORED,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_recipe_scope (product_id, variant_scope),
  KEY idx_recipes_variant (product_variant_id),
  CONSTRAINT fk_recipes_product FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE,
  CONSTRAINT fk_recipes_variant FOREIGN KEY (product_variant_id) REFERENCES product_variants(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE product_recipe_items (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  recipe_id INT UNSIGNED NOT NULL,
  material_id INT UNSIGNED NOT NULL,
  quantity_per_unit DECIMAL(14,4) NOT NULL,
  unit_id INT UNSIGNED NOT NULL,
  wastage_percent DECIMAL(6,3) NOT NULL DEFAULT 0.000,
  notes VARCHAR(255) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_recipe_items_recipe (recipe_id),
  KEY idx_recipe_items_material (material_id),
  CONSTRAINT fk_recipe_items_recipe FOREIGN KEY (recipe_id) REFERENCES product_recipes(id) ON DELETE CASCADE,
  CONSTRAINT fk_recipe_items_material FOREIGN KEY (material_id) REFERENCES materials(id) ON DELETE RESTRICT,
  CONSTRAINT fk_recipe_items_unit FOREIGN KEY (unit_id) REFERENCES units(id) ON DELETE RESTRICT
) ENGINE=InnoDB;

-- ---------- Order item extension ----------
ALTER TABLE order_items
  ADD COLUMN product_variant_id INT UNSIGNED NULL AFTER product_id,
  ADD COLUMN variant_name VARCHAR(120) NULL AFTER product_name,
  ADD COLUMN recipe_id INT UNSIGNED NULL AFTER variant_name,
  ADD CONSTRAINT fk_order_items_variant FOREIGN KEY (product_variant_id) REFERENCES product_variants(id) ON DELETE SET NULL,
  ADD CONSTRAINT fk_order_items_recipe FOREIGN KEY (recipe_id) REFERENCES product_recipes(id) ON DELETE SET NULL;

-- ---------- Requirement snapshot per order item ----------
CREATE TABLE order_item_material_requirements (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  order_item_id INT UNSIGNED NOT NULL,
  material_id INT UNSIGNED NOT NULL,
  material_name VARCHAR(150) NOT NULL,
  recipe_item_id INT UNSIGNED NULL,
  recipe_quantity DECIMAL(14,4) NOT NULL DEFAULT 0,
  recipe_unit_id INT UNSIGNED NULL,
  stock_unit_id INT UNSIGNED NULL,
  conversion_factor DECIMAL(18,6) NULL,
  conversion_missing TINYINT(1) NOT NULL DEFAULT 0,
  required_quantity DECIMAL(14,3) NOT NULL DEFAULT 0,
  wastage_quantity DECIMAL(14,3) NOT NULL DEFAULT 0,
  unit_cost DECIMAL(12,2) NOT NULL DEFAULT 0,
  reserved_quantity DECIMAL(14,3) NOT NULL DEFAULT 0,
  issued_quantity DECIMAL(14,3) NOT NULL DEFAULT 0,
  actual_quantity DECIMAL(14,3) NOT NULL DEFAULT 0,
  wastage_actual DECIMAL(14,3) NOT NULL DEFAULT 0,
  is_reconciled TINYINT(1) NOT NULL DEFAULT 0,
  notes VARCHAR(255) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_req_order_item (order_item_id),
  KEY idx_req_material (material_id),
  CONSTRAINT fk_req_order_item FOREIGN KEY (order_item_id) REFERENCES order_items(id) ON DELETE CASCADE,
  CONSTRAINT fk_req_material FOREIGN KEY (material_id) REFERENCES materials(id) ON DELETE RESTRICT,
  CONSTRAINT fk_req_recipe_item FOREIGN KEY (recipe_item_id) REFERENCES product_recipe_items(id) ON DELETE SET NULL,
  CONSTRAINT fk_req_recipe_unit FOREIGN KEY (recipe_unit_id) REFERENCES units(id) ON DELETE SET NULL,
  CONSTRAINT fk_req_stock_unit FOREIGN KEY (stock_unit_id) REFERENCES units(id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- ---------- Reservation extension (reuses existing table) ----------
ALTER TABLE stock_reservations
  ADD COLUMN order_id INT UNSIGNED NULL AFTER production_job_id,
  ADD COLUMN order_item_id INT UNSIGNED NULL AFTER order_id,
  ADD COLUMN requirement_id INT UNSIGNED NULL AFTER order_item_id,
  ADD COLUMN created_by INT UNSIGNED NULL AFTER notes,
  ADD CONSTRAINT fk_res_order FOREIGN KEY (order_id) REFERENCES orders(id) ON DELETE CASCADE,
  ADD CONSTRAINT fk_res_order_item FOREIGN KEY (order_item_id) REFERENCES order_items(id) ON DELETE CASCADE,
  ADD CONSTRAINT fk_res_requirement FOREIGN KEY (requirement_id) REFERENCES order_item_material_requirements(id) ON DELETE CASCADE,
  ADD CONSTRAINT fk_res_user FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL;

-- ---------- Production material issue ----------
CREATE TABLE production_material_issues (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  production_job_id INT UNSIGNED NOT NULL,
  order_item_id INT UNSIGNED NOT NULL,
  issued_date DATE NOT NULL,
  notes VARCHAR(255) NULL,
  created_by INT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_issues_job (production_job_id),
  KEY idx_issues_item (order_item_id),
  CONSTRAINT fk_issues_job FOREIGN KEY (production_job_id) REFERENCES production_jobs(id) ON DELETE CASCADE,
  CONSTRAINT fk_issues_item FOREIGN KEY (order_item_id) REFERENCES order_items(id) ON DELETE CASCADE,
  CONSTRAINT fk_issues_user FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE production_material_issue_items (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  issue_id INT UNSIGNED NOT NULL,
  requirement_id INT UNSIGNED NULL,
  material_id INT UNSIGNED NOT NULL,
  required_quantity DECIMAL(14,3) NOT NULL DEFAULT 0,
  issued_quantity DECIMAL(14,3) NOT NULL DEFAULT 0,
  wastage_quantity DECIMAL(14,3) NOT NULL DEFAULT 0,
  unit_cost DECIMAL(12,2) NOT NULL DEFAULT 0,
  stock_movement_id BIGINT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  KEY idx_issue_items_issue (issue_id),
  KEY idx_issue_items_material (material_id),
  CONSTRAINT fk_issue_items_issue FOREIGN KEY (issue_id) REFERENCES production_material_issues(id) ON DELETE CASCADE,
  CONSTRAINT fk_issue_items_requirement FOREIGN KEY (requirement_id) REFERENCES order_item_material_requirements(id) ON DELETE SET NULL,
  CONSTRAINT fk_issue_items_material FOREIGN KEY (material_id) REFERENCES materials(id) ON DELETE RESTRICT,
  CONSTRAINT fk_issue_items_movement FOREIGN KEY (stock_movement_id) REFERENCES material_stock_movements(id) ON DELETE SET NULL
) ENGINE=InnoDB;
