-- ============================================================
-- PRD setup 2: compare HLDEV and HLPRD after the Workbench import
-- Run in MySQL Workbench, connected as root. Read-only.
-- ============================================================

-- 1. Same tables in both? Any row here is a table missing on one side.
SELECT 'missing in HLPRD' AS problem, d.TABLE_NAME
  FROM information_schema.TABLES d
 WHERE d.TABLE_SCHEMA = 'HLDEV'
   AND d.TABLE_NAME NOT IN (SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA = 'HLPRD')
UNION ALL
SELECT 'extra in HLPRD', p.TABLE_NAME
  FROM information_schema.TABLES p
 WHERE p.TABLE_SCHEMA = 'HLPRD'
   AND p.TABLE_NAME NOT IN (SELECT TABLE_NAME FROM information_schema.TABLES WHERE TABLE_SCHEMA = 'HLDEV');

-- 2. Same foreign keys and check constraints? Expect equal counts.
SELECT CONSTRAINT_SCHEMA, CONSTRAINT_TYPE, COUNT(*) AS how_many
  FROM information_schema.TABLE_CONSTRAINTS
 WHERE CONSTRAINT_SCHEMA IN ('HLDEV', 'HLPRD')
 GROUP BY CONSTRAINT_SCHEMA, CONSTRAINT_TYPE
 ORDER BY CONSTRAINT_TYPE, CONSTRAINT_SCHEMA;

-- 3. Row counts side by side (run BEFORE the cleanup script — they should match)
SELECT 'SS_USERS'           AS tbl, (SELECT COUNT(*) FROM HLDEV.SS_USERS)           AS hldev, (SELECT COUNT(*) FROM HLPRD.SS_USERS)           AS hlprd UNION ALL
SELECT 'SS_ROLES',                  (SELECT COUNT(*) FROM HLDEV.SS_ROLES),                    (SELECT COUNT(*) FROM HLPRD.SS_ROLES)                    UNION ALL
SELECT 'SS_USER_ROLES',             (SELECT COUNT(*) FROM HLDEV.SS_USER_ROLES),               (SELECT COUNT(*) FROM HLPRD.SS_USER_ROLES)               UNION ALL
SELECT 'SS_CONFIG',                 (SELECT COUNT(*) FROM HLDEV.SS_CONFIG),                   (SELECT COUNT(*) FROM HLPRD.SS_CONFIG)                   UNION ALL
SELECT 'SS_MESSAGES',               (SELECT COUNT(*) FROM HLDEV.SS_MESSAGES),                 (SELECT COUNT(*) FROM HLPRD.SS_MESSAGES)                 UNION ALL
SELECT 'SS_MESSAGE_ROLES',          (SELECT COUNT(*) FROM HLDEV.SS_MESSAGE_ROLES),            (SELECT COUNT(*) FROM HLPRD.SS_MESSAGE_ROLES)            UNION ALL
SELECT 'SS_GIFTS',                  (SELECT COUNT(*) FROM HLDEV.SS_GIFTS),                    (SELECT COUNT(*) FROM HLPRD.SS_GIFTS)                    UNION ALL
SELECT 'SS_MATCHES',                (SELECT COUNT(*) FROM HLDEV.SS_MATCHES),                  (SELECT COUNT(*) FROM HLPRD.SS_MATCHES)                  UNION ALL
SELECT 'SS_WISHLIST_ACCESS',        (SELECT COUNT(*) FROM HLDEV.SS_WISHLIST_ACCESS),          (SELECT COUNT(*) FROM HLPRD.SS_WISHLIST_ACCESS)          UNION ALL
SELECT 'SS_USER_PREFS',             (SELECT COUNT(*) FROM HLDEV.SS_USER_PREFS),               (SELECT COUNT(*) FROM HLPRD.SS_USER_PREFS)               UNION ALL
SELECT 'SS_MESSAGE_LOG',            (SELECT COUNT(*) FROM HLDEV.SS_MESSAGE_LOG),              (SELECT COUNT(*) FROM HLPRD.SS_MESSAGE_LOG)              UNION ALL
SELECT 'SS_PASSWORD_RESETS',        (SELECT COUNT(*) FROM HLDEV.SS_PASSWORD_RESETS),          (SELECT COUNT(*) FROM HLPRD.SS_PASSWORD_RESETS)          UNION ALL
SELECT 'SS_REMEMBER_TOKENS',        (SELECT COUNT(*) FROM HLDEV.SS_REMEMBER_TOKENS),          (SELECT COUNT(*) FROM HLPRD.SS_REMEMBER_TOKENS);

-- 4. Recent schema changes made it across (expect 1 row each)
SELECT TABLE_SCHEMA, TABLE_NAME, COLUMN_NAME
  FROM information_schema.COLUMNS
 WHERE TABLE_SCHEMA = 'HLPRD'
   AND ((TABLE_NAME = 'SS_PASSWORD_RESETS' AND COLUMN_NAME = 'PURPOSE')
     OR (TABLE_NAME = 'SS_WISHLIST_ACCESS' AND COLUMN_NAME = 'CAN_EDIT'));
