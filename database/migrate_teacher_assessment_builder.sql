-- Manual assessment authoring and optional TOS-linked assessment drafts.
-- Run after database/migrate_teacher_term_tos.sql in phpMyAdmin against ischool_portal.
USE ischool_portal;

ALTER TABLE assessments
  ADD COLUMN assessment_status ENUM('draft','published') NOT NULL DEFAULT 'published' AFTER due_date,
  ADD COLUMN teacher_term_tos_id BIGINT UNSIGNED NULL AFTER assessment_status,
  ADD KEY idx_assessments_teacher_status (teacher_id, assessment_status, created_at),
  ADD KEY idx_assessments_term_tos (teacher_term_tos_id),
  ADD CONSTRAINT fk_assessments_teacher_term_tos FOREIGN KEY (teacher_term_tos_id) REFERENCES teacher_term_tos(id) ON DELETE SET NULL;

ALTER TABLE assessment_items
  MODIFY COLUMN cognitive_level ENUM('remember','understand','apply','analyze','evaluate','create') NOT NULL DEFAULT 'understand',
  ADD COLUMN question_type ENUM('multiple_choice','true_false','matching','short_answer','essay') NOT NULL DEFAULT 'short_answer' AFTER points,
  ADD COLUMN choices_json MEDIUMTEXT NULL AFTER question_type,
  ADD COLUMN answer_key TEXT NULL AFTER choices_json,
  ADD COLUMN scoring_rubric TEXT NULL AFTER answer_key,
  ADD COLUMN generation_source ENUM('manual','gemini','template') NOT NULL DEFAULT 'template' AFTER scoring_rubric;

SELECT 'Manual assessment builder fields are ready.' AS migration_result;
