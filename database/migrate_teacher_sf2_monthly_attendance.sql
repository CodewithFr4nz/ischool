-- Internal monthly attendance ledger for preparing an SF2 review copy.
-- Apply after migrate_teacher_attendance_workflow.sql and migrate_teacher_sf1_classes.sql.
-- This does not create an LIS-issued or official DepEd school form.
USE ischool_portal;

CREATE TABLE IF NOT EXISTS teacher_sf2_months (
  teacher_id BIGINT UNSIGNED NOT NULL,
  class_id BIGINT UNSIGNED NOT NULL,
  report_month DATE NOT NULL COMMENT 'Always the first day of the reported month.',
  school_year VARCHAR(9) NOT NULL,
  first_friday_enrollment_count SMALLINT UNSIGNED NULL,
  late_enrollment_count SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  registered_end_of_month SMALLINT UNSIGNED NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (class_id, report_month),
  KEY idx_teacher_sf2_month (teacher_id, report_month),
  CONSTRAINT fk_teacher_sf2_month_class_owner FOREIGN KEY (class_id, teacher_id)
    REFERENCES teacher_classes(id, teacher_id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS teacher_sf2_days (
  teacher_id BIGINT UNSIGNED NOT NULL,
  class_id BIGINT UNSIGNED NOT NULL,
  attendance_date DATE NOT NULL,
  is_school_day TINYINT(1) NOT NULL DEFAULT 1,
  day_note VARCHAR(255) NULL,
  recorded_by BIGINT UNSIGNED NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (class_id, attendance_date),
  KEY idx_teacher_sf2_days_month (teacher_id, attendance_date),
  CONSTRAINT fk_teacher_sf2_day_class_owner FOREIGN KEY (class_id, teacher_id)
    REFERENCES teacher_classes(id, teacher_id) ON DELETE CASCADE,
  CONSTRAINT fk_teacher_sf2_day_recorder FOREIGN KEY (recorded_by)
    REFERENCES users(id) ON DELETE RESTRICT
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS teacher_sf2_marks (
  teacher_id BIGINT UNSIGNED NOT NULL,
  class_id BIGINT UNSIGNED NOT NULL,
  attendance_date DATE NOT NULL,
  learner_user_id BIGINT UNSIGNED NOT NULL,
  attendance_code ENUM('present','absent','tardy','unrecorded') NOT NULL DEFAULT 'unrecorded',
  learner_remark VARCHAR(500) NULL,
  recorded_by BIGINT UNSIGNED NOT NULL,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (class_id, attendance_date, learner_user_id),
  KEY idx_teacher_sf2_marks_learner (teacher_id, learner_user_id, attendance_date),
  CONSTRAINT fk_teacher_sf2_mark_day FOREIGN KEY (class_id, attendance_date)
    REFERENCES teacher_sf2_days(class_id, attendance_date) ON DELETE CASCADE,
  CONSTRAINT fk_teacher_sf2_mark_class_owner FOREIGN KEY (class_id, teacher_id)
    REFERENCES teacher_classes(id, teacher_id) ON DELETE CASCADE,
  CONSTRAINT fk_teacher_sf2_mark_roster FOREIGN KEY (class_id, learner_user_id)
    REFERENCES teacher_class_learners(class_id, learner_user_id) ON DELETE CASCADE,
  CONSTRAINT fk_teacher_sf2_mark_recorder FOREIGN KEY (recorded_by)
    REFERENCES users(id) ON DELETE RESTRICT
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS teacher_sf2_attendance_audit (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  class_id BIGINT UNSIGNED NOT NULL,
  attendance_date DATE NOT NULL,
  learner_user_id BIGINT UNSIGNED NOT NULL,
  previous_code ENUM('present','absent','tardy','unrecorded') NULL,
  new_code ENUM('present','absent','tardy','unrecorded') NOT NULL,
  change_reason VARCHAR(500) NOT NULL,
  changed_by BIGINT UNSIGNED NOT NULL,
  changed_at DATETIME NOT NULL,
  PRIMARY KEY (id),
  KEY idx_teacher_sf2_audit (class_id, attendance_date, learner_user_id, changed_at),
  CONSTRAINT fk_teacher_sf2_audit_roster FOREIGN KEY (class_id, learner_user_id)
    REFERENCES teacher_class_learners(class_id, learner_user_id) ON DELETE CASCADE,
  CONSTRAINT fk_teacher_sf2_audit_actor FOREIGN KEY (changed_by)
    REFERENCES users(id) ON DELETE RESTRICT
) ENGINE=InnoDB;
