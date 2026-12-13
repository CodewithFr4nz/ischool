-- Add durable storage for generated MATATAG ILAW lesson-plan details.
-- Run this in phpMyAdmin against ischool_portal for an existing installation.
USE ischool_portal;

SET @ilaw_content_sql = IF(
  (SELECT COUNT(*)
   FROM information_schema.COLUMNS
   WHERE TABLE_SCHEMA = DATABASE()
     AND TABLE_NAME = 'lesson_plans'
     AND COLUMN_NAME = 'ilaw_content') = 0,
  'ALTER TABLE lesson_plans ADD COLUMN ilaw_content MEDIUMTEXT NULL AFTER objectives',
  'SELECT 1'
);
PREPARE ilaw_content_statement FROM @ilaw_content_sql;
EXECUTE ilaw_content_statement;
DEALLOCATE PREPARE ilaw_content_statement;

SELECT 'MATATAG ILAW lesson-plan storage is ready.' AS migration_result;

CREATE TABLE IF NOT EXISTS teacher_ilaw_drafts (
  teacher_id BIGINT UNSIGNED NOT NULL,
  draft_content MEDIUMTEXT NOT NULL,
  reference_filename VARCHAR(255) NULL,
  reference_mime VARCHAR(100) NULL,
  reference_data MEDIUMBLOB NULL,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (teacher_id),
  CONSTRAINT fk_teacher_ilaw_drafts_teacher FOREIGN KEY (teacher_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

SELECT 'Teacher ILAW draft autosave is ready.' AS migration_result;
