-- Week 4 performance sanity checks
-- Run after migration_v21_performance_indexes.sql

EXPLAIN SELECT *
FROM workorders
WHERE status = 'OPEN'
ORDER BY created_at DESC
LIMIT 50;

EXPLAIN SELECT *
FROM workorders
WHERE customer_id = 1
  AND status = 'IN_PROGRESS'
ORDER BY id DESC
LIMIT 50;

EXPLAIN SELECT *
FROM workorders
WHERE planned_date BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 14 DAY)
ORDER BY planned_date ASC
LIMIT 200;

EXPLAIN SELECT *
FROM invoices
WHERE customer_id = 1
  AND payment_status = 'concept'
ORDER BY id DESC
LIMIT 50;

EXPLAIN SELECT *
FROM invoices
WHERE payment_status = 'vervallen'
ORDER BY due_date ASC
LIMIT 100;

EXPLAIN SELECT *
FROM vehicles
WHERE customer_id = 1
  AND is_active = 1
ORDER BY id DESC
LIMIT 50;

-- Joined read path: workorders index (listWithRelations)
EXPLAIN SELECT
  w.*, 
  c.name AS customer_name_join,
  c.email AS customer_email,
  c.phone AS customer_phone,
  v.license_plate,
  v.make AS vehicle_make,
  v.model AS vehicle_model
FROM workorders w
LEFT JOIN customers c ON c.id = w.customer_id
LEFT JOIN vehicles v ON v.id = w.vehicle_id
WHERE w.status = 'OPEN'
ORDER BY w.id DESC
LIMIT 50;

-- Joined read path: workorders show (findByIdWithRelations)
EXPLAIN SELECT
  w.*,
  c.name AS customer_name_join,
  c.email AS customer_email,
  c.phone AS customer_phone,
  v.license_plate,
  v.make AS vehicle_make,
  v.model AS vehicle_model
FROM workorders w
LEFT JOIN customers c ON c.id = w.customer_id
LEFT JOIN vehicles v ON v.id = w.vehicle_id
WHERE w.id = 1
LIMIT 1;

-- Joined read path: invoices index (listWithRelations)
EXPLAIN SELECT
  i.*,
  c.name AS customer_name_join,
  c.email AS customer_email,
  c.phone AS customer_phone,
  w.workorder_number,
  w.status AS workorder_status
FROM invoices i
LEFT JOIN customers c ON c.id = i.customer_id
LEFT JOIN workorders w ON w.id = i.workorder_id
WHERE i.payment_status = 'concept'
ORDER BY i.id DESC
LIMIT 50;

-- Joined read path: invoices show (findByIdWithRelations)
EXPLAIN SELECT
  i.*,
  c.name AS customer_name_join,
  c.email AS customer_email,
  c.phone AS customer_phone,
  w.workorder_number,
  w.status AS workorder_status
FROM invoices i
LEFT JOIN customers c ON c.id = i.customer_id
LEFT JOIN workorders w ON w.id = i.workorder_id
WHERE i.id = 1
LIMIT 1;

-- -----------------------------------------------------------------------------
-- Interpreteer EXPLAIN (snelle PR-review checklist)
-- -----------------------------------------------------------------------------
-- Algemene richtlijn:
-- - Vermijd FULL TABLE SCAN op grote tabellen (`type = ALL`) voor list-queries.
-- - Verwacht op hoofdtabellen meestal `type = ref|range|const`.
-- - `key` moet een relevante (composiet)index tonen die past bij WHERE/ORDER BY.
--
-- Verwachtingen voor Week 4 querypaden:
-- 1) Workorders list + joins
--    - w: `ref|range` met key zoals `idx_status_created`/`idx_workorders_status_created`
--    - c,v: meestal `eq_ref` via `PRIMARY` op join met id
--
-- 2) Workorders detail + joins (WHERE w.id = ?)
--    - w: `const` via `PRIMARY`
--    - c,v: `const|eq_ref` via `PRIMARY`
--
-- 3) Invoices list + joins
--    - i: `ref|range` met key zoals `idx_inv_status_date` of `idx_invoices_payment_due_date`
--    - c,w: meestal `eq_ref` via `PRIMARY`
--
-- 4) Invoices detail + joins (WHERE i.id = ?)
--    - i: `const` via `PRIMARY`
--    - c,w: `const|eq_ref` via `PRIMARY`
--
-- Let op:
-- - `Using filesort` op sommige list-queries kan acceptabel zijn bij kleine row-estimates,
--   maar herbekijk index-volgorde als rows significant stijgt in productie-data.
