-- Store a passing threshold in points for each assessment.
-- Run this in phpMyAdmin against ischool_portal.
USE ischool_portal;

SET @assessment_passing_score_exists = (
  SELECT COUNT(*)
  FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE()
    AND TABLE_NAME = 'assessments'
    AND COLUMN_NAME = 'passing_score'
);

SET @assessment_passing_score_add_sql = IF(
  @assessment_passing_score_exists = 0,
  'ALTER TABLE assessments ADD COLUMN passing_score DECIMAL(8,2) NOT NULL DEFAULT 0 AFTER total_points',
  'SELECT 1'
);
PREPARE assessment_passing_score_add_statement FROM @assessment_passing_score_add_sql;
EXECUTE assessment_passing_score_add_statement;
DEALLOCATE PREPARE assessment_passing_score_add_statement;

SET @assessment_passing_score_backfill_sql = IF(
  @assessment_passing_score_exists = 0,
  'UPDATE assessments SET passing_score = ROUND(total_points * 0.75, 2)',
  'SELECT 1'
);
PREPARE assessment_passing_score_backfill_statement FROM @assessment_passing_score_backfill_sql;
EXECUTE assessment_passing_score_backfill_statement;
DEALLOCATE PREPARE assessment_passing_score_backfill_statement;

SELECT 'Assessment passing scores are ready.' AS migration_result;
  