# Security audit — 2026-12-19

Leidende maatregelen staan in [../SECURITY.md](../SECURITY.md); dit document
legt de auditbevindingen en hun status vast. Geen kritieke RCE/SQLi gevonden
in de hardcore security-ronde (main `db7f516`, CI 8/8 incl. Trivy + SBOM).

## Geverifieerd sterk

- Auth: JWT met token_version (v45), refresh-token-rotatie, 2FA (TOTP +
  recovery codes), must-change-password restricted flow (GP-005, GP-024).
- RBAC met veld-filters per rol; DEMO_MODE deny-by-default matrix
  (backup/restore, gebruikersbeheer, credentials geblokkeerd in demo).
- Race/lock-bescherming op facturen, werkorders, CODA en register.
- CSP `script-src`/`style-src` `'self'`; rate-limiting fail-closed op
  gevoelige endpoints; backup-export/restore vereisen step-up re-auth
  (huidig wachtwoord) en dragen een SHA-256 checksum (integriteit tegen
  corruptie, geen handtekening — zie GP-018).
- Health-ping lekt geen cron-secret meer (GP-020) en meldt degraded bij
  DB-problemen of pending migraties (GP-019).

## Bevindingen

### GP-005 — Demo-login mogelijk in echte productie (P0, VERIFIED)
- Module/bestanden: auth, `docker-compose.prod.yml`, BootGuard.
- Oorzaak: seed-admin met publiek demo-wachtwoord bleef bruikbaar als een
  productie-stack met demo-seed werd gestart.
- Risico: volledige admin-toegang voor iedereen die het README-wachtwoord kent.
- Oplossing/wijziging: demo-login geblokkeerd in productie
  (`APP_ENV=production` + `DEMO_MODE=false`), must-change restricted flow,
  aparte `docker-compose.prod.yml` zonder demo-poorten, verplichte secrets
  zonder defaults. Commit `6f8a5cc`, bewezen op live prod-stack.
- Tests: auth-/must-change-tests in PHPUnit-suite; live prod-stack-bewijs.

### GP-020 — Cron-secret zichtbaar in healthcheck (P2, VERIFIED)
- Module/bestanden: `docker-compose.yml` healthcheck, automation-status.
- Oorzaak: healthcheck riep een endpoint aan dat het cron-secret nodig had;
  zichtbaar via `docker inspect`.
- Oplossing: healthcheck gebruikt nu de publieke health-ping (GP-019).
- Tests: compose-/health-tests; live ping op dev (8099) en demo (8100).

### GP-014 — RBAC is conventie, geen route-permissie-map-test (P2, OPEN)
- Module/bestanden: `src/Config/Permissions.php`, `routes/*.php`, controllers.
- Oorzaak: permissies worden per controller afgedwongen; er is geen test die
  elke route tegen een centrale permissie-map controleert.
- Risico: een nieuwe route zonder permissie-check valt niet automatisch op.
- Oplossing: test die alle routes enumereert en per route een expliciete
  permissie of publieke uitzondering eist.

### GP-015 — Tokens in localStorage (P2, OPEN)
- Module/bestanden: frontend auth.
- Oorzaak: access/refresh tokens staan in localStorage (XSS = token-diefstal,
  gemitigeerd door CSP `'self'` en korte token-levensduur).
- Oplossing: httpOnly-cookies met CSRF-bescherming; bewust uitgesteld en
  gedocumenteerd in [../SECURITY.md](../SECURITY.md).

### GP-018 — Backup-encryptie en offsite zijn operator-taken (P1, OPEN)
- Module/bestanden: backup-export, automation-backup, [../SECURITY.md](../SECURITY.md).
- Oorzaak: JSON-backup maskeert geheime velden en mysqldump heeft een
  .sha256-sidecar met 0600, maar encryptie-at-rest en offsite kopie zijn
  niet ingebouwd.
- Risico: gestolen backup-bestand = volledige bedrijfsdata (checksum is
  geen handtekening en geen encryptie).
- Oplossing: operator-procedure inrichten en oefenen vóór pilot
  (versleutelde offsite kopie, sleutel apart bewaard, restore geoefend —
  zie [TEST_RESULTS.md](TEST_RESULTS.md)).

### GP-034 — JSON-backup sluit users bewust uit (P1, VERIFIED als ontwerp)
- Module/bestanden: `src/Controllers/BackupController.php`.
- Bevinding: users, portal-accounts, tokens en 2FA zitten bewust niet in de
  JSON-export. Na JSON-restore op een lege stack komt de admin terug via de
  seed/init van de nieuwe stack (daarna direct wachtwoord wijzigen /
  must-change), maar extra gebruikers, wachtwoordwijzigingen en 2FA zijn weg.
- Bewijs: wegwerp-restore-test — extra gebruiker kon na JSON-restore niet
  inloggen (HTTP 401), seed-admin wel; na mysqldump-restore kon de extra
  gebruiker wél weer inloggen. **Mysqldump is dus het volledige DR-pad**;
  JSON is data-herstel, geen volledige disaster recovery.

### GP-035 — Uploads zitten niet in de JSON-backup (P2, OPEN)
- Module/bestanden: `BackupController::uploadsManifest()`.
- Bevinding: inspectiefoto's en factuur-uploads staan alleen als manifest
  (pad + grootte + sha256) in de JSON; de bestanden zelf moeten apart
  worden geback-upt en met het manifest worden geverifieerd.
- Oplossing: uploads-volume meenemen in de operator-backupprocedure (GP-018).
