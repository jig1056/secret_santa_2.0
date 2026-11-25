-- ============================================================
-- Migration: per-recipient password links (welcome / reset)
-- Date:      2026-11-24
-- Run on:    HLDEV  (x) date: 2026-11-24
--            HLPRD  ( ) date: ________  (comes along when HLPRD is copied from HLDEV)
--
-- Run BEFORE deploying the matching PHP changes.
--   mysql -u <user> -p HLDEV < 2026-11-24_password_link_purpose.sql
-- ============================================================

-- 1. Track what a link is for: RESET (forgot password) or SETUP (welcome / first password)
ALTER TABLE SS_PASSWORD_RESETS
    ADD COLUMN PURPOSE ENUM('RESET','SETUP') NOT NULL DEFAULT 'RESET' AFTER TOKEN;

-- 2. TOKEN now stores a SHA-256 hash of the link token, not the raw token.
--    Any unused links issued before this migration will no longer work
--    (reset links only last a couple of hours anyway).
DELETE FROM SS_PASSWORD_RESETS WHERE USED_AT IS NULL;

-- 3. Default lifetime for welcome / setup links sent from the Message Center
INSERT INTO SS_CONFIG (CONFIG_KEY, CONFIG_VALUE, CONFIG_DESCRIPTION)
VALUES ('SETUP_LINK_EXPIRY_HOURS', '168',
        'Default lifetime, in hours, of password links sent from the Message Center (168 = 7 days).')
ON DUPLICATE KEY UPDATE CONFIG_KEY = CONFIG_KEY;
