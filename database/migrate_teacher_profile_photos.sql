-- Save teacher profile photo paths on the teacher account.
-- Run this in phpMyAdmin against ischool_portal before using profile photo uploads.
USE ischool_portal;

SELECT COUNT(*) INTO @has_profile_photo
FROM information_schema.COLUMNS
WHERE TABLE_SCHEMA = DATABASE()
  AND TABLE_NAME = 'users'
  AND COLUMN_NAME = 'profile_photo';

SET @migration_sql = IF(
  @has_profile_photo = 0,
  'ALTER TABLE users ADD COLUMN profile_photo VARCHAR(255) NULL AFTER gender',
  'SELECT ''Teacher profile photos are already configured.'' AS migration_result'
);
PREPARE migration_statement FROM @migration_sql;
EXECUTE migration_statement;
DEALLOCATE PREPARE migration_statement;

SELECT 'Teacher profile photo storage is ready.' AS migration_result;
