-- ============================================================
-- SR Prints - Make unit conversions material-specific.
-- Run once after 001_product_catalog_bom.sql:
--   mysql -u root < database/migrations/002_material_unit_conversions.sql
--
-- Existing global conversions are preserved but DEACTIVATED and left
-- unassigned. They must be reassigned to a material in
-- Settings -> Unit conversions before they are used again.
-- ============================================================

USE srprints_db;

ALTER TABLE unit_conversions
  ADD COLUMN material_id INT UNSIGNED NULL AFTER id,
  ADD COLUMN is_active TINYINT(1) NOT NULL DEFAULT 1 AFTER factor,
  ADD COLUMN updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  ADD KEY idx_conversion_material (material_id),
  ADD CONSTRAINT fk_conversion_material FOREIGN KEY (material_id) REFERENCES materials(id) ON DELETE CASCADE;

-- The old unique index backs the from_unit_id foreign key, so give the FK
-- its own index before dropping the old unique key.
ALTER TABLE unit_conversions ADD KEY idx_conversion_from (from_unit_id);
ALTER TABLE unit_conversions DROP INDEX uq_conversion;
ALTER TABLE unit_conversions ADD UNIQUE KEY uq_conversion_material (material_id, from_unit_id, to_unit_id);

-- Do not guess which material old global conversions belong to.
UPDATE unit_conversions SET is_active = 0 WHERE material_id IS NULL;

-- Purchase order items remember which unit they were ordered in.
ALTER TABLE purchase_order_items
  ADD COLUMN unit_id INT UNSIGNED NULL AFTER material_id,
  ADD CONSTRAINT fk_poi_unit FOREIGN KEY (unit_id) REFERENCES units(id) ON DELETE SET NULL;

UPDATE purchase_order_items poi
  JOIN materials m ON m.id = poi.material_id
  SET poi.unit_id = m.unit_id
  WHERE poi.unit_id IS NULL;

-- Receipt lines keep both the entered quantity/unit and the stock-unit quantity.
ALTER TABLE purchase_receipt_items
  ADD COLUMN unit_id INT UNSIGNED NULL AFTER material_id,
  ADD COLUMN input_quantity DECIMAL(12,3) NULL AFTER quantity,
  ADD CONSTRAINT fk_receipt_items_unit FOREIGN KEY (unit_id) REFERENCES units(id) ON DELETE SET NULL;
