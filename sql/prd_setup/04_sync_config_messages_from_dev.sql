-- ============================================================
-- PRD sync: copy selected config keys and message templates
-- from HLDEV to HLPRD.
-- Run in MySQL Workbench, connected as root (both databases are on
-- the same server, so this copies directly — no export file needed).
--
-- Differences found on 2026-11-29:
--   SS_CONFIG    APP_VERSION                 dev 2.9  / prd 2.8
--                DATE_GIFT_DEADLINE          different dates
--                DATE_SANTA_MATCH            different dates
--                MSG_HOME_EMPTY_WISHLIST     only on dev
--                MSG_HOME_SANTA_CHOSEN       only on dev
--                MSG_HOME_SANTA_PENDING      only on dev
--                HOME_MSG_* (3 keys)         only on prd (unused, optional delete)
--                DEBUG_FLAG                  NOT copied (dev true / prd false)
--   SS_MESSAGES  ss_welcome_message          name + body differ
--                PREVIEW_MESSAGE             body differs
--
-- Edit the two lists in step 1 to add or remove anything.
-- Safe to run more than once.
-- ============================================================
SET SQL_SAFE_UPDATES = 0;

-- ------------------------------------------------------------
-- 1. What to copy
-- ------------------------------------------------------------
DROP TEMPORARY TABLE IF EXISTS tmp_sync_keys;
CREATE TEMPORARY TABLE tmp_sync_keys (K VARCHAR(100) COLLATE utf8mb4_unicode_ci PRIMARY KEY);
INSERT INTO tmp_sync_keys VALUES
    ('APP_VERSION'),
    ('DATE_GIFT_DEADLINE'),
    ('DATE_SANTA_MATCH'),
    ('MSG_HOME_EMPTY_WISHLIST'),
    ('MSG_HOME_SANTA_CHOSEN'),
    ('MSG_HOME_SANTA_PENDING');

DROP TEMPORARY TABLE IF EXISTS tmp_sync_msgs;
CREATE TEMPORARY TABLE tmp_sync_msgs (K VARCHAR(50) COLLATE utf8mb4_unicode_ci PRIMARY KEY);
INSERT INTO tmp_sync_msgs VALUES
    ('ss_welcome_message'),
    ('PREVIEW_MESSAGE');

-- ------------------------------------------------------------
-- 2. Preview: dev value vs current prd value (NULL = not on prd yet)
-- ------------------------------------------------------------
SELECT d.CONFIG_KEY, d.CONFIG_VALUE AS DEV_VALUE, p.CONFIG_VALUE AS PRD_VALUE
  FROM HLDEV.SS_CONFIG d
  JOIN tmp_sync_keys t ON t.K = d.CONFIG_KEY
  LEFT JOIN HLPRD.SS_CONFIG p ON p.CONFIG_KEY = d.CONFIG_KEY
 ORDER BY d.CONFIG_KEY;

SELECT d.MESSAGE_ID, d.MESSAGE_NAME AS DEV_NAME, p.MESSAGE_NAME AS PRD_NAME,
       LEFT(d.MESSAGE_BODY, 80) AS DEV_BODY_START, LEFT(p.MESSAGE_BODY, 80) AS PRD_BODY_START
  FROM HLDEV.SS_MESSAGES d
  JOIN tmp_sync_msgs t ON t.K = d.MESSAGE_ID
  LEFT JOIN HLPRD.SS_MESSAGES p ON p.MESSAGE_ID = d.MESSAGE_ID;

-- ------------------------------------------------------------
-- 3. Copy (insert new, overwrite existing)
-- ------------------------------------------------------------
START TRANSACTION;

INSERT INTO HLPRD.SS_CONFIG (CONFIG_KEY, CONFIG_VALUE, CONFIG_DESCRIPTION)
SELECT * FROM (
    SELECT d.CONFIG_KEY, d.CONFIG_VALUE, d.CONFIG_DESCRIPTION
      FROM HLDEV.SS_CONFIG d
      JOIN tmp_sync_keys t ON t.K = d.CONFIG_KEY
) AS src
ON DUPLICATE KEY UPDATE
    CONFIG_VALUE       = src.CONFIG_VALUE,
    CONFIG_DESCRIPTION = src.CONFIG_DESCRIPTION;

INSERT INTO HLPRD.SS_MESSAGES (MESSAGE_ID, MESSAGE_NAME, MESSAGE_BODY, IS_INTERNAL)
SELECT * FROM (
    SELECT d.MESSAGE_ID, d.MESSAGE_NAME, d.MESSAGE_BODY, d.IS_INTERNAL
      FROM HLDEV.SS_MESSAGES d
      JOIN tmp_sync_msgs t ON t.K = d.MESSAGE_ID
) AS src
ON DUPLICATE KEY UPDATE
    MESSAGE_NAME = src.MESSAGE_NAME,
    MESSAGE_BODY = src.MESSAGE_BODY,
    IS_INTERNAL  = src.IS_INTERNAL;

COMMIT;

-- ------------------------------------------------------------
-- 4. Optional: remove the unused HOME_MSG_* keys from prd
--    (the home page no longer shows them; dev already removed them)
-- ------------------------------------------------------------
-- DELETE FROM HLPRD.SS_CONFIG
--  WHERE CONFIG_KEY IN ('HOME_MSG_SECRET_SANTA','HOME_MSG_WISHLIST_GIFTER','HOME_MSG_WISHLIST_ONLY');

-- ------------------------------------------------------------
-- 5. Check: should return no rows (everything selected now matches)
-- ------------------------------------------------------------
SELECT 'config' AS TBL, d.CONFIG_KEY AS ID
  FROM HLDEV.SS_CONFIG d
  JOIN tmp_sync_keys t ON t.K = d.CONFIG_KEY
  LEFT JOIN HLPRD.SS_CONFIG p ON p.CONFIG_KEY = d.CONFIG_KEY
 WHERE p.CONFIG_KEY IS NULL OR NOT (p.CONFIG_VALUE <=> d.CONFIG_VALUE)
UNION ALL
SELECT 'message', d.MESSAGE_ID
  FROM HLDEV.SS_MESSAGES d
  JOIN tmp_sync_msgs t ON t.K = d.MESSAGE_ID
  LEFT JOIN HLPRD.SS_MESSAGES p ON p.MESSAGE_ID = d.MESSAGE_ID
 WHERE p.MESSAGE_ID IS NULL OR NOT (p.MESSAGE_BODY <=> d.MESSAGE_BODY)
                            OR NOT (p.MESSAGE_NAME <=> d.MESSAGE_NAME);

DROP TEMPORARY TABLE IF EXISTS tmp_sync_keys;
DROP TEMPORARY TABLE IF EXISTS tmp_sync_msgs;
SET SQL_SAFE_UPDATES = 1;
