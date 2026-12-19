-- v44: race-hardening factuur-per-werkorder.
-- Eén actieve factuur per werkorder als DB-guard i.p.v. alleen een
-- SELECT-check (die twee gelijktijdige requests allebei kunnen
-- passeren). Een gegenereerde kolom + unique index kan niet:
-- workorder_id is een FK met ON DELETE SET NULL (MariaDB-fout 1901).
-- Daarom triggers die eerst de werkorder-rij locken (serialiseert
-- gelijktijdige inserts) en dan tellen. Geannuleerde/verwijderde
-- facturen en niet-facturen tellen niet mee, zodat opnieuw
-- factureren na annulering mogelijk blijft. Idempotent.
DROP TRIGGER IF EXISTS trg_invoices_one_active_bi;
DROP TRIGGER IF EXISTS trg_invoices_one_active_bu;
DELIMITER $$
CREATE TRIGGER trg_invoices_one_active_bi
BEFORE INSERT ON invoices
FOR EACH ROW
BEGIN
    DECLARE existing_count INT DEFAULT 0;
    DECLARE locked_id INT DEFAULT NULL;
    IF NEW.type = 'factuur' AND NEW.payment_status <> 'geannuleerd'
       AND NEW.deleted_at IS NULL AND NEW.workorder_id IS NOT NULL THEN
        SELECT id INTO locked_id FROM workorders
         WHERE id = NEW.workorder_id FOR UPDATE;
        SELECT COUNT(*) INTO existing_count FROM invoices
         WHERE workorder_id = NEW.workorder_id AND type = 'factuur'
           AND payment_status <> 'geannuleerd' AND deleted_at IS NULL;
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
    IF NEW.type = 'factuur' AND NEW.payment_status <> 'geannuleerd'
       AND NEW.deleted_at IS NULL AND NEW.workorder_id IS NOT NULL THEN
        SELECT id INTO locked_id FROM workorders
         WHERE id = NEW.workorder_id FOR UPDATE;
        SELECT COUNT(*) INTO existing_count FROM invoices
         WHERE workorder_id = NEW.workorder_id AND type = 'factuur'
           AND payment_status <> 'geannuleerd' AND deleted_at IS NULL
           AND id <> NEW.id;
        IF existing_count > 0 THEN
            SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Dit werkorder is al gefactureerd';
        END IF;
    END IF;
END$$
DELIMITER ;
