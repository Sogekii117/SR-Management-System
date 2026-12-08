-- ============================================================
-- SR Prints - Phase 2 product catalog, variants, pricing and costs.
-- Run once after 005_order_workflow.sql:
--   mysql -u root < database/migrations/006_product_pricing.sql
--
-- Extends the EXISTING product/variant/recipe tables. No duplicate
-- catalog, material or recipe system is created.
-- ============================================================

USE srprints_db;

ALTER TABLE products
  ADD COLUMN product_code VARCHAR(50) NULL AFTER name,
  ADD COLUMN price_mode ENUM('manual','markup_fixed','markup_percent') NOT NULL DEFAULT 'manual' AFTER base_price,
  ADD COLUMN markup_value DECIMAL(12,2) NOT NULL DEFAULT 0.00 AFTER price_mode,
  ADD COLUMN pricing_rate DECIMAL(12,4) NULL AFTER markup_value,
  ADD COLUMN pricing_units DECIMAL(12,3) NULL AFTER pricing_rate,
  ADD KEY idx_products_code (product_code);

ALTER TABLE product_variants
  ADD COLUMN sku VARCHAR(60) NULL AFTER name,
  ADD COLUMN width DECIMAL(10,3) NULL AFTER dimensions,
  ADD COLUMN height DECIMAL(10,3) NULL AFTER width,
  ADD COLUMN pricing_rate DECIMAL(12,4) NULL AFTER selling_price,
  ADD COLUMN pricing_units DECIMAL(12,3) NULL AFTER pricing_rate,
  ADD KEY idx_variants_sku (sku);

-- Optional production cost components (labor, electricity, packaging, overhead...).
CREATE TABLE product_cost_items (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  product_id INT UNSIGNED NOT NULL,
  product_variant_id INT UNSIGNED NULL,
  name VARCHAR(100) NOT NULL,
  cost_type ENUM('fixed','percent_material') NOT NULL DEFAULT 'fixed',
  amount DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  notes VARCHAR(255) NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  KEY idx_cost_items_product (product_id),
  KEY idx_cost_items_variant (product_variant_id),
  CONSTRAINT fk_cost_items_product FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE,
  CONSTRAINT fk_cost_items_variant FOREIGN KEY (product_variant_id) REFERENCES product_variants(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- Historical pricing snapshots on order items.
ALTER TABLE order_items
  ADD COLUMN estimated_unit_cost DECIMAL(12,2) NULL AFTER final_unit_price,
  ADD COLUMN price_adjustment_reason VARCHAR(255) NULL AFTER line_total;
