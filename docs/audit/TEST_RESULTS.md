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
