-- =============================================================
--  schema.sql
--  Run this once in phpMyAdmin to set up the database.
--  Import via: phpMyAdmin → Select DB → Import → Choose file
-- =============================================================

CREATE DATABASE IF NOT EXISTS `helpbot_db`
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;

USE `helpbot_db`;

-- ── FAQ Knowledge Base ────────────────────────────────────────
-- Every row is one question-and-answer pair.
-- The chatbot searches this table on every user message.
--
-- Columns:
--   id          Auto-incremented row identifier
--   question    The stored question (used for matching)
--   keywords    Comma-separated extra words to match on (optional but recommended)
--   answer      The full answer returned to the user
--   category    Groups answers by topic (for admin display only)
--   is_active   1 = shown to users, 0 = hidden (soft disable)
--   hit_count   How many times this answer was returned (auto-incremented)
--   created_at  When this row was added

CREATE TABLE IF NOT EXISTS `faqs` (
    `id`         INT UNSIGNED     AUTO_INCREMENT PRIMARY KEY,
    `question`   TEXT             NOT NULL,
    `keywords`   VARCHAR(500)     NOT NULL DEFAULT '',
    `answer`     TEXT             NOT NULL,
    `category`   VARCHAR(100)     NOT NULL DEFAULT 'general',
    `is_active`  TINYINT(1)       NOT NULL DEFAULT 1,
    `hit_count`  INT UNSIGNED     NOT NULL DEFAULT 0,
    `created_at` TIMESTAMP        NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY `idx_active` (`is_active`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ── Unanswered Questions ──────────────────────────────────────
-- When the chatbot cannot match a user's question, it is
-- saved here so the admin can review it and add a proper answer.
--
-- Columns:
--   question    The unmatched question the user asked
--   frequency   How many times this same question was asked
--   status      pending = needs review, converted = added to FAQs, ignored = skip
--   created_at  First time this question was asked

CREATE TABLE IF NOT EXISTS `unanswered` (
    `id`         INT UNSIGNED     AUTO_INCREMENT PRIMARY KEY,
    `question`   TEXT             NOT NULL,
    `frequency`  INT UNSIGNED     NOT NULL DEFAULT 1,
    `status`     ENUM('pending','converted','ignored') NOT NULL DEFAULT 'pending',
    `created_at` TIMESTAMP        NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY `idx_status` (`status`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =============================================================
--  Sample FAQ Data — 10 common IT support questions
-- =============================================================

INSERT INTO `faqs` (`question`, `keywords`, `answer`, `category`) VALUES

('How do I reset my password?',
 'reset,password,forgot,locked,access,login,change',
 'To reset your password:\n1. ctrl+alt+delete and click "Forgot Password".\n2. Enter your company email address.\n3. Check your inbox for a reset link (valid for 24 hours).\n4. Click the link and enter your new password.\n\nIf you do not receive the email within 5 minutes, check your spam folder or contact IT support.',
 'account'),

('How do I connect to the company VPN?',
 'vpn,remote,connect,access,work,home,outside,network',
 'To connect to the company VPN:\n1. Open the VPN client on your laptop (look in your taskbar or applications).\n2. Sign in with your company username and password.\n4. Click Connect.\n\nIf you do not have the VPN client installed, raise a ticket and IT will set it up for you.',
 'network'),

('How do I create a new support ticket?',
 'create,new,ticket,open,submit,raise,start,support,request',
 'To create a new support ticket:\n1. Log in to the IT portal.\n2. Click "New Ticket" at the top of the page.\n3. Choose a category (Hardware, Software, Network, etc.).\n4. Enter a clear subject and description of the problem.\n5. Set the priority and click Submit.\n\nYou will receive an email confirmation with your ticket number.',
 'tickets'),

('My computer is running slowly. What can I do?',
 'slow,computer,speed,lagging,freezing,performance,fast,running',
 'Try these steps to speed up your computer:\n1. Restart it — this clears memory and applies pending updates.\n2. Close browser tabs and applications you are not using.\n3. Press Ctrl+Shift+Esc, open Task Manager, and check for high CPU or memory usage.\n4. Run Windows Update and install any pending updates.\n5. Free up disk space by emptying the Recycle Bin.\n\nIf the problem continues after these steps, raise a support ticket.',
 'hardware'),


('How do I set up my company email on my phone?',
 'email,phone,mobile,setup,outlook,iphone,android,configure,mail',
 'To set up company email on your phone:\n\nFor iPhone:\n1. Go to Settings → Mail → Accounts → Add Account.\n2. Choose Microsoft Exchange.\n3. Enter your company email and password.\n\nFor Android:\n1. Download the Outlook app from the Play Store.\n2. Open it and sign in with your company email and password.\n\nIf you need help, raise a ticket and IT will assist.',
 'email'),

('Can I reopen a closed ticket?',
 'reopen,closed,ticket,open,again,resolved',
 'Yes, you can reopen a closed ticket:\n1. Log in to the IT portal.\n2. Go to "My Tickets" and find the closed ticket.\n3. Open it and click the "Reopen" button.\n4. Add a comment explaining why you are reopening it.\n\nOur team will review and respond shortly.',
 'tickets'),

('How do I request new software or equipment?',
 'request,software,equipment,laptop,hardware,purchase,new,install,application',
 'To request new  equipment:\n1. Log in to the  portal and click "New IT Request".\n2. Select the category of product.\n3. Describe what you need and the business reason.\n4. Your manager will be notified for approval.\n\nNote: concerned people will get notified about your it request .',
 'general');
