-- Session-based teacher attendance with manual review, history, and SMS delivery tracking.
-- Apply to ischool_portal after migrate_teacher_subject_scorebook.sql. Safe to re-run
-- when the supporting tables were created but the attendance-table update did not finish.
-- Existing attendance rows are preserved as legacy date-only records (session_id remains NULL).
USE ischool_portal;

-- The subject-owner key may already exist in databases that received this
-- prerequisite in an earlier migration or a previous attendance setup attempt.
SET @has_teacher_subject_owner_key = (
  SELECT COUNT(*)
  FROM information_schema.statistics
  WHERE table_schema = DATABASE()
    AND table_name = 'teacher_subjects'
    AND index_name = 'uq_teacher_subject_id_owner'
);
SET @sql_teacher_subject_owner_key = IF(
  @has_teacher_subject_owner_key = 0,
  'ALTER TABLE teacher_subjects ADD UNIQUE KEY uq_teacher_subject_id_owner (id, teacher_id)',
  'SELECT 1'
);
PREPARE stmt_teacher_subject_owner_key FROM @sql_teacher_subject_owner_key;
EXECUTE stmt_teacher_subject_owner_key;
DEALLOCATE PREPARE stmt_teacher_subject_owner_key;

CREATE TABLE IF NOT EXISTS teacher_classes (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  teacher_id BIGINT UNSIGNED NOT NULL,
  class_name VARCHAR(120) NOT NULL,
  grade_level VARCHAR(40) NOT NULL,
  section_name VARCHAR(80) NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_teacher_class_name (teacher_id, class_name),
  UNIQUE KEY uq_teacher_class_id_owner (id, teacher_id),
  CONSTRAINT fk_teacher_classes_teacher FOREIGN KEY (teacher_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS teacher_class_learners (
  class_id BIGINT UNSIGNED NOT NULL,
  learner_user_id BIGINT UNSIGNED NOT NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  enrolled_by BIGINT UNSIGNED NOT NULL,
  enrolled_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  ended_at DATETIME NULL,
  PRIMARY KEY (class_id, learner_user_id),
  KEY idx_class_learners_learner (learner_user_id, is_active),
  CONSTRAINT fk_class_learners_class FOREIGN KEY (class_id) REFERENCES teacher_classes(id) ON DELETE CASCADE,
  CONSTRAINT fk_class_learners_learner FOREIGN KEY (learner_user_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_class_learners_enroller FOREIGN KEY (enrolled_by) REFERENCES users(id) ON DELETE RESTRICT
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS teacher_class_subjects (
  class_id BIGINT UNSIGNED NOT NULL,
  subject_id BIGINT UNSIGNED NOT NULL,
  teacher_id BIGINT UNSIGNED NOT NULL,
  linked_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (class_id, subject_id),
  UNIQUE KEY uq_class_subject_teacher (class_id, subject_id, teacher_id),
  CONSTRAINT fk_class_subjects_class_owner FOREIGN KEY (class_id, teacher_id) REFERENCES teacher_classes(id, teacher_id) ON DELETE CASCADE,
  CONSTRAINT fk_class_subjects_subject_owner FOREIGN KEY (subject_id, teacher_id) REFERENCES teacher_subjects(id, teacher_id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS teacher_attendance_settings (
  teacher_id BIGINT UNSIGNED NOT NULL,
  late_after_minutes SMALLINT UNSIGNED NOT NULL DEFAULT 15,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (teacher_id),
  CONSTRAINT fk_attendance_settings_teacher FOREIGN KEY (teacher_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS teacher_attendance_sessions (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  teacher_id BIGINT UNSIGNED NOT NULL,
  class_id BIGINT UNSIGNED NOT NULL,
  subject_id BIGINT UNSIGNED NOT NULL,
  session_date DATE NOT NULL,
  session_name VARCHAR(100) NOT NULL,
  starts_at TIME NOT NULL,
  cutoff_at TIME NOT NULL,
  session_state ENUM('open','finalized') NOT NULL DEFAULT 'open',
  created_by BIGINT UNSIGNED NOT NULL,
  finalized_by BIGINT UNSIGNED NULL,
  finalized_at DATETIME NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_teacher_attendance_session (teacher_id, class_id, subject_id, session_date, session_name),
  UNIQUE KEY uq_attendance_session_date (id, session_date),
  UNIQUE KEY uq_attendance_session_class (id, class_id),
  KEY idx_teacher_attendance_session_date (teacher_id, session_date, session_state),
  CONSTRAINT fk_attendance_sessions_class_subject FOREIGN KEY (class_id, subject_id, teacher_id) REFERENCES teacher_class_subjects(class_id, subject_id, teacher_id) ON DELETE RESTRICT,
  CONSTRAINT fk_attendance_sessions_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE RESTRICT,
  CONSTRAINT fk_attendance_sessions_finalizer FOREIGN KEY (finalized_by) REFERENCES users(id) ON DELETE RESTRICT
) ENGINE=InnoDB;

-- Store the roster present when the session was scheduled so later class edits
-- cannot silently change the students whose attendance is being finalized.
CREATE TABLE IF NOT EXISTS teacher_attendance_session_learners (
  session_id BIGINT UNSIGNED NOT NULL,
  learner_user_id BIGINT UNSIGNED NOT NULL,
  rostered_at DATETIME NOT NULL,
  PRIMARY KEY (session_id, learner_user_id),
  KEY idx_attendance_session_learners_learner (learner_user_id),
  CONSTRAINT fk_attendance_session_learners_session FOREIGN KEY (session_id) REFERENCES teacher_attendance_sessions(id) ON DELETE CASCADE,
  CONSTRAINT fk_attendance_session_learners_learner FOREIGN KEY (learner_user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS learner_guardian_contacts (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  learner_user_id BIGINT UNSIGNED NOT NULL,
  guardian_name VARCHAR(120) NOT NULL,
  phone_e164 VARCHAR(20) NOT NULL,
  sms_opt_in TINYINT(1) NOT NULL DEFAULT 0,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  consent_updated_at DATETIME NULL,
  created_by BIGINT UNSIGNED NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_guardian_contact_learner_phone (learner_user_id, phone_e164),
  KEY idx_guardian_contacts_learner (learner_user_id, is_active, sms_opt_in),
  CONSTRAINT fk_guardian_contacts_learner FOREIGN KEY (learner_user_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_guardian_contacts_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE RESTRICT
) ENGINE=InnoDB;

-- Drop any exact two-column unique index on learner/date, regardless of its name
-- or column order. Some deployed schemas use a different index name; assuming one
-- fixed name makes the migration stop before the new session columns are added.
SET @legacy_attendance_pair_indexes = (
  SELECT GROUP_CONCAT(CONCAT('DROP INDEX `', REPLACE(index_name, '`', '``'), '`') ORDER BY index_name SEPARATOR ', ')
  FROM (
    SELECT index_name
    FROM information_schema.statistics
    WHERE table_schema = DATABASE() AND table_name = 'attendance'
      AND non_unique = 0 AND index_name <> 'PRIMARY'
    GROUP BY index_name
    HAVING COUNT(*) = 2
       AND SUM(column_name = 'learner_user_id') = 1
       AND SUM(column_name = 'attendance_date') = 1
  ) AS legacy_pair_indexes
);

SET @has_attendance_session_id = (SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'attendance' AND column_name = 'session_id');
SET @has_attendance_recorded_at = (SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'attendance' AND column_name = 'recorded_at');
SET @has_attendance_arrival_at = (SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'attendance' AND column_name = 'arrival_at');
SET @has_attendance_source_system = (SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'attendance' AND column_name = 'source_system');
SET @has_attendance_external_event_id = (SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'attendance' AND column_name = 'external_event_id');
SET @has_attendance_external_event_at = (SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'attendance' AND column_name = 'external_event_at');
SET @has_attendance_session_learner_key = (SELECT COUNT(*) FROM information_schema.statistics WHERE table_schema = DATABASE() AND table_name = 'attendance' AND index_name = 'uq_attendance_session_learner');
SET @has_attendance_external_event_key = (SELECT COUNT(*) FROM information_schema.statistics WHERE table_schema = DATABASE() AND table_name = 'attendance' AND index_name = 'uq_attendance_external_event');
SET @has_attendance_session_status_key = (SELECT COUNT(*) FROM information_schema.statistics WHERE table_schema = DATABASE() AND table_name = 'attendance' AND index_name = 'idx_attendance_session_status');
SET @has_attendance_learner_key = (SELECT COUNT(*) FROM information_schema.statistics WHERE table_schema = DATABASE() AND table_name = 'attendance' AND index_name = 'idx_attendance_learner');
SET @has_attendance_session_date_fk = (SELECT COUNT(*) FROM information_schema.table_constraints WHERE table_schema = DATABASE() AND table_name = 'attendance' AND constraint_name = 'fk_attendance_session_date' AND constraint_type = 'FOREIGN KEY');

-- Apply only missing columns, keys, and constraints. Existing attendance rows stay
-- as legacy date-only records with a NULL session_id.
SET @attendance_alter_parts = CONCAT_WS(', ',
  @legacy_attendance_pair_indexes,
  IF(@has_attendance_session_id = 0, 'ADD COLUMN session_id BIGINT UNSIGNED NULL AFTER learner_user_id', NULL),
  IF(@has_attendance_recorded_at = 0, 'ADD COLUMN recorded_at DATETIME NULL AFTER attendance_date', NULL),
  IF(@has_attendance_arrival_at = 0, 'ADD COLUMN arrival_at DATETIME NULL AFTER recorded_at', NULL),
  IF(@has_attendance_source_system = 0, 'ADD COLUMN source_system VARCHAR(80) NULL COMMENT ''Reserved for a future trusted attendance source; unused by manual attendance.''' , NULL),
  IF(@has_attendance_external_event_id = 0, 'ADD COLUMN external_event_id VARCHAR(191) NULL COMMENT ''Optional future provider event ID for reconciliation; no integration is implemented.''' , NULL),
  IF(@has_attendance_external_event_at = 0, 'ADD COLUMN external_event_at DATETIME NULL COMMENT ''Optional timestamp supplied by a future event source; manual records leave it NULL.''' , NULL),
  IF(@has_attendance_session_learner_key = 0, 'ADD UNIQUE KEY uq_attendance_session_learner (session_id, learner_user_id)', NULL),
  IF(@has_attendance_external_event_key = 0, 'ADD UNIQUE KEY uq_attendance_external_event (source_system, external_event_id)', NULL),
  IF(@has_attendance_session_status_key = 0, 'ADD KEY idx_attendance_session_status (session_id, status)', NULL),
  IF(@has_attendance_learner_key = 0, 'ADD KEY idx_attendance_learner (learner_user_id)', NULL),
  IF(@has_attendance_session_date_fk = 0, 'ADD CONSTRAINT fk_attendance_session_date FOREIGN KEY (session_id, attendance_date) REFERENCES teacher_attendance_sessions(id, session_date) ON DELETE RESTRICT', NULL)
);
SET @sql_attendance_alter = IF(@attendance_alter_parts = '', 'SELECT 1', CONCAT('ALTER TABLE attendance ', @attendance_alter_parts));
PREPARE stmt_attendance_alter FROM @sql_attendance_alter;
EXECUTE stmt_attendance_alter;
DEALLOCATE PREPARE stmt_attendance_alter;

CREATE TABLE IF NOT EXISTS attendance_audit_log (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  attendance_id BIGINT UNSIGNED NOT NULL,
  previous_status VARCHAR(24) NULL,
  new_status ENUM('present','late','absent') NOT NULL,
  previous_arrival_at DATETIME NULL,
  new_arrival_at DATETIME NULL,
  reason VARCHAR(500) NOT NULL,
  changed_by BIGINT UNSIGNED NOT NULL,
  changed_at DATETIME NOT NULL,
  PRIMARY KEY (id),
  KEY idx_attendance_audit_record (attendance_id, changed_at),
  CONSTRAINT fk_attendance_audit_record FOREIGN KEY (attendance_id) REFERENCES attendance(id) ON DELETE CASCADE,
  CONSTRAINT fk_attendance_audit_user FOREIGN KEY (changed_by) REFERENCES users(id) ON DELETE RESTRICT
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS attendance_sms_notifications (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  attendance_id BIGINT UNSIGNED NOT NULL,
  guardian_contact_id BIGINT UNSIGNED NOT NULL,
  template_key VARCHAR(80) NOT NULL,
  recipient_phone VARCHAR(20) NOT NULL COMMENT 'Protected recipient snapshot used for this one finalization notification.',
  delivery_status ENUM('pending','accepted','delivered','failed','not_configured','cancelled') NOT NULL DEFAULT 'pending',
  provider_message_id VARCHAR(191) NULL,
  attempts SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  last_attempt_at DATETIME NULL,
  accepted_at DATETIME NULL,
  delivered_at DATETIME NULL,
  error_detail VARCHAR(255) NULL,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_attendance_guardian_template (attendance_id, guardian_contact_id, template_key),
  UNIQUE KEY uq_attendance_sms_provider_message (provider_message_id),
  KEY idx_attendance_sms_status (delivery_status, updated_at),
  CONSTRAINT fk_attendance_sms_record FOREIGN KEY (attendance_id) REFERENCES attendance(id) ON DELETE CASCADE,
  CONSTRAINT fk_attendance_sms_guardian FOREIGN KEY (guardian_contact_id) REFERENCES learner_guardian_contacts(id) ON DELETE RESTRICT
) ENGINE=InnoDB;

SELECT 'Teacher attendance workflow schema is ready.' AS migration_result;
