-- Preserve existing assessment types as shared types; scope new types to selected classes.
USE ischool_portal;

CREATE TABLE IF NOT EXISTS teacher_score_type_sections (
  score_type_id BIGINT UNSIGNED NOT NULL,
  grade_level VARCHAR(40) NOT NULL,
  section_name VARCHAR(80) NOT NULL,
  PRIMARY KEY (score_type_id, grade_level, section_name),
  CONSTRAINT fk_score_type_sections_type FOREIGN KEY (score_type_id) REFERENCES teacher_score_types(id) ON DELETE CASCADE
) ENGINE=InnoDB;
