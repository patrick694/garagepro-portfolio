-- Migration v19: workorder query optimalisatie indexes
-- Opgelost: N+1 patronen en ontbrekende composiet indexes

-- 1. Composiet index voor de meest gebruikte listview combinatie: filter op status + sort op datum
--    Dekt: WHERE status = ? ORDER BY created_at DESC
ALTER TABLE workorders
    ADD INDEX idx_status_created (status, created_at);

-- 2. Klant-status combinatie: alle open werkorders van een klant
--    Dekt: WHERE customer_id = ? AND status = ?
ALTER TABLE workorders
    ADD INDEX idx_customer_status (customer_id, status);

-- 3. Planningsdatum index voor werkorder-planning views
--    Dekt: WHERE planned_date BETWEEN ? AND ? ORDER BY planned_date
ALTER TABLE workorders
    ADD INDEX idx_planned_date (planned_date);

-- 4. Status history composiet: workorder_id + datum voor gesorteerde history
--    Dekt: WHERE workorder_id = ? ORDER BY created_at DESC
ALTER TABLE workorder_status_history
    ADD INDEX idx_history_workorder_created (workorder_id, created_at);

-- 5. is_active + sort_order composiet op status_definitions (gefilterd bij elke status lookup)
ALTER TABLE status_definitions
    ADD INDEX idx_status_active (is_active, sort_order);
