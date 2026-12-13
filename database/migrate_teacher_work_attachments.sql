-- Enable private PowerPoint, Word, PDF, and image attachments on tasks and assessments.
-- Apply after database/migrate_teacher_work_resources.sql.
USE ischool_portal;

ALTER TABLE teacher_task_resources
  MODIFY resource_type ENUM('link','video','file') NOT NULL;

ALTER TABLE teacher_assessment_resources
  MODIFY resource_type ENUM('link','video','file') NOT NULL;

SELECT 'Teacher work file attachments are ready.' AS migration_result;
