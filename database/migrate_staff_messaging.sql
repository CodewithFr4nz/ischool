-- Create private one-to-one messaging for staff and teacher roster learners.
-- Import once into ischool_portal.
USE ischool_portal;

CREATE TABLE IF NOT EXISTS staff_message_threads (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_one_id BIGINT UNSIGNED NOT NULL,
  user_two_id BIGINT UNSIGNED NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_staff_message_pair (user_one_id, user_two_id),
  KEY idx_staff_message_threads_one_updated (user_one_id, updated_at),
  KEY idx_staff_message_threads_two_updated (user_two_id, updated_at),
  CONSTRAINT fk_staff_message_threads_user_one FOREIGN KEY (user_one_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_staff_message_threads_user_two FOREIGN KEY (user_two_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS staff_messages (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  thread_id BIGINT UNSIGNED NOT NULL,
  sender_user_id BIGINT UNSIGNED NOT NULL,
  body TEXT NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  read_at TIMESTAMP NULL DEFAULT NULL,
  PRIMARY KEY (id),
  KEY idx_staff_messages_thread (thread_id, id),
  KEY idx_staff_messages_sender (sender_user_id),
  KEY idx_staff_messages_unread (thread_id, read_at, sender_user_id),
  CONSTRAINT fk_staff_messages_thread FOREIGN KEY (thread_id) REFERENCES staff_message_threads(id) ON DELETE CASCADE,
  CONSTRAINT fk_staff_messages_sender FOREIGN KEY (sender_user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

SELECT 'Staff messaging is ready.' AS migration_result;
