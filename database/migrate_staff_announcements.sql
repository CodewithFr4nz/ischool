-- School head announcements delivered to active teachers and subject coordinators.
-- Import once into ischool_portal.
USE ischool_portal;

CREATE TABLE IF NOT EXISTS school_head_announcements (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  author_user_id BIGINT UNSIGNED NOT NULL,
  title VARCHAR(180) NOT NULL,
  body TEXT NOT NULL,
  published_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_school_head_announcements_published (published_at, id),
  CONSTRAINT fk_school_head_announcements_author FOREIGN KEY (author_user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS school_head_announcement_recipients (
  announcement_id BIGINT UNSIGNED NOT NULL,
  recipient_user_id BIGINT UNSIGNED NOT NULL,
  delivered_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  read_at TIMESTAMP NULL DEFAULT NULL,
  PRIMARY KEY (announcement_id, recipient_user_id),
  KEY idx_school_head_announcement_recipient_unread (recipient_user_id, read_at, announcement_id),
  CONSTRAINT fk_school_head_announcement_recipients_announcement FOREIGN KEY (announcement_id) REFERENCES school_head_announcements(id) ON DELETE CASCADE,
  CONSTRAINT fk_school_head_announcement_recipients_user FOREIGN KEY (recipient_user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

SELECT 'School head announcements are ready.' AS migration_result;
