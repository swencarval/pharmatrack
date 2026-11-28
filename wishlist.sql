-- PharmaTrack wishlist items.
-- Import users.sql and medicines.sql before this file.

CREATE DATABASE IF NOT EXISTS pharmatrack
  CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE pharmatrack;

CREATE TABLE IF NOT EXISTS wishlist_items (
  user_id       INT UNSIGNED NOT NULL,
  medicine_id   INT UNSIGNED NOT NULL,
  created_at    TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (user_id, medicine_id),
  KEY idx_wishlist_medicine (medicine_id),
  CONSTRAINT fk_wishlist_user FOREIGN KEY (user_id)
    REFERENCES users (user_id) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT fk_wishlist_medicine FOREIGN KEY (medicine_id)
    REFERENCES medicines (medicine_id) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
