-- ============================================================
-- Migration: standardize date config keys and message placeholders
--   Config key   GIFT_DEADLINE      -> DATE_GIFT_DEADLINE
--   Config key   SANTA_MATCH_DATE   -> DATE_SANTA_MATCH
--   Placeholder  {GIFT_DEADLINE}    -> {DATE_GIFT_DEADLINE}
--   Placeholder  {SANTA_MATCH_DATE} -> {DATE_SANTA_MATCH}
-- Values are kept — only the names change.
--
-- Date:      2026-11-29
-- Run on:    HLDEV  (x) date: 2026-11-29
--            HLPRD  (x) date: 2026-11-29
--
-- Run right BEFORE deploying (dev) / promoting (prd) the matching PHP
-- change. Safe to run more than once.
-- ============================================================

-- Change `HLDEV` to `HLPRD` when running on production
USE HLDEV;
SET SQL_SAFE_UPDATES = 0;

-- 0. Rename the config keys (values and descriptions are kept)
SELECT CONFIG_KEY, CONFIG_VALUE FROM SS_CONFIG
 WHERE CONFIG_KEY IN ('GIFT_DEADLINE','SANTA_MATCH_DATE','DATE_GIFT_DEADLINE','DATE_SANTA_MATCH');
-- If the preview above already shows a DATE_ key, delete it (or the old one)
-- first, otherwise the UPDATE below fails with a duplicate-key error.
UPDATE SS_CONFIG SET CONFIG_KEY = 'DATE_GIFT_DEADLINE' WHERE CONFIG_KEY = 'GIFT_DEADLINE';
UPDATE SS_CONFIG SET CONFIG_KEY = 'DATE_SANTA_MATCH'   WHERE CONFIG_KEY = 'SANTA_MATCH_DATE';

-- 1. Preview: templates that use the old placeholders
SELECT MESSAGE_ID, MESSAGE_NAME
  FROM SS_MESSAGES
 WHERE MESSAGE_BODY LIKE '%{GIFT\_DEADLINE}%'
    OR MESSAGE_BODY LIKE '%{SANTA\_MATCH\_DATE}%';

-- 2. Rename in message templates
UPDATE SS_MESSAGES
   SET MESSAGE_BODY = REPLACE(REPLACE(MESSAGE_BODY,
           '{GIFT_DEADLINE}',    '{DATE_GIFT_DEADLINE}'),
           '{SANTA_MATCH_DATE}', '{DATE_SANTA_MATCH}')
 WHERE MESSAGE_BODY LIKE '%{GIFT\_DEADLINE}%'
    OR MESSAGE_BODY LIKE '%{SANTA\_MATCH\_DATE}%';

-- 3. Rename in config descriptions (what the Config page shows)
UPDATE SS_CONFIG
   SET CONFIG_DESCRIPTION = REPLACE(REPLACE(CONFIG_DESCRIPTION,
           '{GIFT_DEADLINE}',    '{DATE_GIFT_DEADLINE}'),
           '{SANTA_MATCH_DATE}', '{DATE_SANTA_MATCH}')
 WHERE CONFIG_DESCRIPTION LIKE '%{GIFT\_DEADLINE}%'
    OR CONFIG_DESCRIPTION LIKE '%{SANTA\_MATCH\_DATE}%';

-- 4. Check: should return no rows
SELECT 'SS_CONFIG key' AS TBL, CONFIG_KEY AS ID FROM SS_CONFIG
 WHERE CONFIG_KEY IN ('GIFT_DEADLINE','SANTA_MATCH_DATE')
UNION ALL
SELECT 'SS_MESSAGES', MESSAGE_ID FROM SS_MESSAGES
 WHERE MESSAGE_BODY LIKE '%{GIFT\_DEADLINE}%' OR MESSAGE_BODY LIKE '%{SANTA\_MATCH\_DATE}%'
UNION ALL
SELECT 'SS_CONFIG', CONFIG_KEY FROM SS_CONFIG
 WHERE CONFIG_DESCRIPTION LIKE '%{GIFT\_DEADLINE}%' OR CONFIG_DESCRIPTION LIKE '%{SANTA\_MATCH\_DATE}%';

SET SQL_SAFE_UPDATES = 1;
