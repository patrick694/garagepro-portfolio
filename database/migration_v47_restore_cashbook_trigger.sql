-- v47: JSON-restore (replace) moet het kasboek kunnen vervangen.
--
-- trg_cashbook_no_delete (v10) blokkeert elke DELETE op
-- cashbook_entries, ook de DELETE+INSERT van een restore in
-- replace-modus. Daardoor faalde elke JSON-restore zodra er
-- kasboekregels in de backup zaten (gevonden in de wegwerp-
-- restore-test, audit 2026-12-19). De trigger staat een DELETE
-- nu alleen toe als de sessievariabele @gp_restore = 1 staat;
-- die zet uitsluitend BackupController::restore() na step-up
-- re-auth, binnen de restore-transactie, en reset ze daarna.
-- Gewone app-code kan kasboekregels dus nog steeds niet wissen.
DROP TRIGGER IF EXISTS `trg_cashbook_no_delete`;
DELIMITER $$
CREATE TRIGGER `trg_cashbook_no_delete`
BEFORE DELETE ON `cashbook_entries`
FOR EACH ROW
BEGIN
    IF COALESCE(@gp_restore, 0) <> 1 THEN
        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT = 'Kasboekregels mogen niet verwijderd worden. Gebruik soft-delete (deleted_at).';
    END IF;
END$$
DELIMITER ;
