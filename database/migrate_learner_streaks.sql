-- Daily learner dashboard streaks and classroom rankings.
-- Apply after migrate_teacher_attendance_workflow.sql and migrate_teacher_classroom_tasks.sql.
USE ischool_portal;

CREATE TABLE IF NOT EXISTS learner_streaks (
  learner_user_id BIGINT UNSIGNED NOT NULL,
  current_streak INT UNSIGNED NOT NULL DEFAULT 0,
  longest_streak INT UNSIGNED NOT NULL DEFAULT 0,
  last_activity_date DATE NULL,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (learner_user_id),
  KEY idx_learner_streak_current (current_streak, last_activity_date),
  CONSTRAINT fk_learner_streak_user FOREIGN KEY (learner_user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS learner_streak_activity_days (
  learner_user_id BIGINT UNSIGNED NOT NULL,
  activity_date DATE NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (learner_user_id, activity_date),
  KEY idx_learner_streak_activity_date (activity_date, learner_user_id),
  CONSTRAINT fk_learner_streak_activity_user FOREIGN KEY (learner_user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- Carry forward learner work days from the task submission activity used by the
-- previous streak display. Dashboard visits are recorded alongside these days.
INSERT IGNORE INTO learner_streak_activity_days (learner_user_id, activity_date)
SELECT activity.learner_user_id, activity.activity_date
FROM (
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
) activity
WHERE activity.activity_date IS NOT NULL;
