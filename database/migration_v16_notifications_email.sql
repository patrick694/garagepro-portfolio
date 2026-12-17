-- Migration v16: In-app notifications + Invoice email tracking
CREATE TABLE IF NOT EXISTS notifications (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NULL,
    type ENUM("info","warning","success","error") NOT NULL DEFAULT "info",
    title VARCHAR(255) NOT NULL,
    message TEXT NOT NULL,
    module VARCHAR(50) NULL,
    reference_type VARCHAR(50) NULL,
    reference_id INT NULL,
    dedup_key VARCHAR(255) NULL,
    read_at TIMESTAMP NULL DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_notif_user_unread (user_id, read_at),
    INDEX idx_notif_dedup (dedup_key),
    INDEX idx_notif_created (created_at),
    CONSTRAINT fk_notif_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS invoice_emails (
    id INT AUTO_INCREMENT PRIMARY KEY,
    invoice_id INT NOT NULL,
    sent_to VARCHAR(255) NOT NULL,
    sent_by INT NULL,
    subject VARCHAR(500) NOT NULL,
    body_preview TEXT NULL,
    has_pdf TINYINT(1) DEFAULT 1,
    status ENUM("sent","failed","bounced") DEFAULT "sent",
    error_message VARCHAR(500) NULL,
    gmail_message_id VARCHAR(255) NULL,
    sent_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_ie_invoice (invoice_id),
    CONSTRAINT fk_ie_invoice FOREIGN KEY (invoice_id) REFERENCES invoices(id) ON DELETE CASCADE,
    CONSTRAINT fk_ie_user FOREIGN KEY (sent_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
