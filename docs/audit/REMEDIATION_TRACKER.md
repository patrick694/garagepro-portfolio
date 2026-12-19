# Remediation tracker — master audit 2026-12-19

Alle bevindingen met uniek nummer. Detail per bevinding staat in het
themadocument; VERIFIED = aangetoond met test of live bewijs.
⚖ = externe juridische verificatie (boekhouder/jurist) vereist.

| ID | Datum | Bevinding | Module/bestanden | Prio | Status | Wijziging / bewijs |
|---|---|---|---|---|---|---|
| GP-001 | 2026-12-19 | Productie-init bevat demo-seed, geen seed-vrij schema | `database/prod_init.sql`, `tools/build_prod_init.py`, `bin/create-admin.php`, prod-compose | P0 | VERIFIED | `d729af4` (2026-12-19): seed-vrije prod-init + create-admin (must-change); wegwerp-prod-stack 18/18 PASS, 494 PHPUnit; zie DATABASE_AUDIT/TEST_RESULTS |
| GP-002 | 2026-12-19 | JSON-restore faalde op GENERATED-kolommen | `BackupController::tableColumns()` | P0 | VERIFIED | `3528266`, regressietest + restore-test 34/34 |
| GP-003 | 2026-12-19 | Kasboek-trigger blokkeerde restore-replace | migratie v47, MigrationRunner, restore() | P0 | VERIFIED | `3528266`, regressietest + restore-test 34/34 |
| GP-004 | 2026-12-19 | Dagelijkse backup ontbrak in runAll | AutomationController | P1 | VERIFIED | `0a5a1a2`, live backup-bestand |
| GP-005 | 2026-12-19 | Demo-login mogelijk in productie | auth, `docker-compose.prod.yml` | P0 | VERIFIED | `6f8a5cc`, live prod-stack |
| GP-006 | 2026-12-19 | Factuurnummering: gaten bij verwijderd concept ⚖ | factuurmodule | P1 | VERIFIED | Concept `CONCEPT-<id>` zonder OGM; definitief nummer+OGM atomair bij uitgifte (`issueInvoice`/`prepareIssue`), genummerd concept alleen annuleren, offerte verbruikt geen volgnummer; `Gp006InvoiceNumberingTest` 10/10 (eerst rood), geen migratie; ⚖ reeks-vraag blijft GP-048 |
| GP-007 | 2026-12-19 | Peppol-productie/Schematron/Storecove/inkomend AP onbewezen ⚖ | Peppol-module | P1 | BLOCKED | Echt Access-Point-account nodig |
| GP-008 | 2026-12-19 | Car-Pass-productie onbewezen ⚖ | Car-Pass-module | P1 | BLOCKED | Car-Pass-account nodig |
| GP-009 | 2026-12-19 | Mail alleen via Gmail, geen SMTP | mailmodule | P1 | OPEN | SMTP-transport toevoegen |
| GP-010 | 2026-12-19 | Geen klanten/voertuigen-import | importmodule | P1 | OPEN | CSV/Excel-import met validatie |
| GP-011 | 2026-12-19 | Geen DPA/privacyverklaring/voorwaarden ⚖ | juridisch | P1 | OPEN | Juridisch laten opstellen |
| GP-012 | 2026-12-19 | Geen monitoring/alerting | ops, health-ping | P1 | OPEN | Health/backup-staleness bewaken + melden |
| GP-013 | 2026-12-19 | Update/rollback niet geoefend | migraties, compose | P1 | OPEN | Oefenen op wegwerp-stack met dump |
| GP-014 | 2026-12-19 | RBAC zonder route-permissie-map-test | Permissions, routes | P2 | OPEN | Route-enumeratietest |
| GP-015 | 2026-12-19 | Tokens in localStorage | frontend auth | P2 | OPEN | httpOnly-cookies + CSRF; gedocumenteerd |
| GP-016 | 2026-12-19 | Deelbedrag ontbreekt in backend | factuurbetalingen | P2 | OPEN | Betalingsregels met bedrag |
| GP-017 | 2026-12-19 | GDPR-productlaag onvolledig ⚖ | GDPR-module | P2 | OPEN | Samen met GP-011 |
| GP-018 | 2026-12-19 | Backup-encryptie/offsite = operator-taak, niet ingericht | backup, SECURITY.md | P1 | OPEN | Procedure inrichten + oefenen |
| GP-019 | 2026-12-19 | Health-ping meldde geen DB/migratie-problemen | health-endpoint | P2 | VERIFIED | `db_ok`/`migrations_pending`/degraded, live ping |
| GP-020 | 2026-12-19 | Cron-secret zichtbaar in healthcheck | compose healthcheck | P2 | VERIFIED | Healthcheck via publieke ping |
| GP-021 | 2026-12-19 | Betaalpagina: eindstatussen/IBAN | publieke betaalpagina | P2 | VERIFIED | `5e0518e`, E2E |
| GP-022 | 2026-12-19 | Eindstatus-confirm + deelbetaling-waarschuwing | werkorder/factuur-UI | P2 | VERIFIED | `5e0518e` (backend: GP-016) |
| GP-023 | 2026-12-19 | Mobiele logout ontbrak | mobiele navigatie | P3 | VERIFIED | `5e0518e` |
| GP-024 | 2026-12-19 | Must-change-password UI | login/account-UI | P2 | VERIFIED | Bij GP-005, E2E |
| GP-025 | 2026-12-19 | Handleiding loopt achter op features | `docs/HANDLEIDING.md` | P3 | OPEN | Bijwerken na pilot-scope |
| GP-026 | 2026-12-19 | Coverage geen gate; deels string-asserties | tests | P3 | OPEN | Gedragstests uitbreiden |
| GP-027 | 2026-12-19 | Hardcoded container-namen/poorten | compose-bestanden | P3 | OPEN | Namen weg, poorten via env |
| GP-028 | 2026-12-19 | God-classes en dode code | backend | P3 | OPEN | Opsplitsen/verwijderen met tests |
| GP-029 | 2026-12-19 | Keten-vervolgacties ontbreken (FE-04) | frontend detailpagina's | P2 | OPEN | Contextuele vervolgknoppen |
| GP-030 | 2026-12-19 | Rol-knoppen zichtbaar maar geweigerd (FE-05) | frontend | P2 | OPEN | UI-permissies spiegelen |
| GP-031 | 2026-12-19 | i18n detailmodals/portaal deels NL-fallback | frontend i18n | P3 | OPEN | Sleutels aanvullen (hoofdmodules 710×3 ok) |
| GP-032 | 2026-12-19 | A11y-contrast niet systematisch gemeten | frontend CSS | P3 | OPEN | WCAG AA-audit |
| GP-033 | 2026-12-19 | Laadarchitectuur/deep-linking | frontend | P3 | OPEN | Hash-routing, lazy modules |
| GP-034 | 2026-12-19 | JSON-backup sluit users uit; mysqldump = volledige DR | BackupController | P1 | VERIFIED | Restore-test fase B/C; admin via seed |
| GP-035 | 2026-12-19 | Uploads alleen als manifest in JSON-backup | uploads, backup | P2 | OPEN | Uploads-volume in operator-backup |

| GP-036 | 2026-12-19 | DatabaseException slikt SQLSTATE in, retry-paden dood | `src/Core/Database.php`, controllers/services | P1 | VERIFIED | `fa58682`, SQLSTATE/driver-code/previous + catch-paden; Gp036053054Test, 488 PHPUnit |
| GP-037 | 2026-12-19 | NULL type/payment_status omzeilt v44-trigger + credit-cap | `invoices`, v44-trigger | P1 | VERIFIED | migratie v48: backfill + NOT NULL/defaults + CHECKs (due/km/uren), COALESCE-trigger/-queries; Gp037To041InvoiceTest + verse-DB-probe (NULL/due/km/uren/dup geweigerd) |
| GP-038 | 2026-12-19 | Offerte met workorder_id zet WO op INVOICED | factuurmodule | P1 | VERIFIED | alleen type=factuur markeert (EXISTS-guard), type/klant vast bij WO-koppeling, release telt alleen actieve facturen, destroy FOR UPDATE + hercontrole; Gp037To041InvoiceTest |
| GP-039 | 2026-12-19 | Uitgifte via mail/CODA omzeilt issued_at/hash/referentie | mail, CodaService, factuur | P1 | VERIFIED | één InvoiceService::issueInvoice()/prepareIssue() voor update/mail/markAsSent/CODA; structured_reference bij createFromWorkOrder + contract; Gp037To041InvoiceTest |
| GP-040 | 2026-12-19 | Betaalpaden kasboek inconsistent (Sepay/handmatig/delete) | Sepay, kasboek, CODA | P1 | VERIFIED | PaymentBookingService (bookPaidRemaining/recalculate/syncForCashbookEntry) voor handmatig/Sepay/CODA/kasboek-store+soft-delete, atomair + idempotent; Gp037To041InvoiceTest |
| GP-041 | 2026-12-19 | Inkoop uit WO: dubbele orders mogelijk | inkoop, `order_items` | P1 | VERIFIED | één transactie + werkorder-lock + conditionele claim (is_ordered 0->1) vóór order-aanmaak; unique op workorder_line_id niet passend (herbestellen na annulering); Gp037To041InvoiceTest |
| GP-042 | 2026-12-19 | Geen composite FK klant↔voertuig↔WO↔factuur | schema kern | P2 | OPEN | Composite FK / klant verplicht op voertuig |
| GP-043 | 2026-12-19 | Ontbrekende FK's (o.a. order_id, correction_of_id) | schema | P2 | OPEN | FK's toevoegen, types gelijktrekken (probe 999999) |
| GP-044 | 2026-12-19 | Voorraad dubbele kolommen, update zonder movements | voorraad/parts | P2 | OPEN | Eén bron van waarheid, mutaties via movements |
| GP-045 | 2026-12-19 | Kenteken globaal uniek ook inactief, niet genormaliseerd | `vehicles` | P2 | OPEN | plate_active-patroon + normalisatie |
| GP-046 | 2026-12-19 | Order/WO-header-mutaties niet atomair, geen terminal-guard | orders, werkorders | P2 | OPEN | Patroon van receiveItems overal |
| GP-047 | 2026-12-19 | Generieke update/destroy lost-update, klant-guard onvolledig | generieke CRUD | P2 | OPEN | Optimistic lock, guards in transactie |
| GP-048 | 2026-12-19 | Factuurnummering gedeelde reeks factuur/creditnota ⚖ | factuurmodule | P2 | OPEN | Nummer-bij-concept opgelost via GP-006 (nummer pas bij uitgifte, jaarreeks); eigen sequentie per type blijft open, boekhouder ⚖ |
| GP-049 | 2026-12-19 | Archief geen snapshot klant/bedrijf, hash onvolledig | factuur-PDF/UBL, GDPR | P2 | OPEN | Snapshot bij uitgifte, hash + verificatie |
| GP-050 | 2026-12-19 | Migraties lege DB onmogelijk, runner zonder lock/checksum | migraties, MigrationRunner | P2 | OPEN | Seed-vrij init (GP-001), advisory lock, checksums |
| GP-051 | 2026-12-19 | Collatie-mix 44/23, redundante indexen, signed/unsigned | schema | P3 | OPEN | Collatie standaardiseren, indexen opschonen |
| GP-052 | 2026-12-19 | Immutabiliteit register/facturen alleen app-niveau | register, facturen | P2 | OPEN | Triggers/FK's zoals kasboek |
| GP-053 | 2026-12-19 | requireAuth-fallback mist token_version/must-change-check | `src/Core/Controller.php`, Router | P1 | VERIFIED | `fa58682`, gedeelde StaffAuthenticator; oude tv 401, must-change 403 op automation/jobs (test + live dev) |
| GP-054 | 2026-12-19 | APP_ENV fail-open (alleen exact production = productie) | BootGuard, auth | P1 | VERIFIED | `fa58682`, whitelist development/testing fail-closed; env-matrix-test, login dev/demo/publiek 200 |
| GP-055 | 2026-12-19 | SearchController lekt klant-PII aan monteur | search, RBAC | P2 | OPEN | Veld-filters in search + test (GP-014) |
| GP-056 | 2026-12-19 | Demo settings-PUT lekt volledige IBAN/BIC | settings, DemoMode | P2 | OPEN | Maskeren in elke response |
| GP-057 | 2026-12-19 | Geen body-/beeldplafond (DoS, 105M ongeauth) | Request, uploads/GD | P2 | OPEN | Limieten per endpoint-klasse, dimensiecap |
| GP-058 | 2026-12-19 | Security-auditlog alleen 2FA-events | auditlog | P2 | OPEN | User/rol/credential/settings/backup loggen |
| GP-059 | 2026-12-19 | E-mails plaintext in logs + rate-limit-keys | Logger, rate-limit | P3 | OPEN | Hashen/maskeren |
| GP-060 | 2026-12-19 | 2FA niet afdwingbaar admin/boekhouding, zwak wachtwoordbeleid | auth, portaal | P2 | OPEN | 2FA per rol verplicht, max-lengte/pre-hash |
| GP-061 | 2026-12-19 | SMP-SSRF: integer/hex-IP + poort 8443 geaccepteerd | Peppol SMP | P3 | OPEN | IP normaliseren, poort-whitelist |
| GP-062 | 2026-12-19 | ENCRYPTION_KEY optioneel, fallback JWT-secret | credentials | P3 | OPEN | Sleutel verplicht in prod, legacy migreren |
| GP-063 | 2026-12-19 | Tenant-isolatie alleen deployment, gedeeld secret = tokens uitwisselbaar | deployment, JWT | P2 | OPEN | Checklist/runbook, parametriseren (GP-027), aud-suffix |
| GP-064 | 2026-12-19 | Register geeft access-token nieuwe user aan admin | auth | P3 | OPEN | Geen token in response, dode code weg, expiratie-cap |
| GP-065 | 2026-12-19 | Login IP-teller reset na succes (spraying), lockout-DoS | login rate-limit | P3 | OPEN | Teller niet volledig resetten, vertraging i.p.v. blokkade |

| GP-066 | 2026-12-19 | UBL mist BuyerReference/OrderReference (PEPPOL-EN16931-R003 fatal), interne validate mist Schematron | Peppol UBL-generatie/validatie | P1 | VERIFIED | `b5ca183`+`fd1793f`+`75f1fb1`: buyer/purchase-order reference (migratie v49) verplicht in validate/build, één Note (R002), root-PaymentReference weg (XSD-fataal), officiële CEN 1.3.16 + Peppol BIS 3.0.22 Schematron + UBL-XSD als CI-gate op 9 samples (0 fataal); claim afgezwakt tot interne validatie; echte verzending blijft GP-007 BLOCKED |
| GP-067 | 2026-12-19 | Btw-regime niet afgedwongen met lijnen (AE toch 21% in UBL/BR-AE, marge cat. S volledig bedrag, validateUpdate mist vat_regime/service_date) ⚖ | factuurmodule, Peppol UBL | P1 | VERIFIED | `135d647`: regime × lijnen bij create/update/lijn-CRUD/uitgifte/UBL (niet-standaard = 0%-lijnen), categorieën AE/K/E/E + VATEX-codes, intracommunautair Delivery (BR-IC-11/12), validateUpdate dekt vat_regime/service_date; tests per regime + 21/6/12 + creditnota, live 422/validate/UBL; regime-keuze blijft ⚖ boekhouder |
| GP-068 | 2026-12-19 | Car-Pass-auto-flow stuurt alleen km; submitDescription/checkStatus nooit automatisch, description_sent blijft 0, mock simuleert geen beschrijving ⚖ | Car-Pass-module | P1 | VERIFIED | `e31c200`: auto-flow observatie → statuscontrole → werkbeschrijving → eindstatus; mock simuleert ONGOING+beschrijving-gevraagd → PROCESSED (geen netwerk); expliciete {mileage,work_description} én fallback werkbon+lijnen live getest (description_sent=1, processed); beschrijving-idempotent + hervatten na beschrijvingsfout; live productie blijft GP-008 BLOCKED |
| GP-069 | 2026-12-19 | Car-Pass-duplicaten: direct submit omzeilt queue-idempotentie, retry nieuwe rij/attempts reset, queue-race zonder lock/unique, datum/km herberekend, geen WO-status/km-sanity/enterprise-validatie, carpass.log VIN/plaat zonder retentie ⚖ | Car-Pass queue/log | P1 | VERIFIED | `e31c200`: één idempotent pad queue/submit/job/retry (duplicate:true, zelfde rij/guid), werkbon-lock + sending-claim + unieke actieve observatie per werkbon (migratie v50, bestaande duplicaten superseded); retry behoudt rij/km/datum/beschrijving/attempts; validatie WO-status COMPLETED/INVOICED, km-sanity, ondernemingsnummer; carpass.log geredigeerd + 30d retentie; 8× gelijktijdige queue live = 1 observatie |
| GP-070 | 2026-12-19 | Geannuleerde/soft-deleted factuur via Peppol verstuurbaar | Peppol verzendpad | P2 | OPEN | Statusguard + regressietest |
| GP-071 | 2026-12-19 | Storecove hardgecodeerd BE:EN (buitenlandse klant onmogelijk), idempotency-guid bevat updated_at (dubbele submission), geen webhook/polling | Storecove-koppeling | P2 | OPEN | Land/taal uit klant, stabiele sleutel, status-terugkoppeling |
| GP-072 | 2026-12-19 | Boekhoudexport telt concept/geannuleerd, mist creditnota/deleted-filter; e-reporting telt geannuleerd positief, archief neemt offertes; geen btw-aangifte/klantenlisting ⚖ | exports, e-reporting | P2 | OPEN | Eén definitie uitgereikte factuur, scope met boekhouder |
| GP-073 | 2026-12-19 | Inkomende UBL alleen upload, geen ontvanger-/arithmetiek-/verwerkingscontrole | inkomende UBL | P2 | OPEN | Validatie + verwerkingsstatus bij import |
| GP-074 | 2026-12-19 | Bewaartermijn-meldingen 7 vs 10 jaar inconsistent ⚖ | retentie-meldingen | P3 | OPEN | Termijn per categorie extern bevestigen, gelijk trekken |
| GP-075 | 2026-12-19 | Register geen auto-lock, code 0–127 zonder codelijst, btw contractor on gevalideerd, export-gaten vanaf min(sequence), geen FK WO/factuur ⚖ | registerboek | P2 | OPEN | Auto-lock, codelijst, validatie, gatendetectie vanaf 1, FK's |
| GP-076 | 2026-12-19 | Geen DR-runbook serververlies + secrets-escrow (ENCRYPTION_KEY/.env.prod); dump zonder sleutel verliest credentials/2FA | backup, ops | P1 | OPEN | Runbook + escrow inrichten en oefenen (met GP-018) |
| GP-077 | 2026-12-19 | Restore-test dekt sidecar/permissies/uploads niet; manifest niet-recursief en ongecontroleerd | backup_restore_test, manifest | P2 | OPEN | Test uitbreiden, manifest recursief controleren |
| GP-078 | 2026-12-19 | Geen pre-restore snapshot/volledigheidscheck; version/row_counts genegeerd, onbekende tabellen overgeslagen met succes, deelbackup-replace slaagt | JSON-restore | P2 | OPEN | Snapshot + volledigheidscheck vóór replace |
| GP-079 | 2026-12-19 | Retentie 30d zonder maand/jaar; cleanup verwijdert laatste goede backup als backups 30d falen; wringt met 10-jaar plicht ⚖ | backup-retentie | P2 | OPEN | Maand/jaar-archief, laatste-goede beschermen |

| GP-080 | 2026-12-19 | Correctie onmogelijk in UI: werkregel/WO-kop/voertuig niet bewerkbaar, betaling niet terug te draaien | werkorders/facturatie UI | P1 | VERIFIED | Werkregel/WO-kop/voertuig bewerken+verwijderen met guards (kop vast na INVOICED/CANCELLED/DELIVERED, alleen notities), betaling terugdraaien met kasboek-correctie+audit+idempotentie (CODA geweigerd); commits `405b968`/`c2a7be4`/`a5dff30`/`70828a9`/`204b716`; PHPUnit 576 tests/3877 assertions, PHPStan level 7 OK, PHPCS schoon; Playwright ux-gp080-083+flows+fase2 19/19; simulatie 72 PASS/0 WARN/0 FAIL; dev+demo rebuild, login dev/demo/publiek 200, demo-seed intact (6 klanten/7 voertuigen/6 werkorders/3 facturen/3 register); CI-run 50454606267 9/9 groen |
| GP-081 | 2026-12-19 | Intake-doodlopende weg nieuwe klant, plaat verloren, geen vervolgactie na opslaan/factureren | intake, klanten/voertuigen UI | P1 | VERIFIED | Inline nieuwe klant vanuit voertuig/intake met plaat-behoud, vervolgpaneel na klant/voertuig opslaan en na factureren (landt in factuurdetail); i18n NL/FR/EN 776 sleutels; commits `405b968`/`c2a7be4`/`a5dff30`/`70828a9`/`204b716`; PHPUnit 576 tests/3877 assertions, PHPStan level 7 OK, PHPCS schoon; Playwright ux-gp080-083+flows+fase2 19/19; simulatie 72 PASS/0 WARN/0 FAIL; dev+demo rebuild, login dev/demo/publiek 200, demo-seed intact (6 klanten/7 voertuigen/6 werkorders/3 facturen/3 register); CI-run 50454606267 9/9 groen |
| GP-082 | 2026-12-19 | Geen dossier-afsluiting: geen AFGELEVERD, geen checklist, km-uit alleen via Car-Pass | werkorders UI | P1 | VERIFIED | Status DELIVERED (migratie v51: delivered_at + status_definitions, op dev+demo aanwezig) alleen vanuit COMPLETED/INVOICED, afsluitchecklist backend+UI (werk/factuur/betaald/km-uit/Car-Pass/register/revisies), open punten alleen met expliciete bevestiging + historie, idempotent; register_status (kenteken/VIN-match) op WO-lijst/detail-response zodat het registerpunt echt toont (live demo 3 waar/3 onwaar, consistent met checklist-endpoint); commits `405b968`/`c2a7be4`/`a5dff30`/`70828a9`/`204b716`; PHPUnit 576 tests/3877 assertions, PHPStan level 7 OK, PHPCS schoon; Playwright ux-gp080-083+flows+fase2 19/19; simulatie 72 PASS/0 WARN/0 FAIL; dev+demo rebuild, login dev/demo/publiek 200, demo-seed intact (6 klanten/7 voertuigen/6 werkorders/3 facturen/3 register); CI-run 50454606267 9/9 groen |
| GP-083 | 2026-12-19 | Factureren vanuit elke status (ook OPEN/GEANNULEERD), confirm zonder bedrag | werkorders UI/backend | P1 | VERIFIED | Backend weigert factureren tenzij COMPLETED/DELIVERED (DELIVERED blijft DELIVERED, geen regressie), UI toont factuurknop alleen bij COMPLETED met hint/checklist elders en confirm met bedrag+status; commits `405b968`/`c2a7be4`/`a5dff30`/`70828a9`/`204b716`; PHPUnit 576 tests/3877 assertions, PHPStan level 7 OK, PHPCS schoon; Playwright ux-gp080-083+flows+fase2 19/19; simulatie 72 PASS/0 WARN/0 FAIL; dev+demo rebuild, login dev/demo/publiek 200, demo-seed intact (6 klanten/7 voertuigen/6 werkorders/3 facturen/3 register); CI-run 50454606267 9/9 groen |
| GP-084 | 2026-12-19 | Onderdeel alleen bestaand voorraadartikel exact, geen vrije regel/korting/12%, €0 stil ok | werkregel UI | P2 | OPEN | Vrije regel, inline artikel, korting, 12%, labels |
| GP-085 | 2026-12-19 | Datakwaliteit te laat: geen duplicaatcheck, btw/VIN/plaat pas later blokkerend | klanten/voertuigen UI | P2 | OPEN | Duplicaatcheck + vroege waarschuwingen + plaatvalidatie |
| GP-086 | 2026-12-19 | Werkverlies: modal sluiten/idle-lock zonder dirty-check, geen concept, scroll kwijt | frontend | P2 | OPEN | Dirty-confirm, conceptbewaring, scroll behouden |
| GP-087 | 2026-12-19 | Mobiel/tablet: klanten-grid geen override, kleine touch-targets, tabellen/kanban horizontaal | CSS | P2 | OPEN | Mobiele layout + ≥44px targets (aanvulling GP-032) |
| GP-088 | 2026-12-19 | Schaal: 16× fetchAll + alles renderen, select-cap 500 zonder zoek, onbegrensde lijsten | frontend data | P2 | OPEN | Lazy modules, zoekbare selects (aanvulling GP-033) |
| GP-089 | 2026-12-19 | Primaire actie begraven: Peppol/UBL-jargon ±17 knoppen vóór betaling registreren | factuurdetail UI | P2 | OPEN | Balie-acties bovenaan, secties inklapbaar |
| GP-090 | 2026-12-19 | Geen onboarding/setup-checklist/help bij 20 modules | frontend | P2 | OPEN | Setup-checklist + help (GP-025) |
| GP-091 | 2026-12-19 | Terminologie inconsistent: werkorder/werkbon, kenteken/nummerplaat, statuslabels | frontend/docs | P3 | OPEN | Eén begrippenlijst |
| GP-092 | 2026-12-19 | Validatiepresentatie: *-markering inconsistent, fouten zonder veldkoppeling, native alerts | frontend formulieren | P3 | OPEN | Veldniveau-fouten met focus |
| GP-093 | 2026-12-19 | Geen API-integratietests tegen MariaDB in CI | tests/CI | P2 | OPEN | Wegwerp-MariaDB-job, API-tests per rol + foutinjectie |
| GP-094 | 2026-12-19 | Externe API timeout/foutpaden ongetest (Peppol/CarPass/Sepay/Gmail) | tests/integraties | P2 | OPEN | Trage/falende fakes (aanvulling GP-007/008/009) |
| GP-095 | 2026-12-19 | Rollback/atomiciteit alleen string-assertie, geen foutinjectie | tests | P2 | OPEN | Gedragstest halverwege transactie |
| GP-096 | 2026-12-19 | Dubbele-submit backend onbewaakt buiten booking/UBL/CODA, geen idempotency-key | API/tests | P2 | OPEN | Idempotency + parallelle duplicate-test |
| GP-097 | 2026-12-19 | Backup-restore-test (34 checks) niet in CI | CI/backup | P2 | OPEN | Als CI-job opnemen |
| GP-098 | 2026-12-19 | Verweesde shell-tests 6 scripts/1.412 regels draaien nergens | tests/ | P3 | OPEN | Verwijderen of in CI hangen |
| GP-099 | 2026-12-19 | Lokale tooling wijkt af van CI: gp-php-test mist composer/intl/apcu, PHPStan OOM 128M | tooling | P3 | OPEN | Commando documenteren / memoryLimit |
| GP-100 | 2026-12-19 | Testoutput-ruis: RateLimiter DB-fout tegen SQLite, conditionele e2e-skip | tests | P3 | OPEN | Ruis weg, seed-plaat deterministisch |
| GP-101 | 2026-12-19 | Geen basis-SLA/supportkanaal vastgelegd voor pilotgarage | commercieel, handleiding | P3 | OPEN | SLA/reactietijden/supportkanaal afspreken en vastleggen vóór pilotstart |

## Telling

- VERIFIED: 29 (GP-001…GP-006, GP-019…GP-024, GP-034, GP-036…GP-041,
  GP-053, GP-054, GP-066…GP-069, GP-080…GP-083)
- BLOCKED: 2 (GP-007, GP-008 — externe accounts)
- OPEN P0: geen (GP-001 VERIFIED op 2026-12-19, `d729af4`)
- OPEN P1: GP-009…GP-013, GP-018 (bevestigd fase 3),
  GP-076 (backup fase 7)
  (GP-066…GP-069 en GP-080…GP-083 VERIFIED 2026-12-19)
- OPEN P2/P3: de rest, incl. GP-042…GP-052, GP-055…GP-065,
  GP-070…GP-075 (België fase 4), GP-077…GP-079 (backup fase 7),
  GP-084…GP-092 (UX fase 5) en GP-093…GP-100 (tests fase 6) en GP-101 (pilot-checklist C3);
  GP-014/GP-015 (fase 3), GP-016/GP-017 (fase 2) bevestigd OPEN;
  fase 4 bevestigde ook GP-006/GP-048, GP-011, GP-017, GP-037…GP-040
  (inmiddels VERIFIED, zie tabel),
  GP-049, GP-052, GP-055, GP-058, GP-059, GP-061 OPEN en
  GP-007/GP-008 BLOCKED; fase 7 bevestigde GP-002/GP-003/GP-004/
  GP-034 opnieuw VERIFIED en GP-013/GP-018/GP-035/GP-058/GP-062 OPEN
  (GP-018-verificatie BLOCKED op operator-keuze versleuteld
  offsite-doel + aparte sleutel + restore oefenen)

Eindoordeel en pilot-voorwaarden: [COMMERCIAL_READINESS.md](COMMERCIAL_READINESS.md).
