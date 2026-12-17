-- Migration v19 — Database-backed rate limiting
-- Vervangt file-based /tmp implementatie in SecurityHelper.
-- Atomisch via INSERT ON DUPLICATE KEY UPDATE (MariaDB/InnoDB).

CREATE TABLE IF NOT EXISTS rate_limits (
    cache_key    VARCHAR(255) NOT NULL,
    requests     INT UNSIGNED NOT NULL DEFAULT 1,
    window_start DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (cache_key),
    INDEX idx_window_start (window_start)  -- voor periodieke cleanup
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
