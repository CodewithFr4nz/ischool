-- QR learner credentials, school-gate arrival records, and guardian email queue.
-- Apply after migrate_teacher_attendance_workflow.sql and migrate_teacher_sf1_classes.sql.

ALTER TABLE users
  MODIFY role ENUM('learner','teacher','school_head','subject_coordinator','gate_guard') NOT NULL;

-- Backfill school scope for learners already linked to an imported class.
UPDATE users learner
JOIN (
  SELECT class_learner.learner_user_id, MAX(teacher.school_id) AS school_id, MAX(teacher.school_name) AS school_name
  FROM teacher_class_learners class_learner
  JOIN teacher_classes class_record ON class_record.id = class_learner.class_id
  JOIN users teacher ON teacher.id = class_record.teacher_id
  WHERE class_learner.is_active = 1 AND teacher.school_id IS NOT NULL AND teacher.school_id <> ''
  GROUP BY class_learner.learner_user_id
  HAVING COUNT(DISTINCT teacher.school_id) = 1
) school_scope ON school_scope.learner_user_id = learner.id
SET learner.school_id = school_scope.school_id, learner.school_name = school_scope.school_name
WHERE learner.role = 'learner' AND (learner.school_id IS NULL OR learner.school_id = '');

CREATE TABLE IF NOT EXISTS learner_qr_credentials (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  learner_user_id BIGINT UNSIGNED NOT NULL,
  credential_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  credential_ciphertext VARBINARY(256) NULL,
  issued_by BIGINT UNSIGNED NOT NULL,
  issued_at DATETIME NOT NULL,
  revoked_at DATETIME NULL,
  active_learner_id BIGINT UNSIGNED GENERATED ALWAYS AS (CASE WHEN revoked_at IS NULL THEN learner_user_id ELSE NULL END) STORED,
  PRIMARY KEY (id),
  UNIQUE KEY uq_learner_qr_hash (credential_hash),
  UNIQUE KEY uq_learner_qr_active (active_learner_id),
  KEY idx_learner_qr_learner (learner_user_id, revoked_at),
  CONSTRAINT fk_learner_qr_learner FOREIGN KEY (learner_user_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_learner_qr_issuer FOREIGN KEY (issued_by) REFERENCES users(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS gate_attendance_events (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  learner_user_id BIGINT UNSIGNED NOT NULL,
  school_id VARCHAR(30) NOT NULL,
  attendance_date DATE NOT NULL,
  scanned_at DATETIME NOT NULL,
  scanned_by BIGINT UNSIGNED NOT NULL,
  credential_id BIGINT UNSIGNED NULL,
  source ENUM('qr','manual') NOT NULL DEFAULT 'qr',
  exception_reason VARCHAR(500) NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_gate_arrival_learner_day (learner_user_id, attendance_date),
  KEY idx_gate_arrival_school_date (school_id, attendance_date, scanned_at),
  KEY idx_gate_arrival_guard (scanned_by, attendance_date, id),
  CONSTRAINT fk_gate_arrival_learner FOREIGN KEY (learner_user_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_gate_arrival_guard FOREIGN KEY (scanned_by) REFERENCES users(id) ON DELETE RESTRICT,
  CONSTRAINT fk_gate_arrival_credential FOREIGN KEY (credential_id) REFERENCES learner_qr_credentials(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS learner_guardian_email_contacts (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  learner_user_id BIGINT UNSIGNED NOT NULL,
  guardian_name VARCHAR(120) NOT NULL,
  relationship VARCHAR(80) NULL,
  email_ciphertext VARBINARY(768) NOT NULL,
  email_lookup_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  arrival_notices TINYINT(1) NOT NULL DEFAULT 0,
  verification_token_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NULL,
  verification_expires_at DATETIME NULL,
  verified_at DATETIME NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  created_by BIGINT UNSIGNED NOT NULL,
  updated_by BIGINT UNSIGNED NOT NULL,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_guardian_email_per_learner (learner_user_id, email_lookup_hash),
  KEY idx_guardian_email_notifications (learner_user_id, is_active, verified_at, arrival_notices),
  KEY idx_guardian_email_verification (verification_token_hash, verification_expires_at),
  CONSTRAINT fk_guardian_email_learner FOREIGN KEY (learner_user_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_guardian_email_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE RESTRICT,
  CONSTRAINT fk_guardian_email_updater FOREIGN KEY (updated_by) REFERENCES users(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS gate_attendance_email_notifications (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  gate_event_id BIGINT UNSIGNED NULL,
  guardian_contact_id BIGINT UNSIGNED NOT NULL,
  template_key VARCHAR(40) NOT NULL,
  recipient_ciphertext VARBINARY(768) NOT NULL,
  payload_ciphertext MEDIUMBLOB NOT NULL,
  delivery_status ENUM('pending','processing','sent','failed') NOT NULL DEFAULT 'pending',
  attempts TINYINT UNSIGNED NOT NULL DEFAULT 0,
  available_at DATETIME NOT NULL,
  provider_message_id VARCHAR(191) NULL,
  error_detail VARCHAR(500) NULL,
  created_at DATETIME NOT NULL,
  updated_at DATETIME NOT NULL,
  sent_at DATETIME NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_gate_email_event_contact_template (gate_event_id, guardian_contact_id, template_key),
  UNIQUE KEY uq_gate_email_provider_message (provider_message_id),
  KEY idx_gate_email_delivery (delivery_status, available_at, id),
  CONSTRAINT fk_gate_email_event FOREIGN KEY (gate_event_id) REFERENCES gate_attendance_events(id) ON DELETE CASCADE,
  CONSTRAINT fk_gate_email_contact FOREIGN KEY (guardian_contact_id) REFERENCES learner_guardian_email_contacts(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SELECT 'QR attendance schema is ready.' AS migration_result;
