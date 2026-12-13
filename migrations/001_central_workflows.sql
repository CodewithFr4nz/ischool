-- Central workflow schema upgrade. Safe to re-import on MariaDB 10.4+.
INSERT INTO roles(role_name)
SELECT 'Applicant' WHERE NOT EXISTS (SELECT 1 FROM roles WHERE role_name='Applicant');

ALTER TABLE users
  ADD COLUMN IF NOT EXISTS must_change_password TINYINT(1) NOT NULL DEFAULT 0,
  ADD COLUMN IF NOT EXISTS password_changed_at DATETIME NULL,
  ADD COLUMN IF NOT EXISTS deleted_at DATETIME NULL;

CREATE TABLE IF NOT EXISTS schools (
  school_id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  school_code VARCHAR(30) NULL,
  school_name VARCHAR(180) NOT NULL,
  district VARCHAR(100) NOT NULL,
  office_type ENUM('school','division') NOT NULL DEFAULT 'school',
  status ENUM('active','inactive') NOT NULL DEFAULT 'active',
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY(school_id), UNIQUE KEY uq_schools_code(school_code), KEY idx_schools_district(district,status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE users
  ADD COLUMN IF NOT EXISTS school_id INT UNSIGNED NULL,
  ADD COLUMN IF NOT EXISTS district VARCHAR(100) NULL,
  ADD COLUMN IF NOT EXISTS email_hash CHAR(64) NULL,
  ADD COLUMN IF NOT EXISTS email_ciphertext MEDIUMBLOB NULL,
  ADD COLUMN IF NOT EXISTS email_nonce VARBINARY(32) NULL,
  ADD COLUMN IF NOT EXISTS email_tag VARBINARY(32) NULL,
  ADD UNIQUE KEY IF NOT EXISTS uq_users_email_hash(email_hash);

SET @cdavs_users_fk_sql = IF(
  EXISTS(SELECT 1 FROM information_schema.REFERENTIAL_CONSTRAINTS
         WHERE CONSTRAINT_SCHEMA=DATABASE() AND TABLE_NAME='users' AND CONSTRAINT_NAME='fk_users_school'),
  'SELECT 1',
  'ALTER TABLE users ADD CONSTRAINT fk_users_school FOREIGN KEY (school_id) REFERENCES schools (school_id) ON DELETE SET NULL'
);
PREPARE cdavs_users_fk_stmt FROM @cdavs_users_fk_sql;
EXECUTE cdavs_users_fk_stmt;
DEALLOCATE PREPARE cdavs_users_fk_stmt;

CREATE TABLE IF NOT EXISTS school_data (
  school_id INT UNSIGNED NOT NULL,
  data_json JSON NOT NULL,
  updated_by INT UNSIGNED NULL,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY(school_id),
  CONSTRAINT fk_school_data_school FOREIGN KEY(school_id) REFERENCES schools(school_id) ON DELETE CASCADE,
  CONSTRAINT fk_school_data_actor FOREIGN KEY(updated_by) REFERENCES users(user_id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS personnel (
  personnel_id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  employee_id VARCHAR(30) NOT NULL,
  full_name VARCHAR(150) NOT NULL,
  sex ENUM('M','F') NULL,
  birth_date DATE NULL,
  position VARCHAR(120) NOT NULL,
  personnel_type ENUM('teaching','non_teaching') NOT NULL,
  employment_status ENUM('permanent','temporary','substitute','contractual','other') NOT NULL DEFAULT 'permanent',
  school_id INT UNSIGNED NOT NULL,
  date_hired DATE NULL,
  email VARCHAR(150) NULL,
  contact_no VARCHAR(30) NULL,
  pii_ciphertext MEDIUMBLOB NULL,
  pii_nonce VARBINARY(32) NULL,
  pii_tag VARBINARY(32) NULL,
  record_status ENUM('active','on_leave','transferred','retired','archived') NOT NULL DEFAULT 'active',
  created_by INT UNSIGNED NULL,
  updated_by INT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY(personnel_id), UNIQUE KEY uq_personnel_employee(employee_id),
  KEY idx_personnel_school(school_id,record_status), KEY idx_personnel_updated(updated_at),
  CONSTRAINT fk_personnel_school FOREIGN KEY(school_id) REFERENCES schools(school_id),
  CONSTRAINT fk_personnel_creator FOREIGN KEY(created_by) REFERENCES users(user_id) ON DELETE SET NULL,
  CONSTRAINT fk_personnel_updater FOREIGN KEY(updated_by) REFERENCES users(user_id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS submissions (
  submission_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  reference_no VARCHAR(32) NOT NULL,
  title VARCHAR(180) NOT NULL,
  description TEXT NULL,
  submission_type ENUM('personnel_update','school_data','monthly_report','supporting_document') NOT NULL,
  period CHAR(7) NULL,
  school_id INT UNSIGNED NULL,
  submitted_by INT UNSIGNED NOT NULL,
  assigned_to INT UNSIGNED NULL,
  status ENUM('submitted','under_review','returned','approved','rejected') NOT NULL DEFAULT 'submitted',
  remarks VARCHAR(1000) NULL,
  payload_json JSON NULL,
  private_data_ciphertext MEDIUMBLOB NULL,
  private_data_nonce VARBINARY(32) NULL,
  private_data_tag VARBINARY(32) NULL,
  reviewed_by INT UNSIGNED NULL,
  reviewed_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY(submission_id), UNIQUE KEY uq_submissions_ref(reference_no),
  KEY idx_submissions_queue(status,assigned_to,created_at), KEY idx_submissions_user(submitted_by,created_at),
  CONSTRAINT fk_submissions_school FOREIGN KEY(school_id) REFERENCES schools(school_id) ON DELETE SET NULL,
  CONSTRAINT fk_submissions_submitter FOREIGN KEY(submitted_by) REFERENCES users(user_id),
  CONSTRAINT fk_submissions_assignee FOREIGN KEY(assigned_to) REFERENCES users(user_id) ON DELETE SET NULL,
  CONSTRAINT fk_submissions_reviewer FOREIGN KEY(reviewed_by) REFERENCES users(user_id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS submission_history (
  history_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  submission_id BIGINT UNSIGNED NOT NULL,
  action VARCHAR(40) NOT NULL,
  from_status VARCHAR(30) NULL,
  to_status VARCHAR(30) NULL,
  remarks VARCHAR(1000) NULL,
  acted_by INT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY(history_id), KEY idx_submission_history(submission_id,created_at),
  CONSTRAINT fk_history_submission FOREIGN KEY(submission_id) REFERENCES submissions(submission_id) ON DELETE CASCADE,
  CONSTRAINT fk_history_actor FOREIGN KEY(acted_by) REFERENCES users(user_id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS document_types (
  document_type_id INT UNSIGNED NOT NULL AUTO_INCREMENT,
  name VARCHAR(120) NOT NULL,
  applies_to ENUM('personnel','recruitment','promotion','monthly_report','all') NOT NULL DEFAULT 'all',
  required TINYINT(1) NOT NULL DEFAULT 0,
  allowed_extensions VARCHAR(100) NOT NULL DEFAULT 'pdf,jpg,jpeg,png',
  max_bytes INT UNSIGNED NOT NULL DEFAULT 104857600,
  expiry_required TINYINT(1) NOT NULL DEFAULT 0,
  active TINYINT(1) NOT NULL DEFAULT 1,
  PRIMARY KEY(document_type_id), UNIQUE KEY uq_document_type_name(name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS submission_documents (
  document_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  submission_id BIGINT UNSIGNED NOT NULL,
  document_type_id INT UNSIGNED NULL,
  original_name VARCHAR(255) NOT NULL,
  stored_path VARCHAR(500) NOT NULL,
  mime_type VARCHAR(120) NOT NULL,
  file_size INT UNSIGNED NOT NULL,
  expires_on DATE NULL,
  validation_status ENUM('pending','complete','missing','incomplete','expired','format_invalid','flagged','verified') NOT NULL DEFAULT 'pending',
  validation_notes VARCHAR(1000) NULL,
  checked_by INT UNSIGNED NULL,
  checked_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY(document_id), KEY idx_submission_documents(submission_id,validation_status),
  CONSTRAINT fk_submission_document FOREIGN KEY(submission_id) REFERENCES submissions(submission_id) ON DELETE CASCADE,
  CONSTRAINT fk_submission_document_type FOREIGN KEY(document_type_id) REFERENCES document_types(document_type_id) ON DELETE SET NULL,
  CONSTRAINT fk_document_checker FOREIGN KEY(checked_by) REFERENCES users(user_id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS report_periods (
  period CHAR(7) NOT NULL,
  deadline DATE NOT NULL,
  status ENUM('open','closed') NOT NULL DEFAULT 'open',
  created_by INT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY(period), CONSTRAINT fk_report_period_creator FOREIGN KEY(created_by) REFERENCES users(user_id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS monthly_reports (
  report_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  school_id INT UNSIGNED NOT NULL,
  period CHAR(7) NOT NULL,
  status ENUM('draft','submitted','validated','returned') NOT NULL DEFAULT 'draft',
  submitted_by INT UNSIGNED NULL,
  submitted_at DATETIME NULL,
  validated_by INT UNSIGNED NULL,
  validated_at DATETIME NULL,
  teaching_count INT UNSIGNED NOT NULL DEFAULT 0,
  non_teaching_count INT UNSIGNED NOT NULL DEFAULT 0,
  remarks VARCHAR(1000) NULL,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY(report_id), UNIQUE KEY uq_monthly_report_school_period(school_id,period),
  CONSTRAINT fk_monthly_school FOREIGN KEY(school_id) REFERENCES schools(school_id),
  CONSTRAINT fk_monthly_period FOREIGN KEY(period) REFERENCES report_periods(period),
  CONSTRAINT fk_monthly_submitter FOREIGN KEY(submitted_by) REFERENCES users(user_id) ON DELETE SET NULL,
  CONSTRAINT fk_monthly_validator FOREIGN KEY(validated_by) REFERENCES users(user_id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS vacancies (
  vacancy_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  reference_no VARCHAR(40) NOT NULL,
  position_title VARCHAR(120) NOT NULL,
  vacancy_type ENUM('recruitment','promotion') NOT NULL,
  school_id INT UNSIGNED NULL,
  salary_grade TINYINT UNSIGNED NOT NULL,
  slots TINYINT UNSIGNED NOT NULL DEFAULT 1,
  requirements TEXT NOT NULL,
  opening_date DATE NOT NULL,
  closing_date DATE NOT NULL,
  status ENUM('draft','open','closed','filled','cancelled') NOT NULL DEFAULT 'draft',
  rubric_version_id BIGINT UNSIGNED NULL,
  created_by INT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY(vacancy_id), UNIQUE KEY uq_vacancy_reference(reference_no), KEY idx_vacancy_state(status,closing_date),
  CONSTRAINT fk_vacancy_school FOREIGN KEY(school_id) REFERENCES schools(school_id) ON DELETE SET NULL,
  CONSTRAINT fk_vacancy_creator FOREIGN KEY(created_by) REFERENCES users(user_id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS applications (
  application_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  vacancy_id BIGINT UNSIGNED NOT NULL,
  applicant_user_id INT UNSIGNED NULL,
  applicant_code VARCHAR(24) NOT NULL,
  identity_fingerprint CHAR(64) NOT NULL,
  identity_ciphertext MEDIUMBLOB NOT NULL,
  identity_nonce VARBINARY(32) NOT NULL,
  identity_tag VARBINARY(32) NOT NULL,
  qualifications_json JSON NULL,
  qualifications_ciphertext MEDIUMBLOB NOT NULL,
  qualifications_nonce VARBINARY(32) NOT NULL,
  qualifications_tag VARBINARY(32) NOT NULL,
  status ENUM('received','screening','qualified','disqualified','ranked','endorsed','appointed','withdrawn') NOT NULL DEFAULT 'received',
  submitted_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  total_score DECIMAL(8,2) NULL,
  eligibility_status ENUM('pending','eligible','ineligible','flagged') NOT NULL DEFAULT 'pending',
  final_decision VARCHAR(40) NULL,
  decision_by INT UNSIGNED NULL,
  decision_at DATETIME NULL,
  PRIMARY KEY(application_id), UNIQUE KEY uq_application_code(applicant_code), UNIQUE KEY uq_application_user_vacancy(applicant_user_id,vacancy_id),
  UNIQUE KEY uq_application_identity_vacancy(vacancy_id,identity_fingerprint),
  KEY idx_application_vacancy_score(vacancy_id,status,total_score),
  CONSTRAINT fk_application_vacancy FOREIGN KEY(vacancy_id) REFERENCES vacancies(vacancy_id),
  CONSTRAINT fk_application_user FOREIGN KEY(applicant_user_id) REFERENCES users(user_id) ON DELETE SET NULL,
  CONSTRAINT fk_application_decider FOREIGN KEY(decision_by) REFERENCES users(user_id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS application_history (
  application_history_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  application_id BIGINT UNSIGNED NOT NULL,
  action VARCHAR(50) NOT NULL,
  from_status VARCHAR(30) NULL,
  to_status VARCHAR(30) NULL,
  details VARCHAR(1000) NULL,
  acted_by INT UNSIGNED NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY(application_history_id), KEY idx_application_history(application_id,created_at),
  CONSTRAINT fk_application_history_app FOREIGN KEY(application_id) REFERENCES applications(application_id) ON DELETE CASCADE,
  CONSTRAINT fk_application_history_actor FOREIGN KEY(acted_by) REFERENCES users(user_id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS application_documents (
  application_document_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  application_id BIGINT UNSIGNED NOT NULL,
  document_type_id INT UNSIGNED NOT NULL,
  original_name VARCHAR(255) NOT NULL,
  stored_path VARCHAR(500) NOT NULL,
  mime_type VARCHAR(120) NOT NULL,
  file_size INT UNSIGNED NOT NULL,
  expires_on DATE NULL,
  validation_status ENUM('pending','complete','missing','incomplete','expired','format_invalid','flagged','verified') NOT NULL DEFAULT 'pending',
  validation_notes VARCHAR(1000) NULL,
  checked_by INT UNSIGNED NULL,
  checked_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY(application_document_id), KEY idx_appdocs(application_id,validation_status),
  CONSTRAINT fk_appdoc_application FOREIGN KEY(application_id) REFERENCES applications(application_id) ON DELETE CASCADE,
  CONSTRAINT fk_appdoc_type FOREIGN KEY(document_type_id) REFERENCES document_types(document_type_id),
  CONSTRAINT fk_appdoc_checker FOREIGN KEY(checked_by) REFERENCES users(user_id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS rubric_versions (
  rubric_version_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  name VARCHAR(150) NOT NULL,
  vacancy_type ENUM('recruitment','promotion') NOT NULL,
  version_no INT UNSIGNED NOT NULL,
  policy_reference VARCHAR(255) NOT NULL DEFAULT 'confirm against policy',
  formula_note VARCHAR(1000) NOT NULL DEFAULT 'confirm against policy',
  active TINYINT(1) NOT NULL DEFAULT 0,
  changed_by INT UNSIGNED NULL,
  change_reason VARCHAR(1000) NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY(rubric_version_id), UNIQUE KEY uq_rubric_version(name,vacancy_type,version_no),
  CONSTRAINT fk_rubric_author FOREIGN KEY(changed_by) REFERENCES users(user_id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET @cdavs_vacancy_fk_sql = IF(
  EXISTS(SELECT 1 FROM information_schema.REFERENTIAL_CONSTRAINTS
         WHERE CONSTRAINT_SCHEMA=DATABASE() AND TABLE_NAME='vacancies' AND CONSTRAINT_NAME='fk_vacancy_rubric'),
  'SELECT 1',
  'ALTER TABLE vacancies ADD CONSTRAINT fk_vacancy_rubric FOREIGN KEY (rubric_version_id) REFERENCES rubric_versions (rubric_version_id) ON DELETE SET NULL'
);
PREPARE cdavs_vacancy_fk_stmt FROM @cdavs_vacancy_fk_sql;
EXECUTE cdavs_vacancy_fk_stmt;
DEALLOCATE PREPARE cdavs_vacancy_fk_stmt;

CREATE TABLE IF NOT EXISTS rubric_criteria (
  criterion_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  rubric_version_id BIGINT UNSIGNED NOT NULL,
  criterion_key VARCHAR(60) NOT NULL,
  label VARCHAR(180) NOT NULL,
  criterion_type ENUM('eligibility','score') NOT NULL DEFAULT 'score',
  weight DECIMAL(7,3) NOT NULL DEFAULT 0,
  max_score DECIMAL(8,2) NOT NULL DEFAULT 100,
  rule_json JSON NULL,
  PRIMARY KEY(criterion_id), UNIQUE KEY uq_rubric_criterion(rubric_version_id,criterion_key),
  CONSTRAINT fk_criterion_version FOREIGN KEY(rubric_version_id) REFERENCES rubric_versions(rubric_version_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS application_scores (
  score_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  application_id BIGINT UNSIGNED NOT NULL,
  criterion_id BIGINT UNSIGNED NOT NULL,
  evaluator_id INT UNSIGNED NOT NULL,
  score DECIMAL(8,2) NOT NULL,
  adjustment DECIMAL(8,2) NOT NULL DEFAULT 0,
  justification VARCHAR(1000) NOT NULL,
  approved_by INT UNSIGNED NULL,
  approved_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY(score_id), UNIQUE KEY uq_application_evaluator_criterion(application_id,evaluator_id,criterion_id),
  CONSTRAINT fk_score_application FOREIGN KEY(application_id) REFERENCES applications(application_id) ON DELETE CASCADE,
  CONSTRAINT fk_score_criterion FOREIGN KEY(criterion_id) REFERENCES rubric_criteria(criterion_id),
  CONSTRAINT fk_score_evaluator FOREIGN KEY(evaluator_id) REFERENCES users(user_id),
  CONSTRAINT fk_score_approver FOREIGN KEY(approved_by) REFERENCES users(user_id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS identity_reveal_logs (
  reveal_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  application_id BIGINT UNSIGNED NOT NULL,
  revealed_by INT UNSIGNED NOT NULL,
  reason VARCHAR(1000) NOT NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY(reveal_id), KEY idx_reveal_app(application_id,created_at),
  CONSTRAINT fk_reveal_application FOREIGN KEY(application_id) REFERENCES applications(application_id),
  CONSTRAINT fk_reveal_user FOREIGN KEY(revealed_by) REFERENCES users(user_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS notifications (
  notification_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id INT UNSIGNED NOT NULL,
  notification_type VARCHAR(50) NOT NULL,
  message VARCHAR(1000) NOT NULL,
  target_url VARCHAR(500) NULL,
  read_at DATETIME NULL,
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY(notification_id), KEY idx_notifications_user(user_id,read_at,created_at),
  CONSTRAINT fk_notification_user FOREIGN KEY(user_id) REFERENCES users(user_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS role_permissions (
  role_id TINYINT UNSIGNED NOT NULL,
  permission_key VARCHAR(80) NOT NULL,
  granted TINYINT(1) NOT NULL DEFAULT 0,
  updated_by INT UNSIGNED NULL,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY(role_id,permission_key),
  CONSTRAINT fk_permission_role FOREIGN KEY(role_id) REFERENCES roles(role_id) ON DELETE CASCADE,
  CONSTRAINT fk_permission_actor FOREIGN KEY(updated_by) REFERENCES users(user_id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS role_definitions (
  role_id TINYINT UNSIGNED NOT NULL,
  role_key VARCHAR(60) NOT NULL,
  dashboard_folder VARCHAR(100) NOT NULL,
  signup_allowed TINYINT(1) NOT NULL DEFAULT 0,
  description VARCHAR(255) NOT NULL DEFAULT '',
  PRIMARY KEY(role_id), UNIQUE KEY uq_role_key(role_key),
  CONSTRAINT fk_role_definition FOREIGN KEY(role_id) REFERENCES roles(role_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS app_settings (
  setting_key VARCHAR(100) NOT NULL,
  setting_value TEXT NOT NULL,
  updated_by INT UNSIGNED NULL,
  updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY(setting_key), CONSTRAINT fk_setting_actor FOREIGN KEY(updated_by) REFERENCES users(user_id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO app_settings(setting_key,setting_value)
SELECT 'session_idle_seconds','1800' WHERE NOT EXISTS(SELECT 1 FROM app_settings WHERE setting_key='session_idle_seconds');
INSERT INTO app_settings(setting_key,setting_value)
SELECT 'reminder_days','7' WHERE NOT EXISTS(SELECT 1 FROM app_settings WHERE setting_key='reminder_days');
INSERT INTO app_settings(setting_key,setting_value)
SELECT 'max_document_bytes','10485760' WHERE NOT EXISTS(SELECT 1 FROM app_settings WHERE setting_key='max_document_bytes');

CREATE TABLE IF NOT EXISTS active_sessions (
  active_session_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  user_id INT UNSIGNED NOT NULL,
  session_hash CHAR(64) NOT NULL,
  slot_hash CHAR(64) NOT NULL,
  ip_address VARCHAR(45) NOT NULL,
  user_agent VARCHAR(255) NULL,
  last_seen_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  revoked_at DATETIME NULL,
  PRIMARY KEY(active_session_id), UNIQUE KEY uq_active_session_slot(session_hash,slot_hash), KEY idx_sessions_user(user_id,revoked_at,last_seen_at),
  CONSTRAINT fk_session_user FOREIGN KEY(user_id) REFERENCES users(user_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS login_attempts (
  login_attempt_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  identity_hash CHAR(64) NOT NULL,
  ip_address VARCHAR(45) NOT NULL,
  succeeded TINYINT(1) NOT NULL DEFAULT 0,
  attempted_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY(login_attempt_id), KEY idx_login_attempts_ip(ip_address,attempted_at), KEY idx_login_attempts_identity(identity_hash,attempted_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO document_types(name,applies_to,required,expiry_required)
SELECT 'Proof of identity','recruitment',1,0 WHERE NOT EXISTS(SELECT 1 FROM document_types WHERE name='Proof of identity');
INSERT INTO document_types(name,applies_to,required,expiry_required)
SELECT 'Professional eligibility','recruitment',1,1 WHERE NOT EXISTS(SELECT 1 FROM document_types WHERE name='Professional eligibility');
INSERT INTO document_types(name,applies_to,required,expiry_required)
SELECT 'Education credentials','recruitment',1,0 WHERE NOT EXISTS(SELECT 1 FROM document_types WHERE name='Education credentials');
INSERT INTO document_types(name,applies_to,required,expiry_required)
SELECT 'Training and experience records','all',0,0 WHERE NOT EXISTS(SELECT 1 FROM document_types WHERE name='Training and experience records');

-- No policy weights are asserted here. Admin must confirm these placeholders against policy.
INSERT INTO rubric_versions(name,vacancy_type,version_no,policy_reference,formula_note,active,change_reason)
SELECT 'Initial policy placeholder',v.type,1,'confirm against policy','confirm against policy; no automated final decision',0,'Initial placeholder pending policy confirmation'
FROM (SELECT 'recruitment' AS type UNION ALL SELECT 'promotion') v
WHERE NOT EXISTS(SELECT 1 FROM rubric_versions r WHERE r.name='Initial policy placeholder' AND r.vacancy_type=v.type AND r.version_no=1);

INSERT INTO rubric_criteria(rubric_version_id,criterion_key,label,criterion_type,weight,max_score,rule_json)
SELECT r.rubric_version_id,c.k,c.label,c.kind,0,100,JSON_OBJECT('policy_status','confirm against policy')
FROM rubric_versions r JOIN (
  SELECT 'education' k,'Education' label,'eligibility' kind UNION ALL
  SELECT 'eligibility','Civil service or professional eligibility','eligibility' UNION ALL
  SELECT 'experience','Relevant experience','score' UNION ALL
  SELECT 'training','Relevant training','score' UNION ALL
  SELECT 'position_criteria','Position-specific criteria','score'
) c
WHERE r.name='Initial policy placeholder'
AND NOT EXISTS(SELECT 1 FROM rubric_criteria x WHERE x.rubric_version_id=r.rubric_version_id AND x.criterion_key=c.k);

INSERT INTO role_definitions(role_id,role_key,dashboard_folder,signup_allowed,description)
SELECT role_id, CASE role_name
 WHEN 'Teacher' THEN 'teacher' WHEN 'School Personnel' THEN 'school_personnel' WHEN 'School Head' THEN 'school_head'
 WHEN 'Public Schools District Supervisor' THEN 'psds' WHEN 'Division Personnel' THEN 'division_personnel'
 WHEN 'Other Authorized Official' THEN 'authorized_official' WHEN 'Applicant' THEN 'applicant' WHEN 'Administrator' THEN 'admin' END,
 CASE role_name WHEN 'Teacher' THEN 'Teachers' WHEN 'School Personnel' THEN 'School Personnel' WHEN 'School Head' THEN 'School Heads'
 WHEN 'Public Schools District Supervisor' THEN 'PSDSs' WHEN 'Division Personnel' THEN 'Division Personnel'
 WHEN 'Other Authorized Official' THEN 'Authorized Officials' WHEN 'Applicant' THEN 'Applicants' WHEN 'Administrator' THEN 'Admin' END,
 IF(role_name='Administrator',0,1),
  CASE role_name
    WHEN 'Division Personnel' THEN 'Consolidate division records, rate assigned applicants anonymously, and complete validation using approved criteria.'
    WHEN 'Other Authorized Official' THEN 'Review division summaries, verify assigned recruitment records, and record authorized human decisions.'
    WHEN 'Applicant' THEN 'Apply for open opportunities and track your application progress.'
    ELSE role_name
  END
FROM roles WHERE role_name IN ('Teacher','School Personnel','School Head','Public Schools District Supervisor','Division Personnel','Other Authorized Official','Applicant','Administrator')
ON DUPLICATE KEY UPDATE dashboard_folder=VALUES(dashboard_folder);

INSERT INTO role_permissions(role_id,permission_key,granted)
SELECT r.role_id,p.permission_key,
 CASE WHEN r.role_name='Administrator' THEN 1
      WHEN p.permission_key='notification.view' THEN 1
      WHEN p.permission_key IN ('application.create','application.view_own') AND r.role_name='Applicant' THEN 1
      WHEN p.permission_key IN ('submission.create','submission.edit_own','application.create','application.view_own') AND r.role_name IN ('Teacher','School Personnel') THEN 1
      WHEN p.permission_key IN ('application.create','application.view_own') AND r.role_name IN ('School Head','Public Schools District Supervisor','Division Personnel') THEN 1
      WHEN p.permission_key IN ('submission.review','report.validate','personnel.view_school') AND r.role_name IN ('School Head','Public Schools District Supervisor','Division Personnel') THEN 1
      WHEN p.permission_key='application.view_anonymous' AND r.role_name IN ('Division Personnel','Other Authorized Official') THEN 1
      WHEN p.permission_key='application.rate_anonymous' AND r.role_name='Division Personnel' THEN 1
      WHEN p.permission_key IN ('application.approve_scores','application.final_decision','application.reveal_identity','application.document_review') AND r.role_name='Other Authorized Official' THEN 1
      WHEN p.permission_key IN ('report.view_division') AND r.role_name IN ('Division Personnel','Other Authorized Official') THEN 1 ELSE 0 END
FROM roles r CROSS JOIN (
 SELECT 'submission.create' permission_key UNION ALL SELECT 'submission.edit_own' UNION ALL SELECT 'submission.review'
 UNION ALL SELECT 'report.validate' UNION ALL SELECT 'report.view_division' UNION ALL SELECT 'personnel.view_school'
 UNION ALL SELECT 'application.create' UNION ALL SELECT 'application.view_own' UNION ALL SELECT 'application.view_anonymous'
 UNION ALL SELECT 'application.rate_anonymous' UNION ALL SELECT 'application.approve_scores' UNION ALL SELECT 'application.final_decision'
 UNION ALL SELECT 'application.document_review' UNION ALL SELECT 'application.reveal_identity' UNION ALL SELECT 'notification.view'
) p WHERE 1=1
ON DUPLICATE KEY UPDATE permission_key=VALUES(permission_key);

-- Default notification access is available to every role for that account's own notices.
-- Preserve any explicit Admin change, which records updated_by.
UPDATE role_permissions rp JOIN roles r ON r.role_id=rp.role_id
SET rp.granted=1
WHERE rp.permission_key='notification.view' AND rp.updated_by IS NULL
  AND r.role_name IN ('Teacher','School Personnel','School Head','Public Schools District Supervisor','Division Personnel','Other Authorized Official','Applicant');
