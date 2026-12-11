CREATE TABLE IF NOT EXISTS users (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    email TEXT NOT NULL UNIQUE COLLATE NOCASE,
    password_hash TEXT NOT NULL,
    created_at TEXT NOT NULL
);

CREATE TABLE IF NOT EXISTS watches (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    user_id INTEGER NOT NULL REFERENCES users (id) ON DELETE CASCADE,
    name TEXT NOT NULL,
    url TEXT NOT NULL,
    selector TEXT NULL,
    frequency_minutes INTEGER NOT NULL DEFAULT 60,
    threshold_percent REAL NOT NULL DEFAULT 0,
    ignore_noise INTEGER NOT NULL DEFAULT 1,
    ignore_patterns TEXT NULL,
    notify_email INTEGER NOT NULL DEFAULT 1,
    telegram_chat_id TEXT NULL,
    feed_token TEXT NOT NULL UNIQUE,
    active INTEGER NOT NULL DEFAULT 1,
    next_check_at TEXT NULL,
    last_checked_at TEXT NULL,
    last_changed_at TEXT NULL,
    last_error TEXT NULL,
    error_count INTEGER NOT NULL DEFAULT 0,
    created_at TEXT NOT NULL
);

CREATE INDEX IF NOT EXISTS idx_watches_due ON watches (active, next_check_at);
CREATE INDEX IF NOT EXISTS idx_watches_user ON watches (user_id);

CREATE TABLE IF NOT EXISTS snapshots (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    watch_id INTEGER NOT NULL REFERENCES watches (id) ON DELETE CASCADE,
    content_hash TEXT NOT NULL,
    content TEXT NOT NULL,
    change_percent REAL NULL,
    lines_added INTEGER NOT NULL DEFAULT 0,
    lines_removed INTEGER NOT NULL DEFAULT 0,
    created_at TEXT NOT NULL
);

CREATE INDEX IF NOT EXISTS idx_snapshots_watch ON snapshots (watch_id, id);

CREATE TABLE IF NOT EXISTS login_attempts (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    ip TEXT NOT NULL,
    attempted_at TEXT NOT NULL
);

CREATE INDEX IF NOT EXISTS idx_login_attempts ON login_attempts (ip, attempted_at);
