# Database audit — 2026-12-19

MariaDB 10.11, migraties t/m v47, `database/docker_init.sql` als verse
installatie. Integriteit: FK's, CHECK-constraints (v35), unieke indexen
o.a. actief VIN (v42/v43), één actieve factuur per werkorder (v44),
kasboek-immutable triggers (v10, aangepast in v47), genummerd
onveranderbaar registerboek.

## Backup-restore: bewezen op wegwerp-stack

Volledig bewijs in [TEST_RESULTS.md](TEST_RESULTS.md); herhaalbaar met
`python3 tools/backup_restore_test.py` (eigen compose-project, poort 8110,
eigen volumes; raakt dev/demo niet aan; ruimt alles op).

- JSON-export (step-up) → stack + volumes vernietigd → lege stack →
  gemanipuleerde backup geweigerd (422 CHECKSUM_MISMATCH) → echte restore
  (replace) → row_counts, marker-klant, marker-voertuig en marker-factuur
  F-2026-0104 terug; extra gebruiker bewust niet (GP-034).
- Mysqldump via `POST /api/v1/automation/backup` (.sql.gz) → opnieuw
  vernietigd → lege stack → import → alles terug inclusief gebruikers.
  Dit is het volledige DR-pad.

## Bevindingen

### GP-002 — JSON-restore faalde altijd: GENERATED-kolommen (P0, VERIFIED)
- Datum: 2026-12-19. Module/bestanden: `src/Controllers/BackupController.php`.
- Oorzaak: export is `SELECT *` en bevat GENERATED-kolommen
  (`vehicles.vin_normalized`, `invoice_lines.vat_amount/total`,
  `workorder_lines.total_price`, `order_items.total`); restore voegde die
  letterlijk in en MariaDB weigert een waarde voor een generated column.
  Elke restore met voertuigen in de backup faalde atomisch (422
  RESTORE_FAILED, geen halve restore — dat deel werkte).
- Risico: JSON-backup was onbruikbaar voor herstel; pas ontdekt door een
  echte restore te oefenen.
- Oplossing/wijziging: `tableColumns()` sluit kolommen met
  `EXTRA LIKE '%GENERATED%'` uit; de database herberekent ze.
  Commit `3528266`.
- Tests: regressietest `testRestoreExcludesGeneratedColumns` +
  wegwerp-restore-test 34/34 PASS.

### GP-003 — Kasboek-trigger blokkeerde restore-replace (P0, VERIFIED)
- Datum: 2026-12-19. Module/bestanden: `trg_cashbook_no_delete` (v10),
  `database/migration_v47_restore_cashbook_trigger.sql`,
  `src/Core/MigrationRunner.php`, `database/docker_init.sql`,
  `BackupController::restore()`.
- Oorzaak: de immutable-kasboektrigger blokkeert elke DELETE, ook de
  DELETE+INSERT van een restore in replace-modus.
- Risico: idem GP-002 — restore faalde zodra er kasboekregels in de
  backup zaten.
- Oplossing/wijziging: migratie v47 staat DELETE alleen toe als de
  sessievariabele `@gp_restore = 1` staat; die zet uitsluitend
  `restore()` na step-up re-auth, binnen de transactie, en reset ze
  altijd (ook bij fouten). Gewone app-code kan kasboekregels nog steeds
  niet wissen. Nieuwe `trigger_contains`-marker in de MigrationRunner
  zodat bestaande DB's v47 correct als pending zien.
- Tests: regressietest `testRestoreSetsCashbookTriggerBypassOnlyInRestore`
  + wegwerp-restore-test 34/34 PASS. Let op: bestaande dev/demo-DB's
  krijgen v47 pas bij de eerstvolgende rebuild/migratie-run.

### GP-004 — Dagelijkse backup ontbrak in runAll (P1, VERIFIED)
- Module/bestanden: `src/Controllers/AutomationController.php`.
- Oorzaak: `runAll` draaide alle automation-taken behalve de backup.
- Oplossing/wijziging: backup toegevoegd aan runAll (in DEMO_MODE eerlijk
  geskipt met reden). Commit `0a5a1a2`, live backup-bestand als bewijs.

### GP-001 — Productie-init bevat demo-seed (P0, VERIFIED 2026-12-19)
- Module/bestanden: `database/docker_init.sql`, `docker-compose.prod.yml`.
- Oorzaak: verse installatie seedt demo-klanten/voertuigen/facturen en de
  demo-admin; er was geen seed-vrij productieschema.
- Risico: demo-data in een echte garageadministratie; verkeerde
  factuurnummering-start; demo-admin aanwezig (login geblokkeerd in
  productie, GP-005, maar het account bestond).
- Fix (`d729af4`): demo-blokken in `docker_init.sql` staan tussen
  `GP_DEMO_SEED_BEGIN/END`-markers; `tools/build_prod_init.py`
  genereert daaruit `database/prod_init.sql` (schema + alleen
  referentiedata/settings-singletons), die `docker-compose.prod.yml`
  mount. Eerste admin via `bin/create-admin.php` (alleen als er nog
  geen user bestaat, min. 12 tekens, nooit demo-wachtwoord,
  `must_change_password=1`, geweigerd in DEMO_MODE). Dev/demo houden
  de fictieve seed via `docker_init.sql`. `ProdInitSeedFreeTest`
  bewaakt seed-vrij + drift tussen beide init-bestanden.
- Bewijs (2026-12-19): wegwerp-prod-stack (eigen project/poort,
  daarna verwijderd) 18/18 PASS — verse installatie met alle
  bedrijfstabellen leeg (users/customers/vehicles/workorders/
  invoices/company_settings/… = 0), `status_definitions`=7,
  `schema_migrations`=42, health `db_ok`/`migrations_pending`=0,
  demo-login geweigerd (401, account bestaat niet), create-admin +
  restricted must-change-login + wachtwoordwijziging + volledige
  login, tweede create-admin geweigerd. Dev/demo/publieke demo
  herbouwd: login 200, seed intact. 494 PHPUnit, PHPStan/PHPCS
  schoon. Zie TEST_RESULTS.md.
- Resterende operatorstappen (geen defect): eerste admin aanmaken,
  bedrijfsinstellingen invullen, backup/monitoring inrichten
  (GP-012/GP-018) — zie first-boot-checklist in `docs/SECURITY.md`.

### GP-013 — Update/rollback niet geoefend (P1, OPEN)
- Module/bestanden: migraties, compose-stacks.
- Bevinding: migraties zijn forward-only; een update van een draaiende
  klantinstallatie (backup → pull → migreren → verifiëren → eventueel
  terugzetten via mysqldump) is nooit end-to-end geoefend.
- Oplossing: update-oefening op wegwerp-stack met oude dump + nieuwe code,
  inclusief rollback via mysqldump-restore (pad is bewezen, zie boven).

### GP-027 — Hardcoded container-namen/poorten in provisioning (P3, OPEN)
- Module/bestanden: `docker-compose*.yml` (`container_name`, vaste poorten).
- Bevinding: meerdere installaties op één host botsen; de restore-test
  moest container-namen en poorten overriden.
- Oplossing: container-namen verwijderen (compose-project volstaat) en
  poorten volledig via env sturen.

## Fase 2 — verdieping database (2026-12-19)

Twee experts analyseerden parallel; nummering: database GP-036…GP-052,
security GP-053…GP-065 (zie SECURITY_AUDIT.md). Geen nieuwe P0; nieuwe
P1's zijn GP-036…GP-041 hieronder en GP-053/GP-054 (security). Bestaand
bevestigd in deze fase: GP-001 (P0), GP-006, GP-013, GP-016, GP-017
(o.a. `peppol_id` wordt bij GDPR-erase niet gewist). BLOCKED blijft
GP-007/GP-008 (externe accounts).

### GP-036 — DatabaseException slikt SQLSTATE in: alle retry-paden dood (P1, VERIFIED)
- Datum: 2026-12-19. Module/bestanden: `src/Core/Database.php` (`execute`),
  `Exceptions/DatabaseException` (leeg).
- Bevinding: `execute()` vangt `PDOException` en gooit een kale
  `DatabaseException` zonder SQLSTATE/`previous`. Alle `catch (PDOException)`
  retries zijn daardoor dood: klantnummer (`CustomerController:92`),
  werkordernummer (`WorkorderService:65`), factuur-422
  (`InvoiceController:412`), leverancier (`SupplierService:100`).
- Risico: nummer-race of trigger-weigering wordt een 500 in plaats van
  retry/422.
- Oplossing: SQLSTATE en `previous` doorgeven in `DatabaseException`.
- Acceptatie: duplicate geeft retry/422, nooit 500; regressietest.
- Fix 2026-12-19 (`fa58682`): `DatabaseException` draagt SQLSTATE,
  driver-code en `previous` (`fromPdoException`, `isDuplicateEntry`
  alleen bij MySQL 1062); alle catch-paden (klant/werkorder/
  leverancier-retry, factuur-422, portaal-409, InvoiceService) vangen
  nu `DatabaseException`. Bewijs: `Gp036053054Test` (duplicate-retry,
  niet-duplicate geen retry, SQLSTATE/previous), 488 PHPUnit groen,
  live dev supplier-create 201 + delete 200.

### GP-037 — NULL type/payment_status omzeilt één-factuur-trigger en credit-cap (P1, VERIFIED)
- Datum: 2026-12-19. Module/bestanden: `invoices` (nullable enums),
  v44-trigger.
- Bevinding: `status <> 'geannuleerd'` is NULL bij NULL-status, dus de
  trigger vuurt niet. Wegwerp-DB-probe: twee facturen met NULL-status op
  dezelfde werkorder geaccepteerd; ook NULL-totalen, `due < issue`,
  werkorder-status NULL, `km_out < km_in` en uren −5 geaccepteerd.
- Risico: dubbele facturatie en onzinnige bedragen/datums in de DB.
- Oplossing: NOT NULL + defaults, `COALESCE` in trigger, CHECK-constraints
  op totalen/datums/km/uren.
- Fix 2026-12-19: migratie v48 (`migration_v48_invoice_null_hardening.sql`,
  ook in docker_init/prod_init + MigrationRunner-marker): backfill van
  NULL-rijen, `type`/`payment_status`/totalen en werkorder-`status`
  NOT NULL met defaults, CHECKs `chk_invoices_due_date`,
  `chk_workorders_km`, `chk_workorders_hours`, v44-triggers met
  `COALESCE`; app-tellingen (credit-cap, bestaande factuur) tellen
  NULL eveneens als actief. Bewijs: `Gp037To041InvoiceTest` (eerst
  rood, daarna groen) + verse wegwerp-MariaDB uit docker_init:
  NULL-status, due<issue, km_out<km_in, uren −5 en tweede actieve
  factuur op dezelfde werkorder allemaal geweigerd.

### GP-038 — Offerte met workorder_id zet werkorder op INVOICED (P1, VERIFIED)
- Datum: 2026-12-19. Module/bestanden: factuurmodule
  (`markWorkorderInvoiced`).
- Bevinding: markering gebeurt ongeacht type, dus een offerte blokkeert de
  echte factuur. Verder: type-wissel factuur↔offerte zonder release,
  `customer_id`-wissel geeft mismatch, release telt alle types én
  soft-deleted, en destroy zonder lock kan in een race een betaalde
  factuur hard deleten.
- Oplossing: alleen `type=factuur` markeert; type/klant vast zodra er een
  werkorder aan hangt; release telt alleen actieve facturen; destroy met
  `FOR UPDATE`.
- Fix 2026-12-19: store markeert alleen bij `type=factuur` en past
  COMPLETED-/uniciteit-guards alleen op facturen toe (offerte mag aan
  een werkorder hangen); `markWorkorderInvoiced` heeft een
  EXISTS-guard op een actieve factuur; update weigert type-/klant-
  wissel bij een werkorder-koppeling (422); release telt alleen
  actieve facturen (geen offertes/soft-deleted); destroy lockt de rij
  (`FOR UPDATE`) en hercontroleert concept-status in de transactie.
  Bewijs: `Gp037To041InvoiceTest` GP-038-tests (eerst rood: offerte
  markeerde INVOICED en release bleef geblokkeerd), volledige suite
  groen.

### GP-039 — Uitgifte via mail/CODA omzeilt issued_at/archive_hash/referentie (P1, VERIFIED)
- Datum: 2026-12-19. Module/bestanden: `sendEmail`/`markAsSent`,
  `CodaService::recalculateInvoicePaymentStatus`,
  `createFromWorkOrder`/contractpad.
- Bevinding: deze paden zetten geen `issued_at`, `archive_hash`,
  `structured_reference` en controleren de credit-cap niet;
  `createFromWorkOrder` en het contractpad zetten geen
  `structured_reference`.
- Risico: "uitgegeven" facturen zonder archiefhash/OGM-referentie.
- Oplossing: één `issueInvoice()`-service waar alle paden doorheen gaan.
- Fix 2026-12-19: `InvoiceService::issueInvoice()` +
  `prepareIssue()` als enige uitgiftepad: credit-cap-controle,
  `issued_at`, `archive_hash` over snapshot incl. lijnen,
  `structured_reference`, `sent_date`; geannuleerd/verwijderd wordt
  geweigerd, al uitgegeven rijen worden idempotent aangevuld.
  Status-update, `sendEmail`, Gmail-pad (`markAsSent` +
  prepare vóór PDF) en CODA-herberekening (concept -> betaald/deels)
  lopen erdoorheen; `createFromWorkOrder` en contract-auto-invoice
  zetten nu ook `structured_reference` bij aanmaak. Bewijs:
  `Gp037To041InvoiceTest` GP-039-tests (eerst rood), volledige suite
  groen.

### GP-040 — Betaalpaden kasboek inconsistent (P1, VERIFIED)
- Datum: 2026-12-19. Module/bestanden: Sepay `autoMarkPaid`, kasboek,
  `InvoiceController`, `CodaService`.
- Bevinding: Sepay markeert betaald zonder kasboekregel; een handmatige
  kasboekregel `factuur_betaling` triggert geen statusupdate; soft-delete
  herberekent de status niet. Grep op `INSERT cashbook`: alleen
  `InvoiceController` en `CodaService`.
- Risico: factuurstatus en kasboek lopen uiteen.
- Oplossing: één boekingsservice, atomair en idempotent, voor alle
  betaalpaden.
- Fix 2026-12-19: `PaymentBookingService` met
  `bookPaidRemaining()` (betaald + kasboek-restbedrag, rij-lock,
  idempotent), `recalculate()` (CODA + handmatige boekingen,
  concept wordt uitgegeven) en `syncForCashbookEntry()`. Handmatig
  betaald zetten, Sepay `autoMarkPaid` (boekt nu ook kasboek),
  CODA-reconcile en kasboek-store/soft-delete (status-sync in
  dezelfde transactie) lopen erdoorheen. Bewijs:
  `Gp037To041InvoiceTest` GP-040-tests (eerst rood: service
  ontbrak), volledige suite groen.

### GP-041 — Inkoop vanuit werkorder: dubbele orders mogelijk (P1, VERIFIED)
- Datum: 2026-12-19. Module/bestanden: inkoopmodule, `order_items`.
- Bevinding: `is_ordered=0` wordt gelezen zonder lock/claim, order+items
  zijn niet atomair, `is_ordered=1` volgt pas daarna;
  `order_items.workorder_line_id` heeft geen unique index.
- Risico: twee gelijktijdige acties bestellen dezelfde lijnen dubbel.
- Oplossing: atomair claimen binnen één transactie (+ unique waar passend).
- Fix 2026-12-19: `OrderService::createFromWorkOrder` draait in één
  transactie met werkorder-rijlock (`FOR UPDATE` op MySQL) en claimt
  regels conditioneel (`is_ordered` 0 -> 1) vóór order-aanmaak;
  alleen geclaimde regels gaan in een order en een mislukte
  aanmaak rolt de claim terug. Een unique index op
  `order_items.workorder_line_id` is bewust niet toegevoegd: na
  annulering van een inkooporder blijven de items bestaan en moeten
  de regels opnieuw besteld kunnen worden. Bewijs:
  `Gp037To041InvoiceTest` GP-041-tests (eerst rood), volledige suite
  groen.

### GP-042 — Geen composite FK klant↔voertuig↔werkorder↔factuur (P2, OPEN)
- Datum: 2026-12-19. Module/bestanden: schema `customers`/`vehicles`/
  `workorders`/`invoices`.
- Bevinding: probe met mismatch (factuurklant ≠ voertuigklant) werd
  geaccepteerd; `vehicles.customer_id` NULL omzeilt bovendien de
  app-check.
- Oplossing: composite FK's of verplichte klant op voertuig + consistentie-
  checks in transactie.

### GP-043 — Ontbrekende FK's (dangling verwijzingen geaccepteerd) (P2, OPEN)
- Datum: 2026-12-19. Module/bestanden: schema.
- Bevinding: geen FK op `invoices.order_id`, `invoices.original_invoice_id`,
  `garage_register.correction_of_id`, `garage_register_audit.register_id`,
  `stock_movements.reference_id`/`supplier_order_id`,
  `workorders.current_revision_id`,
  `workorder_revisions.approved_by_customer_id`,
  `coda_transactions.cashbook_entry_id` (unsigned vs signed),
  `customers.gdpr_erased_by`. Probes met dangling id 999999 geaccepteerd.
- Oplossing: FK's toevoegen (types eerst gelijktrekken) via migratie.

### GP-044 — Voorraad: dubbele kolommen, generieke update zonder movements (P2, OPEN)
- Datum: 2026-12-19. Module/bestanden: `parts`/voorraad.
- Bevinding: `quantity`/`quantity_in_stock`,
  `minimum_quantity`/`minimum_stock` en `unit_cost`/`purchase_price`
  bestaan naast elkaar; generieke update wijzigt ze onafhankelijk zonder
  `stock_movements`-regel; lijn-decimal vs voorraad-int geeft afronding;
  NULL `quantity_in_stock` is een no-op. Seed is consistent (0 divergentie
  gemeten).
- Oplossing: één bron van waarheid per begrip, mutaties alleen via
  movements-service.

### GP-045 — Kenteken globaal uniek (ook inactief) en niet genormaliseerd (P2, OPEN)
- Datum: 2026-12-19. Module/bestanden: `vehicles.uk_license_plate`.
- Bevinding: probe gaf 1062 op een inactief kenteken; normalisatie
  (spaties/streepjes/case) ontbreekt. VIN heeft sinds v42 wél het
  `vin_active`-patroon.
- Oplossing: `plate_active`-patroon zoals VIN + normalisatie bij invoer.

### GP-046 — Order- en werkorderheader-mutaties niet atomair / geen terminal-guard (P2, OPEN)
- Datum: 2026-12-19. Module/bestanden: orders, werkorder-header.
- Bevinding: order create/status/delete en werkorder-header-mutaties zijn
  niet atomair en missen een terminal-status-guard. `receiveItems` doet
  het wél goed (transactie + locks) en is het tegenbewijs/voorbeeld.
- Oplossing: zelfde patroon als `receiveItems` overal toepassen.

### GP-047 — Generieke update/destroy: lost-update, geen optimistic lock (P2, OPEN)
- Datum: 2026-12-19. Module/bestanden: generieke CRUD, klant-delete.
- Bevinding: geen optimistic locking op generieke update/destroy;
  `beforeDestroy` count-then-delete heeft een race; klant-delete-guard mist
  voertuigen/portaal/contracten.
- Oplossing: version-kolom/optimistic lock, guards in transactie met locks,
  klant-guard uitbreiden.

### GP-048 — Factuurnummering: gedeelde id-reeks over types, nummer bij concept ⚖ (P2, OPEN)
- Datum: 2026-12-19. Module/bestanden: `CompanySettings` (prefix+jaar+
  `invoices.id`).
- Bevinding: factuur/offerte/creditnota/contract delen één id-reeks; de
  gaten zijn breder dan GP-006 en het nummer wordt bij concept toegekend,
  niet bij uitgifte.
- Oplossing: sequentie per type/jaar, toegekend bij uitgifte; eerst met
  boekhouder bevestigen ⚖ (samen met GP-006).

### GP-049 — Archief niet zelfstandig: geen snapshot klant/bedrijf (P2, OPEN)
- Datum: 2026-12-19. Module/bestanden: factuur-PDF/legal/UBL,
  `archive_hash`, GDPR-erase.
- Bevinding: PDF/legal/UBL renderen live data; GDPR-erase wijzigt dus de
  weergave van een gearchiveerde factuur. `archive_hash` dekt geen
  `due_date`/klantidentiteit en wordt nooit geverifieerd.
- Oplossing: snapshot van klant/bedrijfsgegevens bij uitgifte, hash over
  alle wettelijke velden + verificatiepad.

### GP-050 — Migraties op lege DB onmogelijk; runner zonder lock/checksum (P2, OPEN)
- Datum: 2026-12-19. Module/bestanden: migraties, `MigrationRunner`,
  `database/docker_init.sql`.
- Bevinding: migratieketen op lege DB faalt bij v4 (FK naar `users`); de
  enige verse route is een init-bestand (`docker_init` met demo-seed
  voor dev/demo, sinds GP-001 `prod_init` seed-vrij voor productie).
  v35…v47
  herhaald op init: 13/13 idempotent OK, oudere migraties niet.
  `MigrationRunner` heeft geen advisory lock, verifieert checksums nooit
  en gebruikt één bootstrap-markerfeit per migratie.
- Oplossing: seed-vrij init-pad bestaat nu (GP-001 VERIFIED);
  resterend: advisory lock,
  checksum-verificatie, idempotentie-eis voor nieuwe migraties.

### GP-051 — Nullability/CHECK/collatie-mix, redundante indexen (P3, OPEN)
- Datum: 2026-12-19. Module/bestanden: schema breed.
- Bevinding: 44 tabellen `unicode_ci` vs 23 `general_ci` (incidenten in
  v38/v43), redundante indexen, signed/unsigned-mix (zie ook GP-043).
- Oplossing: collatie standaardiseren in een migratie, indexen opschonen.

### GP-052 — Immutabiliteit register/facturen alleen op app-niveau (P2, OPEN)
- Datum: 2026-12-19. Module/bestanden: `garage_register`, facturen,
  kasboek (heeft wél triggers).
- Bevinding: register/factuur-immutabiliteit is alleen applicatielogica;
  `garage_register` heeft geen FK naar voertuig/factuur; audit-`old_values`
  worden vóór de lock gelezen.
- Oplossing: triggers/FK's zoals kasboek, audit-read binnen de lock.

### VERIFIED in fase 2 (bewijs)
- Verse init op wegwerp-MariaDB 10.11 via `docker_init`: 67 tabellen,
  6 views, 53 FK's, 19 CHECK's, 28 unique indexen, 42 migraties applied,
  4 triggers.
- Migraties v35…v47 herhaald op init: 13/13 idempotent.
- FK-keten van de kern (klant/voertuig/werkorder/factuur) correct; geld
  overal `decimal`, 0 float-kolommen; generated lijn-totalen en
  `vin_active` werken.
- Race-bescherming correct bevonden: factuur-uit-werkorder (transactie +
  `FOR UPDATE` + v44-trigger), lijnen lock+cap in transactie, creditnota
  lock+cap, voorraad atomair guard, order-ontvangst transactie+locks,
  register advisory lock+unique, werkorder-status optimistic lock +
  historie in transactie, contract-claim, GDPR-erase in transactie.

### Tests fase 2 (echt gedraaid)
- `git status` schoon, head `353793e` bij aanvang.
- Wegwerp-container met alleen `docker_init`; tellingen via
  `information_schema` (zie VERIFIED hierboven).
- Probes: NULL-status/type/totalen, mismatch klant/voertuig, dangling
  id 999999, kenteken-duplicaat (1062), `km_out < km_in`, uren −5.
- Migraties op lege DB: faalt v4; v35…v47 herhaald: 13/13 idempotent.
- Greps: `payment_status`, kasboek-inserts, `catch (PDOException)`,
  `archive_hash`.
- Container verwijderd, werkboom daarna schoon. Geen code gewijzigd.
- Bewust niet gedaan (BLOCKED/eerlijk): live race-tests tegen de
  app-stack; upgrade met oude klant-dump (GP-013); Peppol/Car-Pass
  productie (GP-007/GP-008, externe accounts).
