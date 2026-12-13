-- Add assessment phase support used by the TOS and assessment builder.
-- Run once against ischool_portal for an existing installation.
USE ischool_portal;

ALTER TABLE assessments
  ADD COLUMN IF NOT EXISTS assessment_phase VARCHAR(80) NOT NULL DEFAULT 'practice' AFTER assessment_type;

SELECT 'Assessment phase support is ready.' AS migration_result;
