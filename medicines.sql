-- ============================================================
-- PharmaTrack | medicines.sql
-- The ONE shared medicine catalogue. The category is stored here, once per medicine.
-- Price and stock per pharmacy are NOT here: they live in pharmacy_medicines.
--
-- Safe to run more than once. It never drops tables and never deletes data.
-- If a legacy medicines table already exists, its name column is renamed and missing catalogue columns are added.
-- Import this file BEFORE pharmacy_medicines.sql.
-- ============================================================

CREATE DATABASE IF NOT EXISTS pharmatrack
  CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE pharmatrack;

CREATE TABLE IF NOT EXISTS medicines (
  medicine_id           INT UNSIGNED  NOT NULL AUTO_INCREMENT,           -- primary key
  medicine_name         VARCHAR(150)  NOT NULL,                          -- e.g. Paracetamol 500 mg
  category              VARCHAR(100)  NOT NULL DEFAULT 'Uncategorized',  -- ONE category, stored only here
  description           TEXT          NULL,
  price                 DECIMAL(10,2) NULL,                              -- optional general/default price (MRP); stores set their own in pharmacy_medicines
  image                 VARCHAR(255)  NULL,                              -- file name or path, e.g. images/paracetamol.jpg
  manufacturer          VARCHAR(150)  NULL,
  dosage_form           VARCHAR(50)   NULL,                              -- tablet, syrup, sachet ...
  strength              VARCHAR(50)   NULL,                              -- e.g. 500 mg
  requires_prescription TINYINT(1)    NOT NULL DEFAULT 0,
  is_active             TINYINT(1)    NOT NULL DEFAULT 1,                -- 0 = hidden from the website, history is kept
  created_at            TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at            TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (medicine_id),
  KEY idx_medicines_name (medicine_name),
  KEY idx_medicines_category (category),
  CONSTRAINT chk_medicines_price CHECK (price IS NULL OR price >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- If medicines already existed, preserve its rows and add the columns needed by the shared catalogue.
-- A legacy name column is renamed above when medicine_name does not exist yet.
-- ------------------------------------------------------------
SET @sql = IF(
  (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'medicines' AND COLUMN_NAME = 'name') > 0
  AND (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'medicines' AND COLUMN_NAME = 'medicine_name') = 0,
  'ALTER TABLE medicines CHANGE COLUMN name medicine_name VARCHAR(150) NOT NULL',
  'SELECT ''medicines.medicine_name already exists'' AS info');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;
SET @sql = IF(
  (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'medicines' AND COLUMN_NAME = 'category') = 0,
  'ALTER TABLE medicines ADD COLUMN category VARCHAR(100) NOT NULL DEFAULT ''Uncategorized''',
  'SELECT ''medicines.category already exists'' AS info');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;
SET @sql = IF(
  (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'medicines' AND COLUMN_NAME = 'manufacturer') = 0,
  'ALTER TABLE medicines ADD COLUMN manufacturer VARCHAR(150) NULL',
  'SELECT ''medicines.manufacturer already exists'' AS info');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;
SET @sql = IF(
  (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'medicines' AND COLUMN_NAME = 'dosage_form') = 0,
  'ALTER TABLE medicines ADD COLUMN dosage_form VARCHAR(50) NULL',
  'SELECT ''medicines.dosage_form already exists'' AS info');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;
SET @sql = IF(
  (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'medicines' AND COLUMN_NAME = 'strength') = 0,
  'ALTER TABLE medicines ADD COLUMN strength VARCHAR(50) NULL',
  'SELECT ''medicines.strength already exists'' AS info');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;
SET @sql = IF(
  (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'medicines' AND COLUMN_NAME = 'requires_prescription') = 0,
  'ALTER TABLE medicines ADD COLUMN requires_prescription TINYINT(1) NOT NULL DEFAULT 0',
  'SELECT ''medicines.requires_prescription already exists'' AS info');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;
SET @sql = IF(
  (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'medicines' AND COLUMN_NAME = 'description') = 0,
  'ALTER TABLE medicines ADD COLUMN description TEXT NULL',
  'SELECT ''medicines.description already exists'' AS info');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;
SET @sql = IF(
  (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'medicines' AND COLUMN_NAME = 'price') = 0,
  'ALTER TABLE medicines ADD COLUMN price DECIMAL(10,2) NULL',
  'SELECT ''medicines.price already exists'' AS info');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;
SET @sql = IF(
  (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'medicines' AND COLUMN_NAME = 'image') = 0,
  'ALTER TABLE medicines ADD COLUMN image VARCHAR(255) NULL',
  'SELECT ''medicines.image already exists'' AS info');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;
SET @sql = IF(
  (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'medicines' AND COLUMN_NAME = 'is_active') = 0,
  'ALTER TABLE medicines ADD COLUMN is_active TINYINT(1) NOT NULL DEFAULT 1',
  'SELECT ''medicines.is_active already exists'' AS info');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;
SET @sql = IF(
  (SELECT COUNT(*) FROM information_schema.STATISTICS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'medicines' AND INDEX_NAME = 'idx_medicines_category') = 0,
  'ALTER TABLE medicines ADD KEY idx_medicines_category (category)',
  'SELECT ''medicines.idx_medicines_category already exists'' AS info');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

-- If an earlier version of this project gave medicines a category_id (linked to a categories table),
-- copy those category names into the new category column. Nothing is deleted.
SET @can_copy = (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'medicines' AND COLUMN_NAME = 'category_id')
              * (SELECT COUNT(*) FROM information_schema.TABLES  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'categories');
SET @sql = IF(@can_copy > 0,
  'UPDATE medicines m JOIN categories c ON c.category_id = m.category_id SET m.category = c.name WHERE m.category = ''Uncategorized''',
  'SELECT ''no category_id/categories table to copy from'' AS info');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

-- Confirm that the expected medicine-name column is available after migration.
SET @sql = IF(
  (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'medicines' AND COLUMN_NAME = 'medicine_name') = 0,
  'SELECT ''NOTICE: medicine_name is missing; check the existing medicines table before using the admin panel.'' AS notice',
  'SELECT ''medicine_name found'' AS info');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

-- ------------------------------------------------------------
-- NOTES
--  * Changing a category is ONE update here. pharmacy_medicines has no category column, so nothing
--    else needs updating. The website, admin panel, store finder and chatbot all JOIN to this column.
--      UPDATE medicines SET category = 'Fever & Pain Relief' WHERE medicine_id = ?;
--  * Spelling matters: 'Pain & Fever' and 'Pain and Fever' would be two categories. In the admin panel
--    use a drop-down (fed by SELECT DISTINCT category FROM medicines) instead of free typing.
--  * Use is_active = 0 to retire a medicine instead of deleting it (old orders still point to it).
--  * Medicines must use the InnoDB engine for foreign keys:  SHOW TABLE STATUS WHERE Name = 'medicines';
--
-- OPTIONAL, use only if automatic legacy migration did not rename the column:
--   ALTER TABLE medicines CHANGE COLUMN name medicine_name VARCHAR(150) NOT NULL;
--   Remove the older category link:      ALTER TABLE medicines DROP FOREIGN KEY fk_medicines_category;
--                                        ALTER TABLE medicines DROP COLUMN category_id;
--                                        DROP TABLE categories;
-- Check:  SHOW CREATE TABLE medicines;
-- ============================================================
