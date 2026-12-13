-- Allow teachers to manage the type and phase choices used by their assessments.
-- Apply after migrate_assessment_phase.sql so assessments.assessment_phase exists.
USE ischool_portal;

CREATE TABLE IF NOT EXISTS teacher_assessment_options (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  teacher_id BIGINT UNSIGNED NOT NULL,
  option_group ENUM('type','phase') NOT NULL,
  option_value VARCHAR(80) NOT NULL,
  option_label VARCHAR(80) NOT NULL,
  sort_order SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_teacher_assessment_option (teacher_id, option_group, option_value),
  KEY idx_teacher_assessment_options (teacher_id, option_group, is_active, sort_order),
  CONSTRAINT fk_teacher_assessment_options_teacher FOREIGN KEY (teacher_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

ALTER TABLE assessments
  MODIFY assessment_type VARCHAR(80) NOT NULL DEFAULT 'quiz',
  MODIFY assessment_phase VARCHAR(80) NOT NULL DEFAULT 'practice';

INSERT IGNORE INTO teacher_assessment_options (teacher_id, option_group, option_value, option_label, sort_order)
SELECT u.id, option_seed.option_group, option_seed.option_value, option_seed.option_label, option_seed.sort_order
FROM users u
CROSS JOIN (
  SELECT 'type' AS option_group, 'quiz' AS option_value, 'Quiz' AS option_label, 10 AS sort_order UNION ALL
  SELECT 'type', 'exam', 'Examination', 20 UNION ALL
  SELECT 'phase', 'formative', 'Formative', 10 UNION ALL
  SELECT 'phase', 'summative', 'Summative', 20 UNION ALL
  SELECT 'phase', 'practice', 'Practice', 30 UNION ALL
  SELECT 'phase', 'pre_test', 'Pre-test', 40 UNION ALL
  SELECT 'phase', 'post_test', 'Post-test', 50
) option_seed
WHERE u.role = 'teacher';
