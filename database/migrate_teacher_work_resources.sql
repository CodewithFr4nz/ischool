-- Video, file, and URL resources attached to classroom tasks and online assessments.
-- Apply after database/migrate_teacher_classroom_tasks.sql and
-- database/migrate_learner_assessment_delivery.sql.
USE ischool_portal;

CREATE TABLE IF NOT EXISTS teacher_task_resources (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  task_id BIGINT UNSIGNED NOT NULL,
  teacher_id BIGINT UNSIGNED NOT NULL,
  resource_type ENUM('link','video','file') NOT NULL,
  title VARCHAR(160) NOT NULL,
  resource_url VARCHAR(2048) NULL,
  storage_driver ENUM('local','s3') NULL,
  storage_key VARCHAR(100) NULL,
  original_filename VARCHAR(255) NULL,
  mime_type VARCHAR(120) NULL,
  file_size BIGINT UNSIGNED NULL,
  sort_order SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_teacher_task_resources (task_id, resource_type, sort_order, id),
  CONSTRAINT fk_teacher_task_resources_owner FOREIGN KEY (task_id, teacher_id)
    REFERENCES teacher_tasks(id, teacher_id) ON DELETE CASCADE,
  CONSTRAINT fk_teacher_task_resources_teacher FOREIGN KEY (teacher_id)
    REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS teacher_assessment_resources (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  assessment_id BIGINT UNSIGNED NOT NULL,
  teacher_id BIGINT UNSIGNED NOT NULL,
  resource_type ENUM('link','video','file') NOT NULL,
  title VARCHAR(160) NOT NULL,
  resource_url VARCHAR(2048) NULL,
  storage_driver ENUM('local','s3') NULL,
  storage_key VARCHAR(100) NULL,
  original_filename VARCHAR(255) NULL,
  mime_type VARCHAR(120) NULL,
  file_size BIGINT UNSIGNED NULL,
  sort_order SMALLINT UNSIGNED NOT NULL DEFAULT 0,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_teacher_assessment_resources (assessment_id, resource_type, sort_order, id),
  CONSTRAINT fk_teacher_assessment_resources_assessment FOREIGN KEY (assessment_id)
    REFERENCES assessments(id) ON DELETE CASCADE,
  CONSTRAINT fk_teacher_assessment_resources_teacher FOREIGN KEY (teacher_id)
    REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Upload sessions keep a large video detached from a task/assessment until the
-- teacher saves the form. Expired unfinished or unused sessions are cleaned up
-- the next time a teacher opens the uploader.
CREATE TABLE IF NOT EXISTS teacher_video_upload_sessions (
  upload_token CHAR(64) NOT NULL,
  teacher_id BIGINT UNSIGNED NOT NULL,
  work_type ENUM('task','assessment') NOT NULL,
  work_id BIGINT UNSIGNED NULL,
  storage_driver ENUM('local','s3') NOT NULL,
  remote_upload_id VARCHAR(1200) NULL,
  storage_key VARCHAR(100) NOT NULL,
  title VARCHAR(160) NOT NULL,
  original_filename VARCHAR(255) NOT NULL,
  mime_type VARCHAR(120) NOT NULL,
  file_size BIGINT UNSIGNED NOT NULL,
  status ENUM('uploading','ready','attached') NOT NULL DEFAULT 'uploading',
  expires_at DATETIME NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (upload_token),
  KEY idx_teacher_video_upload_expiry (status, expires_at),
  KEY idx_teacher_video_upload_owner (teacher_id, status, created_at),
  CONSTRAINT fk_teacher_video_upload_teacher FOREIGN KEY (teacher_id)
    REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SELECT 'Teacher video and link resource tables are ready.' AS migration_result;
