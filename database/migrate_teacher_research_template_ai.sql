-- Add versioned template types and structured section content for teacher proposals.
-- Run after database/migrate_teacher_research_projects.sql.
USE ischool_portal;

ALTER TABLE teacher_research_proposals
  ADD COLUMN IF NOT EXISTS template_type ENUM('basic_research','action_research','project_innovation') NULL AFTER proposal_type,
  ADD COLUMN IF NOT EXISTS template_content_json LONGTEXT NULL AFTER template_type;

-- Preserve existing work and open it in the closest corresponding template editor.
UPDATE teacher_research_proposals
SET template_type = CASE
  WHEN proposal_type = 'project' THEN 'project_innovation'
  WHEN research_type = 'basic' THEN 'basic_research'
  ELSE 'action_research'
END
WHERE template_type IS NULL;

SELECT 'Teacher proposal templates and structured content are ready.' AS migration_result;
