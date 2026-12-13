-- In-app alerts for teacher-published classroom tasks and returned learner work.
-- Apply after database/migrate_teacher_classroom_tasks.sql.
USE ischool_portal;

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

SELECT 'Teacher task notifications are ready.' AS migration_result;
