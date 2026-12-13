-- Teacher-to-learner classroom assignments and projects.
-- Apply once to ischool_portal after migrate_teacher_attendance_workflow.sql,
-- which creates teacher_classes and its (id, teacher_id) ownership key.
-- This migration is additive and preserves existing lesson, assessment, and proposal data.
USE ischool_portal;

-- Older installations may already have teacher_classes without the composite
-- owner key needed to protect task-to-class links. Add it only when missing.
SET @has_teacher_class_owner_key = (
  SELECT COUNT(*) FROM information_schema.statistics
  WHERE table_schema = DATABASE() AND table_name = 'teacher_classes'
    AND index_name = 'uq_teacher_class_id_owner'
);
SET @sql_teacher_class_owner_key = IF(
  @has_teacher_class_owner_key = 0,
  'ALTER TABLE teacher_classes ADD UNIQUE KEY uq_teacher_class_id_owner (id, teacher_id)',
  'SELECT 1'
);
PREPARE stmt_teacher_class_owner_key FROM @sql_teacher_class_owner_key;
EXECUTE stmt_teacher_class_owner_key;
DEALLOCATE PREPARE stmt_teacher_class_owner_key;

CREATE TABLE IF NOT EXISTS teacher_tasks (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  teacher_id BIGINT UNSIGNED NOT NULL,
  task_type ENUM('assignment','project') NOT NULL DEFAULT 'assignment',
  title VARCHAR(180) NOT NULL,
  subject_name VARCHAR(120) NULL,
  instructions MEDIUMTEXT NOT NULL,
  response_mode ENUM('text','link','file','any') NOT NULL DEFAULT 'any',
  available_from DATETIME NULL,
  due_at DATETIME NULL,
  max_points DECIMAL(8,2) NULL,
  allow_late TINYINT(1) NOT NULL DEFAULT 1,
  allow_resubmit TINYINT(1) NOT NULL DEFAULT 1,
  status ENUM('draft','published','closed') NOT NULL DEFAULT 'draft',
  published_at DATETIME NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_teacher_tasks_id_owner (id, teacher_id),
  KEY idx_teacher_tasks_owner_status (teacher_id, status, updated_at),
  KEY idx_teacher_tasks_due (status, due_at),
  CONSTRAINT fk_teacher_tasks_owner FOREIGN KEY (teacher_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS teacher_task_classes (
  task_id BIGINT UNSIGNED NOT NULL,
  class_id BIGINT UNSIGNED NOT NULL,
  teacher_id BIGINT UNSIGNED NOT NULL,
  assigned_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (task_id, class_id),
  UNIQUE KEY uq_teacher_task_classes_scope (task_id, class_id, teacher_id),
  KEY idx_teacher_task_classes_class (class_id, task_id),
  CONSTRAINT fk_teacher_task_classes_task_owner FOREIGN KEY (task_id, teacher_id)
    REFERENCES teacher_tasks(id, teacher_id) ON DELETE CASCADE,
  CONSTRAINT fk_teacher_task_classes_class_owner FOREIGN KEY (class_id, teacher_id)
    REFERENCES teacher_classes(id, teacher_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS teacher_task_submissions (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  task_id BIGINT UNSIGNED NOT NULL,
  class_id BIGINT UNSIGNED NOT NULL,
  teacher_id BIGINT UNSIGNED NOT NULL,
  learner_user_id BIGINT UNSIGNED NOT NULL,
  status ENUM('draft','submitted','returned','graded') NOT NULL DEFAULT 'draft',
  score DECIMAL(8,2) NULL,
  feedback TEXT NULL,
  reviewed_by BIGINT UNSIGNED NULL,
  reviewed_at DATETIME NULL,
  first_submitted_at DATETIME NULL,
  last_submitted_at DATETIME NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_teacher_task_submission_learner (task_id, class_id, learner_user_id),
  UNIQUE KEY uq_teacher_task_submission_id (id, task_id, class_id),
  KEY idx_teacher_task_submissions_review (task_id, class_id, status, last_submitted_at),
  KEY idx_teacher_task_submissions_learner (learner_user_id, status, updated_at),
  CONSTRAINT fk_teacher_task_submissions_assignment FOREIGN KEY (task_id, class_id, teacher_id)
    REFERENCES teacher_task_classes(task_id, class_id, teacher_id) ON DELETE CASCADE,
  CONSTRAINT fk_teacher_task_submissions_learner FOREIGN KEY (learner_user_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_teacher_task_submissions_reviewer FOREIGN KEY (reviewed_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS teacher_task_submission_versions (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  submission_id BIGINT UNSIGNED NOT NULL,
  version_number SMALLINT UNSIGNED NOT NULL,
  response_text MEDIUMTEXT NULL,
  response_url VARCHAR(2048) NULL,
  storage_filename VARCHAR(100) NULL,
  original_filename VARCHAR(255) NULL,
  mime_type VARCHAR(120) NULL,
  file_size INT UNSIGNED NULL,
  submitted_at DATETIME NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_teacher_task_submission_version (submission_id, version_number),
  KEY idx_teacher_task_submission_versions_latest (submission_id, version_number),
  CONSTRAINT fk_teacher_task_submission_versions_submission FOREIGN KEY (submission_id)
    REFERENCES teacher_task_submissions(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- In-app learner alerts for newly published work and returned submissions.
CREATE TABLE IF NOT EXISTS teacher_task_notifications (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  learner_user_id BIGINT UNSIGNED NOT NULL,
  task_id BIGINT UNSIGNED NOT NULL,
  class_id BIGINT UNSIGNED NOT NULL,
  event_type ENUM('published','returned') NOT NULL,
  event_token VARCHAR(80) NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  read_at DATETIME NULL DEFAULT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_teacher_task_notification_event (learner_user_id, task_id, event_type, event_token),
  KEY idx_teacher_task_notification_unread (learner_user_id, read_at, created_at),
  CONSTRAINT fk_teacher_task_notification_learner FOREIGN KEY (learner_user_id)
    REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_teacher_task_notification_task_class FOREIGN KEY (task_id, class_id)
    REFERENCES teacher_task_classes(task_id, class_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
