-- Remove the legacy parent role and account-link table from an earlier schema.
-- Run this in phpMyAdmin after selecting/importing the ischool_portal database.
-- Existing rows are preserved. If parent-role users remain, this migration
-- skips both schema changes so those accounts and their links are not orphaned.
USE ischool_portal;

SELECT COUNT(*) INTO @legacy_parent_users
FROM users
WHERE role = 'parent';

SET @migration_sql = IF(
  @legacy_parent_users = 0,
  'ALTER TABLE users MODIFY COLUMN role ENUM(''learner'',''teacher'',''school_head'') NOT NULL',
  'SELECT ''Skipped schema changes: legacy parent-role users still exist. No account data was deleted.'' AS migration_result'
);
PREPARE migration_statement FROM @migration_sql;
EXECUTE migration_statement;
DEALLOCATE PREPARE migration_statement;

SET @migration_sql = IF(
  @legacy_parent_users = 0,
  'DROP TABLE IF EXISTS parent_learner_links',
  'SELECT ''Parent account-link table retained until legacy parent accounts are resolved.'' AS migration_result'
);
PREPARE migration_statement FROM @migration_sql;
EXECUTE migration_statement;
DEALLOCATE PREPARE migration_statement;

SELECT 'Migration complete. Parent accounts are not part of the current schema; learners and their parents use learner accounts.' AS migration_result
WHERE @legacy_parent_users = 0;
