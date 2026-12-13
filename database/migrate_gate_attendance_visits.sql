-- Add check-out and multiple daily school visits without removing any existing
-- arrival or teacher attendance rows. Apply after migrate_qr_attendance.sql.
USE ischool_portal;

SET @has_gate_visit_state = (SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'gate_attendance_events' AND column_name = 'visit_state');
SET @has_gate_checkout_time = (SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'gate_attendance_events' AND column_name = 'checked_out_at');
SET @has_gate_checkout_guard = (SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'gate_attendance_events' AND column_name = 'checked_out_by');
SET @has_gate_checkout_source = (SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'gate_attendance_events' AND column_name = 'checkout_source');
SET @has_gate_checkout_reason = (SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'gate_attendance_events' AND column_name = 'checkout_reason');
SET @has_gate_open_visit_column = (SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'gate_attendance_events' AND column_name = 'open_visit_learner_id');
SET @has_gate_old_daily_key = (SELECT COUNT(*) FROM information_schema.statistics WHERE table_schema = DATABASE() AND table_name = 'gate_attendance_events' AND index_name = 'uq_gate_arrival_learner_day');
SET @has_gate_open_visit_key = (SELECT COUNT(*) FROM information_schema.statistics WHERE table_schema = DATABASE() AND table_name = 'gate_attendance_events' AND index_name = 'uq_gate_open_visit_learner');
SET @has_gate_checkout_index = (SELECT COUNT(*) FROM information_schema.statistics WHERE table_schema = DATABASE() AND table_name = 'gate_attendance_events' AND index_name = 'idx_gate_checkout_date');
SET @has_gate_learner_index = (SELECT COUNT(*) FROM information_schema.statistics WHERE table_schema = DATABASE() AND table_name = 'gate_attendance_events' AND index_name = 'idx_gate_event_learner');
SET @has_gate_checkout_fk = (SELECT COUNT(*) FROM information_schema.table_constraints WHERE table_schema = DATABASE() AND table_name = 'gate_attendance_events' AND constraint_name = 'fk_gate_checkout_guard' AND constraint_type = 'FOREIGN KEY');

SET @gate_visit_columns = CONCAT_WS(', ',
  IF(@has_gate_visit_state = 0, "ADD COLUMN visit_state ENUM('open','closed','legacy') NOT NULL DEFAULT 'legacy' AFTER exception_reason", NULL),
  IF(@has_gate_checkout_time = 0, 'ADD COLUMN checked_out_at DATETIME NULL AFTER visit_state', NULL),
  IF(@has_gate_checkout_guard = 0, 'ADD COLUMN checked_out_by BIGINT UNSIGNED NULL AFTER checked_out_at', NULL),
  IF(@has_gate_checkout_source = 0, "ADD COLUMN checkout_source ENUM('qr','manual','correction') NULL AFTER checked_out_by", NULL),
  IF(@has_gate_checkout_reason = 0, 'ADD COLUMN checkout_reason VARCHAR(500) NULL AFTER checkout_source', NULL)
);
SET @sql_gate_visit_columns = IF(@gate_visit_columns = '', 'SELECT 1', CONCAT('ALTER TABLE gate_attendance_events ', @gate_visit_columns));
PREPARE stmt_gate_visit_columns FROM @sql_gate_visit_columns;
EXECUTE stmt_gate_visit_columns;
DEALLOCATE PREPARE stmt_gate_visit_columns;

-- Keep pre-migration history visible as legacy visits with unknown departures.
-- Today's existing arrival remains open so a guard must check it out first.
UPDATE gate_attendance_events
SET visit_state = 'open'
WHERE attendance_date = CURRENT_DATE()
  AND checked_out_at IS NULL
  AND visit_state = 'legacy';

SET @gate_open_visit_column_sql = IF(
  @has_gate_open_visit_column = 0,
  'ALTER TABLE gate_attendance_events ADD COLUMN open_visit_learner_id BIGINT UNSIGNED GENERATED ALWAYS AS (CASE WHEN visit_state = ''open'' THEN learner_user_id ELSE NULL END) STORED',
  'SELECT 1'
);
PREPARE stmt_gate_open_visit_column FROM @gate_open_visit_column_sql;
EXECUTE stmt_gate_open_visit_column;
DEALLOCATE PREPARE stmt_gate_open_visit_column;

SET @gate_old_key_parts = CONCAT_WS(', ',
  IF(@has_gate_learner_index = 0, 'ADD KEY idx_gate_event_learner (learner_user_id, attendance_date)', NULL),
  IF(@has_gate_old_daily_key = 1, 'DROP INDEX uq_gate_arrival_learner_day', NULL)
);
SET @gate_old_key_sql = IF(@gate_old_key_parts = '', 'SELECT 1', CONCAT('ALTER TABLE gate_attendance_events ', @gate_old_key_parts));
PREPARE stmt_gate_old_key FROM @gate_old_key_sql;
EXECUTE stmt_gate_old_key;
DEALLOCATE PREPARE stmt_gate_old_key;

SET @gate_new_key_parts = CONCAT_WS(', ',
  IF(@has_gate_open_visit_key = 0, 'ADD UNIQUE KEY uq_gate_open_visit_learner (open_visit_learner_id)', NULL),
  IF(@has_gate_checkout_index = 0, 'ADD KEY idx_gate_checkout_date (school_id, checked_out_at, learner_user_id)', NULL),
  IF(@has_gate_checkout_fk = 0, 'ADD CONSTRAINT fk_gate_checkout_guard FOREIGN KEY (checked_out_by) REFERENCES users(id) ON DELETE RESTRICT', NULL)
);
SET @sql_gate_new_key = IF(@gate_new_key_parts = '', 'SELECT 1', CONCAT('ALTER TABLE gate_attendance_events ', @gate_new_key_parts));
PREPARE stmt_gate_new_key FROM @sql_gate_new_key;
EXECUTE stmt_gate_new_key;
DEALLOCATE PREPARE stmt_gate_new_key;

-- Prevent learner deletion from cascading away gate or teacher attendance.
SET @gate_learner_fk_names = (
  SELECT GROUP_CONCAT(CONCAT('DROP FOREIGN KEY `', REPLACE(constraint_name, '`', '``'), '`') ORDER BY constraint_name SEPARATOR ', ')
  FROM information_schema.key_column_usage
  WHERE table_schema = DATABASE() AND table_name = 'gate_attendance_events'
    AND column_name = 'learner_user_id' AND referenced_table_name = 'users'
);
SET @has_gate_preserve_fk = (SELECT COUNT(*) FROM information_schema.table_constraints WHERE table_schema = DATABASE() AND table_name = 'gate_attendance_events' AND constraint_name = 'fk_gate_arrival_learner_preserve' AND constraint_type = 'FOREIGN KEY');
SET @gate_learner_fk_parts = CONCAT_WS(', ', @gate_learner_fk_names,
  IF(@has_gate_preserve_fk = 0, 'ADD CONSTRAINT fk_gate_arrival_learner_preserve FOREIGN KEY (learner_user_id) REFERENCES users(id) ON DELETE RESTRICT', NULL));
SET @sql_gate_learner_fk = IF(@gate_learner_fk_parts = '', 'SELECT 1', CONCAT('ALTER TABLE gate_attendance_events ', @gate_learner_fk_parts));
PREPARE stmt_gate_learner_fk FROM @sql_gate_learner_fk;
EXECUTE stmt_gate_learner_fk;
DEALLOCATE PREPARE stmt_gate_learner_fk;

SET @attendance_learner_fk_names = (
  SELECT GROUP_CONCAT(CONCAT('DROP FOREIGN KEY `', REPLACE(constraint_name, '`', '``'), '`') ORDER BY constraint_name SEPARATOR ', ')
  FROM information_schema.key_column_usage
  WHERE table_schema = DATABASE() AND table_name = 'attendance'
    AND column_name = 'learner_user_id' AND referenced_table_name = 'users'
);
SET @has_attendance_preserve_fk = (SELECT COUNT(*) FROM information_schema.table_constraints WHERE table_schema = DATABASE() AND table_name = 'attendance' AND constraint_name = 'fk_attendance_learner_preserve' AND constraint_type = 'FOREIGN KEY');
SET @attendance_learner_fk_parts = CONCAT_WS(', ', @attendance_learner_fk_names,
  IF(@has_attendance_preserve_fk = 0, 'ADD CONSTRAINT fk_attendance_learner_preserve FOREIGN KEY (learner_user_id) REFERENCES users(id) ON DELETE RESTRICT', NULL));
SET @sql_attendance_learner_fk = IF(@attendance_learner_fk_parts = '', 'SELECT 1', CONCAT('ALTER TABLE attendance ', @attendance_learner_fk_parts));
PREPARE stmt_attendance_learner_fk FROM @sql_attendance_learner_fk;
EXECUTE stmt_attendance_learner_fk;
DEALLOCATE PREPARE stmt_attendance_learner_fk;

CREATE TABLE IF NOT EXISTS gate_attendance_event_audit (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  event_id BIGINT UNSIGNED NOT NULL,
  previous_checked_out_at DATETIME NULL,
  new_checked_out_at DATETIME NULL,
  reason VARCHAR(500) NOT NULL,
  changed_by BIGINT UNSIGNED NOT NULL,
  changed_at DATETIME NOT NULL,
  PRIMARY KEY (id),
  KEY idx_gate_event_audit_history (event_id, changed_at),
  CONSTRAINT fk_gate_event_audit_event FOREIGN KEY (event_id) REFERENCES gate_attendance_events(id) ON DELETE RESTRICT,
  CONSTRAINT fk_gate_event_audit_guard FOREIGN KEY (changed_by) REFERENCES users(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SELECT 'Gate visit check-in/check-out support is ready. Existing records were retained.' AS migration_result;
