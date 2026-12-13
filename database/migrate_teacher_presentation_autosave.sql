-- Persist generated lesson presentations so teachers can reopen them from any page/device.
-- Run once in phpMyAdmin against ischool_portal.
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

CREATE TABLE IF NOT EXISTS teacher_lesson_presentation_storyboards (
  lesson_plan_id BIGINT UNSIGNED NOT NULL,
  teacher_id BIGINT UNSIGNED NOT NULL,
  slides_json MEDIUMTEXT NOT NULL,
  reviewed_at DATETIME(3) NULL,
  created_at TIMESTAMP(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3),
  updated_at TIMESTAMP(3) NOT NULL DEFAULT CURRENT_TIMESTAMP(3) ON UPDATE CURRENT_TIMESTAMP(3),
  PRIMARY KEY (lesson_plan_id),
  KEY idx_teacher_presentation_storyboards_teacher (teacher_id, updated_at),
  CONSTRAINT fk_teacher_presentation_storyboards_lesson FOREIGN KEY (lesson_plan_id) REFERENCES lesson_plans(id) ON DELETE CASCADE,
  CONSTRAINT fk_teacher_presentation_storyboards_teacher FOREIGN KEY (teacher_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SELECT 'Automatic lesson presentation storage is ready.' AS migration_result;
