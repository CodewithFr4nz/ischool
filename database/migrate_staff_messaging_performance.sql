USE ischool_portal;

-- Speeds up matching learners to teacher-assigned sections in staff messaging.
ALTER TABLE learner_profiles
  ADD KEY idx_learner_profiles_section (grade_level, section_name, user_id);

ALTER TABLE teacher_subject_sections
  ADD KEY idx_teacher_subject_sections_section (grade_level, section_name, subject_id);

SELECT 'Staff messaging performance indexes are ready.' AS migration_result;
