# Changelog

Gegenereerd uit conventional commits met `tools/generate_changelog.py`
(zie CONTRIBUTING.md). Niet handmatig bewerken: regenereer bij een release.
De oude WordPress-plugin-changelog (februari 2026) is vervangen; die staat
nog in de git-historie van dit bestand.

## v1.2.0 — 2026-12-19

### Nieuw

- **frontend:** inspectiefotos via geauthenticeerd endpoint (bb37eae)
- **demo:** DEMO_MODE server-guard en betaaltoken in fragment (ef54e6c)
- **frontend:** demo-banner, betaaltoken-fragment en portaal-logout (423ed73)
- **backend:** CODA-match op exact VIN als referentie en VIN-contractdocs (47faf40)
- **backend:** chassisnummer op factuur legal PDF en Peppol UBL (f85a86c)
- **backend:** VIN verplicht in registerboek en primair bij Car-Pass (4b638b4)
- **frontend:** VIN-controlecijferwaarschuwing en vloot-VIN verplicht (b76818c)
- **backend:** chassisnummer ISO 3779-validatie en uniek actief voertuig (f636fb8)
- **frontend:** VIN doorvoeren in werkorder, factuur en register (b94322a)
- **frontend:** VIN als kernveld in voertuigen en intake (3ca014a)
- **frontend:** stock-picker, ontvangst en betaalmiddel in UI (6d6bb86)
- **tools:** end-to-end simulatie via API met SIM-marker (202d3f8)

### Opgelost

- **invoice:** GP-006 nummer en OGM pas bij uitgifte toekennen (6d3220f)
- **peppol:** GP-066 buyer/order reference verplicht in UBL (b5ca183)
- **invoice:** GP-067 btw-regime afdwingen op lijnen en UBL (135d647)
- **inkoop:** GP-041 atomair claimen voorkomt dubbele orders (86e473f)
- **invoice:** GP-040 een boekingsservice voor alle betaalpaden (cead735)
- **invoice:** GP-039 een issueInvoice-pad voor alle uitgifte (4162f5a)
- **invoice:** GP-038 offerte markeert werkorder niet meer (d52c18d)
- **db:** GP-037 NULL-hardening facturen met migratie v48 (dd8c1d2)
- **prod:** GP-001 seed-vrije productie-init met create-admin (d729af4)
- **backend:** GP-036 SQLSTATE-retries, GP-053 auth-fallback, GP-054 APP_ENV fail-closed (fa58682)
- **backup:** JSON-restore herstellen voor generated columns en kasboek (3528266)
- **frontend:** betaalpagina, eindstatus-confirm, mobiele logout (5e0518e)
- **auth:** demo-login blokkeren in productie met must-change flow (6f8a5cc)
- **automation:** dagelijkse backup in runAll en health-ping degraded (0a5a1a2)
- **security:** volumes, container-hardening en dode config (85dc245)
- **security:** backup step-up re-auth, checksum en sidecar (4fb8bff)
- **security:** 2FA re-auth, betaaltoken-POST, maskers en headers (90630d1)
- **security:** timer-sanitatie, logout-opruiming, rol-UI en idle-lock (3d6ffb0)
- **security:** actie-gadget, demo/disabled en origin-guard frontend (8e35527)
- **security:** quota, EXIF-strip, cron-lock, betaaltoken POST en GDPR vollediger (36b168a)
- **security:** race-claims voor voorraad, ontvangst, CODA, Peppol en Car-Pass (79d3939)
- **security:** time-entry ownership, planning-lock en factuur mass-assignment dicht (a6ca32f)
- **security:** RBAC veld-filters, ?all admin-only en integratie-instellingen admin (6db018a)
- **security:** gitleaks-fingerprint voor false-positive commentaar (bc0bfcb)
- **security:** gitleaks false-positive in commentaar herformuleren (9da614d)
- **security:** token_version, portaal hash-only en Google one-time OAuth-state (v45) (3641bb8)
- **security:** demo deny-by-default op route-template en CF-IP alleen in Cloudflare-modus (85390b8)
- **frontend:** demo-vlag true wint van ping en settings (c4f4147)
- **frontend:** demo-banner via health-ping contract (b82a54a)
- **invoice:** v44 als triggers i.p.v. gegenereerde kolom (4b780a5)
- **exports:** CSV-injectie, foto-endpoint, backup en GDPR (9b7e0d0)
- **invoice:** races rond factuur, kasboek en register afdichten (f9efe8b)
- **security:** rate-limiter fail-closed voor auth en last-admin guards (0b14e82)
- **frontend:** labels, h1, afkapmeldingen en filterbehoud (d905bc7)
- **queue:** UTC-conventie voor jobs en expliciete audit-retentie (15ffa25)
- **frontend:** centraal uurtarief en lokale datum (07453a6)
- **frontend:** stock-picker synct met backend VIN-context (cca486e)
- **backend:** register-backfill collation-veilig in migratie v43 (f2abe4b)
- **backend:** register-validatie, leverancier-guard, voorraadfix (2b1dc82)

### Refactor

- **backend:** dode import/code weg en config-hardening (ab98cd1)
- **frontend:** i18n 2FA en meldingen, timers en junk-opruiming (6761a36)

### Documentatie

- **audit:** GP-066/GP-067 verified met schematron-bewijs (7a52295)
- **audit:** commerciële pilot-checklist A-D met GP-bewijs (e486499)
- **audit:** fase 5 en 6 UI/UX en testdekking (GP-080..GP-100) (475dfb7)
- **audit:** fase 4 en 7 België en backup/restore (GP-066..GP-079) (3bf3f64)
- **audit:** GP-001 VERIFIED na fix d729af4 (45022fd)
- **audit:** GP-036/GP-053/GP-054 VERIFIED na fix fa58682 (56682a5)
- **audit:** fase 2 en 3 verdieping DB en security (GP-036..GP-065) (2a2c56d)
- **audit:** permanente master-auditdocumentatie in docs/audit (353793e)
- **security:** huidige stand, audits gearchiveerd, cijfers actueel (db7f516)
- **readme:** route-aantal 326 na foto-endpoint (db3c43e)
- **api:** VIN-velden, publieke routes en fase2-contracten (42079c7)
- cijfers actueel, security-beslissingen en docs-index (3d3d3a6)

### Tests

- **simulate:** GP-066 klantreferentie in peppol-flow (75f1fb1)
- **backup:** wegwerp-restore-test voor JSON en mysqldump (ca6b242)
- **frontend:** gitleaks-false-positive voor nep-token negeren (33cfbbe)
- **security:** e2e externe URL via fetch-stub, betaallink-object (d9ced63)
- **security:** negatieve e2e voor hardcore frontend (b9a7251)
- **e2e:** demo-banner mock via health-ping en migraties v44 in README (e404862)
- **e2e:** demo-guard test op echt contract (banner + settings 403) (22862e8)
- **e2e:** fase2-dekking uurtarief, fragment-token, demo-guard, portaal en volledige flow (790d27a)
- **tools:** VIN-checks in end-to-end simulatie (161eb3c)
- **e2e:** VIN zichtbaarheid en validatie in de UI (540a193)

### CI

- **peppol:** GP-066 schematron+XSD gate op UBL-samples (fd1793f)
- **security:** npm audit, Trivy-scan met SBOM, Dependabot, Playwright 1.66 (3fe11e0)
- main-runs nooit annuleren via unieke concurrency-groep (763fa15)
- hardening met pinning, permissions, timeouts en simulatie-job (7302397)

### Onderhoud

- **repo:** dode scripts verwijderen en diagrammen archiveren (b092dc0)

### Stijl

- **config:** phpcs-indentatie env-lijst (bf1a89c)

## v1.1.0 — 2026-12-18

### Nieuw

- **frontend:** i18n overige modules en booking-instellingen UI (44e7dd2)
- **frontend:** boekingen staff-UI en UX-hardening (641d82b)
- **frontend:** 2FA UI, EPC-QR, betaal- en boekingspagina, i18n (2d5aaa1)
- **backend:** 2FA, SMP-lookup, betaalpagina, online boeken (7b7c6bf)
- **frontend:** nummerplaat-intake en Belgische wetgeving UI (7b19cb9)
- **backend:** Belgische wetgeving Peppol UBL, factuur, Car-Pass, register (243d70f)

### Opgelost

- **backend:** PHP 8.5-deprecations en tijdzone Brussel (c9d5197)
- **backend:** booking-instellingen contract dichten (a68a080)
- **docker:** demo healthcheck op API-ping in plaats van statische pagina (3dc33e8)
- **docker:** entrypoint en cron echt laten draaien (5cd22fc)
- **backend:** betaallink, boeking, 2FA-race en SMP-SSRF (29e9ee7)
- **backend:** foutcontract afgemaakt, paginatie-guards en status-history hersteld (bc5b107)
- **frontend:** foutcontract tolerant, geen valse successen, e2e-cleanup (abb1af3)

### Documentatie

- **changelog:** changelog genereren uit conventional commits (6730c15)
- **readme:** resterende punten ronde, testtelling 362+28 (d7af63f)
- **readme:** Belgische wetgeving ronde en testtelling 341+21 (5db90a0)
- **readme:** sync na frontend/backend ronde (8ef5047)

### Tests

- **werkbrug:** WO_STATUSES-regex volgt labelKey-veld (dec03bb)

### CI

- **commits:** conventie, templates en validator (d871f6a)

### Onderhoud

- **repo:** executable bit van frontend/index.html verwijderen (9a05f20)
- **repo:** onnodige executable bits verwijderen (88776f7)
- **release:** versienummers gelijktrekken op 1.0.9 (3479604)

## v1.0.9 — 2026-12-18

### Nieuw

- **frontend:** inline styles naar utility classes, style-src zonder unsafe-inline (25072a3)
- **frontend:** Chart.js lokaal vendoren, jsdelivr uit CSP (01326e8)
- **api:** strict unknown-fields op resterende controllers (e4baa59)
- **portaal:** lokale Tailwind-CSS in plaats van CDN (84c19e7)
- **api:** strict unknown-fields op auth- en portaal-endpoints (84fe4b4)

### Opgelost

- **frontend:** security- en UX-hardening van de UI (dc5ecc3)
- **backend:** validatiehardening en één foutcontract voor de API (61a9aa6)
- **security:** PHP-hardening echt installeren en headers ontdubbelen (d6d603f)
- **frontend:** werkbrug-badge kleuren, importparser-fixes en 20 nieuwe tests (e173c6a)

### Prestaties

- **frontend:** JS gzippen, ETag-revalidatie en Chart.js lazy laden (5b7bcec)

### Documentatie

- **api:** foutcontract en testtelling actueel (d97be8c)
- **readme:** cijfers en status actueel (279 tests, v1.0.8, migraties v37) (0bb6726)

### Overig

- Docker-image 230MB kleiner (Google-services snoeien), CI-actions actueel, docs-cijfers rechtgezet, dode portaal.css weg (1a4e066)
- Inline handlers naar data-action delegatie (299), CSP script-src zonder unsafe-inline, portaal-script extern (0f6fc25)
- PHPStan/PHPCS scope uitgebreid naar routes/bin/cron/public/tests (CI level 7), bin/migrate aan huidige API, voorraad-teruggave gecheckt (dc63ccf)
- Strict unknown-fields overal: 422 op onbekende payload-velden (resources + custom controllers), frontend-payloads gealigneerd (d2b31aa)
- Kasboek/CODA: geen dubbelboeking bij handmatig betaald + CODA-match (koppelen, restbedrag, v36 unieke index) (ba6b9ed)
- Playwright UI-tests in CI: login, navigatie, klant/werkorder/factuur/planning/instellingen (c7166b5)
- Demo via Tailscale container: garagepro-demo funnel, stable URL (4ae83da)

## v1.0.8 — 2026-12-18

### Overig

- PHPStan level 7 (62 errors weggewerkt met guards/casts) en extra kernlogica-tests (Crypto, Permissions, validators) (0c57ebb)
- OpenAPI volledig (289 operaties, generator + coverage-test), GET /auth/me en PATCH-aliasen geimplementeerd, versie 1.0.7 (022dc89)
- Migratie v35: CHECK-constraints data-integriteit en 18 dubbele indexen verwijderd (896116d)
- Frontend: multi-tab refresh-serialisatie (Web Locks + storage-sync) en toegankelijkheid (toetsenbordnav, modal-focus, aria) (eaf4b56)
- Backup/restore: volledige bedrijfstabellen, secret-maskering behoudt bestaande waarden, atomische restore (dbdc268)

## v1.0.7 — 2026-12-18

### Overig

- Audit v2 batch 6: rest P2/P3 + docs/README + CI docker-boot/gitleaks/audit (6d58c00)
- Audit v2 batch 5: P2 security-blok (search-rolgrenzen, permissions, cron rate-limit, portal DB-check, PassEnv/boot-guard, refresh absolute cap, backup/settings, uploads, TypeError 422) (0b1d0ed)
- Audit v2 batch 4: gebruiker-form enkele submit-dispatch, 46 directe fetch via apiFetchRaw refresh-flow (P1-10/P1-11) (47b4166)
- Audit v2 batch 3: factuur annuleren/verwijderen zet WO terug, INVOICED alleen via factuurservice, CODA status herberekenen (P1-5/P1-7) (442ce9e)
- Audit v2 batch 2: guard-omzeilingen revision/auth/factuur/order/WO-lijn (P1-3/4/6/8/9) (05fbe4f)
- Audit v2 batch 1: migratiepad (canoniek schema, numeriek, legacy-upgrade) + CODA geneste transactie (P1-1/P1-2) (d65b3a8)

## v1.0.6 — 2026-12-18

### Overig

- Live demo link in README (Tailscale Funnel) (bc15ab0)
- Live demo stack: separate demo compose (8100), daily reset script, README (2d7552e)
- PHP 8.4 + PHPUnit 13 (CI 8.4/8.5, Dockerfile php:8.4-apache) (319e396)
- JWT refresh-token rotation: hashed opaque tokens, family reuse detection, logout revoke, frontend auto-refresh (3856827)

## v1.0.5 — 2026-12-18

### Overig

- Fresh screenshots (dashboard, work orders, statistics, invoicing, planning) + README status v1.0.4/PHPUnit 12 (bc397da)
- PHPCS 4 (5fcb0bc)
- CI matrix php 8.3/8.4 for PHPUnit 12 (b22b220)
- PHPUnit 12 (php ^8.3, CI 8.3/8.4) (b8be454)
- UI-test fixes: voertuig/register modals, full create responses, tijd default 1u (acc54b0)

## v1.0.4 — 2026-12-18

### Overig

- CI PHPStan level 6 (e69cc81)
- PHPStan level 6, README v1.0.3 status, order supplier_reference (9d3ffcf)
- P3 cleanup: dead code, unused deps, strict_types, LIBXML_NONET, getJson scalar, low-stock threshold, php ^8.2 (b74e730)
- PSR-12 autofix (33efd79)
- P3 CODA unique amount match due-date window paid_date tx date, planning overlap check (f171725)
- P3 credentials: encrypt peppol/sepay/carpass/div/google, hash portal tokens, settings tables v31, APP_URL links (1abfd62)

## v1.0.3 — 2026-12-18

### Overig

- P2 frontend rest: backup download met auth, stopwatch reset/datum/pauze (f07ff74)
- P2 credentials encryptie, naam-hydratie, create-response volledig, delete-guards, security tests (9c90472)
- P2 frontend: fetchAll paginatie, BTW 0 procent, werkbrug XSS, instellingen acties, planning datum, personeel naam (d1411ec)
- P2 backend: BTW per lijn, validators, planning eindtijd, kasboek deleted, nummering retry, settings kolommen+update fix, contract auto-invoice (81191e0)
- PSR-12 style fix (c27a89e)
- P2 security: JWT is_active per request, permission endpoints, login enumeration, upload hardening (3d1dc6d)

## v1.0.2 — 2026-12-18

### Overig

- L10 fix: phpstan rollback narrowing (0d40ee4)
- L9/L10 fix: teststatus afgerond, phpstan rowCount (8af55e6)
- L9/L10: timer IN_PROGRESS/COMPLETED, tijdstatus enum, arbeidslijn bij factureren, WO create OPEN + atomair status (2bcc7c2)
- PSR-12 indent receiveItems (2119b94)
- L7: receive endpoint gebruikt bulk-ontvangst met cap+voorraad (647a656)
- L7 fix: transactie-methodes testbaar, tests groen (dfc04c8)
- L7/L8: ontvangst cap+transactie, createFromWorkOrder echte kolommen, voorraad nooit negatief, from-stock idempotent (v29) (9fada2f)
- L6 fix: abs() cast voor CODA bedrag string (c47f44a)
- L6: CODA OGM-match op echte kolommen, kasboek in/uit, idempotente reconciliatie + tegenboeking (44245c5)
- L4/L5: dubbel-factureren guard, factuurstatus-transities, totalen server-side, lijnmutatie alleen concept (a1e13f9)
- L2/L3: invoices total/customer_name queries, peppol/portal/carpass schema (v28) (8365a84)
- F7/F8/F9: car hotel DB-waarden + innemen bestaande plaats, vervangwagen toggle/reservering, garageregister chassisnummer (a2a86cd)
- F5/F6: bestelling DB-statuscodes + PARTIALLY_DELIVERED, contract nummer genereren + opties (c8f2ab8)
- L1/F3/F10: factuur enum verstuurd/deels_betaald/offerte, handmatige factuur defaults, PDF + CODA export routes (289c060)
- F1/F2/F4: werkorder OPEN + werkbrug echte statuscodes, planning date, klant zakelijk (c5ae1a1)
- Security S3+S4: demo env development, forwarded IP headers only from trusted proxies (eb7d5d4)
- Security S1+S2: portal token rejected on staff routes, cost endpoints permission-checked (ac6ff5f)

## v1.0.1 — 2026-12-18

### Overig

- Kasboek datum standaard vandaag (9375d54)
- Betaaltermijn dagen (4d5e2cd)
- Runtime check herkent modulaire frontend (344a025)
- Vloot maandkosten en echte status (ab82858)
- Contracten bedrag frequentie type (5076920)
- Garageregister echte kolommen (39f8f4f)
- PHPUnit attributes instead of doc-comment metadata (fa46de1)
- Marge kaart komma (96921c1)
- P3 labels: categorie spaties, enkelvoud, marge komma, maandlabels NL (1d46e8e)
- Vervangwagen onderhoud badge (70e83ea)
- Bestelling detail datums, vervangwagen status beschikbaar (db23c1f)
- P2 fixes: factuur open status, contrast, WO labels, order total_price (e1cf8a3)
- P1 fixes: kasboek uit, tijd HH:MM/total_hours, contracten actief (85b7c75)
- PHPUnit 11 upgrade (9078833)
- PHPStan 2 upgrade, fix 3 new findings (a935687)
- README status: quality gates, roadmap done items (efde421)
- fputcsv escape parameter (PHP 8.4 deprecation) (a47c4f7)
- phpcs: errors block, warnings ignored (3f4dcdc)
- PSR-12 autofix, phpcs blocking in CI (26584bf)
- PHPStan level 5 clean: baseline removed (633bb79)
- Null coalesce cleanups, workorderUpdated flag (6188099)
- Simplify VIN length check (9efb8d1)
- date validator message parameter (39d9645)
- Coda invoice columns, non-null returns (9ccd990)
- Expose Sepay verifySignature for callback checks (ef7e14f)
- getTable default, drop unused VAT_RATE (3ac7173)
- Gmail return shape, reminder message_id key (8729447)
- Final job classes (04b40a9)
- Remove unused keuring builders (da89841)
- Remove unused legacy methods (f2e2c0f)
- Backup defaults file null handling (92bac56)
- Drop unreachable match default (afbe39f)
- Strict type check so match is exhaustive (f42afcf)
- LinkController: match default, invoice customer_name joins (50c9fd4)
- Simplify admin role handling (da046e5)
- Gmail attachments support (invoice PDF was dropped) (0c86467)
- Add missing dompdf dependency for invoice PDFs (d9f91e0)
- Fix SubmitCarPassJob method name (3d85648)
- Fix SendEmailJob named arguments, shrink baseline (ba6d7e4)
- Logger channel parameter, shrink PHPStan baseline (f12be90)
- Fix invoice search columns (join customers, total) (f6eb272)
- Garageregister: CSV export and new intake button (9d4de79)
- Replace mail emoji with text label (c22fb83)
- Dutch label for manual status override (6cb7705)
- Wire dashboard Week button to Planning (1624e91)
- Wire Export PDF button to print (d855338)
- Dashboard chart: always show last 6 months (48eb2eb)
- Column audit: add km_in/km_out/from_stock/payment_type/sent_date, fix invoice columns (dad176c)
- Add missing vehicle columns (keurings_datum etc) (1ef931b)
- Voorraad table: map part_code/part_name/sell_price (db9b026)
- Stop browser autofilling global search with login email (bec8f93)
- WO status dropdown: only the 7 real statuses (1139738)
- Accept int/string VAT percentages in line validators (6fa28b5)
- Drop logs bind mount so app log is writable (82532f7)
- E2E fixes: customer_number column, workorder number generation, invoice columns (58a32fa)

## v1.0.0 — 2026-12-18

### Overig

- Archive historical sprint and planning docs (134aab9)
- UI polish: pluralisation, open invoice status, readable stat labels (65733d2)
- Add demo walkthrough (94a15c1)
- Add CI badge (ab71d5c)
- Add verified screenshots to README (116b2f5)
- Full schema in docker_init so fresh clone boots (a2eb32b)
- Track composer.lock, scrub remaining Google project IDs (a0c55f4)
- Commit composer.lock, demo-ready .env.example, scrub Google IDs (2a74fb0)
- Workorders list view toggle, fix status filter codes (89f5acd)
- Seed planning, cashbook, register, rentals, contracts, car hotel, fleet (d59c632)
- Fix upload health check path for Docker (a69d29c)
- PHPStan baseline, fix MigrationController parent class (25eba0c)
- Honor custom validator messages (5a09ee4)
- Simplify CI for portfolio repo, fix phpunit coverage exit (b1c1811)
- Add missing Statistieken module (19c7f7a)
- Remove screenshots section and images (066b001)
- Fresh screenshots, show in README (32c7490)
- Add real GaragePro screenshots (e35e889)
- Remove wrong screenshots (terminal captures) (ba399dc)
- Add README screenshots (ad8b393)
- Fix dashboard KPIs and seed lines, time entries, orders (9dc5eac)
- Disable frontend caching in Docker demo (902a400)
- Global search: vehicles, plates and readable labels (708fbba)
- Fix global search: accept q parameter (d19a78f)
- Seed employees, suppliers and stock demo data (894b72f)
- Fix INVOICED status badge crashing dashboard (c7f7c57)
- Add fictional demo dataset (89f4bd7)
- Document local frontend URL (f9f0958)
- GaragePro portfolio edition: recovered ERP core, Docker demo, local frontend (3cc21b6)
