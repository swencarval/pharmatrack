-- ============================================================
-- PharmaTrack | support_tickets.sql
-- Customer Support tickets: customers write them, admins reply and change the status.
--
-- Before you import: the users table must already exist (it is linked by user_id).
-- This file reads the REAL data type of users.user_id and copies it, so the foreign key
-- always matches (INT or INT UNSIGNED both work). Nothing is dropped or deleted,
-- and it is safe to import more than once.
-- ============================================================

USE pharmatrack;

-- Find the primary key of the existing users table and its exact data type.
SET @user_pk = (
  SELECT k.COLUMN_NAME FROM information_schema.KEY_COLUMN_USAGE k
  WHERE k.TABLE_SCHEMA = DATABASE() AND k.TABLE_NAME = 'users' AND k.CONSTRAINT_NAME = 'PRIMARY'
  ORDER BY k.ORDINAL_POSITION LIMIT 1
);
SET @user_type = (
  SELECT c.COLUMN_TYPE FROM information_schema.COLUMNS c
  WHERE c.TABLE_SCHEMA = DATABASE() AND c.TABLE_NAME = 'users' AND c.COLUMN_NAME = @user_pk
);

SET @ddl = IF(
  @user_pk IS NULL,
  'SELECT ''STOP: the users table (or its primary key) was not found in database pharmatrack'' AS problem',
  CONCAT(
    'CREATE TABLE IF NOT EXISTS support_tickets ( ',
    'ticket_id INT UNSIGNED NOT NULL AUTO_INCREMENT, ',
    'user_id ', @user_type, ' NOT NULL, ',
    'subject VARCHAR(150) NOT NULL, ',
    'message TEXT NOT NULL, ',
    'status ENUM(''Open'',''In Progress'',''Resolved'',''Closed'') NOT NULL DEFAULT ''Open'', ',
    'admin_reply TEXT NULL, ',
    'created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP, ',
    'updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP, ',
    'PRIMARY KEY (ticket_id), ',
    'KEY idx_tickets_user_created (user_id, created_at), ',
    'KEY idx_tickets_status (status), ',
    'CONSTRAINT fk_tickets_user FOREIGN KEY (user_id) REFERENCES users (`', @user_pk, '`) ON DELETE RESTRICT ON UPDATE CASCADE ',
    ') ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci '
  )
);
PREPARE stmt FROM @ddl;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- ------------------------------------------------------------
-- WHAT EACH COLUMN IS FOR
--   ticket_id    Unique number of the ticket (made automatically). Show it to customers as e.g. TK + ticket_id.
--   user_id      The customer who wrote the ticket. Links to users.user_id. In PHP always use $_SESSION['user_id'].
--   subject      Short title of the problem (up to 150 characters).
--   message      The customer's full question or problem.
--   status       Open (new) -> In Progress -> Resolved -> Closed. Starts as 'Open'.
--   admin_reply  The admin's answer. NULL (empty) until an admin replies.
--   created_at   Set automatically when the ticket is created.
--   updated_at   Set automatically every time the ticket row changes (for example, when the admin replies).
--
-- PRIMARY KEY AND FOREIGN KEY, IN SIMPLE WORDS
--   ticket_id is the primary key: no two tickets can share it.
--   user_id is a foreign key: it must be the user_id of a real customer, so a ticket can't belong to nobody.
--   One customer can have many tickets; each ticket belongs to exactly one customer.
--   ON DELETE RESTRICT: a customer who has tickets cannot be deleted, so support records are never lost by accident.
--   ON UPDATE CASCADE:  if a user_id ever changes, the tickets follow it.
--
-- EXAMPLE QUERIES FOR PHP (PDO prepared statements; every ? is a bound value, never joined into the text)
--
-- 1) Customer submits a ticket (status and dates are filled automatically):
--      INSERT INTO support_tickets (user_id, subject, message) VALUES (?, ?, ?);
--    user_id comes from the logged-in session, subject and message from the form after validation.
--
-- 2) Admin panel: all tickets, newest first, with the customer's name:
--      SELECT t.ticket_id, u.name, u.email, t.subject, t.status, t.created_at, t.updated_at
--      FROM support_tickets t
--      JOIN users u ON u.user_id = t.user_id
--      ORDER BY t.created_at DESC;
--    Only open ones:  ... WHERE t.status IN ('Open', 'In Progress') ...
--
-- 3) Customer Support page: only the logged-in customer's tickets:
--      SELECT ticket_id, subject, status, created_at, updated_at
--      FROM support_tickets
--      WHERE user_id = ?                      -- from $_SESSION, not from the browser
--      ORDER BY created_at DESC;
--
-- 4) Customer opens one ticket to see the admin reply and status (the user_id check stops people reading other tickets):
--      SELECT ticket_id, subject, message, status, admin_reply, created_at, updated_at
--      FROM support_tickets
--      WHERE ticket_id = ? AND user_id = ?;
--    If admin_reply is NULL, show "No reply yet".
--
-- 5) Admin changes the status and writes a reply (admin must be logged in; updated_at changes by itself):
--      UPDATE support_tickets
--      SET status = ?, admin_reply = ?
--      WHERE ticket_id = ?;
--
-- Check:  SHOW CREATE TABLE support_tickets;
-- ============================================================
