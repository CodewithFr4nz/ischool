-- Add teacher-managed subjects, score types, score activities, and score records.
-- Run this in phpMyAdmin against ischool_portal for an existing installation.
USE ischool_portal;

CREATE TABLE IF NOT EXISTS teacher_subjects (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  teacher_id BIGINT UNSIGNED NOT NULL,
  subject_name VARCHAR(100) NOT NULL,
  description TEXT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_teacher_subject_name (teacher_id, subject_name),
  CONSTRAINT fk_teacher_subjects_teacher FOREIGN KEY (teacher_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS teacher_subject_sections (
  subject_id BIGINT UNSIGNED NOT NULL,
  grade_level VARCHAR(40) NOT NULL,
  section_name VARCHAR(80) NOT NULL,
  PRIMARY KEY (subject_id, grade_level, section_name),
  CONSTRAINT fk_subject_sections_subject FOREIGN KEY (subject_id) REFERENCES teacher_subjects(id) ON DELETE CASCADE
) ENGINE=InnoDB;


CREATE TABLE IF NOT EXISTS teacher_score_types (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  teacher_id BIGINT UNSIGNED NOT NULL,
  subject_id BIGINT UNSIGNED NOT NULL,
  type_name VARCHAR(80) NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_teacher_score_type_name (subject_id, type_name),
  KEY idx_teacher_score_types_teacher (teacher_id),
  CONSTRAINT fk_teacher_score_types_teacher FOREIGN KEY (teacher_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_teacher_score_types_subject FOREIGN KEY (subject_id) REFERENCES teacher_subjects(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS teacher_score_type_sections (
  score_type_id BIGINT UNSIGNED NOT NULL,
  grade_level VARCHAR(40) NOT NULL,
  section_name VARCHAR(80) NOT NULL,
  PRIMARY KEY (score_type_id, grade_level, section_name),
  CONSTRAINT fk_score_type_sections_type FOREIGN KEY (score_type_id) REFERENCES teacher_score_types(id) ON DELETE CASCADE
) ENGINE=InnoDB;


CREATE TABLE IF NOT EXISTS teacher_score_items (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  teacher_id BIGINT UNSIGNED NOT NULL,
  subject_id BIGINT UNSIGNED NOT NULL,
  score_type_id BIGINT UNSIGNED NOT NULL,
  quarter_number TINYINT UNSIGNED NULL,
  title VARCHAR(180) NOT NULL,
  total_points DECIMAL(8,2) NOT NULL,
  activity_date DATE NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_teacher_score_item_quarter (subject_id, score_type_id, quarter_number, title),
  KEY idx_teacher_score_items_teacher (teacher_id, created_at),
  CONSTRAINT fk_teacher_score_items_teacher FOREIGN KEY (teacher_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_teacher_score_items_subject FOREIGN KEY (subject_id) REFERENCES teacher_subjects(id) ON DELETE CASCADE,
  CONSTRAINT fk_teacher_score_items_type FOREIGN KEY (score_type_id) REFERENCES teacher_score_types(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS teacher_score_records (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  score_item_id BIGINT UNSIGNED NOT NULL,
  learner_user_id BIGINT UNSIGNED NOT NULL,
  score DECIMAL(8,2) NOT NULL,
  remarks VARCHAR(500) NULL,
  recorded_by BIGINT UNSIGNED NOT NULL,
  recorded_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_teacher_score_item_learner (score_item_id, learner_user_id),
  KEY idx_teacher_score_records_learner (learner_user_id),
  CONSTRAINT fk_teacher_score_records_item FOREIGN KEY (score_item_id) REFERENCES teacher_score_items(id) ON DELETE CASCADE,
  CONSTRAINT fk_teacher_score_records_learner FOREIGN KEY (learner_user_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_teacher_score_records_recorder FOREIGN KEY (recorded_by) REFERENCES users(id) ON DELETE RESTRICT
) ENGINE=InnoDB;

-- Preserve subjects already used in lesson plans and give each the standard types.
INSERT IGNORE INTO teacher_subjects (teacher_id, subject_name)
SELECT DISTINCT teacher_id, TRIM(subject)
FROM lesson_plans
WHERE TRIM(subject) <> '';

INSERT IGNORE INTO teacher_score_types (teacher_id, subject_id, type_name)
SELECT subjects.teacher_id, subjects.id, defaults.type_name
FROM teacher_subjects subjects
CROSS JOIN (
  SELECT 'Quiz' AS type_name
  UNION ALL SELECT 'Midterm Exam'
  UNION ALL SELECT 'Final Exam'
  UNION ALL SELECT 'Oral Presentation'
) AS defaults;

SELECT 'Teacher subject scorebook is ready.' AS migration_result;
