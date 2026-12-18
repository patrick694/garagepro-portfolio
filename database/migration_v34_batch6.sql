-- v34 (audit v2 batch 6): uurtarief-instelling, leverancier-type,
-- werkorderlijn-type 'extern', company_settings singleton-rij.
ALTER TABLE company_settings
  ADD COLUMN IF NOT EXISTS labor_rate decimal(8,2) NOT NULL DEFAULT 60.00;
INSERT IGNORE INTO company_settings
  (id, company_name, default_vat_rate, payment_days, invoice_prefix, workorder_prefix, labor_rate)
VALUES (1, 'GaragePro Demo', 21, 30, 'F-', 'WO-', 65.00);
ALTER TABLE suppliers
  ADD COLUMN IF NOT EXISTS type enum('leverancier','fabrikant','beide') NOT NULL DEFAULT 'leverancier';
ALTER TABLE workorder_lines
  MODIFY COLUMN type enum('arbeid','onderdeel','extern') NOT NULL DEFAULT 'onderdeel';
