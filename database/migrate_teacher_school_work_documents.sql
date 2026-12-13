-- Routed teacher school-work documents for coordinators and school heads.
-- Apply once to ischool_portal.
USE ischool_portal;

CREATE TABLE IF NOT EXISTS teacher_school_work_documents (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  teacher_id BIGINT UNSIGNED NOT NULL,
  recipient_id BIGINT UNSIGNED NOT NULL,
  recipient_role ENUM('subject_coordinator','school_head') NOT NULL,
  school_id VARCHAR(30) NULL,
  school_name VARCHAR(180) NULL,
  document_type VARCHAR(60) NOT NULL,
  title VARCHAR(180) NOT NULL,
  purpose_context TEXT NOT NULL,
  details_text TEXT NULL,
  document_body MEDIUMTEXT NOT NULL,
  status ENUM('submitted','reviewed') NOT NULL DEFAULT 'submitted',
  reviewed_at DATETIME NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_school_work_docs_recipient (recipient_id, status, created_at),
  KEY idx_school_work_docs_teacher (teacher_id, created_at),
  CONSTRAINT fk_school_work_docs_teacher FOREIGN KEY (teacher_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_school_work_docs_recipient FOREIGN KEY (recipient_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

SELECT 'Teacher school-work document routing is ready.' AS migration_result;
