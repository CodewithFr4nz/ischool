-- Add school identity fields to staff accounts.
USE ischool_portal;

SET @has_school_id = (
  SELECT COUNT(*)
  FROM information_schema.columns
  WHERE table_schema = DATABASE() AND table_name = 'users' AND column_name = 'school_id'
);
SET @sql_school_id = IF(@has_school_id = 0,
  'ALTER TABLE users ADD COLUMN school_id VARCHAR(30) NULL AFTER email',
  'SELECT 1'
);
PREPARE stmt_school_id FROM @sql_school_id;
EXECUTE stmt_school_id;
DEALLOCATE PREPARE stmt_school_id;

SET @has_school_name = (
  SELECT COUNT(*)
  FROM information_schema.columns
  WHERE table_schema = DATABASE() AND table_name = 'users' AND column_name = 'school_name'
);
SET @sql_school_name = IF(@has_school_name = 0,
  'ALTER TABLE users ADD COLUMN school_name VARCHAR(180) NULL AFTER school_id',
  'SELECT 1'
);
PREPARE stmt_school_name FROM @sql_school_name;
EXECUTE stmt_school_name;
DEALLOCATE PREPARE stmt_school_name;

-- Carry existing teacher school profiles into the account-level fields.
SET @has_teacher_school_profiles = (
  SELECT COUNT(*)
  FROM information_schema.tables
  WHERE table_schema = DATABASE() AND table_name = 'teacher_school_profiles'
);
SET @sql_backfill_teacher_school = IF(@has_teacher_school_profiles > 0,
  'UPDATE users u JOIN teacher_school_profiles p ON p.teacher_id = u.id SET u.school_id = COALESCE(NULLIF(u.school_id, ''''), p.school_id), u.school_name = COALESCE(NULLIF(u.school_name, ''''), p.school_name) WHERE u.role = ''teacher''',
  'SELECT 1'
);
PREPARE stmt_backfill_teacher_school FROM @sql_backfill_teacher_school;
EXECUTE stmt_backfill_teacher_school;
DEALLOCATE PREPARE stmt_backfill_teacher_school;
