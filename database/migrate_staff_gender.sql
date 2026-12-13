-- Store the male/female classification used for staff dashboard greetings.
-- Run this in phpMyAdmin against ischool_portal before using the updated app.
USE ischool_portal;

SELECT COUNT(*) INTO @has_gender
FROM information_schema.COLUMNS
WHERE TABLE_SCHEMA = DATABASE()
  AND TABLE_NAME = 'users'
  AND COLUMN_NAME = 'gender';

SET @migration_sql = IF(
  @has_gender = 0,
  'ALTER TABLE users ADD COLUMN gender ENUM(''male'',''female'') NULL AFTER full_name',
  'SELECT ''Staff gender classification is already configured.'' AS migration_result'
);
PREPARE migration_statement FROM @migration_sql;
EXECUTE migration_statement;
DEALLOCATE PREPARE migration_statement;

SELECT COUNT(*) INTO @has_old_greeting_title
FROM information_schema.COLUMNS
WHERE TABLE_SCHEMA = DATABASE()
  AND TABLE_NAME = 'users'
  AND COLUMN_NAME = 'greeting_title';

SET @migration_sql = IF(
  @has_old_greeting_title > 0,
  'UPDATE users SET gender = CASE greeting_title WHEN ''Mr.'' THEN ''male'' WHEN ''Ms.'' THEN ''female'' END WHERE gender IS NULL AND greeting_title IN (''Mr.'',''Ms.'')',
  'SELECT ''No earlier greeting titles to carry over.'' AS migration_result'
);
PREPARE migration_statement FROM @migration_sql;
EXECUTE migration_statement;
DEALLOCATE PREPARE migration_statement;

SELECT 'Staff gender classifications are ready. Saved dashboard titles were carried over when present.' AS migration_result;
