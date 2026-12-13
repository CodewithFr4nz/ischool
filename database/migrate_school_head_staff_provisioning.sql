-- School-head staff provisioning, school subject catalog, and first-login password change.
-- Import once into the ischool_portal database. Safe to re-import on MariaDB 10.4+.
USE ischool_portal;

ALTER TABLE users
  ADD COLUMN IF NOT EXISTS must_change_password TINYINT(1) NOT NULL DEFAULT 0,
  ADD COLUMN IF NOT EXISTS password_changed_at DATETIME NULL;

ALTER TABLE subject_coordinator_subjects
  ADD COLUMN IF NOT EXISTS school_id VARCHAR(30) NULL AFTER coordinator_id;

UPDATE subject_coordinator_subjects assignments
JOIN users coordinator ON coordinator.id = assignments.coordinator_id
SET assignments.school_id = coordinator.school_id
WHERE assignments.school_id IS NULL OR assignments.school_id = '';

SET @school_subject_index_sql = IF(
  EXISTS (
    SELECT 1 FROM information_schema.statistics
    WHERE table_schema = DATABASE()
      AND table_name = 'subject_coordinator_subjects'
      AND index_name = 'idx_coordinator_school_subject'
  ),
  'SELECT 1',
  'ALTER TABLE subject_coordinator_subjects ADD INDEX idx_coordinator_school_subject (school_id, subject_name)'
);
PREPARE school_subject_index_stmt FROM @school_subject_index_sql;
EXECUTE school_subject_index_stmt;
DEALLOCATE PREPARE school_subject_index_stmt;

CREATE TABLE IF NOT EXISTS school_subject_catalog (
  school_id VARCHAR(30) NOT NULL,
  subject_name VARCHAR(100) NOT NULL,
  created_by BIGINT UNSIGNED NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (school_id, subject_name),
  KEY idx_school_subject_catalog_name (subject_name),
  CONSTRAINT fk_school_subject_catalog_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO school_subject_catalog (school_id, subject_name)
SELECT DISTINCT u.school_id, ts.subject_name
FROM teacher_subjects ts
JOIN users u ON u.id = ts.teacher_id
WHERE u.school_id IS NOT NULL AND u.school_id <> ''
  AND ts.subject_name IS NOT NULL AND ts.subject_name <> '';

INSERT IGNORE INTO school_subject_catalog (school_id, subject_name)
SELECT DISTINCT assignments.school_id, assignments.subject_name
FROM subject_coordinator_subjects assignments
WHERE assignments.school_id IS NOT NULL AND assignments.school_id <> ''
  AND assignments.subject_name IS NOT NULL AND assignments.subject_name <> '';

SELECT 'School-head staff provisioning schema is ready.' AS migration_result;
