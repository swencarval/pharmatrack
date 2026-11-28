-- ============================================================
-- PharmaTrack | orders.sql
-- Order headers and their medicine line items.
--
-- Import users.sql, medicines.sql, and pharmacies.sql first.
-- Safe to run more than once. This file does not drop tables or insert demo orders.
-- ============================================================

CREATE DATABASE IF NOT EXISTS pharmatrack
  CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE pharmatrack;

CREATE TABLE IF NOT EXISTS orders (
  order_id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
  order_number      VARCHAR(24) NOT NULL,
  user_id           INT(10) UNSIGNED NOT NULL,
  pharmacy_id       INT(10) UNSIGNED DEFAULT NULL,
  pharmacy_name     VARCHAR(150) DEFAULT NULL,
  order_date        DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  order_status      ENUM(
                      'Order Placed',
                      'Confirmed',
                      'Preparing',
                      'Out for Delivery',
                      'Delivered',
                      'Cancelled'
                    ) NOT NULL DEFAULT 'Order Placed',
  payment_method    VARCHAR(100) NOT NULL,
  payment_status    ENUM(
                      'Pay on delivery',
                      'Paid',
                      'Refund initiated',
                      'Cancelled'
                    ) NOT NULL DEFAULT 'Pay on delivery',
  payment_ref       VARCHAR(100) DEFAULT NULL,
  delivery_address  VARCHAR(500) NOT NULL,
  delivery_phone    VARCHAR(20) DEFAULT NULL,
  expected_delivery DATE DEFAULT NULL,
  delivered_at      DATETIME DEFAULT NULL,
  items_total       DECIMAL(10,2) NOT NULL,
  delivery_fee      DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  discount          DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  total_amount      DECIMAL(10,2) NOT NULL,
  created_at        TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at        TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (order_id),
  UNIQUE KEY uq_orders_order_number (order_number),
  KEY idx_orders_user_date (user_id, order_date),
  KEY idx_orders_status_date (order_status, order_date),
  KEY idx_orders_pharmacy_date (pharmacy_id, order_date),
  CONSTRAINT chk_orders_amounts CHECK (
    items_total >= 0
    AND delivery_fee >= 0
    AND discount >= 0
    AND discount <= items_total + delivery_fee
    AND total_amount = items_total + delivery_fee - discount
  ),
  CONSTRAINT fk_orders_user FOREIGN KEY (user_id)
    REFERENCES users (user_id) ON DELETE RESTRICT ON UPDATE CASCADE,
  CONSTRAINT fk_orders_pharmacy FOREIGN KEY (pharmacy_id)
    REFERENCES pharmacies (pharmacy_id) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS order_items (
  order_item_id   INT UNSIGNED NOT NULL AUTO_INCREMENT,
  order_id        INT UNSIGNED NOT NULL,
  medicine_id     INT(10) UNSIGNED DEFAULT NULL,
  medicine_name   VARCHAR(150) NOT NULL,
  quantity        INT UNSIGNED NOT NULL,
  unit_price      DECIMAL(10,2) NOT NULL,
  line_total      DECIMAL(12,2) GENERATED ALWAYS AS (quantity * unit_price) STORED,
  created_at      TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (order_item_id),
  KEY idx_order_items_order (order_id),
  KEY idx_order_items_medicine (medicine_id),
  CONSTRAINT chk_order_items_quantity CHECK (quantity > 0),
  CONSTRAINT chk_order_items_unit_price CHECK (unit_price >= 0),
  CONSTRAINT fk_order_items_order FOREIGN KEY (order_id)
    REFERENCES orders (order_id) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT fk_order_items_medicine FOREIGN KEY (medicine_id)
    REFERENCES medicines (medicine_id) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- TABLE RELATIONSHIPS
--   users (1) --------< orders (1) --------< order_items
--   pharmacies (1) ---< orders
--   medicines (1) ----< order_items
--
-- order_number is the customer-facing identifier (for example PT1005).
-- medicine_name, unit_price, pharmacy_name, and delivery_address are snapshots:
-- order history remains readable if the catalogue or customer profile changes.
-- Amounts are in INR; total_amount = items_total + delivery_fee - discount.
--
-- The sample order objects in public/order.html are presentation-only. Do not
-- import them as real purchases. In application queries, alias order_number as
-- order_id when producing the frontend's current JSON shape, and join order_items
-- by the internal orders.order_id:
--
--   SELECT order_number AS order_id, DATE(order_date) AS order_date,
--          order_status, payment_method, payment_status, payment_ref,
--          delivery_fee, discount, total_amount, expected_delivery,
--          pharmacy_name AS pharmacy, delivery_address
--   FROM orders
--   WHERE user_id = ?                 -- use the logged-in session's user_id
--   ORDER BY order_date DESC;
--
--   SELECT oi.order_item_id, oi.medicine_id, oi.medicine_name AS name,
--          oi.quantity, oi.unit_price AS price
--   FROM order_items oi
--   JOIN orders o ON o.order_id = oi.order_id
--   WHERE o.order_number = ? AND o.user_id = ?;
-- ============================================================
