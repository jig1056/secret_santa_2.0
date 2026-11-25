-- ============================================================
-- PRD setup 1: make sure the app's MySQL user can use HLPRD
-- Run in MySQL Workbench, connected as root.
--
-- Prd reads its DB login from Infisical environment "prod",
-- keys HLDEV_MYSQL_DB_USER / HLDEV_MYSQL_DB_PWD. Put that user name
-- in place of <APP_USER> below (and its host, usually '%').
-- ============================================================

-- 1. HLPRD exists and is utf8mb4 / utf8mb4_unicode_ci (same as HLDEV)
SELECT SCHEMA_NAME, DEFAULT_CHARACTER_SET_NAME, DEFAULT_COLLATION_NAME
  FROM information_schema.SCHEMATA
 WHERE SCHEMA_NAME IN ('HLDEV', 'HLPRD');

-- If HLPRD shows a different collation, fix it (before importing):
-- ALTER DATABASE HLPRD CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;

-- 2. Which hosts the app user exists for
SELECT User, Host FROM mysql.user WHERE User = '<APP_USER>';

-- 3. What it can do — look for a line mentioning `HLPRD`.* (or *.*)
SHOW GRANTS FOR '<APP_USER>'@'%';

-- 4. Only if step 3 shows no HLPRD access: the app needs read/write on data only.
-- GRANT SELECT, INSERT, UPDATE, DELETE ON HLPRD.* TO '<APP_USER>'@'%';
