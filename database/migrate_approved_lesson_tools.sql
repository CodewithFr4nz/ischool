-- Durable teacher Table of Specifications drafts for school-head-approved lessons.
-- Run this migration in phpMyAdmin against ischool_portal.
USE ischool_portal;

CREATE TABLE IF NOT EXISTS teacher_lesson_tos (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  teacher_id BIGINT UNSIGNED NOT NULL,
  lesson_plan_id BIGINT UNSIGNED NOT NULL,
  tos_json MEDIUMTEXT NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_teacher_lesson_tos_plan (lesson_plan_id),
  KEY idx_teacher_lesson_tos_teacher (teacher_id, updated_at),
  CONSTRAINT fk_teacher_lesson_tos_teacher FOREIGN KEY (teacher_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_teacher_lesson_tos_plan FOREIGN KEY (lesson_plan_id) REFERENCES lesson_plans(id) ON DELETE CASCADE
) ENGINE=InnoDB;

SELECT 'Approved lesson TOS storage is ready.' AS migration_result;
