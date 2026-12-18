-- Migration V4: Google Calendar Integration
-- Date: 2026-02-13

-- Store OAuth2 tokens for Google Calendar per user
CREATE TABLE IF NOT EXISTS google_calendar_tokens (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    access_token TEXT NOT NULL,
    refresh_token TEXT NOT NULL,
    token_type VARCHAR(50) DEFAULT 'Bearer',
    expires_at DATETIME NOT NULL,
    scope TEXT,
    calendar_id VARCHAR(255) DEFAULT 'primary',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY unique_user (user_id),
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Add google_event_id to planning_items for sync tracking
ALTER TABLE planning_items 
    ADD COLUMN google_event_id VARCHAR(255) DEFAULT NULL AFTER status,
    ADD COLUMN google_synced_at DATETIME DEFAULT NULL AFTER google_event_id,
    ADD INDEX idx_google_event (google_event_id);
