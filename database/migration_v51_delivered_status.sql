-- v51: GP-082 — dossier-afsluiting/aflevering.
--
-- Nieuwe werkorderstatus DELIVERED (Afgeleverd) na COMPLETED/
-- INVOICED, met delivered_at als aflevermoment. Afleveren loopt
-- via POST /workorders/{id}/deliver met afsluitchecklist
-- (factuur/betaling/Car-Pass/register/km-uit); de generieke
-- statuswissel weigert DELIVERED. Factureren kan ook nog vanuit
-- DELIVERED (auto al mee vóór facturatie), zonder
-- statusregressie. Idempotent: opnieuw draaien is een no-op.

ALTER TABLE workorders
  MODIFY status ENUM('OPEN','IN_PROGRESS','WAITING_PARTS',
                     'WAITING_APPROVAL','COMPLETED','INVOICED',
                     'CANCELLED','DELIVERED') DEFAULT 'OPEN';

ALTER TABLE workorders
  ADD COLUMN IF NOT EXISTS delivered_at DATETIME NULL;

INSERT INTO status_definitions
  (status_code, display_name, can_transition_to, requires_approval,
   sort_order, is_active)
VALUES ('DELIVERED', 'Afgeleverd', '[]', 0, 65, 1)
ON DUPLICATE KEY UPDATE
  display_name = VALUES(display_name),
  can_transition_to = VALUES(can_transition_to),
  sort_order = VALUES(sort_order),
  is_active = 1;

UPDATE status_definitions
   SET can_transition_to = '["INVOICED","DELIVERED"]'
 WHERE status_code = 'COMPLETED';

UPDATE status_definitions
   SET can_transition_to = '["DELIVERED"]'
 WHERE status_code = 'INVOICED';
