-- v39: Belgische wetgeving — Peppol UBL BIS 3.0, wettelijke
-- factuurvermeldingen, Car-Pass queue/retry, register-correcties.
-- Idempotent (IF NOT EXISTS) zodat docker_init + migratie samenvallen.

-- Factuur: datum dienst, gestructureerde mededeling, btw-regime,
-- creditnota-verwijzing, Peppol statusopvolging, archief.
ALTER TABLE invoices
  ADD COLUMN IF NOT EXISTS service_date DATE NULL,
  ADD COLUMN IF NOT EXISTS structured_reference VARCHAR(20) NULL,
  ADD COLUMN IF NOT EXISTS vat_regime VARCHAR(30) NOT NULL DEFAULT 'standaard',
  ADD COLUMN IF NOT EXISTS original_invoice_id INT NULL,
  ADD COLUMN IF NOT EXISTS issued_at DATETIME NULL,
  ADD COLUMN IF NOT EXISTS archive_hash CHAR(64) NULL,
  ADD COLUMN IF NOT EXISTS peppol_attempts INT NOT NULL DEFAULT 0,
  ADD COLUMN IF NOT EXISTS peppol_queued_at DATETIME NULL,
  ADD COLUMN IF NOT EXISTS peppol_last_attempt_at DATETIME NULL;
ALTER TABLE invoices
  ADD INDEX IF NOT EXISTS idx_invoices_original (original_invoice_id),
  ADD INDEX IF NOT EXISTS idx_invoices_peppol_status (peppol_status);

-- Klant Peppol-endpoint (0208 ondernemingsnummer of expliciet id).
ALTER TABLE customers
  ADD COLUMN IF NOT EXISTS peppol_id VARCHAR(100) NULL;

-- Access Point keuze: 'storecove' (betaald, bestaand) of 'mock'
-- (demo/test zonder account). Default blijft storecove zodat
-- bestaande installaties niets merken.
ALTER TABLE peppol_settings
  ADD COLUMN IF NOT EXISTS access_point VARCHAR(20) NOT NULL DEFAULT 'storecove';

-- Inkomende leveranciersfacturen via UBL-import.
-- Idempotent op (supplier_key, invoice_number): dezelfde UBL opnieuw
-- importeren geeft de bestaande rij terug, geen duplicaat.
CREATE TABLE IF NOT EXISTS incoming_invoices (
  id INT AUTO_INCREMENT PRIMARY KEY,
  supplier_key VARCHAR(60) NOT NULL,
  supplier_name VARCHAR(255) NOT NULL DEFAULT '',
  supplier_vat VARCHAR(50) NULL,
  invoice_number VARCHAR(100) NOT NULL,
  type VARCHAR(20) NOT NULL DEFAULT 'factuur',
  issue_date DATE NULL,
  due_date DATE NULL,
  currency VARCHAR(3) NOT NULL DEFAULT 'EUR',
  payment_reference VARCHAR(100) NULL,
  iban VARCHAR(50) NULL,
  subtotal DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  vat_amount DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  total DECIMAL(12,2) NOT NULL DEFAULT 0.00,
  lines_json LONGTEXT NULL,
  ubl_xml LONGTEXT NULL,
  ubl_hash CHAR(64) NULL,
  status VARCHAR(30) NOT NULL DEFAULT 'ontvangen',
  source VARCHAR(30) NOT NULL DEFAULT 'ubl_import',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  UNIQUE KEY uq_incoming_supplier_number (supplier_key, invoice_number),
  KEY idx_incoming_status (status),
  KEY idx_incoming_issue_date (issue_date)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Car-Pass: queue/retry + werkbeschrijving bewaren bij klaarzetten.
ALTER TABLE carpass_observations
  ADD COLUMN IF NOT EXISTS attempts INT NOT NULL DEFAULT 0,
  ADD COLUMN IF NOT EXISTS queued_at DATETIME NULL,
  ADD COLUMN IF NOT EXISTS last_attempt_at DATETIME NULL,
  ADD COLUMN IF NOT EXISTS work_description TEXT NULL,
  ADD COLUMN IF NOT EXISTS activities_json LONGTEXT NULL;
ALTER TABLE carpass_settings
  ADD COLUMN IF NOT EXISTS mock_mode TINYINT(1) NOT NULL DEFAULT 0;

-- Garageregister: correctie via tegenboeking i.p.v. wijzigen.
ALTER TABLE garage_register
  ADD COLUMN IF NOT EXISTS entry_type VARCHAR(20) NOT NULL DEFAULT 'entry',
  ADD COLUMN IF NOT EXISTS correction_of_id INT NULL,
  ADD COLUMN IF NOT EXISTS locked_at DATETIME NULL;
ALTER TABLE garage_register_audit
  MODIFY action ENUM('created','updated','locked','unlocked','correction') NOT NULL;
