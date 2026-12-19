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

## Fase 3 — verdieping security (2026-12-19)

Hernummerd na nummerbotsing met de database-fase: security is
GP-053…GP-065 (database houdt GP-036…GP-052). Geen nieuwe P0; nieuwe
P1's zijn GP-053 en GP-054 hieronder (plus GP-036…GP-041 database).
Bestaand bevestigd in deze fase: GP-001 (P0), GP-014 (P2), GP-015 (P2),
GP-018 (P1); BLOCKED blijft GP-007/GP-008.

### GP-053 — requireAuth-fallback controleert geen token_version/must-change (P1, VERIFIED)
- Datum: 2026-12-19. Module/bestanden: `src/Core/Controller.php`
  (`requireAuth`, `verifyCronOrAdmin`), Router publieke prefixen
  `automation`/`jobs`/`notifications`; `AuthMiddleware` doet het wél.
- Bevinding: de fallback-route controleert `token_version` en
  must-change-status niet. Een ingetrokken token blijft tot 1 uur
  bruikbaar als admin op automation/jobs; een must-change restricted token
  kan automation/jobs draaien.
- Risico: revocatie en wachtwoordwissel worden omzeild op gevoelige
  endpoints.
- Oplossing: één gedeelde auth-service voor middleware én fallback.
- Acceptatie: oude `token_version` geeft 401, must-change geeft 403 op
  `POST /automation/run` en `DELETE /jobs/purge`.
- Fix 2026-12-19 (`fa58682`): gedeelde `StaffAuthenticator` voor
  AuthMiddleware én Controller-fallback; `verifyCronOrAdmin` laat
  401/403 propageren (foute cron-key houdt bestaand contract).
  Bewijs: `Gp036053054Test` via Router-dispatch (oude tv 401,
  must-change 403 `PASSWORD_CHANGE_REQUIRED`, geldig/dev blijft
  werken), live dev automation/jobs zonder auth 401, demo 403
  (DemoMode-guard).

### GP-054 — APP_ENV fail-open: alleen exact "production" is productie (P1, VERIFIED)
- Datum: 2026-12-19. Module/bestanden: BootGuard, demo-login-blok,
  must-change.
- Bevinding: `isRealProduction` eist exact `production`; `prod`,
  `Production`, `staging` of ontbrekend betekent: geen BootGuard, geen
  demo-login-blok, geen must-change. Bevestigd met container-test.
  `docker-compose.prod.yml` zet de waarde wél correct.
- Risico: één typfout in de env zet alle productie-guards uit.
- Oplossing: whitelist en fail-closed (onbekende env = productie-gedrag).
- Fix 2026-12-19 (`fa58682`): whitelist `development`/`testing`
  (genormaliseerd) in BootGuard; onbekend/leeg/ontbrekend =
  productie voor BootGuard, demo-login-blok, must-change,
  `Config::isProduction` en `display_errors`. Dev-compose zet
  `APP_ENV: development` vast (lokale `.env` had `APP_ENV=demo`,
  wat fail-closed terecht weigerde te booten). Bewijs:
  `Gp036053054Test` env-matrix + BootGuard-typefout, live login
  dev/demo/publiek 200 met seed intact.

### GP-055 — SearchController lekt klant-PII aan monteur (P2, OPEN)
- Datum: 2026-12-19. Module/bestanden: `SearchController`;
  Customer/Autocomplete/CrossReference filteren wél per rol.
- Bevinding: search geeft klant email/phone/city aan de monteur-rol;
  CrossReference mist bovendien `total_price`-filtering.
  `HardcoreRbacTest` dekt search niet (zie GP-014).
- Oplossing: veld-filters ook in search + RBAC-test uitbreiden.

### GP-056 — Demo settings-PUT lekt volledige IBAN/BIC in response (P2, OPEN)
- Datum: 2026-12-19. Module/bestanden: settings-endpoint, DemoMode.
- Bevinding: GET maskeert IBAN/BIC, de PUT-response niet; DemoMode staat
  de PUT toe. Genoteerd erbij: demo-GET op users/rapporten/CODA is niet
  geblokkeerd.
- Oplossing: maskeren in elke response; demo-matrix voor GET's herzien.

### GP-057 — Geen body-/beeldplafond: DoS via grote payloads (P2, OPEN)
- Datum: 2026-12-19. Module/bestanden: `Request` (leest hele
  `php://input`), PHP-config, GD-verwerking.
- Bevinding: `post_max_size` 105M geldt voor alle endpoints, ook
  ongeauthenticeerd; GD heeft geen dimensie-cap; GIF wordt niet gestript.
- Oplossing: body-limiet per endpoint-klasse, beeld-dimensiecap vóór GD,
  GIF strippen of weigeren.

### GP-058 — Security-auditlog dekt alleen 2FA-events (P2, OPEN)
- Datum: 2026-12-19. Module/bestanden: auditlog.
- Bevinding: user-/rol-/credential-/settings-/backup-acties zijn niet
  herleidbaar in het security-auditlog; alleen 2FA-events staan erin.
- Oplossing: gevoelige acties loggen (wie/wat/wanneer, zonder geheimen).

### GP-059 — E-mails plaintext in logs en rate-limit-keys (P3, OPEN)
- Datum: 2026-12-19. Module/bestanden: `Logger`, rate-limiting.
- Bevinding: e-mailadressen staan plaintext in logs en in rate-limit-keys
  (`login-email:<adres>`); Logger redacteert alleen op sleutelnamen.
- Oplossing: adressen hashen/maskeren in logs en keys.

### GP-060 — 2FA niet afdwingbaar; wachtwoordbeleid zwak begrensd (P2, OPEN)
- Datum: 2026-12-19. Module/bestanden: auth, portaal-auth.
- Bevinding: 2FA is niet afdwingbaar voor admin/boekhouding;
  wachtwoordbeleid is min 8 + hoofdletter + cijfer zonder maximum
  (bcrypt kapt >72 tekens stil af); portaal alleen min 8.
- Oplossing: 2FA-verplichting per rol configureerbaar; max-lengte of
  pre-hash; portaalbeleid gelijktrekken.

### GP-061 — SMP-SSRF: integer/hex-IP en poort 8443 geaccepteerd (P3, OPEN)
- Datum: 2026-12-19. Module/bestanden: Peppol SMP-lookup.
- Bevinding: `2130706433` en `0x7f000001` (127.0.0.1 in andere notatie)
  en poort 8443 worden geaccepteerd (snippet-bewezen); private/localhost
  in gewone notatie wordt geweigerd. DNS-rebinding blijft erkend
  restrisico.
- Oplossing: IP normaliseren vóór private-check, poorten whitelisten.

### GP-062 — ENCRYPTION_KEY optioneel met fallback op JWT-secret (P3, OPEN)
- Datum: 2026-12-19. Module/bestanden: credential-encryptie.
- Bevinding: zonder `ENCRYPTION_KEY` valt encryptie terug op het
  JWT-secret; legacy plaintext credentials worden bij decrypt ongewijzigd
  teruggegeven.
- Oplossing: aparte sleutel verplicht in productie (BootGuard), legacy
  plaintext migreren.

### GP-063 — Tenant-isolatie alleen via deployment (P2, OPEN)
- Datum: 2026-12-19. Module/bestanden: deployment/compose, JWT iss/aud.
- Bevinding: geen tenant-kolom; aparte installatie+DB per garage is de
  juiste pilot-route, mits unieke secrets/project/volumes/poorten/backups
  per installatie. Hergebruikt JWT-secret maakt tokens uitwisselbaar
  (zelfde iss/aud). Positief: DB-user per stack alleen op eigen DB,
  DB-poort niet gepubliceerd.
- Oplossing: installatie-checklist/runbook; container/volume
  parametriseren (GP-027); installatie-id als aud-suffix overwegen.

### GP-064 — Register geeft access-token van nieuwe user aan admin (P3, OPEN)
- Datum: 2026-12-19. Module/bestanden: register-endpoint,
  `Auth::refreshToken` (dode code), `JWT_EXPIRATION`.
- Bevinding: register-response bevat een bruikbaar access-token voor de
  nieuwe gebruiker; `refreshToken` is dode code; `JWT_EXPIRATION` is
  onbegrensd configureerbaar.
- Oplossing: geen token in register-response, dode code weg, bovengrens
  op expiratie.

### GP-065 — Login-teller reset na succes vergemakkelijkt spraying (P3, OPEN)
- Datum: 2026-12-19. Module/bestanden: login rate-limiting.
- Bevinding: de IP-teller reset na een succesvolle login, wat password
  spraying over accounts makkelijker maakt; per-email lockout kan als
  DoS tegen een gebruiker worden ingezet.
- Oplossing: IP-teller niet volledig resetten; lockout met vertraging
  in plaats van harde blokkade.

### Bestaand bevestigd in fase 3
- GP-014 (P2, OPEN): route-permissie-map-test ontbreekt nog; 328 routes
  handmatig nagelopen, geen staff-route zonder check gevonden, maar
  GP-055 toont de veld-niveau blinde vlek.
- GP-015 (P2, OPEN): tokens in localStorage, ongewijzigd.
- GP-018 (P1, OPEN): backup-encryptie/offsite nog operator-taak.
- GP-001 (P0) en GP-007/GP-008 (BLOCKED) toen ongewijzigd; GP-001 is
  daarna VERIFIED (2026-12-19, d729af4, seed-vrije prod-init).

### VERIFIED in fase 3 (bewijs)
- RBAC deny-by-default: snippet-matrix monteur/receptie/boekhouding.
- JWT HS256 met iss/aud, `token_version`-revocatie, rol/`is_active` per
  request, bcrypt cost 12 met dummy-hash, must-change en demo-login
  fail-closed in productie.
- Refresh: opaque + hash, rotatie met family-reuse-detectie, 30/90 dagen.
- 2FA: TOTP versleuteld opgeslagen, challenge-hash 5 min/5 pogingen
  atomair, replay-bescherming, recovery codes gehasht en eenmalig.
- Rate-limiting in DB, atomisch en fail-closed.
- SQLi: PDO met emulate off, prepared statements, whitelist, LIKE-escape.
- XSS: CSP `'self'`, geen eval, `esc()`; CSRF n.v.t. (Bearer + CORS-
  whitelist); Google-cookie HttpOnly + SameSite + state.
- Uploads: MIME-check, `is_uploaded_file`, onvoorspelbare namen,
  ownership, EXIF-stripping.
- SSRF: vaste endpoints; UBL-XXE weigert DOCTYPE, `LIBXML_NONET`.
- Secrets: gitleaks in CI, BootGuard, credentials versleuteld+gemaskeerd,
  backup step-up + checksum; DEMO_MODE deny-by-default matrix-test;
  portaal-isolatie; ownership op tijd/notificaties/foto's.

### Tests fase 3 (echt gedraaid, read-only in gp-php-test)
| Suite | Tests/assertions | Resultaat |
|---|---|---|
| HardcoreRbac | 5 / 86 | OK |
| HardcoreAuth | 5 / 43 | OK |
| HardcoreDemoMode | 5 / 377 | OK |
| RefreshToken | 7 / 22 | OK |
| SecurityHardening | 6 / 29 | OK |
| ProductionAuthGuard | 5 / 52 | OK |
| P2Security | 7 / 141 | OK |
| **Totaal** | **40 / 750** | **OK** |

Plus snippets voor Permissions/BootGuard/DemoMode/SMP (GP-054, GP-061).
Kanttekening: GP-026 — string-asserties in de suite blijven een blinde
vlek; search-RBAC (GP-055) zat niet in de dekking.
