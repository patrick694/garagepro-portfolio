-- Migration v9: peppol_log (ontbrak in de oorspronkelijke keten v5-v9)
-- Gereconstrueerd uit PeppolService.php voor de publieke portfolio-repo.

CREATE TABLE IF NOT EXISTS peppol_log (
  id INT AUTO_INCREMENT PRIMARY KEY,
  invoice_id INT NOT NULL,
  action VARCHAR(50) NOT NULL,
  storecove_id VARCHAR(100) NULL,
  request_data LONGTEXT NULL,
  response_data LONGTEXT NULL,
  error_message TEXT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_peppol_invoice (invoice_id),
  INDEX idx_peppol_created (created_at),
  CONSTRAINT fk_peppol_invoice FOREIGN KEY (invoice_id) REFERENCES invoices(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- sepay_transactions ontbrak eveneens; gereconstrueerd uit SepayService.php.
CREATE TABLE IF NOT EXISTS sepay_transactions (
  id INT AUTO_INCREMENT PRIMARY KEY,
  factuur_id INT NULL,
  werkorder_id INT NULL,
  transaction_ref VARCHAR(100) NOT NULL,
  merchant_ref VARCHAR(100) NULL,
  amount DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  status VARCHAR(30) NOT NULL DEFAULT 'pending',
  sepay_status VARCHAR(50) NULL,
  terminal_ip VARCHAR(45) NULL,
  terminal_port INT NULL,
  message TEXT NULL,
  transaction_error TEXT NULL,
  transaction_result TEXT NULL,
  request_data LONGTEXT NULL,
  response_data LONGTEXT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_sepay_transaction_ref (transaction_ref),
  INDEX idx_sepay_factuur (factuur_id),
  INDEX idx_sepay_status (status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- invoices.tracked_status: stond alleen in de overgeslagen CREATE van v3.
ALTER TABLE invoices ADD COLUMN IF NOT EXISTS tracked_status VARCHAR(50) DEFAULT NULL;

-- token_blacklist: alleen verwacht door migration_v15, niet gebruikt in src/.
CREATE TABLE IF NOT EXISTS token_blacklist (
  id INT AUTO_INCREMENT PRIMARY KEY,
  user_id INT NOT NULL,
  token_hash VARCHAR(255) NOT NULL,
  expires_at DATETIME NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_token_blacklist_user (user_id),
  INDEX idx_token_blacklist_hash (token_hash)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- quote_portal_emails ontbrak; gereconstrueerd uit QuotePortalService.php.
CREATE TABLE IF NOT EXISTS quote_portal_emails (
  id INT AUTO_INCREMENT PRIMARY KEY,
  invoice_id INT NOT NULL,
  customer_id INT NULL,
  portal_account_id INT NULL,
  email_to VARCHAR(255) NOT NULL,
  email_type VARCHAR(50) NULL,
  sent_by_user_id INT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_quote_email_invoice (invoice_id),
  INDEX idx_quote_email_customer (customer_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- status_definitions ontbrak; gereconstrueerd uit StatusCache/StatusController.
CREATE TABLE IF NOT EXISTS status_definitions (
  id INT AUTO_INCREMENT PRIMARY KEY,
  status_code VARCHAR(50) NOT NULL UNIQUE,
  display_name VARCHAR(100) NOT NULL,
  can_transition_to JSON NULL,
  requires_approval BOOLEAN DEFAULT FALSE,
  sort_order INT NOT NULL DEFAULT 0,
  is_active BOOLEAN DEFAULT TRUE,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT INTO status_definitions (status_code, display_name, can_transition_to, requires_approval, sort_order) VALUES
('OPEN', 'Open', '["IN_PROGRESS","WAITING_APPROVAL","CANCELLED"]', FALSE, 10),
('WAITING_APPROVAL', 'Wacht op goedkeuring', '["IN_PROGRESS","CANCELLED"]', TRUE, 20),
('IN_PROGRESS', 'In behandeling', '["WAITING_PARTS","COMPLETED","CANCELLED"]', FALSE, 30),
('WAITING_PARTS', 'Wacht op onderdelen', '["IN_PROGRESS","CANCELLED"]', FALSE, 40),
('COMPLETED', 'Afgerond', '["INVOICED"]', FALSE, 50),
('INVOICED', 'Gefactureerd', '[]', FALSE, 60),
('CANCELLED', 'Geannuleerd', '[]', FALSE, 70)
ON DUPLICATE KEY UPDATE display_name = VALUES(display_name);

-- vehicles.is_active ontbrak; verwacht door migration_v21 index.
ALTER TABLE vehicles ADD COLUMN IF NOT EXISTS is_active BOOLEAN DEFAULT TRUE;
