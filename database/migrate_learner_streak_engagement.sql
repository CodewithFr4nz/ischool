-- Count learner learning activity and dashboard visits toward streaks.
-- Run after the learner streak, assessment delivery, classroom task, and daily quest migrations.
USE ischool_portal;

CREATE TABLE IF NOT EXISTS learner_streak_engagement_days (
  learner_user_id BIGINT UNSIGNED NOT NULL,
  activity_date DATE NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (learner_user_id, activity_date),
  KEY idx_learner_streak_engagement_date (activity_date, learner_user_id),
  CONSTRAINT fk_learner_streak_engagement_user FOREIGN KEY (learner_user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

SET @has_learner_streak_engagement_version = (
  SELECT COUNT(*) FROM information_schema.columns
  WHERE table_schema = DATABASE() AND table_name = 'learner_streaks'
    AND column_name = 'engagement_version'
);
SET @learner_streak_engagement_version_sql = IF(
  @has_learner_streak_engagement_version = 0,
  'ALTER TABLE learner_streaks ADD COLUMN engagement_version TINYINT UNSIGNED NOT NULL DEFAULT 0 AFTER last_activity_date',
  'SET @learner_streak_engagement_version_noop = 1'
);
PREPARE stmt_learner_streak_engagement_version FROM @learner_streak_engagement_version_sql;
EXECUTE stmt_learner_streak_engagement_version;
DEALLOCATE PREPARE stmt_learner_streak_engagement_version;

-- Keep all legacy activity dates: dashboard visits, submissions, and quests all
-- qualify under the current streak rule.
INSERT IGNORE INTO learner_streak_engagement_days (learner_user_id, activity_date)
SELECT activity.learner_user_id, activity.activity_date
FROM (
  SELECT learner_user_id, DATE(submitted_at) AS activity_date
  FROM learner_assessment_attempts
  WHERE attempt_status = 'submitted' AND submitted_at IS NOT NULL
  UNION
  SELECT s.learner_user_id, DATE(v.submitted_at) AS activity_date
  FROM teacher_task_submission_versions v
  JOIN teacher_task_submissions s ON s.id = v.submission_id
  WHERE v.submitted_at IS NOT NULL
  UNION
  SELECT learner_user_id, DATE(first_submitted_at) AS activity_date
  FROM teacher_task_submissions
  WHERE first_submitted_at IS NOT NULL
  UNION
  SELECT learner_user_id, DATE(last_submitted_at) AS activity_date
  FROM teacher_task_submissions
  WHERE last_submitted_at IS NOT NULL
  UNION
  SELECT learner_user_id, quest_date AS activity_date
  FROM learner_daily_quest_days
  WHERE status = 'completed'
  UNION
  SELECT learner_user_id, activity_date
  FROM learner_streak_activity_days
) activity
WHERE activity.activity_date IS NOT NULL;

-- Existing summaries rebuild lazily from qualifying activity on their next read.
-- engagement_version prevents a rerun from erasing recovered streaks.
