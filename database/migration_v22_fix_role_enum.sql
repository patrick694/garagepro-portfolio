-- ============================================================================
-- Migration V22: Fix role ENUM boekhouder → boekhouding
-- ============================================================================
--
-- Probleem:
--   schema_v2.sql definieerde role als ENUM('admin','monteur','receptie','boekhouder')
--   maar de RBAC matrix (Permissions.php) en alle backend validatie gebruikt 'boekhouding'.
--   migration_v3.sql corrigeerde de ENUM voor docker_init.sql maar bestaande data
--   kan nog de oude waarde bevatten.
--
-- Deze migration:
--   1. Converteert bestaande 'boekhouder' records naar 'boekhouding'
--   2. Zorgt dat de ENUM definitie correct is op zowel users als employees
--
-- Veilig om meerdere keren te draaien (idempotent).
-- ============================================================================

-- Stap 1: Voeg 'boekhouding' toe aan ENUM als die nog niet bestaat
--         (tijdelijk beide waardes toestaan zodat UPDATE niet faalt)
ALTER TABLE `users`
  MODIFY COLUMN `role` ENUM('admin', 'monteur', 'receptie', 'boekhouder', 'boekhouding') NOT NULL DEFAULT 'monteur';

ALTER TABLE `employees`
  MODIFY COLUMN `role` ENUM('admin', 'monteur', 'receptie', 'boekhouder', 'boekhouding') NOT NULL DEFAULT 'monteur';

-- Stap 2: Converteer bestaande records
UPDATE `users` SET `role` = 'boekhouding' WHERE `role` = 'boekhouder';
UPDATE `employees` SET `role` = 'boekhouding' WHERE `role` = 'boekhouder';

-- Stap 3: Verwijder de oude waarde uit de ENUM
ALTER TABLE `users`
  MODIFY COLUMN `role` ENUM('admin', 'monteur', 'receptie', 'boekhouding') NOT NULL DEFAULT 'monteur';

ALTER TABLE `employees`
  MODIFY COLUMN `role` ENUM('admin', 'monteur', 'receptie', 'boekhouding') NOT NULL DEFAULT 'monteur';

-- Log de migration
INSERT INTO `schema_migrations` (`version`, `description`, `applied_at`)
VALUES ('v22', 'Fix role ENUM boekhouder → boekhouding', NOW())
ON DUPLICATE KEY UPDATE `applied_at` = NOW();
