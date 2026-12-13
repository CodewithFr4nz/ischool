-- Add quarter labels to subject score activities and seed K-12 assessment types.
-- Run this in phpMyAdmin against ischool_portal after the subject scorebook migration.
USE ischool_portal;

SET @teacher_score_quarter_sql = IF(
  (SELECT COUNT(*)
   FROM information_schema.COLUMNS
   WHERE TABLE_SCHEMA = DATABASE()
     AND TABLE_NAME = 'teacher_score_items'
     AND COLUMN_NAME = 'quarter_number') = 0,
  'ALTER TABLE teacher_score_items ADD COLUMN quarter_number TINYINT UNSIGNED NULL AFTER score_type_id',
  'SELECT 1'
);
PREPARE teacher_score_quarter_statement FROM @teacher_score_quarter_sql;
EXECUTE teacher_score_quarter_statement;
DEALLOCATE PREPARE teacher_score_quarter_statement;

SET @teacher_score_quarter_index_sql = IF(
  (SELECT COUNT(*)
   FROM information_schema.STATISTICS
   WHERE TABLE_SCHEMA = DATABASE()
     AND TABLE_NAME = 'teacher_score_items'
     AND INDEX_NAME = 'uq_teacher_score_item_quarter') = 0,
  IF(
    (SELECT COUNT(*)
     FROM information_schema.STATISTICS
     WHERE TABLE_SCHEMA = DATABASE()
       AND TABLE_NAME = 'teacher_score_items'
       AND INDEX_NAME = 'uq_teacher_score_item') > 0,
    'ALTER TABLE teacher_score_items DROP INDEX uq_teacher_score_item, ADD UNIQUE KEY uq_teacher_score_item_quarter (subject_id, score_type_id, quarter_number, title)',
    'ALTER TABLE teacher_score_items ADD UNIQUE KEY uq_teacher_score_item_quarter (subject_id, score_type_id, quarter_number, title)'
  ),
  'SELECT 1'
);
PREPARE teacher_score_quarter_index_statement FROM @teacher_score_quarter_index_sql;
EXECUTE teacher_score_quarter_index_statement;
DEALLOCATE PREPARE teacher_score_quarter_index_statement;

-- Keep old Exam/Other categories so previously entered activities and scores remain intact.
-- New activities should use the quarter-specific K-12 assessment types below.
INSERT IGNORE INTO teacher_score_types (teacher_id, subject_id, type_name)
SELECT subjects.teacher_id, subjects.id, defaults.type_name
FROM teacher_subjects subjects
CROSS JOIN (
  SELECT 'Quiz' AS type_name
  UNION ALL SELECT 'Midterm Exam'
  UNION ALL SELECT 'Final Exam'
  UNION ALL SELECT 'Oral Presentation'
) AS defaults;

SELECT 'K-12 score quarters are ready.' AS migration_result;
