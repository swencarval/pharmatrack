-- ============================================================
-- PharmaTrack | chatbot_faqs.sql
-- General, fixed answers for the chatbot (how to use the website).
--
-- This table must NOT hold anything that changes. These questions are answered by
-- live queries in chatbot.php instead, so they always show current data:
--   Is Paracetamol available?          -> medicines
--   What is the current price?         -> medicines / pharmacy_medicines
--   Which pharmacy has this medicine?  -> pharmacies + pharmacy_medicines
--   How many units are available?      -> pharmacy_medicines
--   What is my order status?           -> orders
--   What medicines did I order?        -> order_items
--   How can I check my support request?-> support_tickets
--
-- Safe to import more than once: it never drops tables, never deletes rows,
-- and the sample FAQs are skipped if they already exist.
-- It only touches chatbot_faqs. It does not create the database or any other table.
-- ============================================================

USE pharmatrack;

CREATE TABLE IF NOT EXISTS chatbot_faqs (
  faq_id     INT UNSIGNED  NOT NULL AUTO_INCREMENT,                 -- unique FAQ number
  question   VARCHAR(255)  NOT NULL,                                -- the question as a user would ask it
  answer     TEXT          NOT NULL,                                -- the fixed, general answer
  category   VARCHAR(100)  NOT NULL DEFAULT 'General',              -- group name, e.g. Account, Orders
  is_active  TINYINT(1)    NOT NULL DEFAULT 1,                      -- 1 = chatbot can use it, 0 = switched off
  created_at TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP,      -- set automatically when added
  updated_at TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP
                           ON UPDATE CURRENT_TIMESTAMP,             -- changes automatically on every edit
  PRIMARY KEY (faq_id),
  UNIQUE KEY uq_faq_question (question),                            -- the same question cannot be added twice
  KEY idx_faq_active_category (is_active, category)                 -- fast "active FAQs in a category" lookups
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- If an older chatbot_faqs table already exists without a category column, add it (existing rows are kept).
SET @sql = IF(
  (SELECT COUNT(*) FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'chatbot_faqs' AND COLUMN_NAME = 'category') = 0,
  'ALTER TABLE chatbot_faqs ADD COLUMN category VARCHAR(100) NOT NULL DEFAULT ''General''',
  'SELECT ''chatbot_faqs.category already exists'' AS info');
PREPARE s FROM @sql; EXECUTE s; DEALLOCATE PREPARE s;

-- ------------------------------------------------------------
-- Sample FAQs (general information only; no prices, stock or order details).
-- INSERT IGNORE skips any question that is already stored.
-- Where a feature may not be finished in your project, the answer is worded carefully.
-- ------------------------------------------------------------
INSERT IGNORE INTO chatbot_faqs (question, answer, category) VALUES
('What is PharmaTrack?',
 'PharmaTrack is a website that helps you find medicines and nearby medical stores in one place. It is a final-year diploma project.',
 'General'),

('How do I search for a medicine?',
 'Type the medicine name into the search bar on the home page, or open the Medicines section and browse by category.',
 'Medicine Search'),

('How do I create a customer account?',
 'Click Register at the top of the home page, fill in the requested details, and submit the form. After that you can log in.',
 'Account'),

('How do I log in?',
 'Click Login at the top of the home page and enter the details you used when you registered. After you log in, your name appears in the menu.',
 'Account'),

('I forgot my password. What should I do?',
 'A password reset feature may not be available yet. Please open Customer Support, or contact the PharmaTrack team, and explain the problem so they can help.',
 'Account'),

('How do I use the pharmacy finder?',
 'Open the Nearby Medical Stores section on the home page. Search by area or PIN code, or allow the site to use your location. A store appearing in the list does not confirm that a medicine is in stock, so please contact the store to check.',
 'Pharmacy Finder'),

('How do I place an order?',
 'Search for a medicine, add it to your cart, log in, and continue to checkout. If a step is not available yet, the site will tell you.',
 'Orders'),

('How do I view my order history?',
 'Log in, open your account menu at the top of the page, and choose My Orders.',
 'Orders'),

('How do I contact customer support?',
 'Log in, open your account menu, choose Customer Support, and send your question using the form. Replies from the team appear in the same section.',
 'Support'),

('How do I report an issue?',
 'Open Customer Support from your account menu and describe the problem, such as wrong information or something that is not working. Please do not include your password in the message.',
 'Support'),

('How do I use the chatbot?',
 'Click the chat button at the bottom-right corner and type your question. The chatbot answers general questions about using PharmaTrack. For things that change, such as medicine availability, prices, your orders and your support requests, it looks up the current information.',
 'Chatbot');

-- ------------------------------------------------------------
-- SAMPLE QUERIES (copy one into the SQL tab when you need it; they are comments, so importing this file changes nothing)
--
-- 1) Active FAQs only (this is what chatbot.php should read):
--      SELECT faq_id, question, answer, category
--      FROM chatbot_faqs
--      WHERE is_active = 1
--      ORDER BY category, faq_id;
--
--    Active FAQs matching a word the user typed (PHP binds the word with a prepared statement):
--      SELECT answer FROM chatbot_faqs
--      WHERE is_active = 1 AND (question LIKE ? OR answer LIKE ?)
--      LIMIT 1;
--
-- 2) Edit an FAQ (updated_at changes by itself):
--      UPDATE chatbot_faqs
--      SET answer = 'New answer text here.'
--      WHERE faq_id = 2;
--
-- 3) Switch an FAQ off without deleting it (the chatbot stops using it), and back on:
--      UPDATE chatbot_faqs SET is_active = 0 WHERE faq_id = 5;
--      UPDATE chatbot_faqs SET is_active = 1 WHERE faq_id = 5;
--
-- Check:  SELECT * FROM chatbot_faqs;
-- ============================================================
