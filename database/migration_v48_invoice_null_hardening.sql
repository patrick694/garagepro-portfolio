-- v48: GP-037 — NULL type/payment_status omzeilde de v44-trigger
-- (één actieve factuur per werkorder) en de credit-cap, omdat
-- `payment_status <> 'geannuleerd'` NULL is bij een NULL-status en
-- de trigger/COUNT die rij dan niet ziet. Ook NULL-totalen,
-- due_date < issue_date, NULL werkorder-status, km_out < km_in en
-- negatieve uren werden geaccepteerd (wegwerp-DB-probe, audit
-- 2026-12-19).
--
-- Fix in drie lagen:
-- 1) Bestaande NULL-rijen backfillen naar de defaults die de app
--    overal al aanneemt (factuur/concept/0/OPEN).
-- 2) Kolommen NOT NULL + defaults, CHECK-constraints op
--    datums/km/uren.
-- 3) v44-triggers herschrijven met COALESCE, zodat ook een rij die
--    vóór deze migratie (of via een restore) NULL-waarden draagt
--    als actief telt in plaats van onzichtbaar te zijn.
-- Idempotent: opnieuw draaien is een no-op.

UPDATE invoices
   SET type = COALESCE(type, 'factuur'),
       payment_status = COALESCE(payment_status, 'concept'),
       subtotal = COALESCE(subtotal, 0.00),
       vat_amount = COALESCE(vat_amount, 0.00),
       total = COALESCE(total, 0.00)
 WHERE type IS NULL OR payment_status IS NULL
    OR subtotal IS NULL OR vat_amount IS NULL OR total IS NULL;

UPDATE workorders
   SET status = COALESCE(status, 'OPEN')
 WHERE status IS NULL;

ALTER TABLE invoices
  MODIFY type ENUM('factuur','creditnota','offerte') NOT NULL DEFAULT 'factuur',
  MODIFY payment_status ENUM('concept','open','verstuurd','deels_betaald','betaald','vervallen','geannuleerd') NOT NULL DEFAULT 'concept',
  MODIFY subtotal DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  MODIFY vat_amount DECIMAL(10,2) NOT NULL DEFAULT 0.00,
  MODIFY total DECIMAL(10,2) NOT NULL DEFAULT 0.00;

ALTER TABLE workorders
  MODIFY status ENUM('OPEN','IN_PROGRESS','WAITING_PARTS','WAITING_APPROVAL','COMPLETED','INVOICED','CANCELLED') NOT NULL DEFAULT 'OPEN';

ALTER TABLE invoices
  ADD CONSTRAINT IF NOT EXISTS chk_invoices_due_date
    CHECK (due_date >= issue_date);
ALTER TABLE workorders
  ADD CONSTRAINT IF NOT EXISTS chk_workorders_km
    CHECK (km_in IS NULL OR km_out IS NULL OR km_out >= km_in),
  ADD CONSTRAINT IF NOT EXISTS chk_workorders_hours
    CHECK (
      (estimated_hours IS NULL OR estimated_hours >= 0)
      AND (actual_hours IS NULL OR actual_hours >= 0)
    );

-- v44-triggers met COALESCE (zelfde namen/semantiek als v44).
DROP TRIGGER IF EXISTS trg_invoices_one_active_bi;
DROP TRIGGER IF EXISTS trg_invoices_one_active_bu;
DELIMITER $$
CREATE TRIGGER trg_invoices_one_active_bi
BEFORE INSERT ON invoices
FOR EACH ROW
BEGIN
    DECLARE existing_count INT DEFAULT 0;
    DECLARE locked_id INT DEFAULT NULL;
    IF COALESCE(NEW.type, 'factuur') = 'factuur'
       AND COALESCE(NEW.payment_status, 'concept') <> 'geannuleerd'
       AND NEW.deleted_at IS NULL AND NEW.workorder_id IS NOT NULL THEN
        SELECT id INTO locked_id FROM workorders
         WHERE id = NEW.workorder_id FOR UPDATE;
        SELECT COUNT(*) INTO existing_count FROM invoices
         WHERE workorder_id = NEW.workorder_id
           AND COALESCE(type, 'factuur') = 'factuur'
           AND COALESCE(payment_status, 'concept') <> 'geannuleerd'
           AND deleted_at IS NULL;
        IF existing_count > 0 THEN
            SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Dit werkorder is al gefactureerd';
        END IF;
    END IF;
END$$
CREATE TRIGGER trg_invoices_one_active_bu
BEFORE UPDATE ON invoices
FOR EACH ROW
BEGIN
    DECLARE existing_count INT DEFAULT 0;
    DECLARE locked_id INT DEFAULT NULL;
    IF COALESCE(NEW.type, 'factuur') = 'factuur'
       AND COALESCE(NEW.payment_status, 'concept') <> 'geannuleerd'
       AND NEW.deleted_at IS NULL AND NEW.workorder_id IS NOT NULL THEN
        SELECT id INTO locked_id FROM workorders
         WHERE id = NEW.workorder_id FOR UPDATE;
        SELECT COUNT(*) INTO existing_count FROM invoices
         WHERE workorder_id = NEW.workorder_id
           AND COALESCE(type, 'factuur') = 'factuur'
           AND COALESCE(payment_status, 'concept') <> 'geannuleerd'
           AND deleted_at IS NULL
           AND id <> NEW.id;
        IF existing_count > 0 THEN
            SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Dit werkorder is al gefactureerd';
        END IF;
    END IF;
END$$
DELIMITER ;
