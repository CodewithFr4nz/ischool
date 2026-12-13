-- Add a class-specific Subjects directory state without deleting legacy assignments.
-- Apply after migrate_teacher_attendance_workflow.sql,
-- migrate_teacher_sf1_classes.sql, and migrate_teacher_subject_sections.sql.
USE ischool_portal;

CREATE TABLE IF NOT EXISTS teacher_subject_directory_classes (
  class_id BIGINT UNSIGNED NOT NULL,
  teacher_id BIGINT UNSIGNED NOT NULL,
  configured_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (class_id),
  KEY idx_subject_directory_teacher (teacher_id, configured_at),
  CONSTRAINT fk_subject_directory_class_owner
    FOREIGN KEY (class_id, teacher_id) REFERENCES teacher_classes(id, teacher_id) ON DELETE CASCADE
) ENGINE=InnoDB;

SELECT 'Teacher class subject directories are ready.' AS migration_result;
