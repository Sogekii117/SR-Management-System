-- ============================================================
-- SR Prints - Online shop links for suppliers.
-- Run once after 002_material_unit_conversions.sql:
--   mysql -u root < database/migrations/003_supplier_online_links.sql
-- ============================================================

USE srprints_db;

ALTER TABLE suppliers
  ADD COLUMN shopee_url VARCHAR(255) NULL AFTER address,
  ADD COLUMN tiktok_url VARCHAR(255) NULL AFTER shopee_url,
  ADD COLUMN website_url VARCHAR(255) NULL AFTER tiktok_url;
