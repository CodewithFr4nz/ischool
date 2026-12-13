-- Class-first SF1 roster setup and teacher school identity.
-- Apply once to ischool_portal after migrate_teacher_attendance_workflow.sql.
USE ischool_portal;

-- Existing teacher classes and class rosters are reused by attendance and learning tools.
SET @has_school_year = (
  SELECT COUNT(*) FROM information_schema.columns
  WHERE table_schema = DATABASE() AND table_name = 'teacher_classes' AND column_name = 'school_year'
);
SET @sql_school_year = IF(@has_school_year = 0,
  'ALTER TABLE teacher_classes ADD COLUMN school_year VARCHAR(20) NULL DEFAULT NULL AFTER section_name',
  'SELECT 1'
);
PREPARE stmt_school_year FROM @sql_school_year;
EXECUTE stmt_school_year;
DEALLOCATE PREPARE stmt_school_year;

SET @has_track = (
  SELECT COUNT(*) FROM information_schema.columns
  WHERE table_schema = DATABASE() AND table_name = 'teacher_classes' AND column_name = 'track'
);
SET @sql_track = IF(@has_track = 0,
  'ALTER TABLE teacher_classes ADD COLUMN track VARCHAR(100) NULL AFTER school_year',
  'SELECT 1'
);
PREPARE stmt_track FROM @sql_track;
EXECUTE stmt_track;
DEALLOCATE PREPARE stmt_track;

CREATE TABLE IF NOT EXISTS teacher_school_profiles (
  teacher_id BIGINT UNSIGNED NOT NULL,
  school_id VARCHAR(30) NULL,
  school_name VARCHAR(180) NOT NULL,
  district VARCHAR(120) NULL,
  division VARCHAR(120) NULL,
  region VARCHAR(120) NULL,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (teacher_id),
  CONSTRAINT fk_teacher_school_profiles_teacher FOREIGN KEY (teacher_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;
