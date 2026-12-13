-- Add coordinator and school-head review stages for generated ILAW lesson plans.
-- Run this in phpMyAdmin against ischool_portal before using the review workflow.
USE ischool_portal;

-- Preserve the legacy parent enum value if an earlier database still contains it.
SET @has_legacy_parent_role = (
  SELECT COUNT(*) FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND COLUMN_NAME = 'role' AND COLUMN_TYPE LIKE '%parent%'
);
SET @coordinator_role_sql = IF(
  @has_legacy_parent_role > 0,
  "ALTER TABLE users MODIFY role ENUM('learner','teacher','school_head','subject_coordinator','parent') NOT NULL",
  "ALTER TABLE users MODIFY role ENUM('learner','teacher','school_head','subject_coordinator') NOT NULL"
);
PREPARE coordinator_role_statement FROM @coordinator_role_sql;
EXECUTE coordinator_role_statement;
DEALLOCATE PREPARE coordinator_role_statement;

SET @lesson_workflow_sql = IF(
  (SELECT COUNT(*) FROM information_schema.COLUMNS
   WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'lesson_plans' AND COLUMN_NAME = 'workflow_status') = 0,
  "ALTER TABLE lesson_plans ADD COLUMN workflow_status ENUM('draft','coordinator_review','teacher_revision','school_head_review','approved') NOT NULL DEFAULT 'draft' AFTER ilaw_content",
  'SELECT 1'
);
PREPARE lesson_workflow_statement FROM @lesson_workflow_sql;
EXECUTE lesson_workflow_statement;
DEALLOCATE PREPARE lesson_workflow_statement;

SET @lesson_workflow_index_sql = IF(
  (SELECT COUNT(*) FROM information_schema.STATISTICS
   WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'lesson_plans' AND INDEX_NAME = 'idx_lesson_workflow_status') = 0,
  'ALTER TABLE lesson_plans ADD INDEX idx_lesson_workflow_status (workflow_status, updated_at)',
  'SELECT 1'
);
PREPARE lesson_workflow_index_statement FROM @lesson_workflow_index_sql;
EXECUTE lesson_workflow_index_statement;
DEALLOCATE PREPARE lesson_workflow_index_statement;

CREATE TABLE IF NOT EXISTS subject_coordinator_subjects (
  coordinator_id BIGINT UNSIGNED NOT NULL,
  subject_name VARCHAR(100) NOT NULL,
  assigned_by BIGINT UNSIGNED NOT NULL,
  assigned_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (coordinator_id, subject_name),
  KEY idx_coordinator_subject_name (subject_name),
  CONSTRAINT fk_coordinator_subjects_coordinator FOREIGN KEY (coordinator_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_coordinator_subjects_assigner FOREIGN KEY (assigned_by) REFERENCES users(id) ON DELETE RESTRICT
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS lesson_plan_reviews (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  lesson_plan_id BIGINT UNSIGNED NOT NULL,
  reviewer_id BIGINT UNSIGNED NOT NULL,
  action VARCHAR(40) NOT NULL,
  from_status VARCHAR(32) NOT NULL,
  to_status VARCHAR(32) NOT NULL,
  comment TEXT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_lesson_plan_reviews_plan (lesson_plan_id, created_at),
  KEY idx_lesson_plan_reviews_reviewer (reviewer_id, created_at),
  CONSTRAINT fk_lesson_plan_reviews_plan FOREIGN KEY (lesson_plan_id) REFERENCES lesson_plans(id) ON DELETE CASCADE,
  CONSTRAINT fk_lesson_plan_reviews_reviewer FOREIGN KEY (reviewer_id) REFERENCES users(id) ON DELETE RESTRICT
) ENGINE=InnoDB;

SELECT 'Lesson plan coordinator and school-head review workflow is ready.' AS migration_result;
