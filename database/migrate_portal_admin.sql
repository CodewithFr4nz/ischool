-- Create an isolated portal administrator account for school-head provisioning.
-- The seeded password is temporary and must be changed at the first sign-in.
USE ischool_portal;

CREATE TABLE IF NOT EXISTS portal_admins (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  username VARCHAR(80) NOT NULL,
  password_hash VARCHAR(255) NOT NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 1,
  must_change_password TINYINT(1) NOT NULL DEFAULT 1,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_portal_admins_username (username)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO portal_admins (username, password_hash, must_change_password, is_active)
VALUES ('admin', '$2y$12$1dJqxCMby9A.VeoGqDx2d.PU3gEh23lHS6cX.Buvy8JgVePQnM0Bm', 1, 1)
ON DUPLICATE KEY UPDATE username = VALUES(username);
