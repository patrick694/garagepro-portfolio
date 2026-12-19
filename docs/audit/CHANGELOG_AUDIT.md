# Audit-changelog — master audit 2026-12-19

Wijzigingen die tijdens deze audit zijn doorgevoerd, nieuwste eerst.
Reguliere releases staan in [../CHANGELOG.md](../CHANGELOG.md).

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
