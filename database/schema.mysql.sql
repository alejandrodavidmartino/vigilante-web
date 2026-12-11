CREATE TABLE IF NOT EXISTS users (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    email VARCHAR(190) NOT NULL,
    password_hash VARCHAR(255) NOT NULL,
    created_at DATETIME NOT NULL,
    UNIQUE KEY uq_users_email (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS watches (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNSIGNED NOT NULL,
    name VARCHAR(120) NOT NULL,
    url VARCHAR(2048) NOT NULL,
    selector VARCHAR(255) NULL,
    frequency_minutes INT UNSIGNED NOT NULL DEFAULT 60,
    threshold_percent DECIMAL(5,2) NOT NULL DEFAULT 0,
    ignore_noise TINYINT(1) NOT NULL DEFAULT 1,
    ignore_patterns TEXT NULL,
    notify_email TINYINT(1) NOT NULL DEFAULT 1,
    telegram_chat_id VARCHAR(64) NULL,
    feed_token CHAR(32) NOT NULL,
    active TINYINT(1) NOT NULL DEFAULT 1,
    next_check_at DATETIME NULL,
    last_checked_at DATETIME NULL,
    last_changed_at DATETIME NULL,
    last_error VARCHAR(500) NULL,
    error_count INT UNSIGNED NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL,
    UNIQUE KEY uq_watches_feed (feed_token),
    KEY idx_watches_due (active, next_check_at),
    KEY idx_watches_user (user_id),
    CONSTRAINT fk_watches_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS snapshots (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    watch_id INT UNSIGNED NOT NULL,
    content_hash CHAR(64) NOT NULL,
    content MEDIUMTEXT NOT NULL,
    change_percent DECIMAL(5,2) NULL,
    lines_added INT UNSIGNED NOT NULL DEFAULT 0,
    lines_removed INT UNSIGNED NOT NULL DEFAULT 0,
    created_at DATETIME NOT NULL,
    KEY idx_snapshots_watch (watch_id, id),
    CONSTRAINT fk_snapshots_watch FOREIGN KEY (watch_id) REFERENCES watches (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS login_attempts (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    ip VARCHAR(45) NOT NULL,
    attempted_at DATETIME NOT NULL,
    KEY idx_login_attempts (ip, attempted_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
