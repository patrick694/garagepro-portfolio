-- =============================================================================
-- Migration v21 — Performance indexes (Week 4)
-- =============================================================================
-- Versie   : 21
-- Datum    : 2026-02-27
-- Beschr.  : Voeg ontbrekende indexen toe voor veelgebruikte filters/sorteringen
--            in workorders/invoices/vehicles, idempotent via INFORMATION_SCHEMA.
-- =============================================================================

-- -----------------------------------------------------------------------------
-- WORKORDERS
-- -----------------------------------------------------------------------------

-- WHERE status = ? ORDER BY created_at DESC
SET @idx_exists = (
    SELECT COUNT(*) FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME   = 'workorders'
      AND INDEX_NAME   = 'idx_workorders_status_created'
);
SET @sql = IF(@idx_exists = 0,
    'ALTER TABLE workorders ADD INDEX idx_workorders_status_created (status, created_at)',
    'SELECT 1'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- -----------------------------------------------------------------------------
-- +9 EXTRA WEEK 4 INDEXES
-- -----------------------------------------------------------------------------

-- [1] invoices: lookup per workorder
SET @tbl_exists = (
  SELECT COUNT(*) FROM information_schema.TABLES
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'invoices'
);
SET @idx_exists = (
  SELECT COUNT(*) FROM information_schema.STATISTICS
  WHERE TABLE_SCHEMA = DATABASE()
    AND TABLE_NAME   = 'invoices'
    AND INDEX_NAME   = 'idx_invoices_workorder_id'
);
SET @sql = IF(@tbl_exists = 1 AND @idx_exists = 0,
  'ALTER TABLE invoices ADD INDEX idx_invoices_workorder_id (workorder_id)',
  'SELECT 1'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- [2] invoices: lookup op invoice_number
SET @tbl_exists = (
  SELECT COUNT(*) FROM information_schema.TABLES
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'invoices'
);
SET @idx_exists = (
  SELECT COUNT(*) FROM information_schema.STATISTICS
  WHERE TABLE_SCHEMA = DATABASE()
    AND TABLE_NAME   = 'invoices'
    AND INDEX_NAME   = 'idx_invoices_invoice_number'
);
SET @sql = IF(@tbl_exists = 1 AND @idx_exists = 0,
  'ALTER TABLE invoices ADD INDEX idx_invoices_invoice_number (invoice_number)',
  'SELECT 1'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- [3] customers: actieve klanten alfabetisch
SET @tbl_exists = (
  SELECT COUNT(*) FROM information_schema.TABLES
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'customers'
);
SET @idx_exists = (
  SELECT COUNT(*) FROM information_schema.STATISTICS
  WHERE TABLE_SCHEMA = DATABASE()
    AND TABLE_NAME   = 'customers'
    AND INDEX_NAME   = 'idx_customers_active_name'
);
SET @sql = IF(@tbl_exists = 1 AND @idx_exists = 0,
  'ALTER TABLE customers ADD INDEX idx_customers_active_name (is_active, name)',
  'SELECT 1'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- [4] customers: snelle email lookup
SET @tbl_exists = (
  SELECT COUNT(*) FROM information_schema.TABLES
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'customers'
);
SET @idx_exists = (
  SELECT COUNT(*) FROM information_schema.STATISTICS
  WHERE TABLE_SCHEMA = DATABASE()
    AND TABLE_NAME   = 'customers'
    AND INDEX_NAME   = 'idx_customers_email'
);
SET @sql = IF(@tbl_exists = 1 AND @idx_exists = 0,
  'ALTER TABLE customers ADD INDEX idx_customers_email (email)',
  'SELECT 1'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- [5] vehicles: snelle nummerplaat lookup
SET @tbl_exists = (
  SELECT COUNT(*) FROM information_schema.TABLES
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'vehicles'
);
SET @idx_exists = (
  SELECT COUNT(*) FROM information_schema.STATISTICS
  WHERE TABLE_SCHEMA = DATABASE()
    AND TABLE_NAME   = 'vehicles'
    AND INDEX_NAME   = 'idx_vehicles_license_plate'
);
SET @sql = IF(@tbl_exists = 1 AND @idx_exists = 0,
  'ALTER TABLE vehicles ADD INDEX idx_vehicles_license_plate (license_plate)',
  'SELECT 1'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- [6] workorder_lines: groepering per werkorder + leverancier
SET @tbl_exists = (
  SELECT COUNT(*) FROM information_schema.TABLES
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'workorder_lines'
);
SET @has_workorder_id = (
  SELECT COUNT(*) FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'workorder_lines' AND COLUMN_NAME = 'workorder_id'
);
SET @has_supplier_id = (
  SELECT COUNT(*) FROM information_schema.COLUMNS
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'workorder_lines' AND COLUMN_NAME = 'supplier_id'
);
SET @idx_exists = (
  SELECT COUNT(*) FROM information_schema.STATISTICS
  WHERE TABLE_SCHEMA = DATABASE()
    AND TABLE_NAME   = 'workorder_lines'
    AND INDEX_NAME   = 'idx_wol_workorder_supplier'
);
SET @sql = IF(@tbl_exists = 1 AND @has_workorder_id = 1 AND @has_supplier_id = 1 AND @idx_exists = 0,
  'ALTER TABLE workorder_lines ADD INDEX idx_wol_workorder_supplier (workorder_id, supplier_id)',
  'SELECT 1'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- [7] notifications_log: event/status timeline queries
SET @tbl_exists = (
  SELECT COUNT(*) FROM information_schema.TABLES
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'notifications_log'
);
SET @idx_exists = (
  SELECT COUNT(*) FROM information_schema.STATISTICS
  WHERE TABLE_SCHEMA = DATABASE()
    AND TABLE_NAME   = 'notifications_log'
    AND INDEX_NAME   = 'idx_notifications_event_status_created'
);
SET @sql = IF(@tbl_exists = 1 AND @idx_exists = 0,
  'ALTER TABLE notifications_log ADD INDEX idx_notifications_event_status_created (event_type, status, created_at)',
  'SELECT 1'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- [8] jobs: queue worker polling
SET @tbl_exists = (
  SELECT COUNT(*) FROM information_schema.TABLES
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'jobs'
);
SET @idx_exists = (
  SELECT COUNT(*) FROM information_schema.STATISTICS
  WHERE TABLE_SCHEMA = DATABASE()
    AND TABLE_NAME   = 'jobs'
    AND INDEX_NAME   = 'idx_jobs_queue_status_created'
);
SET @sql = IF(@tbl_exists = 1 AND @idx_exists = 0,
  'ALTER TABLE jobs ADD INDEX idx_jobs_queue_status_created (queue, status, created_at)',
  'SELECT 1'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- [9] orders: status dashboards en order-lijsten
SET @tbl_exists = (
  SELECT COUNT(*) FROM information_schema.TABLES
  WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'orders'
);
SET @idx_exists = (
  SELECT COUNT(*) FROM information_schema.STATISTICS
  WHERE TABLE_SCHEMA = DATABASE()
    AND TABLE_NAME   = 'orders'
    AND INDEX_NAME   = 'idx_orders_status_created'
);
SET @sql = IF(@tbl_exists = 1 AND @idx_exists = 0,
  'ALTER TABLE orders ADD INDEX idx_orders_status_created (status, created_at)',
  'SELECT 1'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- WHERE customer_id = ? AND status = ?
SET @idx_exists = (
    SELECT COUNT(*) FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME   = 'workorders'
      AND INDEX_NAME   = 'idx_workorders_customer_status'
);
SET @sql = IF(@idx_exists = 0,
    'ALTER TABLE workorders ADD INDEX idx_workorders_customer_status (customer_id, status)',
    'SELECT 1'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- WHERE planned_date BETWEEN ? AND ? ORDER BY planned_date
SET @idx_exists = (
    SELECT COUNT(*) FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME   = 'workorders'
      AND INDEX_NAME   = 'idx_workorders_planned_date'
);
SET @sql = IF(@idx_exists = 0,
    'ALTER TABLE workorders ADD INDEX idx_workorders_planned_date (planned_date)',
    'SELECT 1'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- -----------------------------------------------------------------------------
-- INVOICES
-- -----------------------------------------------------------------------------

-- WHERE customer_id = ? AND payment_status = ?
SET @idx_exists = (
    SELECT COUNT(*) FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME   = 'invoices'
      AND INDEX_NAME   = 'idx_invoices_customer_payment_status'
);
SET @sql = IF(@idx_exists = 0,
    'ALTER TABLE invoices ADD INDEX idx_invoices_customer_payment_status (customer_id, payment_status)',
    'SELECT 1'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- WHERE payment_status = ? ORDER BY due_date
SET @idx_exists = (
    SELECT COUNT(*) FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME   = 'invoices'
      AND INDEX_NAME   = 'idx_invoices_payment_due_date'
);
SET @sql = IF(@idx_exists = 0,
    'ALTER TABLE invoices ADD INDEX idx_invoices_payment_due_date (payment_status, due_date)',
    'SELECT 1'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- -----------------------------------------------------------------------------
-- VEHICLES
-- -----------------------------------------------------------------------------

-- WHERE customer_id = ? AND is_active = ?
SET @idx_exists = (
    SELECT COUNT(*) FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME   = 'vehicles'
      AND INDEX_NAME   = 'idx_vehicles_customer_active'
);
SET @sql = IF(@idx_exists = 0,
    'ALTER TABLE vehicles ADD INDEX idx_vehicles_customer_active (customer_id, is_active)',
    'SELECT 1'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- -----------------------------------------------------------------------------
-- STATUS HISTORY
-- -----------------------------------------------------------------------------

-- WHERE workorder_id = ? ORDER BY created_at DESC
SET @idx_exists = (
    SELECT COUNT(*) FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE()
      AND TABLE_NAME   = 'workorder_status_history'
      AND INDEX_NAME   = 'idx_wsh_workorder_created'
);
SET @sql = IF(@idx_exists = 0,
    'ALTER TABLE workorder_status_history ADD INDEX idx_wsh_workorder_created (workorder_id, created_at)',
    'SELECT 1'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;
