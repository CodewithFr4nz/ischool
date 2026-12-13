-- Online learner assessment delivery, approved lesson slide decks, and offline drafts.
-- Run once in phpMyAdmin against ischool_portal after the SF1 class roster, lesson workflow,
-- assessment phase, passing-score, and manual assessment builder migrations.
USE ischool_portal;

CREATE TABLE IF NOT EXISTS teacher_lesson_presentations (
  lesson_plan_id BIGINT UNSIGNED NOT NULL,
  teacher_id BIGINT UNSIGNED NOT NULL,
  original_filename VARCHAR(255) NOT NULL,
  file_size INT UNSIGNED NOT NULL,
  file_data MEDIUMBLOB NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (lesson_plan_id),
  KEY idx_teacher_lesson_presentations_teacher (teacher_id, updated_at),
  CONSTRAINT fk_teacher_lesson_presentations_lesson FOREIGN KEY (lesson_plan_id) REFERENCES lesson_plans(id) ON DELETE CASCADE,
  CONSTRAINT fk_teacher_lesson_presentations_teacher FOREIGN KEY (teacher_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS assessment_class_targets (
  assessment_id BIGINT UNSIGNED NOT NULL,
  teacher_id BIGINT UNSIGNED NOT NULL,
  class_id BIGINT UNSIGNED NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (assessment_id, class_id),
  KEY idx_assessment_class_targets_class (class_id, assessment_id),
  KEY idx_assessment_class_targets_teacher (teacher_id, assessment_id),
  CONSTRAINT fk_assessment_class_targets_assessment FOREIGN KEY (assessment_id) REFERENCES assessments(id) ON DELETE CASCADE,
  CONSTRAINT fk_assessment_class_targets_teacher FOREIGN KEY (teacher_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_assessment_class_targets_class FOREIGN KEY (class_id) REFERENCES teacher_classes(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS learner_assessment_attempts (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  assessment_id BIGINT UNSIGNED NOT NULL,
  learner_user_id BIGINT UNSIGNED NOT NULL,
  attempt_status ENUM('draft','submitted') NOT NULL DEFAULT 'draft',
  auto_score DECIMAL(8,2) NULL,
  submitted_at DATETIME NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_learner_assessment_attempt (assessment_id, learner_user_id),
  KEY idx_learner_attempts_learner_status (learner_user_id, attempt_status, updated_at),
  CONSTRAINT fk_learner_assessment_attempts_assessment FOREIGN KEY (assessment_id) REFERENCES assessments(id) ON DELETE CASCADE,
  CONSTRAINT fk_learner_assessment_attempts_learner FOREIGN KEY (learner_user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS learner_assessment_answers (
  attempt_id BIGINT UNSIGNED NOT NULL,
  item_id BIGINT UNSIGNED NOT NULL,
  response_text MEDIUMTEXT NOT NULL,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (attempt_id, item_id),
  KEY idx_learner_assessment_answers_item (item_id),
  CONSTRAINT fk_learner_assessment_answers_attempt FOREIGN KEY (attempt_id) REFERENCES learner_assessment_attempts(id) ON DELETE CASCADE,
  CONSTRAINT fk_learner_assessment_answers_item FOREIGN KEY (item_id) REFERENCES assessment_items(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SELECT 'Learner assessment delivery is ready.' AS migration_result;
