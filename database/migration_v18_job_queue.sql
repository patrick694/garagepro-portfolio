-- ============================================================
-- Migration v18 — Database-backed async job queue
-- GaragePro, februari 2026
-- ============================================================

CREATE TABLE IF NOT EXISTS jobs (
    id            BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    queue         VARCHAR(100)    NOT NULL DEFAULT 'default',
    job_class     VARCHAR(255)    NOT NULL,
    payload       JSON            NOT NULL,
    attempts      TINYINT         NOT NULL DEFAULT 0,
    max_attempts  TINYINT         NOT NULL DEFAULT 3,
    status        ENUM('pending','processing','done','failed') NOT NULL DEFAULT 'pending',
    available_at  DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
    started_at    DATETIME        NULL,
    finished_at   DATETIME        NULL,
    error         TEXT            NULL,
    created_at    DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    INDEX idx_queue_status_available (queue, status, available_at),
    INDEX idx_status_created (status, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS failed_jobs (
    id          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    job_id      BIGINT UNSIGNED NULL,
    queue       VARCHAR(100)    NOT NULL,
    job_class   VARCHAR(255)    NOT NULL,
    payload     JSON            NOT NULL,
    attempts    TINYINT         NOT NULL,
    error       TEXT            NOT NULL,
    failed_at   DATETIME        NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    INDEX idx_failed_class (job_class),
    INDEX idx_failed_at (failed_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
