ALTER TABLE users
  ADD COLUMN password_encrypted TEXT DEFAULT NULL AFTER password_hash;
