-- Durable end-of-term TOS drafts built from multiple approved lesson plans.
-- Run this migration in phpMyAdmin against ischool_portal.
USE ischool_portal;

CREATE TABLE IF NOT EXISTS teacher_term_tos (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  teacher_id BIGINT UNSIGNED NOT NULL,
  period_key CHAR(64) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
  tos_json MEDIUMTEXT NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_teacher_term_tos_period (teacher_id, period_key),
  KEY idx_teacher_term_tos_updated (teacher_id, updated_at),
  CONSTRAINT fk_teacher_term_tos_teacher FOREIGN KEY (teacher_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

SELECT 'Term-based Table of Specifications storage is ready.' AS migration_result;
