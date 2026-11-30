-- ============================================================
-- PharmaTrack | cart.sql
-- One row = one medicine in one customer's cart.
--
-- Uses your EXISTING pharmatrack database and the existing users and medicines tables.
-- It creates only the cart table. It does not change, drop or delete anything else,
-- and it is safe to import more than once.
--
-- Foreign keys only work when the column types match the parent tables exactly (INT vs
-- INT UNSIGNED, for example). So this file first READS the real type of users.user_id and of
-- the medicines primary key, then builds the cart table to match.
-- ============================================================

USE pharmatrack;

-- Step 1: look up the primary keys (name and exact data type) of users and medicines.
SET @user_pk = (
  SELECT k.COLUMN_NAME FROM information_schema.KEY_COLUMN_USAGE k
  WHERE k.TABLE_SCHEMA = DATABASE() AND k.TABLE_NAME = 'users' AND k.CONSTRAINT_NAME = 'PRIMARY'
  ORDER BY k.ORDINAL_POSITION LIMIT 1
);
SET @user_type = (
  SELECT c.COLUMN_TYPE FROM information_schema.COLUMNS c
  WHERE c.TABLE_SCHEMA = DATABASE() AND c.TABLE_NAME = 'users' AND c.COLUMN_NAME = @user_pk
);
SET @med_pk = (
  SELECT k.COLUMN_NAME FROM information_schema.KEY_COLUMN_USAGE k
  WHERE k.TABLE_SCHEMA = DATABASE() AND k.TABLE_NAME = 'medicines' AND k.CONSTRAINT_NAME = 'PRIMARY'
  ORDER BY k.ORDINAL_POSITION LIMIT 1
);
SET @med_type = (
  SELECT c.COLUMN_TYPE FROM information_schema.COLUMNS c
  WHERE c.TABLE_SCHEMA = DATABASE() AND c.TABLE_NAME = 'medicines' AND c.COLUMN_NAME = @med_pk
);

-- Step 2: create the cart table to match (or show a clear message if a parent table is missing).
SET @ddl = IF(
  @user_pk IS NULL OR @med_pk IS NULL,
  'SELECT ''STOP: the users and medicines tables (with primary keys) must exist in database pharmatrack first'' AS problem',
  CONCAT(
    'CREATE TABLE IF NOT EXISTS cart ( ',
    'cart_id INT UNSIGNED NOT NULL AUTO_INCREMENT, ',
    'user_id ', @user_type, ' NOT NULL, ',
    'medicine_id ', @med_type, ' NOT NULL, ',
    'quantity INT NOT NULL DEFAULT 1, ',
    'added_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP, ',
    'PRIMARY KEY (cart_id), ',
    'UNIQUE KEY uq_cart_user_medicine (user_id, medicine_id), ',
    'KEY idx_cart_medicine (medicine_id), ',
    'CONSTRAINT chk_cart_quantity CHECK (quantity > 0), ',
    'CONSTRAINT fk_cart_user FOREIGN KEY (user_id) REFERENCES users (`', @user_pk, '`) ON DELETE CASCADE ON UPDATE CASCADE, ',
    'CONSTRAINT fk_cart_medicine FOREIGN KEY (medicine_id) REFERENCES medicines (`', @med_pk, '`) ON DELETE CASCADE ON UPDATE CASCADE ',
    ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci '
  )
);
PREPARE stmt FROM @ddl;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- ------------------------------------------------------------
-- WHAT EACH COLUMN IS FOR
--   cart_id      Unique number of this cart row (made automatically). It is the primary key.
--   user_id      The customer who owns this cart row. Foreign key to users.
--   medicine_id  The medicine that was added. Foreign key to medicines.
--   quantity     How many units. Must be 1 or more (a CHECK rule rejects 0 and negative numbers).
--   added_at     Date and time the row was created (filled in automatically).
--
-- KEYS AND RULES, IN SIMPLE WORDS
--   Primary key (cart_id):  every cart row has its own number.
--   Foreign key user_id:    must match a real customer. Deleting a customer also deletes their cart rows.
--   Foreign key medicine_id: must match a real medicine. Deleting a medicine also removes it from carts.
--   (CASCADE means "follow the parent", so no cart row is ever left pointing at nothing.)
--   UNIQUE (user_id, medicine_id): one customer can have a medicine only ONCE in their cart.
--     Adding it again must raise the quantity instead of adding a second row.
--     Different customers can still hold the same medicine, because the pair is what must be unique.
--   Name, price, image and description are NOT stored here. They are read from medicines with a JOIN,
--   so if an admin changes a price the cart shows the new price straight away.
--
-- SAMPLE RECORDS (an example only: the ids below must exist in YOUR users and medicines tables)
--   cart_id | user_id | medicine_id | quantity
--   1       | 5       | 101         | 2        customer 5 has 2 units of medicine 101
--   2       | 5       | 105         | 1        customer 5 also has 1 unit of medicine 105
--   3       | 8       | 101         | 3        customer 8 has 3 units of the same medicine, in their own cart
--   To try it, uncomment and change the ids to real ones:
--     INSERT INTO cart (user_id, medicine_id, quantity) VALUES (5, 101, 2), (5, 105, 1), (8, 101, 3);
--
-- SQL OPERATIONS FOR PHP (PDO prepared statements; each ? is a bound value)
-- user_id ALWAYS comes from the PHP session ($_SESSION['user_id']), never from the browser.
-- Every query below filters by that user_id, so a customer can only touch their own rows.
--
-- 1) Add a medicine. If it is already in this customer's cart, the quantity goes up instead:
--      INSERT INTO cart (user_id, medicine_id, quantity)
--      VALUES (?, ?, ?)
--      ON DUPLICATE KEY UPDATE quantity = quantity + VALUES(quantity);
--    (Validate in PHP first: quantity is a whole number from 1 to a sensible limit, e.g. 10.)
--
-- 2) Show this customer's cart with medicine details (adjust the medicines column names to match your table):
--      SELECT c.cart_id, m.medicine_id, m.medicine_name, m.price, m.image,
--             c.quantity, (c.quantity * m.price) AS line_total
--      FROM cart c
--      JOIN medicines m ON m.medicine_id = c.medicine_id
--      WHERE c.user_id = ?
--      ORDER BY c.added_at DESC;
--    Note: m.price is the general price. At checkout the server must recalculate the total from
--    current prices (and the chosen pharmacy's price), never from numbers sent by the browser.
--
-- 3) Change a quantity (PHP: if the new quantity is 0 or less, run the delete in 5 instead):
--      UPDATE cart SET quantity = ? WHERE user_id = ? AND medicine_id = ?;
--
-- 4) Remove one medicine from the cart:
--      DELETE FROM cart WHERE user_id = ? AND medicine_id = ?;
--
-- 5) Empty the whole cart (for example after a successful order):
--      DELETE FROM cart WHERE user_id = ?;
--
-- 6) Count the different medicines in the cart:
--      SELECT COUNT(*) AS distinct_medicines FROM cart WHERE user_id = ?;
--    Total units (for the cart badge):
--      SELECT COALESCE(SUM(quantity), 0) AS total_units FROM cart WHERE user_id = ?;
--
-- Check:  SHOW CREATE TABLE cart;
-- ============================================================
