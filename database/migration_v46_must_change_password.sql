-- v46: must_change_password op staff-users (productie-guard).
-- De seed-admin (publiek bekend demo-wachtwoord) en door een admin
-- aangemaakte/reset accounts krijgen de vlag; in echte productie
-- (APP_ENV=production zonder DEMO_MODE) dwingt de backend dan een
-- restricted sessie af (alleen wachtwoord wijzigen) en is inloggen
-- met het demo-wachtwoord fail-closed geblokkeerd. Dev/demo blijven
-- ongewijzigd werken. Idempotent zodat docker_init + migratie
-- samenvallen.

ALTER TABLE users
  ADD COLUMN IF NOT EXISTS must_change_password TINYINT(1) NOT NULL DEFAULT 0;

UPDATE users
SET must_change_password = 1
WHERE email = 'admin@garagepro.local';
