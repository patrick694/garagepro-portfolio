-- dialect: MariaDB/MySQL
-- (VS Code SQL linter toont valse warnings voor MariaDB-specifieke syntax zoals
--  MODIFY COLUMN, SET FOREIGN_KEY_CHECKS en ON DELETE RESTRICT — deze zijn geldig)

SET FOREIGN_KEY_CHECKS = 0;

-- STAP 1: ORPHAN DATA REPARATIE
-- Geen orphan-fix nodig: planning_items en time_entries verwijzen naar employees(id), niet users(id)
-- UPDATE planning_items SET employee_id = 2 WHERE employee_id = 8 AND NOT EXISTS (SELECT 1 FROM users WHERE id = 8);
-- UPDATE time_entries SET employee_id = 2 WHERE employee_id = 8 AND NOT EXISTS (SELECT 1 FROM users WHERE id = 8);
UPDATE orders SET workorder_id = NULL WHERE workorder_id IS NOT NULL AND NOT EXISTS (SELECT 1 FROM workorders WHERE id = orders.workorder_id);

-- STAP 2: TYPE MISMATCHES (unsigned → signed int(11))
ALTER TABLE customer_portal_accounts MODIFY COLUMN customer_id INT(11) NOT NULL;
ALTER TABLE customer_portal_log MODIFY COLUMN customer_id INT(11) NOT NULL;
ALTER TABLE customer_portal_log MODIFY COLUMN portal_account_id INT(11) NOT NULL;
ALTER TABLE token_blacklist MODIFY COLUMN user_id INT(11) NOT NULL;
ALTER TABLE quote_signatures MODIFY COLUMN invoice_id INT(11) NOT NULL;
ALTER TABLE quote_signatures MODIFY COLUMN customer_id INT(11) NOT NULL;
ALTER TABLE quote_signatures MODIFY COLUMN portal_account_id INT(11) NOT NULL;
ALTER TABLE coda_transactions MODIFY COLUMN matched_invoice_id INT(11) NULL;

ALTER TABLE customer_portal_accounts MODIFY COLUMN id INT NOT NULL AUTO_INCREMENT;

-- STAP 3: FOREIGN KEYS
-- Reeds aanwezig in schema_v2, overgeslagen voor schone init: ALTER TABLE vehicles ADD CONSTRAINT fk_vehicles_customer FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE SET NULL;
-- Reeds aanwezig in schema_v2, overgeslagen voor schone init: ALTER TABLE workorders ADD CONSTRAINT fk_workorders_customer FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE RESTRICT;
-- Reeds aanwezig in schema_v2, overgeslagen voor schone init: ALTER TABLE workorders ADD CONSTRAINT fk_workorders_vehicle FOREIGN KEY (vehicle_id) REFERENCES vehicles(id) ON DELETE SET NULL;
ALTER TABLE workorder_lines ADD CONSTRAINT fk_workorder_lines_workorder FOREIGN KEY (workorder_id) REFERENCES workorders(id) ON DELETE CASCADE;
-- Reeds aanwezig in schema_v2, overgeslagen voor schone init: ALTER TABLE invoices ADD CONSTRAINT fk_invoices_customer FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE SET NULL;
-- Reeds aanwezig in schema_v2, overgeslagen voor schone init: ALTER TABLE invoices ADD CONSTRAINT fk_invoices_workorder FOREIGN KEY (workorder_id) REFERENCES workorders(id) ON DELETE SET NULL;
ALTER TABLE invoice_lines ADD CONSTRAINT fk_invoice_lines_invoice FOREIGN KEY (invoice_id) REFERENCES invoices(id) ON DELETE CASCADE;
ALTER TABLE contracts ADD CONSTRAINT fk_contracts_customer FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE SET NULL;
ALTER TABLE planning_items ADD CONSTRAINT fk_planning_items_employee FOREIGN KEY (employee_id) REFERENCES employees(id) ON DELETE RESTRICT;
ALTER TABLE planning_items ADD CONSTRAINT fk_planning_items_workorder FOREIGN KEY (workorder_id) REFERENCES workorders(id) ON DELETE SET NULL;
ALTER TABLE time_entries ADD CONSTRAINT fk_time_entries_employee FOREIGN KEY (employee_id) REFERENCES employees(id) ON DELETE RESTRICT;
ALTER TABLE time_entries ADD CONSTRAINT fk_time_entries_workorder FOREIGN KEY (workorder_id) REFERENCES workorders(id) ON DELETE SET NULL;
ALTER TABLE customer_portal_accounts ADD CONSTRAINT fk_portal_accounts_customer FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE RESTRICT;
ALTER TABLE customer_portal_log ADD CONSTRAINT fk_portal_log_customer FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE CASCADE;
ALTER TABLE customer_portal_log ADD CONSTRAINT fk_portal_log_account FOREIGN KEY (portal_account_id) REFERENCES customer_portal_accounts(id) ON DELETE CASCADE;
ALTER TABLE quote_signatures ADD CONSTRAINT fk_quote_sig_invoice FOREIGN KEY (invoice_id) REFERENCES invoices(id) ON DELETE CASCADE;
ALTER TABLE quote_signatures ADD CONSTRAINT fk_quote_sig_customer FOREIGN KEY (customer_id) REFERENCES customers(id) ON DELETE CASCADE;
ALTER TABLE quote_signatures ADD CONSTRAINT fk_quote_sig_portal FOREIGN KEY (portal_account_id) REFERENCES customer_portal_accounts(id) ON DELETE CASCADE;
-- Reeds aanwezig in schema_v2, overgeslagen voor schone init: ALTER TABLE orders ADD CONSTRAINT fk_orders_workorder FOREIGN KEY (workorder_id) REFERENCES workorders(id) ON DELETE SET NULL;
-- Reeds aanwezig in schema_v2, overgeslagen voor schone init: ALTER TABLE order_items ADD CONSTRAINT fk_order_items_stock FOREIGN KEY (stock_item_id) REFERENCES stock_items(id) ON DELETE SET NULL;
ALTER TABLE token_blacklist ADD CONSTRAINT fk_token_blacklist_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE;
ALTER TABLE sepay_transactions ADD CONSTRAINT fk_sepay_workorder FOREIGN KEY (werkorder_id) REFERENCES workorders(id) ON DELETE SET NULL;
ALTER TABLE coda_transactions ADD CONSTRAINT fk_coda_matched_invoice FOREIGN KEY (matched_invoice_id) REFERENCES invoices(id) ON DELETE SET NULL;
ALTER TABLE quote_portal_emails ADD CONSTRAINT fk_quote_email_sent_by FOREIGN KEY (sent_by_user_id) REFERENCES users(id) ON DELETE SET NULL;

SET FOREIGN_KEY_CHECKS = 1;

SELECT COUNT(*) AS total_fk_constraints FROM INFORMATION_SCHEMA.TABLE_CONSTRAINTS WHERE TABLE_SCHEMA = 'garagepro' AND CONSTRAINT_TYPE = 'FOREIGN KEY';
