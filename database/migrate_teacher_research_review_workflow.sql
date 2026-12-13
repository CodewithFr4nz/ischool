-- Add the subject-coordinator first review before school-head approval.
-- Run after migrate_teacher_research_projects.sql and migrate_teacher_research_template_ai.sql.
USE ischool_portal;

ALTER TABLE teacher_research_proposals
  MODIFY COLUMN status ENUM('draft','coordinator_review','submitted','returned','endorsed','declined','in_progress','completed') NOT NULL DEFAULT 'draft';

ALTER TABLE teacher_research_proposal_events
  MODIFY COLUMN event_type ENUM('created','updated','submitted','coordinator_approved','returned','endorsed','declined','implementation_started','completed') NOT NULL;

-- Any proposal that was waiting directly for the school head enters the new first-review queue.
UPDATE teacher_research_proposals
SET status = 'coordinator_review'
WHERE status = 'submitted'
  AND NOT EXISTS (
    SELECT 1 FROM teacher_research_proposal_events e
    WHERE e.proposal_id = teacher_research_proposals.id
      AND e.event_type = 'coordinator_approved'
      AND e.to_status = 'submitted'
  );

SELECT 'Teacher research coordinator and school-head review workflow is ready.' AS migration_result;
