-- ============================================================
-- PRD setup 3: clean test data out of HLPRD after copying HLDEV
-- Run in MySQL Workbench, connected as root, AFTER 02_verify_copy.sql.
-- Run section by section (select the lines, then Ctrl/Cmd+Shift+Enter).
-- Everything here works on HLPRD only — never point it at HLDEV.
-- ============================================================

USE HLPRD;
-- Workbench "Safe Updates" blocks DELETEs without a key in the WHERE clause
SET SQL_SAFE_UPDATES = 0;

-- Safety check: this must print HLPRD. Stop if it doesn't.
SELECT DATABASE() AS current_db;

-- ------------------------------------------------------------
-- A. LOOK FIRST — what came across from dev
-- ------------------------------------------------------------
SELECT USER_ID, FIRST_NAME, LAST_NAME, EMAIL, USER_TYPE, STATUS FROM SS_USERS ORDER BY LAST_NAME, FIRST_NAME;
SELECT YEAR, COUNT(*) AS matches FROM SS_MATCHES GROUP BY YEAR;
SELECT YEAR, COUNT(*) AS gifts, SUM(PURCHASED_BY IS NOT NULL) AS purchased FROM SS_GIFTS GROUP BY YEAR;
SELECT COUNT(*) AS message_log_rows FROM SS_MESSAGE_LOG;
SELECT COUNT(*) AS password_links FROM SS_PASSWORD_RESETS;
SELECT COUNT(*) AS remember_tokens FROM SS_REMEMBER_TOKENS;
SELECT CONFIG_KEY, CONFIG_VALUE FROM SS_CONFIG
 WHERE CONFIG_KEY IN ('XMAS_YEAR','DATE_GIFT_DEADLINE','DATE_SANTA_MATCH','APP_VERSION',
                      'MAIL_FROM_EMAIL','MAIL_FROM_NAME','MAIL_USERNAME','MAIL_REPLY_TO');

-- ------------------------------------------------------------
-- B. ALWAYS — sign-in links and "remember me" logins from dev
--    are dev-only and must not work on prd.
-- ------------------------------------------------------------
DELETE FROM SS_PASSWORD_RESETS;
DELETE FROM SS_REMEMBER_TOKENS;

-- ------------------------------------------------------------
-- C. OPTIONAL — uncomment only what was test data in dev
-- ------------------------------------------------------------

-- Test Santa match for this year (re-run matching on prd when ready):
-- DELETE FROM SS_MATCHES WHERE YEAR = (SELECT CONFIG_VALUE FROM SS_CONFIG WHERE CONFIG_KEY = 'XMAS_YEAR');

-- Test "purchased" marks on gifts:
-- UPDATE SS_GIFTS SET PURCHASED_BY = NULL, PURCHASED_AT = NULL WHERE PURCHASED_BY IS NOT NULL;

-- Message Center send log from testing:
-- DELETE FROM SS_MESSAGE_LOG;

-- Test users (list the USER_IDs; related rows go too if foreign keys cascade —
-- check with section A queries afterwards):
-- DELETE FROM SS_USERS WHERE USER_ID IN ('...', '...');

-- ------------------------------------------------------------
-- D. Re-check
-- ------------------------------------------------------------
SELECT (SELECT COUNT(*) FROM SS_PASSWORD_RESETS) AS password_links,
       (SELECT COUNT(*) FROM SS_REMEMBER_TOKENS) AS remember_tokens,
       (SELECT COUNT(*) FROM SS_MATCHES)         AS matches,
       (SELECT COUNT(*) FROM SS_MESSAGE_LOG)     AS message_log_rows;

SET SQL_SAFE_UPDATES = 1;
