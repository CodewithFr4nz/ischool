-- Adds term-based class-record metadata without changing legacy quarter data.
-- Run in phpMyAdmin against ischool_portal after migrate_teacher_subject_scorebook.sql
-- and migrate_teacher_score_quarters.sql. Safe to rerun; existing quarter rows are preserved.
USE ischool_portal;

SET @class_record_sql = IF(
  (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'teacher_score_items' AND COLUMN_NAME = 'term_number') = 0,
  'ALTER TABLE teacher_score_items ADD COLUMN term_number TINYINT UNSIGNED NULL AFTER quarter_number',
  'SELECT 1'
);
PREPARE class_record_stmt FROM @class_record_sql; EXECUTE class_record_stmt; DEALLOCATE PREPARE class_record_stmt;

SET @class_record_sql = IF(
  (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'teacher_score_items' AND COLUMN_NAME = 'school_year') = 0,
  'ALTER TABLE teacher_score_items ADD COLUMN school_year VARCHAR(9) NULL AFTER term_number',
  'SELECT 1'
);
PREPARE class_record_stmt FROM @class_record_sql; EXECUTE class_record_stmt; DEALLOCATE PREPARE class_record_stmt;

SET @class_record_sql = IF(
  (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'teacher_score_items' AND COLUMN_NAME = 'grade_component') = 0,
  'ALTER TABLE teacher_score_items ADD COLUMN grade_component ENUM(''WW'',''PT'',''EX'') NULL AFTER school_year',
  'SELECT 1'
);
PREPARE class_record_stmt FROM @class_record_sql; EXECUTE class_record_stmt; DEALLOCATE PREPARE class_record_stmt;

SET @class_record_sql = IF(
  (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'assessments' AND COLUMN_NAME = 'term_number') = 0,
  'ALTER TABLE assessments ADD COLUMN term_number TINYINT UNSIGNED NULL AFTER due_date',
  'SELECT 1'
);
PREPARE class_record_stmt FROM @class_record_sql; EXECUTE class_record_stmt; DEALLOCATE PREPARE class_record_stmt;

SET @class_record_sql = IF(
  (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'assessments' AND COLUMN_NAME = 'school_year') = 0,
  'ALTER TABLE assessments ADD COLUMN school_year VARCHAR(9) NULL AFTER term_number',
  'SELECT 1'
);
PREPARE class_record_stmt FROM @class_record_sql; EXECUTE class_record_stmt; DEALLOCATE PREPARE class_record_stmt;

SET @class_record_sql = IF(
  (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'assessments' AND COLUMN_NAME = 'grade_component') = 0,
  'ALTER TABLE assessments ADD COLUMN grade_component ENUM(''WW'',''PT'',''EX'') NULL AFTER school_year',
  'SELECT 1'
);
PREPARE class_record_stmt FROM @class_record_sql; EXECUTE class_record_stmt; DEALLOCATE PREPARE class_record_stmt;

CREATE TABLE IF NOT EXISTS teacher_class_record_weights (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  teacher_id BIGINT UNSIGNED NOT NULL,
  school_year VARCHAR(9) NOT NULL,
  grade_level VARCHAR(40) NOT NULL,
  subject_id BIGINT UNSIGNED NOT NULL,
  profile_key VARCHAR(40) NOT NULL,
  written_work_weight DECIMAL(5,2) NOT NULL,
  performance_task_weight DECIMAL(5,2) NOT NULL,
  examination_weight DECIMAL(5,2) NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_teacher_class_record_weight (teacher_id, school_year, grade_level, subject_id),
  KEY idx_teacher_class_record_weight_subject (subject_id),
  CONSTRAINT fk_class_record_weight_teacher FOREIGN KEY (teacher_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_class_record_weight_subject FOREIGN KEY (subject_id) REFERENCES teacher_subjects(id) ON DELETE CASCADE
) ENGINE=InnoDB;

SELECT 'Term-based Class Record metadata is ready. Existing quarter values were preserved.' AS migration_result;
