# Testresultaten — 2026-12-19

## Suites (stand bij aanvang eindfase, commit `33cfbbe`)

| Suite | Resultaat |
|---|---|
| PHPUnit (PHP 8.4) | 476 tests groen |
| Playwright E2E | 69 tests groen |
| CI (8 jobs: o.a. PHPUnit, Playwright, PHPStan level 7, gitleaks, Trivy + SBOM, simulatie, commit-conventie) | 8/8 groen, run 50433329597 |
| End-to-end simulatie (`tools/simulate_workflow.py`, [../SIMULATIE.md](../SIMULATIE.md)) | 52 PASS / 1 WARN (Car-Pass eerlijk inactief, GP-008) |

Deze eindfase voegt 2 PHPUnit-regressietests toe (GP-002, GP-003);
de CI-run van de audit-push is leidend voor het nieuwe totaal.

## GP-001 seed-vrije productie — wegwerp-prod-test 18/18 PASS (2026-12-19)

Fix `d729af4`. Wegwerp-stack uit `docker-compose.prod.yml` (eigen
compose-project `gp001prod`, container-namen via override, poort
18080, gegenereerde sterke secrets in een temp-env-bestand; daarna
`down -v` en tempbestanden verwijderd; dev 8099/demo 8100 bleven
draaien).

- Health: `status ok`, `demo_mode false`, `db_ok true`,
  `migrations_pending 0`.
- Verse DB: users/customers/vehicles/workorders/invoices/
  company_settings/employees/suppliers/stock_items/garage_register/
  cashbook_entries/orders allemaal 0 rijen; referentiedata aanwezig
  (`status_definitions` 7, `schema_migrations` 42).
- Demo-login (`admin@garagepro.local`) geweigerd: 401 (account
  bestaat niet in productie).
- `bin/create-admin.php`: eerste admin aangemaakt; tweede poging
  geweigerd (users bestaan); demo-wachtwoord geweigerd.
- Login met tijdelijk wachtwoord: restricted sessie
  (`must_change_password` + `password_change_required`, geen
  refresh-token); `/auth/me` 200, `/customers` 403
  `PASSWORD_CHANGE_REQUIRED`; wachtwoord gewijzigd; nieuwe login
  volledig; `/settings` 200 met lege defaults; `/customers` leeg;
  oud tijdelijk wachtwoord 401.
- Dev/demo herbouwd + publieke demo: demo-login 200 op alle drie,
  seed intact (klanten aanwezig).
- Suites: 494 PHPUnit groen (incl. 6 nieuwe
  `ProdInitSeedFreeTest`-tests), PHPStan level 7 en PHPCS schoon.

## Backup-restore wegwerp-test (fase 7) — 34/34 PASS

Herhaalbaar: `python3 tools/backup_restore_test.py` (poort 8110, eigen
compose-project `gp-restore-test`, eigen container-namen/volumes,
gegenereerde secrets in tempbestanden; ruimt alles op; dev 8099 en
demo 8100 bleven onaangeroerd en gezond — health-ping `ok`, `db_ok: true`,
`migrations_pending: 0` op beide).

Verloop:

1. **Fase A** — verse stack, seed-admin login, herkenbare marker-data via
   API (klant id 107, voertuig id 108, factuur F-2026-0104), extra
   admin-gebruiker aangemaakt en login bewezen. JSON-backup geëxporteerd
   met step-up (versie 3.1, checksum aanwezig; customers=7, vehicles=8,
   invoices=4; `users` bewust afwezig). Mysqldump via
   `POST /api/v1/automation/backup` (.sql.gz, 22.638 bytes).
2. **Fase B** — stack inclusief volumes vernietigd (geverifieerd: geen
   `gp-restore-test`-volumes meer), lege stack gebouwd, marker-data
   afwezig. **Negatieve checksum-test**: gemanipuleerde backup →
   422 `CHECKSUM_MISMATCH`, database ongewijzigd. Echte JSON-restore
   (replace) → HTTP 200, row_counts exact (7/8/4), marker-klant en
   factuur F-2026-0104 terug. Extra gebruiker: login geweigerd
   (HTTP 401, bewust uitgesloten, GP-034); seed-admin: login ok
   (admin komt terug via seed/init van de nieuwe stack).
3. **Fase C** — opnieuw vernietigd en leeg gebouwd, mysqldump geïmporteerd
   → marker-klant, factuur én extra gebruiker terug (login HTTP 200).
   **Mysqldump is het volledige DR-pad.**

De eerste runs van deze test faalden en vonden GP-002 en GP-003 (JSON-
restore was voordien altijd kapot); na de fix (commit `3528266`) is de
volledige test groen. Dat is precies waarom restore oefenen verplicht is
vóór elke pilot (GP-013, GP-018).

Niet bewezen door deze test: restore van een grote productiedatabase
(alleen seed-schaal), uploads-herstel (GP-035), restore over een
bestaande niet-lege productie-DB, en point-in-time recovery (bestaat niet).

## Eerlijke kanttekeningen (GP-026)

- Een deel van de PHPUnit-suite zijn string-asserties op broncode
  (conventie-/regressievangnetten), geen gedragstests; coverage is niet
  als harde gate afgedwongen.
- Peppol/Car-Pass-productie en SMTP-mail zijn ongetest met echte
  accounts (GP-007, GP-008, GP-009).
- Update/rollback van een draaiende installatie is niet geoefend (GP-013).

## Fase 2 + 3 verdieping (vervolgprompt A, 2026-12-19) — alleen docs

Database (wegwerp-MariaDB 10.11, alleen `docker_init`, daarna verwijderd;
werkboom schoon, head `353793e` bij aanvang):

- Verse init: 67 tabellen, 6 views, 53 FK's, 19 CHECK's, 28 unique
  indexen, 42 migraties applied, 4 triggers (`information_schema`).
- Migraties v35…v47 herhaald op init: 13/13 idempotent; migratieketen op
  lege DB faalt bij v4 (GP-050).
- Probes bevestigden GP-037 (NULL-status dubbele factuur), GP-042
  (mismatch), GP-043 (dangling 999999), GP-045 (kenteken 1062).
- Greps: `payment_status`, kasboek-inserts (GP-040), `catch (PDOException)`
  (GP-036), `archive_hash` (GP-049).
- Niet gedaan: live race-tests tegen app-stack (bewust), oude klant-dump
  upgrade (GP-013), Peppol/Car-Pass productie (GP-007/GP-008 BLOCKED).

Security (read-only gedraaid in gp-php-test): HardcoreRbac 5/86,
HardcoreAuth 5/43, HardcoreDemoMode 5/377, RefreshToken 7/22,
SecurityHardening 6/29, ProductionAuthGuard 5/52, P2Security 7/141 —
totaal 40 tests, 750 assertions, alles OK. Snippets voor
Permissions/BootGuard/DemoMode/SMP bevestigden GP-054 en GP-061.
Kanttekening GP-026 blijft: string-asserties zijn een blinde vlek
(search-RBAC GP-055 zat niet in de dekking).

## Fase 4 + 7 verdieping (vervolgprompt B, 2026-12-19) — alleen docs

België (read-only gedraaid): BelgianLegislation 20 tests / 141
assertions OK; Remaining/Vin/HardcoreTimeInvoice 40 / 354 OK;
AuditV2/Backend/Rbac/Automation/CarPassMapper 59 / 483 OK met
1 warning. Nieuwe bevindingen GP-066…GP-075 staan in
[BELGIAN_COMPLIANCE_AUDIT.md](BELGIAN_COMPLIANCE_AUDIT.md); de groene
suites dekken die paden niet af (GP-026 blijft gelden).

Backup/restore opnieuw geoefend: `timeout 900 python3
tools/backup_restore_test.py` → **34/34 PASS, exit 0, ~63 s**, op een
wegwerp-stack die daarna is opgeruimd; dev/demo bleven gezond.
Bevestigd: negatieve checksum-test geeft 422; JSON-restore brengt
marker en factuur terug, users bewust niet (GP-034); mysqldump
brengt marker én gebruiker terug.

Eerlijke scope van dat bewijs — **BACK-UP FUNCTION AVAILABLE: ja**
(JSON met step-up/checksum/manifest + mysqldump `.sql.gz` met
sidecar via cron) en **BACK-UP RESTORE VERIFIED: ja, in smalle
scope** (seed/wegwerp). Niet bewezen: uploads-herstel, versleutelde
offsite-backup, productieschaal, restore over een niet-lege
productie-DB, point-in-time recovery, en serververlies inclusief
secrets. Zie GP-076…GP-079 in de tracker en
[COMMERCIAL_READINESS.md](COMMERCIAL_READINESS.md).

## Fase 6 verdieping (vervolgprompt C, 2026-12-19) — testdekking

Inventaris exact (HEAD `3bf3f64`): PHPUnit 59 `*Test.php` onder
`tests/Unit/` (enige suite, geen coverage-threshold), ~478
`function test`-methoden, uitgevoerd 494 tests (data providers).
Daarnaast 6 shell-scripts in `tests/` (1.412 regels) die nergens in
CI draaien (GP-098). Playwright: 12 specs + helpers, 69 `test()`
(be-wetgeving 6, fase2 6, flows 5, frontend-batch 5,
frontend-gaten 5, frontend-p1 8, hardcore-frontend 7,
i18n-booking-settings 4, navigation 2, publiek-2fa 7, security-ux 9,
vin 6; 1 conditionele skip op seed-plaat), alleen Chromium,
workers=1, retries 1 in CI / 0 lokaal, global-setup admin-login.
CI 8 jobs, actions SHA-gepind: PHP 8.4+8.5 (composer audit,
phpunit, PHPStan, PHPCS), Docker boot verse DB, simulatie,
Gitleaks volledige historie, Playwright + npm audit, Trivy
fixable HIGH/CRITICAL + CycloneDX-SBOM, commit-conventie.
PHPStan level 7 (1 ignore), PHPCS PSR-12 (160/200).

Echt gedraaid lokaal (read-only mount, geen bestanden gewijzigd):

| Commando | Uitkomst |
|---|---|
| `docker run --rm -v $PWD:/app:ro -w /app gp-php-test vendor/bin/phpunit --no-coverage --do-not-cache-result` (PHP 8.4.29) | 494 tests, 3.365 assertions, exit 0, 2,2 s; 1 warning + 1 deprecation als artefacten van de read-only run (error_log op read-only FS; deprecated vlag); `[RateLimiter] DB-fout`-ruis (MySQL-SQL tegen SQLite, GP-100) |
| `vendor/bin/phpstan analyse --no-progress` | FAIL lokaal: OOM op 128M, exit 1 (GP-099) |
| `vendor/bin/phpstan analyse --no-progress --memory-limit=1G` | [OK] No errors, exit 0 |
| `vendor/bin/phpcs --warning-severity=0` | exit 0, schoon |
| `docker run --rm -v $PWD:/app:ro -w /app composer:2 composer audit` | No security vulnerability advisories, exit 0 (composer ontbreekt in gp-php-test, GP-099) |
| `docker run --rm -v $PWD:/repo:ro zricethezav/gitleaks:v8.30.1 detect --source /repo --redact --exit-code 1` | 238 commits, 5,79 MB, no leaks, exit 0 |

Niet lokaal gedraaid (zou dev/demo muteren of image bouwen),
CI-bewijs geciteerd: Playwright, simulatie, Docker boot, Trivy,
npm audit (geen node op de pc) — CI-run 50440055394 op exact HEAD
`3bf3f64`: 8/8 success via `gh run view`.

Dekking per kritisch risico:

| Risico | Klasse | Bewijs |
|---|---|---|
| Dubbele aanvragen/idempotentie | Deels | Booking-duplicate, inkomende UBL-idempotency, CODA-dedup (8 tests), frontend dubbele-submit (2 e2e). Geen generieke Idempotency-Key op de API; geen test die dezelfde factuur-/betalings-POST tweemaal/parallel verstuurt (GP-096) |
| Races | Deels | HardcoreRaceTest (4), nummer-race retry. `concurren*` 0× in tests: geen echte parallelle requests tegen MariaDB |
| Rollbacks | Niet (gedrag) | Alleen string-assertie `Database::rollback()` + lege stubs; geen foutinjectie halverwege transactie (GP-095) |
| Authz per rol | Deels | HardcoreRbacTest spot-checks + veld-filters deels string; e2e alleen 1 monteur-test met gemockte API, admin-only setup; ~328 routes, geen enumeratietest (GP-014, bewezen gat GP-055) |
| Verlopen sessie/refresh | Gedekt (unit) | RefreshTokenServiceTest 7 (SQLite): hash-only, rotatie, reuse-family-revoke, expired, logout; 2FA-challenge-expiry. Geen e2e met echt verlopen access-token |
| Externe API timeout | Niet | Timeouts in src (Peppol/Storecove/Sepay/CarPass curl 30 s, SMP eigen constante), enige timeout-test is lokaal proces; geen trage/hangende fake; mail via Gmail/PHP mail() zonder timeout-tests (GP-094; productie GP-007/008/009 BLOCKED) |
| Backup restore | Deels | Handmatig 34/34 PASS (fase 7) maar script niet in CI (GP-097); uploads/schaal/PITR onbewezen (GP-035) |
| Migraties | Deels | MigrationRunnerTest 5 + alignment-tests + v35…v47 idempotent; keten op lege DB faalt bij v4, geen oude-dump-upgrade in CI (GP-013/GP-050) |

GP-026 gekwantificeerd: 657 van ~1.750 assert-calls (~38%) zijn
`assertStringContains/NotContainsString`; 47 van 59 testbestanden
gebruiken string-asserties, 40 lezen broncode via
`file_get_contents`. Coverage expliciet uit, geen gate. Echte
gedragstests bestaan (SQLite in-memory, mocks), maar geen enkele
PHPUnit-test tegen echte MariaDB en geen API-integratiesuite in CI
(docker-boot = health/login/settings-smoke, simulatie = happy-path).

### GP-093 — Geen API-integratietests tegen MariaDB in CI (P2, OPEN)
- PHPUnit = unit/SQLite/string; docker-boot = smoke; simulatie =
  happy-path. Authz-matrix, transacties en races op API-niveau
  onbewaakt. Oplossing: wegwerp-MariaDB-job met API-tests per rol +
  foutinjectie.

### GP-094 — Externe-afhankelijkheid-foutpaden ongetest (P2, OPEN)
- Geen test simuleert trage/falende Peppol/CarPass/Sepay/Gmail;
  alleen `testProcessRunnerTimeout`. Risico: hangende request/queue
  bij echte storing, pas zichtbaar in productie. Aanvulling op
  GP-007/008/009.

### GP-095 — Rollback/atomiciteit alleen string-assertie (P2, OPEN)
- `testRestoreIsAtomicInSource` + lege `rollbackTx()`-stubs; geen
  gedragstest met foutinjectie halverwege factuur-/restore-/
  betalingstransactie.

### GP-096 — Dubbele-submit backend onbewaakt (P2, OPEN)
- Buiten booking/UBL/CODA geen idempotency-mechanisme op muterende
  endpoints en geen parallelle duplicate-POST-test (factuur,
  betaling, werkorder); frontend-blokkade is de enige verdediging.

### GP-097 — Backup-restore-test niet in CI (P2, OPEN)
- `tools/backup_restore_test.py` (34 checks) draait alleen
  handmatig, terwijl hij GP-002/GP-003 vond. Als CI-job voorkomt hij
  stille restore-regressie.

### GP-098 — Verweesde shell-tests (P3, OPEN)
- 6 scripts / 1.412 regels in `tests/` draaien nergens en staan in
  `.gitleaksignore`: schijndekking. Verwijderen of in CI hangen.

### GP-099 — Lokale tooling wijkt af van CI (P3, OPEN)
- `gp-php-test` mist composer/intl/apcu; PHPStan OOM't lokaal
  zonder `--memory-limit=1G`. Documenteer exact lokaal commando of
  zet `memoryLimit` in `phpstan.neon`.

### GP-100 — Testoutput-ruis (P3, OPEN)
- `[RateLimiter] DB-fout`-regels (MySQL-`DUPLICATE`-SQL tegen
  SQLite) in PHPUnit-output; 1 conditionele e2e-skip op seed-plaat.
  Niet falend, wel ruis waarin een echte warning verdwijnt.

Bestaand bevestigd OPEN, niet gedupliceerd: GP-014, GP-026
(hierboven gekwantificeerd), GP-013/GP-050, GP-007/008/009 BLOCKED.
