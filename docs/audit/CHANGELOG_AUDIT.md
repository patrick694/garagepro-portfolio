# Audit-changelog — master audit 2026-12-19

Wijzigingen die tijdens deze audit zijn doorgevoerd, nieuwste eerst.
Reguliere releases staan in [../CHANGELOG.md](../CHANGELOG.md).

## GP-080…GP-083 — correctie-UI, intake-vervolg, aflevering, factuur-guard (2026-12-19)

- GP-080: werkregel, werkorderkop en voertuig bewerkbaar/
  verwijderbaar in de UI met guards; kop ligt vast na
  INVOICED/CANCELLED/DELIVERED (alleen notities, ongewijzigde
  velden meesturen blijft ok). Betaling terugdraaien boekt een
  kasboek-correctie met reden + audit, idempotent, CODA-betaling
  geweigerd.
- GP-081: inline nieuwe klant vanuit voertuig/intake zonder de
  ingetypt plaat te verliezen; vervolgpaneel na klant/voertuig
  opslaan en na factureren (landt in factuurdetail i.p.v. lijst).
- GP-082: afleverstatus DELIVERED (migratie v51: `delivered_at` +
  status_definitions) alleen vanuit COMPLETED/INVOICED, met
  afsluitchecklist (werk afgerond, factuur aangemaakt/betaald,
  km-uit, Car-Pass, registerboek, geen open revisies) in backend
  (`closure-checklist`/`deliver`) én UI; openstaande punten alleen
  met expliciete bevestiging, vastgelegd in statushistorie;
  herhaald afleveren is idempotent. `register_status`
  (kenteken/VIN-match tegen garage_register, één batch-query)
  staat op de werkorder-lijst/detail-response zodat het
  registerpunt in de UI echt groen/open toont i.p.v. "onbekend".
- GP-083: factureren alleen vanuit COMPLETED (en DELIVERED zonder
  statusregressie), backend-guard + UI-knop alleen bij COMPLETED,
  confirm met bedrag en status.
- CI-herstel in dezelfde batch: rauwe interpolatie in
  optie-waarden ge-escaped (voertuigen/werkorders),
  DELIVERED-badgekleur gelijk aan `.u457` (#0f766e) met
  badge-test op 8 statussen, PHPStan-fouten in de
  GP-080…083-test hersteld (Pdo\Sqlite-patroon, optionele
  status-sleutel).
- Bewijs: commits `405b968`, `c2a7be4`, `a5dff30`, `70828a9`,
  `204b716`; PHPUnit 576 tests/3877 assertions OK, PHPStan
  level 7 OK, PHPCS schoon; Playwright
  ux-gp080-083+flows+fase2 19/19; simulatie 72 PASS/0 WARN/
  0 FAIL; dev+demo rebuild (demo met `--env-file .env.demo`),
  v51 op dev+demo aanwezig, login dev/demo/publiek 200,
  register_status live consistent met checklist-endpoint,
  demo-seed intact (6/7/6/3, register 3); CI-run 50454606267 9/9 groen.
  Geen release.

## GP-006 — factuurnummer pas bij uitgifte (2026-12-19)

- Conceptfactuur/-creditnota (handmatig, vanuit werkorder,
  contract-auto-factuur) krijgt bij aanmaak alleen
  `CONCEPT-<id>` zonder OGM; definitief nummer + OGM worden
  atomair toegekend in `InvoiceService::issueInvoice()` /
  `prepareIssue()` (maildocument), volgnummer = hoogste in de
  jaarreeks + 1 onder `company_settings`-lock, idempotent bij
  dubbele uitgifte. Verwijderd ongenummerd concept laat geen
  gat; genummerd concept (mail voorbereid/legacy) alleen
  annuleren; offerte verbruikt geen factuurnummer. Legal/PDF/
  betaallink/Peppol/e-reporting verzinnen geen OGM meer voor
  concepten; archief-/nummeringscontrole per reeks en zonder
  placeholders. Geen migratie (placeholder past in bestaande
  NOT NULL UNIQUE-kolom), bestaande uitgegeven facturen/seed
  ongemoeid.
- Bewijs: `Gp006InvoiceNumberingTest` eerst 10/10 rood, daarna
  groen (11 tests); relevante suites 118 tests/789 assertions
  OK; volledige PHPUnit 543 tests (in app-container alleen de
  bekende exec()/python3-omgevingsfout, CI is autoriteit);
  PHPStan level 7 OK, PHPCS schoon; simulatie 66 PASS / 1 WARN
  (Car-Pass inactief, eerlijk) / 0 FAIL incl. nieuwe GP-006
  concept/uitgifte-stappen en seed-baseline intact; live dev
  concept-verwijderen→uitgifte aansluitend (FACT-2026-0178),
  creditnota/offerte-flow, login dev/demo/publiek OK.
- Restrisico ⚖: gedeelde factuur/creditnota-reeks blijft
  GP-048 (OPEN, P2); boekhouder bevestigt reeks-keuze en
  verantwoording van geannuleerde genummerde facturen.

## Commerciële pilot-checklist (A–D) — 2026-12-19

- Checklist van Patrick als basisstructuur opgenomen in
  COMMERCIAL_READINESS.md (bestaande voorwaarden behouden), elk item
  eerlijk afgevinkt tegen tracker/code/tests met GP-verwijzingen en
  ⚖-markering. Alleen documentatie, geen code-fixes.
- Stand: afgevinkt A8 (geen open P0) en C1 (E2E-rooktest in CI);
  D bewust uitgesteld. A is NO-GO voor productie met echte data
  zolang het facturatie-P1-cluster (GP-037…GP-041, GP-006/GP-048,
  GP-067) en migraties/update (GP-050/GP-013) openstaan; Peppol
  (GP-007) en Car-Pass (GP-008) blijven BLOCKED op externe accounts.
- Nieuw tracker-item GP-101 (P3 OPEN): geen basis-SLA/supportkanaal
  vastgelegd voor de pilotgarage (checklist C3).

## Vervolgprompt C (fase 5 + 6) — UI/UX en testdekking

- Alleen documentatie, geen code-fixes/redesign: fase 5
  (garagehouder-scenario met handelingentelling, GP-080…GP-092) in
  UI_UX_AUDIT.md en fase 6 (testinventaris + dekkingsgaten,
  GP-093…GP-100) in TEST_RESULTS.md; tracker tot GP-100.
- Geen nieuwe P0. Nieuwe P1: GP-080…GP-083 (correctie onmogelijk,
  intake-doodlopende weg nieuwe klant, geen dossier-afsluiting,
  factureren vanuit elke status).
- Bewijs: PHPUnit 494 tests/3.365 assertions lokaal exit 0,
  PHPStan OK met --memory-limit=1G (OOM op 128M = GP-099), PHPCS
  schoon, composer audit geen advisories, gitleaks 238 commits geen
  leaks; Playwright/simulatie/docker-boot/Trivy/npm-audit via
  CI-run 50440055394 op HEAD (8/8), lokaal bewust niet gedraaid om
  dev/demo niet te muteren.

## Vervolgprompt B (fase 4 + 7) — België en backup/restore

- Alleen documentatie, geen code-fixes: fase 4 (België,
  GP-066…GP-075) in BELGIAN_COMPLIANCE_AUDIT.md en fase 7
  (backup/restore, GP-076…GP-079); tracker uitgebreid tot GP-079.
- Geen nieuwe P0. Nieuwe P1: GP-066…GP-069 (Peppol-generatie,
  btw-regime, Car-Pass-flow/duplicaten) en GP-076 (DR-runbook +
  secrets-escrow). Peppol-status expliciet gesplitst in generatie
  (niet productiegeschikt), transactie (BLOCKED + GP-070/GP-071) en
  productie (BLOCKED, GP-007-voorwaarden); Car-Pass BLOCKED
  (GP-008) met onvolledige auto-flow.
- Bewijs: België-suites 20/141, 40/354 en 59/483 assertions OK
  (1 warning); restore-test opnieuw 34/34 PASS (~63 s, wegwerp,
  checksum-negatief 422, JSON zonder users, mysqldump volledig).
  BACK-UP FUNCTION AVAILABLE ja; BACK-UP RESTORE VERIFIED ja in
  smalle scope. Zie TEST_RESULTS.md en COMMERCIAL_READINESS.md.

## GP-001 — seed-vrije productie-installatie (2026-12-19)

- `d729af4` fix(prod): demo-seedblokken in `docker_init.sql`
  gemarkeerd (`GP_DEMO_SEED_BEGIN/END`), `tools/build_prod_init.py`
  genereert `database/prod_init.sql` (schema + referentiedata, geen
  demo-data/demo-admin), `docker-compose.prod.yml` mount die.
  Eerste admin via `bin/create-admin.php`/`FirstAdminCreator`
  (alleen zonder bestaande users, must-change, geen demo-wachtwoord).
  6 regressietests (`ProdInitSeedFreeTest`, totaal 494 PHPUnit).
- Bewijs: wegwerp-prod-stack 18/18 PASS (lege bedrijfstabellen,
  health/migraties ok, demo-login geweigerd, admin-flow volledig);
  dev/demo/publiek herbouwd met login 200 en seed intact.
  GP-001 daarmee VERIFIED; geen open P0 meer.

## Vervolgprompt A (fase 2 + 3) — verdieping database en security

- Alleen documentatie, geen code-fixes: fase 2 (database, GP-036…GP-052)
  in DATABASE_AUDIT.md en fase 3 (security, GP-053…GP-065, hernummerd na
  nummerbotsing) in SECURITY_AUDIT.md; tracker uitgebreid tot GP-065.
- Geen nieuwe P0. Nieuwe P1: GP-036…GP-041 (database) en GP-053/GP-054
  (security). Bestaand bevestigd: GP-001 (P0), GP-006, GP-013, GP-014,
  GP-015, GP-016, GP-017, GP-018 (P1); BLOCKED GP-007/GP-008 ongewijzigd.
- Bewijs: wegwerp-MariaDB-init + probes (database), 40 security-tests /
  750 assertions read-only gedraaid; zie TEST_RESULTS.md.

## Eindfase (fase 7, 10, 11) — backup-restore + auditdocumentatie

- `3528266` fix(backup): JSON-restore herstellen voor GENERATED-kolommen
  en kasboek-trigger (GP-002, GP-003). Migratie v47
  (`migration_v47_restore_cashbook_trigger.sql`), `trigger_contains`-
  marker in MigrationRunner, docker_init bijgewerkt, 2 regressietests.
- `tools/backup_restore_test.py`: herhaalbare wegwerp-restore-test
  (JSON + mysqldump + negatieve checksum-test), 34/34 PASS.
- `docs/audit/`: deze permanente auditdocumentatie (9 documenten,
  GP-001…GP-035).

## Eerdere auditrondes (samengevat, details in git-historie)

- `33cfbbe` test(frontend): gitleaks-false-positive voor nep-token negeren.
- `5e0518e` fix(frontend): betaalpagina eindstatussen/IBAN (GP-021),
  eindstatus-confirm + deelbetaling-waarschuwing (GP-022), mobiele
  logout (GP-023), must-change UI (GP-024), i18n-pariteit.
- `6f8a5cc` fix(auth): demo-login blokkeren in productie met must-change
  flow en `docker-compose.prod.yml` (GP-005).
- Health-ping met `db_ok`/`migrations_pending` en degraded-status
  (GP-019); cron-secret uit healthcheck (GP-020).
- `0a5a1a2` fix(automation): database-backup opgenomen in runAll (GP-004).
- Hardcore security-ronde (`db7f516`): DEMO_MODE deny-by-default matrix,
  RBAC-veld-filters, race-claims, token_version (v45), backup
  checksum/step-up, Trivy + SBOM in CI.
- VIN/chassis-ronde (`cca486e`): ISO 3779-validatie, uniek actief VIN
  (v42/v43), VIN verplicht in register/aankoop/margeregeling.
- Belgische wetgeving + competitor-UX-ronde: Peppol BIS 3.0 UBL,
  wettelijke vermeldingen, OGM/EPC, Car-Pass-queue, registerboek,
  auditlog, GDPR-export/anonimisering (v39/v40).
