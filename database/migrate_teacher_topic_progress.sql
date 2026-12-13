-- Teacher-confirmed curriculum coverage and lesson delivery log.
-- Run once in phpMyAdmin against ischool_portal.
USE ischool_portal;

CREATE TABLE IF NOT EXISTS teacher_topic_targets (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  teacher_id BIGINT UNSIGNED NOT NULL,
  class_id BIGINT UNSIGNED NOT NULL,
  subject_name VARCHAR(120) NOT NULL,
  school_year VARCHAR(9) NOT NULL,
  period_kind ENUM('term','quarter') NOT NULL,
  period_number TINYINT UNSIGNED NOT NULL,
  topic VARCHAR(180) NOT NULL,
  competency TEXT NULL,
  planned_sessions SMALLINT UNSIGNED NOT NULL DEFAULT 1,
  target_date DATE NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_topic_targets_teacher_period (teacher_id, school_year, period_kind, period_number, is_active),
  KEY idx_topic_targets_class_subject (class_id, subject_name, school_year),
  CONSTRAINT fk_topic_targets_teacher FOREIGN KEY (teacher_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_topic_targets_class FOREIGN KEY (class_id) REFERENCES teacher_classes(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS teacher_topic_units (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  target_id BIGINT UNSIGNED NOT NULL,
  unit_order SMALLINT UNSIGNED NOT NULL,
  unit_text VARCHAR(500) NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_topic_unit_order (target_id, unit_order),
  CONSTRAINT fk_topic_units_target FOREIGN KEY (target_id) REFERENCES teacher_topic_targets(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS teacher_topic_deliveries (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  target_id BIGINT UNSIGNED NOT NULL,
  teacher_id BIGINT UNSIGNED NOT NULL,
  class_id BIGINT UNSIGNED NOT NULL,
  lesson_plan_id BIGINT UNSIGNED NULL,
  taught_on DATE NOT NULL,
  duration_minutes SMALLINT UNSIGNED NULL,
  reflection TEXT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_topic_deliveries_teacher_date (teacher_id, taught_on),
  KEY idx_topic_deliveries_class_date (class_id, taught_on),
  CONSTRAINT fk_topic_deliveries_target FOREIGN KEY (target_id) REFERENCES teacher_topic_targets(id) ON DELETE CASCADE,
  CONSTRAINT fk_topic_deliveries_teacher FOREIGN KEY (teacher_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_topic_deliveries_class FOREIGN KEY (class_id) REFERENCES teacher_classes(id) ON DELETE CASCADE,
  CONSTRAINT fk_topic_deliveries_lesson FOREIGN KEY (lesson_plan_id) REFERENCES lesson_plans(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS teacher_topic_delivery_units (
  delivery_id BIGINT UNSIGNED NOT NULL,
  unit_id BIGINT UNSIGNED NOT NULL,
  PRIMARY KEY (delivery_id, unit_id),
  KEY idx_topic_delivery_units_unit (unit_id),
  CONSTRAINT fk_topic_delivery_units_delivery FOREIGN KEY (delivery_id) REFERENCES teacher_topic_deliveries(id) ON DELETE CASCADE,
  CONSTRAINT fk_topic_delivery_units_unit FOREIGN KEY (unit_id) REFERENCES teacher_topic_units(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- A simple completion record ties topic progress directly to saved lesson plans.
-- Re-running this migration also adds this table for installations that applied
-- an earlier version of the topic progress migration.
CREATE TABLE IF NOT EXISTS teacher_lesson_plan_progress (
  lesson_plan_id BIGINT UNSIGNED NOT NULL,
  teacher_id BIGINT UNSIGNED NOT NULL,
  discussed_on DATE NOT NULL,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (lesson_plan_id),
  KEY idx_lesson_plan_progress_teacher (teacher_id, discussed_on),
  CONSTRAINT fk_lesson_plan_progress_plan FOREIGN KEY (lesson_plan_id) REFERENCES lesson_plans(id) ON DELETE CASCADE,
  CONSTRAINT fk_lesson_plan_progress_teacher FOREIGN KEY (teacher_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Track each topic within a lesson plan independently. The plan's existing
-- topic becomes its first tracked topic, preserving any earlier completion.
CREATE TABLE IF NOT EXISTS teacher_lesson_plan_topics (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  lesson_plan_id BIGINT UNSIGNED NOT NULL,
  topic_order SMALLINT UNSIGNED NOT NULL DEFAULT 1,
  topic VARCHAR(180) NOT NULL,
  discussed_on DATE NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_lesson_plan_topic_order (lesson_plan_id, topic_order),
  KEY idx_lesson_plan_topics_plan_status (lesson_plan_id, discussed_on),
  CONSTRAINT fk_lesson_plan_topics_plan FOREIGN KEY (lesson_plan_id) REFERENCES lesson_plans(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO teacher_lesson_plan_topics (lesson_plan_id, topic_order, topic, discussed_on)
SELECT lp.id,
       1,
       COALESCE(NULLIF(TRIM(lp.topic), ''), NULLIF(TRIM(lp.title), ''), 'Lesson topic'),
       progress.discussed_on
FROM lesson_plans lp
LEFT JOIN teacher_lesson_plan_progress progress
  ON progress.lesson_plan_id = lp.id AND progress.teacher_id = lp.teacher_id
LEFT JOIN teacher_lesson_plan_topics existing
  ON existing.lesson_plan_id = lp.id
WHERE existing.id IS NULL;

SELECT 'Teacher lesson topic progress tracking is ready.' AS migration_result;
