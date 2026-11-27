-- ============================================================
-- PharmaTrack | pharmacy_medicines.sql
-- Links pharmacies to medicines. Holds each store's OWN price, quantity and availability.
-- There is deliberately NO category column here: the category lives only in medicines.
--
-- Import order: medicines.sql, then pharmacies.sql, then this file.
-- Safe to run more than once. It never drops tables and never deletes data.
-- ============================================================

USE pharmatrack;

-- Read the primary key of the existing medicines table so the foreign key always matches it.
SET @med_pk = (
  SELECT k.COLUMN_NAME FROM information_schema.KEY_COLUMN_USAGE k
  WHERE k.TABLE_SCHEMA = DATABASE() AND k.TABLE_NAME = 'medicines' AND k.CONSTRAINT_NAME = 'PRIMARY'
  ORDER BY k.ORDINAL_POSITION LIMIT 1
);
SET @med_type = (
  SELECT c.COLUMN_TYPE FROM information_schema.COLUMNS c
  WHERE c.TABLE_SCHEMA = DATABASE() AND c.TABLE_NAME = 'medicines' AND c.COLUMN_NAME = @med_pk
);
SET @has_pharmacies = (SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'pharmacies');

SET @ddl = IF(
  @med_pk IS NULL,
  'SELECT ''STOP: import medicines.sql first (table medicines or its primary key was not found)'' AS problem',
  IF(@has_pharmacies = 0,
    'SELECT ''STOP: import the pharmacies table first (05_pharmacies.sql)'' AS problem',
    CONCAT(
    'CREATE TABLE IF NOT EXISTS pharmacy_medicines ( ',
    'id INT UNSIGNED NOT NULL AUTO_INCREMENT, ',
    'pharmacy_id INT UNSIGNED NOT NULL, ',
    'medicine_id ', @med_type, ' NOT NULL, ',
    'price DECIMAL(10,2) NOT NULL DEFAULT 0.00, ',
    'quantity INT UNSIGNED NOT NULL DEFAULT 0, ',
    'stock_status ENUM(''in_stock'',''low_stock'',''out_of_stock'') NOT NULL DEFAULT ''out_of_stock'', ',
    'last_updated TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP, ',
    'PRIMARY KEY (id), ',
    'UNIQUE KEY uq_pharmacy_medicine (pharmacy_id, medicine_id), ',
    'KEY idx_pm_medicine_status (medicine_id, stock_status), ',
    'CONSTRAINT chk_pm_price CHECK (price >= 0), ',
    'CONSTRAINT chk_pm_status_matches_qty CHECK ((quantity = 0 AND stock_status = ''out_of_stock'') OR (quantity > 0 AND stock_status IN (''in_stock'',''low_stock''))), ',
    'CONSTRAINT fk_pm_pharmacy FOREIGN KEY (pharmacy_id) REFERENCES pharmacies (pharmacy_id) ON DELETE CASCADE ON UPDATE CASCADE, ',
    'CONSTRAINT fk_pm_medicine FOREIGN KEY (medicine_id) REFERENCES medicines (`', @med_pk, '`) ON DELETE RESTRICT ON UPDATE CASCADE ',
    ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci '
    )
  )
);
PREPARE stmt FROM @ddl;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- Copy inventory from the older medicines(pharmacy_id, price, stock) layout, if present.
-- Duplicate links are left untouched so re-importing this file cannot overwrite edited stock.
SET @legacy_inventory = (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'medicines' AND COLUMN_NAME = 'pharmacy_id')
                       * (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'medicines' AND COLUMN_NAME = 'stock')
                       * (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'medicines' AND COLUMN_NAME = 'price');
SET @sql = IF(@legacy_inventory > 0,
  'INSERT INTO pharmacy_medicines (pharmacy_id, medicine_id, price, quantity, stock_status)
   SELECT m.pharmacy_id, m.medicine_id, GREATEST(COALESCE(m.price, 0), 0),
          GREATEST(COALESCE(m.stock, 0), 0),
          CASE WHEN COALESCE(m.stock, 0) <= 0 THEN ''out_of_stock''
               WHEN m.stock <= 10 THEN ''low_stock'' ELSE ''in_stock'' END
   FROM medicines m JOIN pharmacies p ON p.pharmacy_id = m.pharmacy_id
   WHERE m.pharmacy_id IS NOT NULL
   ON DUPLICATE KEY UPDATE medicine_id = VALUES(medicine_id)',
  'SELECT ''no legacy pharmacy stock to migrate'' AS info');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- ------------------------------------------------------------
-- HOW THE TABLES WORK TOGETHER
--   medicines (1) ----< (many) pharmacy_medicines (many) >---- (1) pharmacies
--   One medicine can be stocked by many pharmacies; one pharmacy stocks many medicines.
--   Each pharmacy + medicine pair appears ONCE (UNIQUE uq_pharmacy_medicine) and has its own price and stock.
--
-- READ: stores that stock a medicine, with its category (JOIN, nothing is copied):
--   SELECT m.medicine_name, m.category, p.name AS pharmacy_name, pm.price, pm.quantity, pm.stock_status
--   FROM pharmacy_medicines pm
--   JOIN medicines  m ON m.medicine_id  = pm.medicine_id
--   JOIN pharmacies p ON p.pharmacy_id = pm.pharmacy_id
--   WHERE m.medicine_name LIKE ? AND m.is_active = 1
--   ORDER BY pm.price;
--   (If your pharmacies column is called pharmacy_name, use p.pharmacy_name.)
--
-- ADMIN: set one store's stock. Change quantity and stock_status together (0 = out_of_stock, 1-10 = low_stock, above 10 = in_stock):
--   INSERT INTO pharmacy_medicines (pharmacy_id, medicine_id, price, quantity, stock_status)
--   VALUES (?, ?, ?, ?, ?)
--   ON DUPLICATE KEY UPDATE price = VALUES(price), quantity = VALUES(quantity), stock_status = VALUES(stock_status);
--
-- CHECKOUT: deduct stock safely inside one transaction.
--   START TRANSACTION;
--   SELECT quantity FROM pharmacy_medicines WHERE pharmacy_id = ? AND medicine_id = ? FOR UPDATE;
--   UPDATE pharmacy_medicines
--      SET quantity = quantity - ?,
--          stock_status = IF(quantity - ? = 0, 'out_of_stock', IF(quantity - ? <= 10, 'low_stock', 'in_stock'))
--    WHERE pharmacy_id = ? AND medicine_id = ? AND quantity >= ?;     -- 0 rows changed = not enough stock, ROLLBACK
--   ... insert the order and order_items ...
--   COMMIT;
--
-- Stock is typed in by hand, so it is not real-time. Show "verify with the store" wherever it is displayed.
-- Check:  SHOW CREATE TABLE pharmacy_medicines;
-- ============================================================
