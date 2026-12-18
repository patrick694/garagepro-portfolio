-- P2: instellingen-kolommen, contract auto-invoice periode, klantnummer unique
ALTER TABLE company_settings
  ADD COLUMN IF NOT EXISTS legal_name varchar(255) NOT NULL DEFAULT '',
  ADD COLUMN IF NOT EXISTS kbo_number varchar(50) NOT NULL DEFAULT '',
  ADD COLUMN IF NOT EXISTS erkenning varchar(100) NOT NULL DEFAULT '',
  ADD COLUMN IF NOT EXISTS invoice_footer text NULL,
  ADD COLUMN IF NOT EXISTS bic varchar(20) NOT NULL DEFAULT '',
  ADD COLUMN IF NOT EXISTS default_vat_rate int NOT NULL DEFAULT 21,
  ADD COLUMN IF NOT EXISTS payment_days int NOT NULL DEFAULT 30,
  ADD COLUMN IF NOT EXISTS invoice_prefix varchar(20) NOT NULL DEFAULT 'FACT',
  ADD COLUMN IF NOT EXISTS workorder_prefix varchar(20) NOT NULL DEFAULT 'WO',
  ADD COLUMN IF NOT EXISTS payment_note text NULL;
ALTER TABLE contracts ADD COLUMN IF NOT EXISTS last_auto_invoice_period varchar(20) NULL;
ALTER TABLE customers ADD UNIQUE INDEX IF NOT EXISTS uq_customers_customer_number (customer_number);
