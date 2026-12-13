-- Enable LRN sign-in for learner accounts while keeping staff email sign-in.
-- Run this once in phpMyAdmin against ischool_portal before using the updated app.
-- Existing account emails are preserved. New learner accounts store their LRN
-- in learner_profiles and leave users.email NULL.
USE ischool_portal;

SELECT COUNT(*) INTO @duplicate_lrn_groups
FROM (
  SELECT learner_reference
  FROM learner_profiles
  WHERE learner_reference IS NOT NULL
  GROUP BY learner_reference
  HAVING COUNT(*) > 1
) AS duplicate_lrns;

SELECT COALESCE(MAX(IS_NULLABLE = 'NO'), 0) INTO @email_required
FROM information_schema.COLUMNS
WHERE TABLE_SCHEMA = DATABASE()
  AND TABLE_NAME = 'users'
  AND COLUMN_NAME = 'email';

SELECT COUNT(*) INTO @has_lrn_unique_index
FROM information_schema.STATISTICS
WHERE TABLE_SCHEMA = DATABASE()
  AND TABLE_NAME = 'learner_profiles'
  AND INDEX_NAME = 'uq_learner_reference'
  AND NON_UNIQUE = 0;

SET @migration_sql = IF(
  @duplicate_lrn_groups = 0 AND @email_required = 1,
  'ALTER TABLE users MODIFY COLUMN email VARCHAR(190) NULL',
  'SELECT ''Email column already supports learner accounts or migration skipped due to duplicate LRNs.'' AS migration_result'
);
PREPARE migration_statement FROM @migration_sql;
EXECUTE migration_statement;
DEALLOCATE PREPARE migration_statement;

SET @migration_sql = IF(
  @duplicate_lrn_groups = 0 AND @has_lrn_unique_index = 0,
  'ALTER TABLE learner_profiles ADD UNIQUE KEY uq_learner_reference (learner_reference)',
  'SELECT ''LRN uniqueness is already configured or migration skipped due to duplicate LRNs.'' AS migration_result'
);
PREPARE migration_statement FROM @migration_sql;
EXECUTE migration_statement;
DEALLOCATE PREPARE migration_statement;

SELECT 'Migration complete. Learners can sign in with a unique LRN; teachers and school heads continue using email.' AS migration_result
WHERE @duplicate_lrn_groups = 0;

SELECT 'Migration skipped because duplicate learner reference numbers exist. Resolve duplicate LRNs, then run this migration again.' AS migration_result
WHERE @duplicate_lrn_groups > 0;
