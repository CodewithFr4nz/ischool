CREATE TABLE IF NOT EXISTS user_presence (
  user_id BIGINT UNSIGNED NOT NULL,
  last_seen_at BIGINT UNSIGNED NOT NULL,
  PRIMARY KEY (user_id),
  KEY idx_user_presence_last_seen (last_seen_at),
  CONSTRAINT fk_user_presence_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
