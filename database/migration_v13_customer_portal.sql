-- ============================================================
-- Migration V13: Klantenportaal — Customer Portal
-- Datum: 2026-02-15
-- ============================================================

-- 1. Klantenportaal accounts
CREATE TABLE IF NOT EXISTS customer_portal_accounts (
    id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    customer_id     INT UNSIGNED NOT NULL,
    email           VARCHAR(255) NOT NULL,
    password_hash   VARCHAR(255) NOT NULL,
    is_active       BOOLEAN DEFAULT TRUE,
    invite_token    VARCHAR(128) DEFAULT NULL,
    invite_expires  DATETIME DEFAULT NULL,
    last_login      DATETIME DEFAULT NULL,
    login_count     INT UNSIGNED DEFAULT 0,
    reset_token     VARCHAR(128) DEFAULT NULL,
    reset_expires   DATETIME DEFAULT NULL,
    created_at      TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at      TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY idx_portal_email (email),
    KEY idx_portal_customer (customer_id),
    KEY idx_portal_invite (invite_token),
    KEY idx_portal_reset (reset_token)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 2. Digitale handtekeningen op offertes
CREATE TABLE IF NOT EXISTS quote_signatures (
    id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    invoice_id      INT UNSIGNED NOT NULL COMMENT 'FK naar invoices (type=offerte)',
    customer_id     INT UNSIGNED NOT NULL,
    portal_account_id INT UNSIGNED NOT NULL,
    signature_data  MEDIUMTEXT NOT NULL COMMENT 'Base64-encoded PNG van de handtekening',
    signer_name     VARCHAR(255) NOT NULL COMMENT 'Naam bij ondertekening',
    signer_ip       VARCHAR(45) NOT NULL COMMENT 'IPv4 of IPv6',
    user_agent      TEXT DEFAULT NULL COMMENT 'Browser user-agent',
    signed_at       DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    created_at      TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY idx_sig_invoice (invoice_id),
    KEY idx_sig_customer (customer_id),
    KEY idx_sig_portal (portal_account_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 3. Uitbreidingen op invoices tabel
ALTER TABLE invoices
    ADD COLUMN IF NOT EXISTS signature_requested BOOLEAN DEFAULT FALSE AFTER tracked_status,
    ADD COLUMN IF NOT EXISTS signature_requested_at DATETIME DEFAULT NULL AFTER signature_requested,
    ADD COLUMN IF NOT EXISTS signature_received_at DATETIME DEFAULT NULL AFTER signature_requested_at,
    ADD COLUMN IF NOT EXISTS portal_visible BOOLEAN DEFAULT FALSE AFTER signature_received_at;

-- 4. Portaal-activiteitenlog
CREATE TABLE IF NOT EXISTS customer_portal_log (
    id              BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    portal_account_id INT UNSIGNED NOT NULL,
    customer_id     INT UNSIGNED NOT NULL,
    action          VARCHAR(50) NOT NULL,
    resource_type   VARCHAR(30) DEFAULT NULL,
    resource_id     INT UNSIGNED DEFAULT NULL,
    ip_address      VARCHAR(45) DEFAULT NULL,
    user_agent      TEXT DEFAULT NULL,
    metadata        JSON DEFAULT NULL,
    created_at      TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    KEY idx_log_portal (portal_account_id),
    KEY idx_log_customer (customer_id),
    KEY idx_log_action (action),
    KEY idx_log_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- 5. Index voor snelle portal queries
CREATE INDEX IF NOT EXISTS idx_invoices_portal
    ON invoices (customer_id, portal_visible, type);
