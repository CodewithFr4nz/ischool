USE ischool_portal;

-- Keep the teacher dashboard's date-filtered counts and recent lists index-backed.
ALTER TABLE attendance
  ADD KEY idx_attendance_recorder_date (recorded_by, attendance_date);

ALTER TABLE academic_grades
  ADD KEY idx_academic_grades_recorder_updated (recorded_by, updated_at);

ALTER TABLE assessment_scores
  ADD KEY idx_assessment_scores_recorder_updated (recorded_by, updated_at, assessment_id);

ALTER TABLE teacher_score_records
  ADD KEY idx_teacher_score_records_recorder_updated (recorded_by, updated_at, score_item_id);

SELECT 'Teacher dashboard metric indexes are ready.' AS migration_result;
