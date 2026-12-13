-- Account-management audit trail for the isolated portal administrator.
-- Apply this migration after database/migrate_portal_admin.sql.
USE ischool_portal;

CREATE TABLE IF NOT EXISTS portal_account_audit_logs (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  actor_admin_id BIGINT UNSIGNED NOT NULL,
  actor_username VARCHAR(80) NOT NULL,
  action ENUM('school_head_created','school_head_password_reset','portal_admin_password_changed') NOT NULL,
  target_type ENUM('school_head','portal_admin') NOT NULL,
  target_account_id BIGINT UNSIGNED NULL,
  target_name VARCHAR(120) NOT NULL,
  target_identifier VARCHAR(190) NULL,
  school_id VARCHAR(30) NULL,
  school_name VARCHAR(180) NULL,
  ip_address VARCHAR(45) NULL,
  user_agent VARCHAR(255) NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_portal_account_audit_created (created_at, id),
  KEY idx_portal_account_audit_target (target_type, target_account_id, created_at),
  KEY idx_portal_account_audit_actor (actor_admin_id, created_at),
  CONSTRAINT fk_portal_account_audit_actor FOREIGN KEY (actor_admin_id)
    REFERENCES portal_admins (id) ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
