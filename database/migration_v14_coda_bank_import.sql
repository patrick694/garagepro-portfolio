-- =========================================================================
-- CODA Bankimport — Database Migration v14
-- GaragePro — Belgische CODA bankafschriften verwerking
-- Conform Febelfin CODA v2 standaard & Belgische boekhoudwetgeving
-- =========================================================================

CREATE TABLE IF NOT EXISTS coda_files (
    id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    filename        VARCHAR(255) NOT NULL,
    original_content LONGTEXT NOT NULL COMMENT 'Origineel CODA-bestand (ongewijzigd bewaard)',
    file_hash       CHAR(64) NOT NULL COMMENT 'SHA-256 hash voor dupplicaatdetectie',
    file_size       INT UNSIGNED NOT NULL DEFAULT 0,
    bank_name       VARCHAR(100) DEFAULT NULL,
    bank_bic        VARCHAR(11) DEFAULT NULL,
    creation_date   DATE DEFAULT NULL COMMENT 'Aanmaakdatum volgens CODA header',
    upload_date     DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    uploaded_by     INT UNSIGNED DEFAULT NULL,
    statement_count INT UNSIGNED NOT NULL DEFAULT 0,
    status          ENUM('imported','processing','completed','error') NOT NULL DEFAULT 'imported',
    error_message   TEXT DEFAULT NULL,
    created_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_file_hash (file_hash),
    KEY idx_upload_date (upload_date),
    KEY idx_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS coda_statements (
    id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    coda_file_id    INT UNSIGNED NOT NULL,
    account_number  VARCHAR(34) NOT NULL COMMENT 'IBAN rekeningnummer',
    account_bic     VARCHAR(11) DEFAULT NULL,
    account_currency CHAR(3) NOT NULL DEFAULT 'EUR',
    statement_number VARCHAR(10) NOT NULL COMMENT 'Volgnummer bankafschrift',
    sequence_number  VARCHAR(10) DEFAULT NULL,
    opening_balance DECIMAL(15,2) NOT NULL DEFAULT 0.00,
    closing_balance DECIMAL(15,2) NOT NULL DEFAULT 0.00,
    opening_date    DATE DEFAULT NULL,
    closing_date    DATE DEFAULT NULL,
    transaction_count INT UNSIGNED NOT NULL DEFAULT 0,
    total_debit     DECIMAL(15,2) NOT NULL DEFAULT 0.00,
    total_credit    DECIMAL(15,2) NOT NULL DEFAULT 0.00,
    is_balanced     TINYINT(1) NOT NULL DEFAULT 1 COMMENT 'opening + credits - debits = closing',
    created_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (coda_file_id) REFERENCES coda_files(id) ON DELETE CASCADE,
    KEY idx_account (account_number),
    KEY idx_closing_date (closing_date),
    UNIQUE KEY uq_statement (account_number, statement_number, closing_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS coda_transactions (
    id                  INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    statement_id        INT UNSIGNED NOT NULL,
    coda_file_id        INT UNSIGNED NOT NULL,
    sequence_number     VARCHAR(10) NOT NULL,
    detail_number       VARCHAR(4) DEFAULT '0000',
    bank_reference      VARCHAR(50) DEFAULT NULL,
    transaction_date    DATE NOT NULL,
    value_date          DATE DEFAULT NULL,
    amount              DECIMAL(15,2) NOT NULL COMMENT 'Positief=credit, Negatief=debet',
    transaction_type    VARCHAR(10) DEFAULT NULL COMMENT 'CODA transactietype',
    transaction_family  VARCHAR(10) DEFAULT NULL,
    transaction_code    VARCHAR(10) DEFAULT NULL,
    transaction_category VARCHAR(10) DEFAULT NULL,
    type_description    VARCHAR(255) DEFAULT NULL,
    counterparty_name   VARCHAR(255) DEFAULT NULL,
    counterparty_account VARCHAR(34) DEFAULT NULL COMMENT 'IBAN tegenpartij',
    counterparty_bic    VARCHAR(11) DEFAULT NULL,
    communication       TEXT DEFAULT NULL COMMENT 'Vrije mededeling',
    structured_communication VARCHAR(25) DEFAULT NULL COMMENT 'Gestructureerde mededeling (OGM)',
    ogm_type            VARCHAR(10) DEFAULT NULL COMMENT 'OGM type (101=Belgisch standaard)',
    matched_invoice_id  INT UNSIGNED DEFAULT NULL,
    match_type          ENUM('ogm','reference','amount','manual','none') NOT NULL DEFAULT 'none',
    match_confidence    DECIMAL(5,2) DEFAULT NULL COMMENT 'Percentage zekerheid 0-100',
    matched_at          DATETIME DEFAULT NULL,
    matched_by          INT UNSIGNED DEFAULT NULL,
    is_reconciled       TINYINT(1) NOT NULL DEFAULT 0,
    reconciled_at       DATETIME DEFAULT NULL,
    reconciled_by       INT UNSIGNED DEFAULT NULL,
    cashbook_entry_id   INT UNSIGNED DEFAULT NULL,
    raw_data            JSON DEFAULT NULL COMMENT 'Originele CODA record data',
    notes               TEXT DEFAULT NULL,
    created_at          DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at          DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (statement_id) REFERENCES coda_statements(id) ON DELETE CASCADE,
    FOREIGN KEY (coda_file_id) REFERENCES coda_files(id) ON DELETE CASCADE,
    KEY idx_transaction_date (transaction_date),
    KEY idx_structured_comm (structured_communication),
    KEY idx_match_type (match_type),
    KEY idx_reconciled (is_reconciled),
    KEY idx_counterparty (counterparty_account),
    KEY idx_amount (amount),
    KEY idx_matched_invoice (matched_invoice_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS coda_settings (
    id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    setting_key     VARCHAR(100) NOT NULL,
    setting_value   TEXT DEFAULT NULL,
    description     VARCHAR(255) DEFAULT NULL,
    created_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at      DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_setting_key (setting_key)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO coda_settings (setting_key, setting_value, description) VALUES
('auto_match_enabled', '1', 'Automatisch matchen bij import'),
('auto_reconcile_threshold', '100', 'Automatisch afstemmen bij match confidence >= dit percentage'),
('default_account_number', '', 'Standaard IBAN rekeningnummer'),
('retention_years', '7', 'Bewaarperiode in jaren (wettelijk minimum 7)'),
('duplicate_check', '1', 'Controleer op dubbele imports (SHA-256)'),
('ogm_match_enabled', '1', 'Match op gestructureerde mededeling (OGM)'),
('reference_match_enabled', '1', 'Match op factuurreferentie in vrije mededeling'),
('amount_match_enabled', '1', 'Match op bedrag en datum'),
('amount_match_days', '5', 'Zoekvenster in dagen voor bedrag-matching')
ON DUPLICATE KEY UPDATE setting_key = setting_key;

CREATE OR REPLACE VIEW v_coda_unreconciled AS
SELECT
    ct.id,
    ct.transaction_date,
    ct.amount,
    ct.counterparty_name,
    ct.counterparty_account,
    ct.communication,
    ct.structured_communication,
    ct.match_type,
    ct.match_confidence,
    ct.matched_invoice_id,
    cs.account_number,
    cf.filename
FROM coda_transactions ct
JOIN coda_statements cs ON ct.statement_id = cs.id
JOIN coda_files cf ON ct.coda_file_id = cf.id
WHERE ct.is_reconciled = 0
ORDER BY ct.transaction_date DESC;
