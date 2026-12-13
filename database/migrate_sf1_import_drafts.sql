-- Store teacher-owned SF1 roster drafts so they can be resumed after signing in again.
USE ischool_portal;

CREATE TABLE IF NOT EXISTS sf1_import_drafts (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  teacher_id BIGINT UNSIGNED NOT NULL,
  draft_name VARCHAR(180) NOT NULL,
  preview_data LONGTEXT NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_sf1_drafts_teacher_updated (teacher_id, updated_at),
  CONSTRAINT fk_sf1_import_drafts_teacher FOREIGN KEY (teacher_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;
