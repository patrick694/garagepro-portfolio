# GaragePro — Master Audit: overzicht

Datum: 2026-12-19 · Scope: volledige codebase (backend, frontend, database,
Belgische wetgeving, security, UX, tests, commerciële gereedheid) ·
Basis-commit bij aanvang eindfase: `33cfbbe` (main), CI 8/8 groen
(run 50433329597), 476 PHPUnit + 69 Playwright.

Dit is de permanente auditmap. Bestaande documentatie blijft leidend voor
haar onderwerp en wordt hier niet gedupliceerd:

- [../SECURITY.md](../SECURITY.md) — securitymaatregelen en operator-taken
- [../BELGISCHE_WETGEVING.md](../BELGISCHE_WETGEVING.md) — Belgische regels
- [../SIMULATIE.md](../SIMULATIE.md) — end-to-end simulatie
- [../VIN_CHASSIS.md](../VIN_CHASSIS.md) — VIN/chassisnummer
- [../../README.md](../../README.md) — installatie, demo, features

## Documenten in deze map

| Document | Inhoud |
|---|---|
| [SECURITY_AUDIT.md](SECURITY_AUDIT.md) | Auth, RBAC, DEMO_MODE, backup/restore-security |
| [DATABASE_AUDIT.md](DATABASE_AUDIT.md) | Schema, migraties, integriteit, backup-restore-bewijs |
| [BELGIAN_COMPLIANCE_AUDIT.md](BELGIAN_COMPLIANCE_AUDIT.md) | Facturatie, Peppol, Car-Pass, register, GDPR |
| [UI_UX_AUDIT.md](UI_UX_AUDIT.md) | Frontend, mobiel, i18n, toegankelijkheid |
| [TEST_RESULTS.md](TEST_RESULTS.md) | Testbewijs incl. wegwerp-restore-test |
| [COMMERCIAL_READINESS.md](COMMERCIAL_READINESS.md) | Eindoordeel en voorwaarden |
| [REMEDIATION_TRACKER.md](REMEDIATION_TRACKER.md) | Alle bevindingen GP-001…GP-101 met status |
| [CHANGELOG_AUDIT.md](CHANGELOG_AUDIT.md) | Wat er tijdens deze audit is gewijzigd |

## Werkwijze en statussen

Elke bevinding heeft een uniek nummer (GP-001…), datum, module/bestanden,
oorzaak, risico, prioriteit (P0 = blokkerend, P1 = vóór pilot, P2 = belangrijk,
P3 = verbetering), oplossing, wijziging en tests. Status is één van
OPEN / IN_PROGRESS / FIXED / VERIFIED / BLOCKED. **VERIFIED betekent:
aangetoond met een test of live bewijs**, niet alleen "code aangepast".

Wettelijke interpretaties zijn geen juridisch advies. Punten met ⚖ vragen
externe verificatie door boekhouder/jurist vóór commercieel gebruik
(factuurnummering, verplichte vermeldingen, registerboek, Car-Pass,
Peppol-productie).

## Samenvatting

Sterk en geverifieerd: auth met 2FA, RBAC met veld-filters, race/lock-
bescherming, CODA-reconciliatie, onveranderbaar register en facturen,
CSP, DEMO_MODE deny-by-default, VIN-validatie, i18n-pariteit (710 sleutels
× NL/FR/EN), end-to-end simulatie, en sinds deze eindfase een **bewezen
backup-restore** op een wegwerp-stack (JSON én mysqldump, 34/34 checks,
zie [TEST_RESULTS.md](TEST_RESULTS.md)). Die test vond en herstelde twee
echte P0-defecten waardoor JSON-restore voordien altijd faalde
(GP-002, GP-003).

Open P0: geen meer — de productie-init is seed-vrij (GP-001
VERIFIED 2026-12-19, `d729af4`, wegwerp-prod-test 18/18).
Open P1 (zie tracker): factuurnummering kan gaten krijgen bij
verwijderd concept (GP-006 ⚖),
Peppol- en Car-Pass-productie zijn onbewezen zonder echte accounts
(GP-007, GP-008), mail kan alleen via Gmail (GP-009), er is geen
klanten/voertuigen-import (GP-010), geen DPA/privacy/voorwaarden
(GP-011 ⚖), geen monitoring/alerting (GP-012), update/rollback is niet
geoefend (GP-013) en backup-encryptie/offsite is een operator-taak die
nog moet worden ingericht (GP-018).

## Eindoordeel

**KLAAR VOOR GECONTROLEERDE PILOT — uitsluitend onder de expliciete
voorwaarden in [COMMERCIAL_READINESS.md](COMMERCIAL_READINESS.md).
NIET klaar voor commerciële lancering.**

De restore-test slaagde, waardoor een begeleide pilot met één garage
verantwoord is zodra de voorwaardenlijst is afgevinkt en geverifieerd.
Zonder die voorwaarden — of voor onbegeleide verkoop aan meerdere
klanten — is het oordeel NIET PRODUCTIEKLAAR.

## Vervolgprompt B (fase 4 + 7, 2026-12-19)

België en backup/restore zijn verdiept; tracker loopt nu tot GP-079,
eindoordeel ongewijzigd. Peppol-generatie is niet productiegeschikt
(GP-066/GP-067), transactie en productie zijn BLOCKED (GP-007, met
GP-070/GP-071); Car-Pass is BLOCKED (GP-008) en de auto-flow meldt
alleen de km-stand (GP-068/GP-069). Backup-restore is opnieuw
geoefend (34/34 PASS, wegwerp): functie beschikbaar en restore
geverifieerd in smalle scope, maar DR bij serververlies met secrets
(GP-076), versleuteld offsite (GP-018) en restore-volledigheid
(GP-077…GP-079) blijven open pilot-voorwaarden. Detail:
[BELGIAN_COMPLIANCE_AUDIT.md](BELGIAN_COMPLIANCE_AUDIT.md),
[TEST_RESULTS.md](TEST_RESULTS.md),
[COMMERCIAL_READINESS.md](COMMERCIAL_READINESS.md).

## Vervolgprompt C (fase 5 + 6, 2026-12-19)

UX-scenario en testdekking verdiept; tracker loopt nu tot GP-100,
eindoordeel ongewijzigd. Bekende-klant-route = 22 handelingen,
nieuwe klant ±46 praktisch; pilot-relevante UX-blokkers
GP-080…GP-083 (correctie onmogelijk, intake-doodlopende weg, geen
dossier-afsluiting, factureren vanuit elke status). Tests exact:
494 PHPUnit lokaal groen, CI 8/8 op HEAD; dekkingsgaten
GP-093…GP-100 (geen MariaDB-API-integratie in CI, externe
timeout-paden en rollback-gedrag ongetest, restore-test niet in
CI). Detail: [UI_UX_AUDIT.md](UI_UX_AUDIT.md),
[TEST_RESULTS.md](TEST_RESULTS.md).
