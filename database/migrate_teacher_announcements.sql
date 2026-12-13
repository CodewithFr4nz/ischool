-- Class-scoped announcements from teachers to their active learners.
-- Apply once after migrate_teacher_attendance_workflow.sql and
-- migrate_teacher_sf1_classes.sql.
USE ischool_portal;

CREATE TABLE IF NOT EXISTS teacher_announcements (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  teacher_id BIGINT UNSIGNED NOT NULL,
  class_id BIGINT UNSIGNED NOT NULL,
  title VARCHAR(180) NOT NULL,
  body TEXT NOT NULL,
  published_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_teacher_announcements_class_published (class_id, published_at, id),
  CONSTRAINT fk_teacher_announcements_class_owner
    FOREIGN KEY (class_id, teacher_id) REFERENCES teacher_classes(id, teacher_id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS teacher_announcement_recipients (
  announcement_id BIGINT UNSIGNED NOT NULL,
  learner_user_id BIGINT UNSIGNED NOT NULL,
  delivered_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  read_at TIMESTAMP NULL DEFAULT NULL,
  PRIMARY KEY (announcement_id, learner_user_id),
  KEY idx_teacher_announcement_recipient_unread (learner_user_id, read_at, announcement_id),
  CONSTRAINT fk_teacher_announcement_recipient_announcement
    FOREIGN KEY (announcement_id) REFERENCES teacher_announcements(id) ON DELETE CASCADE,
  CONSTRAINT fk_teacher_announcement_recipient_learner
    FOREIGN KEY (learner_user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

SELECT 'Teacher-to-learner announcements are ready.' AS migration_result;
