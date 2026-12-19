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

### GP-001 — Productie-init bevat nog demo-seed (P0, OPEN)
- Module/bestanden: `database/docker_init.sql`, `docker-compose.prod.yml`.
- Oorzaak: verse installatie seedt demo-klanten/voertuigen/facturen en de
  demo-admin; er is geen seed-vrij productieschema.
- Risico: demo-data in een echte garageadministratie; verkeerde
  factuurnummering-start; demo-admin aanwezig (login geblokkeerd in
  productie, GP-005, maar het account bestaat).
- Oplossing: seed-vrij init-pad (schema + alleen noodzakelijke
  referentiedata + eerste admin via must-change), of een geverifieerde
  operator-checklist die seed-data verwijdert vóór ingebruikname.
  Blokkerend vóór pilot met echte data.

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
