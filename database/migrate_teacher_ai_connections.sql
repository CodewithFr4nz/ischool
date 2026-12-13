CREATE TABLE IF NOT EXISTS teacher_ai_provider_keys (
    teacher_id BIGINT UNSIGNED NOT NULL,
    provider VARCHAR(24) NOT NULL,
    api_key_encrypted MEDIUMTEXT NOT NULL,
    key_last4 VARCHAR(8) NOT NULL DEFAULT '',
    models_json LONGTEXT NULL,
    models_checked_at DATETIME NULL,
    connected_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (teacher_id, provider),
    CONSTRAINT fk_teacher_ai_provider_keys_teacher
        FOREIGN KEY (teacher_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS teacher_ai_preferences (
    teacher_id BIGINT UNSIGNED NOT NULL,
    default_provider VARCHAR(24) NULL,
    default_model VARCHAR(160) NULL,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (teacher_id),
    CONSTRAINT fk_teacher_ai_preferences_teacher
        FOREIGN KEY (teacher_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS teacher_ai_generation_requests (
    request_id CHAR(32) CHARACTER SET ascii COLLATE ascii_bin NOT NULL,
    teacher_id BIGINT UNSIGNED NOT NULL,
    status ENUM('running', 'cancelled', 'finished') NOT NULL DEFAULT 'running',
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (request_id),
    KEY idx_teacher_ai_generation_teacher_created (teacher_id, created_at),
    CONSTRAINT fk_teacher_ai_generation_teacher
        FOREIGN KEY (teacher_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
