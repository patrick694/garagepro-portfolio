-- v35: data-integriteit (CHECK-constraints) + dubbele indexen opruimen.
--
-- Constraints spiegelen de bestaande validators, zodat ook directe
-- SQL/imports geen ongeldige rijen kunnen maken. Bewust géén constraint
-- op invoices.total / unit_price: creditnota's en kortingslijnen mogen
-- negatief zijn.
ALTER TABLE workorder_lines
  ADD CONSTRAINT IF NOT EXISTS chk_wol_quantity CHECK (quantity > 0),
  ADD CONSTRAINT IF NOT EXISTS chk_wol_vat CHECK (vat_percentage IN (0, 6, 12, 21));
ALTER TABLE invoice_lines
  ADD CONSTRAINT IF NOT EXISTS chk_il_quantity CHECK (quantity > 0),
  ADD CONSTRAINT IF NOT EXISTS chk_il_vat CHECK (vat_percentage IN (0, 6, 12, 21));
ALTER TABLE order_items
  ADD CONSTRAINT IF NOT EXISTS chk_oi_quantity CHECK (quantity > 0),
  ADD CONSTRAINT IF NOT EXISTS chk_oi_received
    CHECK (received_quantity >= 0 AND received_quantity <= quantity);
ALTER TABLE stock_items
  ADD CONSTRAINT IF NOT EXISTS chk_stock_quantity
    CHECK (quantity >= 0 AND quantity_in_stock >= 0),
  ADD CONSTRAINT IF NOT EXISTS chk_stock_vat CHECK (vat_percentage IN (0, 6, 12, 21));
ALTER TABLE cashbook_entries
  ADD CONSTRAINT IF NOT EXISTS chk_cashbook_amount CHECK (amount > 0);
ALTER TABLE time_entries
  ADD CONSTRAINT IF NOT EXISTS chk_time_nonnegative
    CHECK (total_hours >= 0 AND break_minutes >= 0);
ALTER TABLE vehicles
  ADD CONSTRAINT IF NOT EXISTS chk_vehicle_mileage CHECK (mileage >= 0);

-- Exact dubbele indexen (zelfde kolommen als een bestaande unieke of
-- andere index): kosten alleen schrijftijd en schijfruimte.
ALTER TABLE customers DROP INDEX IF EXISTS idx_email;
ALTER TABLE invoices DROP INDEX IF EXISTS idx_inv_customer_id;
ALTER TABLE invoices DROP INDEX IF EXISTS idx_inv_workorder_id;
ALTER TABLE invoices DROP INDEX IF EXISTS idx_invoice_number;
ALTER TABLE invoices DROP INDEX IF EXISTS idx_invoices_invoice_number;
ALTER TABLE orders DROP INDEX IF EXISTS idx_order_number;
ALTER TABLE schema_migrations DROP INDEX IF EXISTS idx_filename;
ALTER TABLE stock_items DROP INDEX IF EXISTS idx_part_code;
ALTER TABLE supplier_credentials DROP INDEX IF EXISTS idx_supplier_id;
ALTER TABLE suppliers DROP INDEX IF EXISTS idx_supplier_number;
ALTER TABLE users DROP INDEX IF EXISTS idx_email;
ALTER TABLE vehicles DROP INDEX IF EXISTS idx_license_plate;
ALTER TABLE vehicles DROP INDEX IF EXISTS idx_vehicles_license_plate;
ALTER TABLE workorders DROP INDEX IF EXISTS idx_workorder_number;
ALTER TABLE workorders DROP INDEX IF EXISTS idx_workorders_status_created;
ALTER TABLE workorders DROP INDEX IF EXISTS idx_workorders_customer_status;
ALTER TABLE workorders DROP INDEX IF EXISTS idx_workorders_planned_date;
ALTER TABLE workorder_status_history DROP INDEX IF EXISTS idx_wsh_workorder_created;
