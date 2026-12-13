-- Add subject descriptions and section assignments without changing existing records.
USE ischool_portal;

ALTER TABLE teacher_subjects ADD COLUMN IF NOT EXISTS description TEXT NULL AFTER subject_name;

CREATE TABLE IF NOT EXISTS teacher_subject_sections (
  subject_id BIGINT UNSIGNED NOT NULL,
  grade_level VARCHAR(40) NOT NULL,
  section_name VARCHAR(80) NOT NULL,
  PRIMARY KEY (subject_id, grade_level, section_name),
  CONSTRAINT fk_subject_sections_subject FOREIGN KEY (subject_id) REFERENCES teacher_subjects(id) ON DELETE CASCADE
) ENGINE=InnoDB;
