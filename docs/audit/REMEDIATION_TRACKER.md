# Remediation tracker — master audit 2026-12-19

Alle bevindingen met uniek nummer. Detail per bevinding staat in het
themadocument; VERIFIED = aangetoond met test of live bewijs.
⚖ = externe juridische verificatie (boekhouder/jurist) vereist.

| ID | Datum | Bevinding | Module/bestanden | Prio | Status | Wijziging / bewijs |
|---|---|---|---|---|---|---|
| GP-001 | 2026-12-19 | Productie-init bevat demo-seed, geen seed-vrij schema | `database/docker_init.sql`, prod-compose | P0 | OPEN | Blokkerend vóór pilot; zie DATABASE_AUDIT |
| GP-002 | 2026-12-19 | JSON-restore faalde op GENERATED-kolommen | `BackupController::tableColumns()` | P0 | VERIFIED | `3528266`, regressietest + restore-test 34/34 |
| GP-003 | 2026-12-19 | Kasboek-trigger blokkeerde restore-replace | migratie v47, MigrationRunner, restore() | P0 | VERIFIED | `3528266`, regressietest + restore-test 34/34 |
| GP-004 | 2026-12-19 | Dagelijkse backup ontbrak in runAll | AutomationController | P1 | VERIFIED | `0a5a1a2`, live backup-bestand |
| GP-005 | 2026-12-19 | Demo-login mogelijk in productie | auth, `docker-compose.prod.yml` | P0 | VERIFIED | `6f8a5cc`, live prod-stack |
| GP-006 | 2026-12-19 | Factuurnummering: gaten bij verwijderd concept ⚖ | factuurmodule | P1 | OPEN | Nummer bij definitief maken of alleen annuleren |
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

## Telling

- VERIFIED: 12 (GP-002…GP-005, GP-019…GP-024, GP-034)
- BLOCKED: 2 (GP-007, GP-008 — externe accounts)
- OPEN P0/P1: GP-001, GP-006, GP-009…GP-013, GP-018
- OPEN P2/P3: de rest

Eindoordeel en pilot-voorwaarden: [COMMERCIAL_READINESS.md](COMMERCIAL_READINESS.md).
