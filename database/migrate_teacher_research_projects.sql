-- Teacher research proposals, school project proposals, and controlled document sharing.
-- Apply once to ischool_portal after the teacher class roster migrations.
USE ischool_portal;

CREATE TABLE IF NOT EXISTS teacher_research_proposals (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  teacher_id BIGINT UNSIGNED NOT NULL,
  school_id VARCHAR(30) NULL,
  school_name VARCHAR(180) NULL,
  proposal_type ENUM('research','project') NOT NULL,
  title VARCHAR(180) NOT NULL,
  summary TEXT NOT NULL,
  problem_statement TEXT NOT NULL,
  objectives TEXT NOT NULL,
  research_type ENUM('action','basic','not_applicable') NOT NULL DEFAULT 'not_applicable',
  research_theme VARCHAR(100) NULL,
  methodology TEXT NULL,
  project_priority VARCHAR(180) NULL,
  work_plan TEXT NULL,
  budget_amount DECIMAL(12,2) NULL,
  funding_source VARCHAR(180) NULL,
  status ENUM('draft','submitted','returned','endorsed','declined','in_progress','completed') NOT NULL DEFAULT 'draft',
  version_number INT UNSIGNED NOT NULL DEFAULT 0,
  review_comment VARCHAR(4000) NULL,
  reviewed_by BIGINT UNSIGNED NULL,
  reviewed_at DATETIME NULL,
  submitted_at DATETIME NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_teacher_research_proposals_owner (teacher_id, status, updated_at),
  KEY idx_teacher_research_proposals_school (school_id, status, updated_at),
  CONSTRAINT fk_teacher_research_proposals_teacher FOREIGN KEY (teacher_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_teacher_research_proposals_reviewer FOREIGN KEY (reviewed_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS teacher_research_proposal_versions (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  proposal_id BIGINT UNSIGNED NOT NULL,
  version_number INT UNSIGNED NOT NULL,
  snapshot_json LONGTEXT NOT NULL,
  submitted_by BIGINT UNSIGNED NOT NULL,
  submitted_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_teacher_research_proposal_version (proposal_id, version_number),
  CONSTRAINT fk_teacher_research_proposal_versions_proposal FOREIGN KEY (proposal_id) REFERENCES teacher_research_proposals(id) ON DELETE CASCADE,
  CONSTRAINT fk_teacher_research_proposal_versions_submitter FOREIGN KEY (submitted_by) REFERENCES users(id) ON DELETE RESTRICT
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS teacher_research_proposal_events (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  proposal_id BIGINT UNSIGNED NOT NULL,
  actor_id BIGINT UNSIGNED NULL,
  version_number INT UNSIGNED NOT NULL DEFAULT 0,
  event_type ENUM('created','updated','submitted','returned','endorsed','declined','implementation_started','completed') NOT NULL,
  from_status VARCHAR(30) NULL,
  to_status VARCHAR(30) NULL,
  comment VARCHAR(4000) NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_teacher_research_proposal_events (proposal_id, created_at),
  CONSTRAINT fk_teacher_research_proposal_events_proposal FOREIGN KEY (proposal_id) REFERENCES teacher_research_proposals(id) ON DELETE CASCADE,
  CONSTRAINT fk_teacher_research_proposal_events_actor FOREIGN KEY (actor_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS teacher_research_documents (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  owner_id BIGINT UNSIGNED NOT NULL,
  school_id VARCHAR(30) NULL,
  school_name VARCHAR(180) NULL,
  proposal_id BIGINT UNSIGNED NULL,
  class_id BIGINT UNSIGNED NULL,
  document_type ENUM('proposal_attachment','school_document') NOT NULL,
  category VARCHAR(80) NOT NULL DEFAULT 'Teaching reference',
  title VARCHAR(180) NOT NULL,
  description VARCHAR(1000) NULL,
  audience ENUM('private','staff','class') NOT NULL DEFAULT 'private',
  original_filename VARCHAR(255) NOT NULL,
  storage_filename VARCHAR(80) NOT NULL,
  mime_type VARCHAR(120) NOT NULL,
  file_size BIGINT UNSIGNED NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_teacher_research_documents_owner (owner_id, document_type, created_at),
  KEY idx_teacher_research_documents_school (school_id, audience, created_at),
  KEY idx_teacher_research_documents_class (class_id, audience, created_at),
  CONSTRAINT fk_teacher_research_documents_owner FOREIGN KEY (owner_id) REFERENCES users(id) ON DELETE CASCADE,
  CONSTRAINT fk_teacher_research_documents_proposal FOREIGN KEY (proposal_id) REFERENCES teacher_research_proposals(id) ON DELETE CASCADE,
  CONSTRAINT fk_teacher_research_documents_class_owner FOREIGN KEY (class_id, owner_id) REFERENCES teacher_classes(id, teacher_id) ON DELETE CASCADE
) ENGINE=InnoDB;

SELECT 'Teacher research proposals and controlled school documents are ready.' AS migration_result;
