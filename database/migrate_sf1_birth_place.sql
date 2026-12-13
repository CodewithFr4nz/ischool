-- Add the SF1 Birth Place (Province) field to databases that already ran the
-- learner-details migration before birthplace was included.
USE ischool_portal;

SET @sf1_birth_place_sql = IF(
  (SELECT COUNT(*)
   FROM information_schema.COLUMNS
   WHERE TABLE_SCHEMA = DATABASE()
     AND TABLE_NAME = 'learner_profiles'
     AND COLUMN_NAME = 'birth_place') = 0,
  'ALTER TABLE learner_profiles ADD COLUMN birth_place VARCHAR(120) NULL AFTER age_as_of_june',
  'SELECT 1'
);
PREPARE sf1_birth_place_statement FROM @sf1_birth_place_sql;
EXECUTE sf1_birth_place_statement;
DEALLOCATE PREPARE sf1_birth_place_statement;
