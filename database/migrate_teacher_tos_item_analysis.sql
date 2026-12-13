-- Store class-specific item results linked to a teacher-owned term TOS.
-- Apply after migrate_teacher_term_tos.sql, migrate_teacher_attendance_workflow.sql,
-- and migrate_teacher_sf1_classes.sql.
USE ischool_portal;

CREATE TABLE IF NOT EXISTS teacher_tos_item_analyses (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  teacher_id BIGINT UNSIGNED NOT NULL,
  tos_id BIGINT UNSIGNED NOT NULL,
  class_id BIGINT UNSIGNED NOT NULL,
  item_competencies_json MEDIUMTEXT NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_teacher_tos_item_analysis (teacher_id, tos_id, class_id),
  KEY idx_teacher_tos_item_analysis_updated (teacher_id, updated_at),
  CONSTRAINT fk_teacher_tos_item_analysis_teacher FOREIGN KEY (teacher_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_teacher_tos_item_analysis_tos FOREIGN KEY (tos_id) REFERENCES teacher_term_tos(id) ON DELETE CASCADE,
  CONSTRAINT fk_teacher_tos_item_analysis_class FOREIGN KEY (class_id) REFERENCES teacher_classes(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS teacher_tos_item_analysis_responses (
  analysis_id BIGINT UNSIGNED NOT NULL,
  learner_user_id BIGINT UNSIGNED NOT NULL,
  answers_json MEDIUMTEXT NOT NULL,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (analysis_id, learner_user_id),
  KEY idx_teacher_tos_item_analysis_response_learner (learner_user_id),
  CONSTRAINT fk_teacher_tos_item_analysis_responses_analysis FOREIGN KEY (analysis_id) REFERENCES teacher_tos_item_analyses(id) ON DELETE CASCADE,
  CONSTRAINT fk_teacher_tos_item_analysis_responses_learner FOREIGN KEY (learner_user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

SELECT 'TOS-linked test item analysis is ready.' AS migration_result;
