-- Daily learner quests, saved answers, stamps, and streak repairs.
USE ischool_portal;

CREATE TABLE IF NOT EXISTS learner_daily_quest_days (
  learner_user_id BIGINT UNSIGNED NOT NULL,
  quest_date DATE NOT NULL,
  quest_key VARCHAR(80) NOT NULL,
  status ENUM('ready', 'completed') NOT NULL DEFAULT 'ready',
  attempt_count INT UNSIGNED NOT NULL DEFAULT 0,
  streak_repaired TINYINT(1) NOT NULL DEFAULT 0,
  completed_at TIMESTAMP NULL DEFAULT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (learner_user_id, quest_date),
  KEY idx_learner_daily_quest_stamps (learner_user_id, status, quest_date),
  KEY idx_learner_daily_quest_recovery (learner_user_id, streak_repaired, quest_date),
  CONSTRAINT fk_learner_daily_quest_user FOREIGN KEY (learner_user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;
