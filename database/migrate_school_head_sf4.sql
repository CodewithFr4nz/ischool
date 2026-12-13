-- School Head SF4 monthly preparation data and audit history.
-- Apply after migrate_teacher_attendance_workflow.sql,
-- migrate_teacher_sf1_classes.sql, and migrate_teacher_sf2_monthly_attendance.sql.
-- This stores school-head-entered aggregate fields for an internal preparation copy.
-- It does not create or submit an official LIS/DepEd form.
USE ischool_portal;

CREATE TABLE IF NOT EXISTS school_head_sf4_class_months (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  school_id VARCHAR(30) NOT NULL,
  school_year VARCHAR(9) NOT NULL,
  report_month DATE NOT NULL COMMENT 'First day of the reporting month.',
  class_id BIGINT UNSIGNED NOT NULL,
  registered_male SMALLINT UNSIGNED NULL,
  registered_female SMALLINT UNSIGNED NULL,
  dropout_prev_male SMALLINT UNSIGNED NULL,
  dropout_prev_female SMALLINT UNSIGNED NULL,
  dropout_month_male SMALLINT UNSIGNED NULL,
  dropout_month_female SMALLINT UNSIGNED NULL,
  dropout_end_male SMALLINT UNSIGNED NULL,
  dropout_end_female SMALLINT UNSIGNED NULL,
  transferred_out_prev_male SMALLINT UNSIGNED NULL,
  transferred_out_prev_female SMALLINT UNSIGNED NULL,
  transferred_out_month_male SMALLINT UNSIGNED NULL,
  transferred_out_month_female SMALLINT UNSIGNED NULL,
  transferred_out_end_male SMALLINT UNSIGNED NULL,
  transferred_out_end_female SMALLINT UNSIGNED NULL,
  transferred_in_prev_male SMALLINT UNSIGNED NULL,
  transferred_in_prev_female SMALLINT UNSIGNED NULL,
  transferred_in_month_male SMALLINT UNSIGNED NULL,
  transferred_in_month_female SMALLINT UNSIGNED NULL,
  transferred_in_end_male SMALLINT UNSIGNED NULL,
  transferred_in_end_female SMALLINT UNSIGNED NULL,
  source_reference VARCHAR(255) NULL COMMENT 'Optional non-sensitive source record reference.',
  recorded_by BIGINT UNSIGNED NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_school_head_sf4_class_month (school_id, school_year, report_month, class_id),
  KEY idx_school_head_sf4_period (school_id, school_year, report_month),
  CONSTRAINT fk_school_head_sf4_class FOREIGN KEY (class_id) REFERENCES teacher_classes(id) ON DELETE RESTRICT,
  CONSTRAINT fk_school_head_sf4_recorder FOREIGN KEY (recorded_by) REFERENCES users(id) ON DELETE RESTRICT
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS school_head_sf4_audit (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  sf4_row_id BIGINT UNSIGNED NOT NULL,
  changed_by BIGINT UNSIGNED NOT NULL,
  change_reason VARCHAR(500) NOT NULL,
  before_values LONGTEXT NULL,
  after_values LONGTEXT NOT NULL,
  changed_at DATETIME NOT NULL,
  PRIMARY KEY (id),
  KEY idx_school_head_sf4_audit_row (sf4_row_id, changed_at),
  CONSTRAINT fk_school_head_sf4_audit_row FOREIGN KEY (sf4_row_id) REFERENCES school_head_sf4_class_months(id) ON DELETE CASCADE,
  CONSTRAINT fk_school_head_sf4_audit_actor FOREIGN KEY (changed_by) REFERENCES users(id) ON DELETE RESTRICT
) ENGINE=InnoDB;

SELECT 'School Head SF4 preparation schema is ready.' AS migration_result;
