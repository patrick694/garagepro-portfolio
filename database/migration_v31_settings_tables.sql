-- v31: ontbrekende settings-tabellen (peppol/sepay/div) — endpoints gaven 500
CREATE TABLE IF NOT EXISTS peppol_settings (
  id INT PRIMARY KEY,
  api_key TEXT NULL,
  sender_id VARCHAR(100) NULL,
  company_name VARCHAR(200) NULL,
  vat_number VARCHAR(50) NULL,
  kbo_number VARCHAR(50) NULL,
  street VARCHAR(200) NULL,
  postal_code VARCHAR(20) NULL,
  city VARCHAR(100) NULL,
  country_code VARCHAR(2) NULL DEFAULT 'BE',
  iban VARCHAR(50) NULL,
  bic VARCHAR(20) NULL,
  bank_name VARCHAR(100) NULL,
  email VARCHAR(200) NULL,
  phone VARCHAR(50) NULL,
  peppol_id VARCHAR(100) NULL,
  sandbox TINYINT(1) NOT NULL DEFAULT 1,
  is_active TINYINT(1) NOT NULL DEFAULT 0,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
);
INSERT IGNORE INTO peppol_settings (id) VALUES (1);

CREATE TABLE IF NOT EXISTS sepay_settings (
  id INT PRIMARY KEY,
  login VARCHAR(100) NULL,
  terminal_id VARCHAR(100) NULL,
  private_key TEXT NULL,
  public_cert TEXT NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 0,
  sandbox TINYINT(1) NOT NULL DEFAULT 1,
  auto_mark_paid TINYINT(1) NOT NULL DEFAULT 1,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
);
INSERT IGNORE INTO sepay_settings (id) VALUES (1);

CREATE TABLE IF NOT EXISTS div_settings (
  id INT PRIMARY KEY,
  enterprise_number VARCHAR(50) NULL DEFAULT '',
  webdiv_username VARCHAR(100) NULL,
  webdiv_password TEXT NULL,
  contact_email VARCHAR(200) NULL,
  is_active TINYINT(1) NOT NULL DEFAULT 0,
  auto_check TINYINT(1) NOT NULL DEFAULT 1,
  last_check TIMESTAMP NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
);
INSERT IGNORE INTO div_settings (id) VALUES (1);
