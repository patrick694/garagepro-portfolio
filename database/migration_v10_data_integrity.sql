-- ============================================================================
-- GaragePro Migration V10 — Data-integriteit, Soft-Delete & Audit Trail Fix
-- Datum: 2026-02-14
--
-- Wat doet deze migratie:
-- 1. Soft-delete op financiële tabellen (7-jaar bewaarplicht Belgisch boekhoudrecht)
-- 2. CASCADE → RESTRICT op audit tabellen (audit trail mag nooit vernietigd worden)
-- 3. Ontbrekende indexen toevoegen (performance)
-- 4. UNIQUE constraint op license_plate (data-integriteit)
-- 5. Schema versie tracking tabel
-- 6. Kasboek immutabiliteit via trigger (boekhoudkundige integriteit)
-- ============================================================================

SET NAMES utf8mb4;
SET FOREIGN_KEY_CHECKS = 0;

-- ============================================================================
-- 1. SOFT-DELETE op financiële tabellen (Belgische bewaarplicht 7 jaar)
-- ============================================================================

ALTER TABLE invoices
  ADD COLUMN IF NOT EXISTS `deleted_at` TIMESTAMP NULL DEFAULT NULL,
  ADD INDEX IF NOT EXISTS `idx_deleted_at` (`deleted_at`);

ALTER TABLE orders
  ADD COLUMN IF NOT EXISTS `deleted_at` TIMESTAMP NULL DEFAULT NULL,
  ADD INDEX IF NOT EXISTS `idx_orders_deleted_at` (`deleted_at`);

ALTER TABLE cashbook_entries
  ADD COLUMN IF NOT EXISTS `deleted_at` TIMESTAMP NULL DEFAULT NULL,
  ADD INDEX IF NOT EXISTS `idx_cashbook_deleted_at` (`deleted_at`);

-- ============================================================================
-- 2. AUDIT TRAIL: CASCADE → RESTRICT (audit mag niet verdwijnen)
-- ============================================================================

-- order_status_history: verbreek CASCADE, gebruik RESTRICT
-- Eerst check of de FK bestaat en verwijder hem
SET @fk_exists = (SELECT COUNT(*) FROM information_schema.TABLE_CONSTRAINTS
    WHERE CONSTRAINT_SCHEMA = DATABASE()
    AND TABLE_NAME = 'order_status_history'
    AND CONSTRAINT_TYPE = 'FOREIGN KEY'
    AND CONSTRAINT_NAME = 'order_status_history_ibfk_1');

-- Drop oude CASCADE FK als die bestaat
ALTER TABLE order_status_history
  DROP FOREIGN KEY IF EXISTS `order_status_history_ibfk_1`;

-- Maak nieuwe RESTRICT FK
ALTER TABLE order_status_history
  ADD CONSTRAINT `fk_osh_order_restrict`
  FOREIGN KEY (`order_id`) REFERENCES `orders`(`id`) ON DELETE RESTRICT;

-- peppol_log: verbreek CASCADE als die er is
ALTER TABLE peppol_log
  DROP FOREIGN KEY IF EXISTS `peppol_log_ibfk_1`,
  DROP FOREIGN KEY IF EXISTS `fk_peppol_invoice`;

ALTER TABLE peppol_log
  ADD CONSTRAINT `fk_peppol_invoice_restrict`
  FOREIGN KEY (`invoice_id`) REFERENCES `invoices`(`id`) ON DELETE RESTRICT;

-- ============================================================================
-- 3. ONTBREKENDE INDEXEN (Query performance)
-- ============================================================================

-- invoices: customer_id en workorder_id indexen (al gedefinieerd in schema_v2
-- maar niet in migration_v3 versie — veilig toevoegen met IF NOT EXISTS)
ALTER TABLE invoices
  ADD INDEX IF NOT EXISTS `idx_inv_customer_id` (`customer_id`),
  ADD INDEX IF NOT EXISTS `idx_inv_workorder_id` (`workorder_id`),
  ADD INDEX IF NOT EXISTS `idx_inv_status_date` (`payment_status`, `issue_date`);

-- contracts: customer_id
ALTER TABLE contracts
  ADD INDEX IF NOT EXISTS `idx_contracts_customer_id` (`customer_id`);

-- cashbook_entries: reference + date
ALTER TABLE cashbook_entries
  ADD INDEX IF NOT EXISTS `idx_cashbook_reference` (`reference`),
  ADD INDEX IF NOT EXISTS `idx_cashbook_date` (`date`);

-- garage_register: chassis_number voor lookups
ALTER TABLE garage_register
  ADD INDEX IF NOT EXISTS `idx_gr_chassis` (`chassis_number`);

-- sepay_transactions: werkorder_id
ALTER TABLE sepay_transactions
  ADD INDEX IF NOT EXISTS `idx_sepay_werkorder` (`werkorder_id`);

-- planning_items: employee_id en date (als kolommen bestaan)
ALTER TABLE planning_items
  ADD INDEX IF NOT EXISTS `idx_planning_date` (`date`);

-- ============================================================================
-- 4. UNIQUE CONSTRAINT op license_plate (voorkom dubbele voertuigen)
-- ============================================================================

-- Verwijder eventuele duplicaten eerst (behoud laagste id)
DELETE v1 FROM vehicles v1
  INNER JOIN vehicles v2
  WHERE v1.id > v2.id
  AND v1.license_plate = v2.license_plate
  AND v1.license_plate IS NOT NULL
  AND v1.license_plate != '';

ALTER TABLE vehicles
  ADD UNIQUE INDEX IF NOT EXISTS `uk_license_plate` (`license_plate`);

-- ============================================================================
-- 5. SCHEMA VERSIE TRACKING
-- ============================================================================

CREATE TABLE IF NOT EXISTS `schema_migrations` (
  `version` VARCHAR(50) PRIMARY KEY,
  `description` VARCHAR(255) NOT NULL,
  `applied_at` TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  `checksum` VARCHAR(64) DEFAULT NULL COMMENT 'SHA-256 van migration file'
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Registreer alle bekende migraties retroactief
INSERT IGNORE INTO schema_migrations (version, description) VALUES
  ('v1', 'Initial schema'),
  ('v2', 'Leveranciers & Bestellingen uitgebreid'),
  ('v3', 'Volledige data-integratie 16 collecties'),
  ('v4', 'Google Calendar integratie'),
  ('v5', 'Updated_at kolommen'),
  ('v6', 'Peppol e-Invoicing'),
  ('v7', 'Car-Pass integratie'),
  ('v8', 'Sepay betaalterminal'),
  ('v9', 'Werkorder mileage'),
  ('v10', 'Data-integriteit: soft-delete, audit RESTRICT, indexen, kasboek immutabiliteit');

-- ============================================================================
-- 6. KASBOEK IMMUTABILITEIT (boekhoudkundige integriteit)
-- Kasboekregels mogen na aanmaak niet meer gewijzigd of verwijderd worden.
-- Correcties gaan via een tegenpost (creditnota-stijl).
-- ============================================================================

-- Trigger: blokkeer UPDATE op kasboekregels (behalve soft-delete)
DROP TRIGGER IF EXISTS `trg_cashbook_no_update`;
DELIMITER $$
CREATE TRIGGER `trg_cashbook_no_update`
BEFORE UPDATE ON `cashbook_entries`
FOR EACH ROW
BEGIN
    -- Sta alleen soft-delete toe (deleted_at zetten)
    IF OLD.deleted_at IS NULL AND NEW.deleted_at IS NOT NULL THEN
        -- Soft-delete is toegestaan, maar alleen door admin (niet afdwingbaar in trigger)
        SET NEW.deleted_at = NOW();
    ELSEIF OLD.deleted_at IS NOT NULL THEN
        -- Reeds soft-deleted entries mogen niet meer gewijzigd worden
        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT = 'Kasboekregels die verwijderd zijn mogen niet meer gewijzigd worden';
    ELSE
        -- Normale updates zijn geblokkeerd
        SIGNAL SQLSTATE '45000'
        SET MESSAGE_TEXT = 'Kasboekregels mogen niet gewijzigd worden. Maak een correctieboeking.';
    END IF;
END$$
DELIMITER ;

-- Trigger: blokkeer DELETE op kasboekregels (gebruik soft-delete)
DROP TRIGGER IF EXISTS `trg_cashbook_no_delete`;
DELIMITER $$
CREATE TRIGGER `trg_cashbook_no_delete`
BEFORE DELETE ON `cashbook_entries`
FOR EACH ROW
BEGIN
    SIGNAL SQLSTATE '45000'
    SET MESSAGE_TEXT = 'Kasboekregels mogen niet verwijderd worden. Gebruik soft-delete (deleted_at).';
END$$
DELIMITER ;

SET FOREIGN_KEY_CHECKS = 1;

-- ============================================================================
-- KLAAR! Volgende migratie: v11
-- ============================================================================
