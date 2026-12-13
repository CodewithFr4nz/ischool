-- Teacher's Program / Subject Loading with school-head review history.
-- Apply once to ischool_portal after migrate_teacher_sf1_classes.sql and
-- migrate_teacher_attendance_workflow.sql. Safe to rerun.
USE ischool_portal;

CREATE TABLE IF NOT EXISTS teacher_programs (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  teacher_id BIGINT UNSIGNED NOT NULL,
  school_year VARCHAR(9) NOT NULL,
  effective_date DATE NULL,
  designation TEXT NULL,
  status ENUM('draft','submitted','returned','approved') NOT NULL DEFAULT 'draft',
  version_number INT UNSIGNED NOT NULL DEFAULT 0,
  submitted_at DATETIME NULL,
  reviewed_at DATETIME NULL,
  reviewed_by BIGINT UNSIGNED NULL,
  review_comment VARCHAR(4000) NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_teacher_program_year (teacher_id, school_year),
  UNIQUE KEY uq_teacher_program_owner (id, teacher_id),
  KEY idx_teacher_program_status (status, updated_at),
  CONSTRAINT fk_teacher_program_teacher FOREIGN KEY (teacher_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_teacher_program_reviewer FOREIGN KEY (reviewed_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS teacher_program_slots (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  program_id BIGINT UNSIGNED NOT NULL,
  teacher_id BIGINT UNSIGNED NOT NULL,
  sort_order SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  day_of_week TINYINT UNSIGNED NOT NULL,
  starts_at TIME NOT NULL,
  ends_at TIME NOT NULL,
  slot_type ENUM('teaching','advisory','ancillary','preparation') NOT NULL DEFAULT 'teaching',
  subject_id BIGINT UNSIGNED NULL,
  class_id BIGINT UNSIGNED NULL,
  activity VARCHAR(180) NULL,
  room VARCHAR(100) NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_teacher_program_slots_order (program_id, sort_order, day_of_week, starts_at),
  KEY idx_teacher_program_slots_class (class_id),
  KEY idx_teacher_program_slots_subject (subject_id),
  CONSTRAINT fk_teacher_program_slots_program FOREIGN KEY (program_id, teacher_id) REFERENCES teacher_programs(id, teacher_id) ON DELETE CASCADE,
  CONSTRAINT fk_teacher_program_slots_subject FOREIGN KEY (subject_id) REFERENCES teacher_subjects(id) ON DELETE SET NULL,
  CONSTRAINT fk_teacher_program_slots_class FOREIGN KEY (class_id) REFERENCES teacher_classes(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS teacher_program_versions (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  program_id BIGINT UNSIGNED NOT NULL,
  version_number INT UNSIGNED NOT NULL,
  snapshot_data LONGTEXT NOT NULL,
  submitted_by BIGINT UNSIGNED NOT NULL,
  submitted_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_teacher_program_version (program_id, version_number),
  CONSTRAINT fk_teacher_program_versions_program FOREIGN KEY (program_id) REFERENCES teacher_programs(id) ON DELETE CASCADE,
  CONSTRAINT fk_teacher_program_versions_submitter FOREIGN KEY (submitted_by) REFERENCES users(id) ON DELETE RESTRICT
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS teacher_program_reviews (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  program_id BIGINT UNSIGNED NOT NULL,
  version_number INT UNSIGNED NOT NULL,
  reviewer_id BIGINT UNSIGNED NOT NULL,
  action ENUM('approved','returned') NOT NULL,
  comment VARCHAR(4000) NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_teacher_program_reviews_program (program_id, created_at),
  CONSTRAINT fk_teacher_program_reviews_program FOREIGN KEY (program_id) REFERENCES teacher_programs(id) ON DELETE CASCADE,
  CONSTRAINT fk_teacher_program_reviews_reviewer FOREIGN KEY (reviewer_id) REFERENCES users(id) ON DELETE RESTRICT
) ENGINE=InnoDB;

SELECT 'Teacher program and school-head review workflow is ready.' AS migration_result;
