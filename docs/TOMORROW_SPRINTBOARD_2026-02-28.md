# GaragePro — Sprintboard Morgen (2026-02-28)

> **Context:** Alle taken zijn voor de WordPress plugin `garage-system` v1.3.4
> Plugin: `/var/www/wordpress/wp-content/plugins/garage-system/`

Doel: P1 hardening uitvoeren zonder scope-creep, met duidelijke ownership en dag-einde besluit.

## How to run the day

- Start 09:00 met scope lock: alleen modules 4/8/14/21 + settings conformance.
- Bevestig per workstream exact 1 eigenaar en 1 back-up.
- Werk in 90-minuten blokken met update op :00 en :30.
- Log elk defect direct met severity, eigenaar en volgende stap.
- Draai E2E flow A/B/C minimaal 2 keer (run #1 en run #2).
- Accepteer geen silent failures: elke fout krijgt zichtbare status en actie.
- Freeze nieuwe features na 10:00; alleen blocker-fixes toegestaan.
- Beslis 16:15 op basis van gates: GREEN, AMBER of RED.

## Mini-runbook (5 regels)

1. Open Instellingen > Integraties en check **Runtime check**.
2. Verwacht: **Modulaire frontend (frontend/js/app.js)**.
3. Zie je **Gebundelde frontend assets**? Stop en corrigeer entrypoint/build.
4. Check labels: inactief = **Verbinden**, actief = **Instellingen** + **Test**.
5. Exit: modals openen + opslaan zonder JS/API fouten.

## Kickoff script (±60 sec)

"Vandaag draaien we een scope-locked hardeningdag op modules 4/8/14/21 en settings conformance. Vanaf 10:00 doen we geen nieuwe features meer: alleen blocker-fixes. Iedere workstream heeft nu één owner en één back-up; defects loggen we direct met severity, eigenaar en volgende stap. QA draait flow A/B/C twee keer en rapporteert trend na elke run. Om 16:15 beslissen we objectief op de gates: GREEN, AMBER of RED. Doel is stabiele kernflows en maximaal beheersbare open P1's tegen EOD."

## Teamrollen

- Lead: Patrick
- Backend: BE-Owner
- Frontend: FE-Owner
- QA/Integratie: QA-Owner
- Ops/Release: OPS-Owner

## Pre-kickoff invullen (verplicht)

- Backend owner naam: __________
- Frontend owner naam: __________
- QA owner naam: __________
- Ops owner naam: __________
- Back-up per workstream bevestigd: JA / NEE
- EOD rapporteur toegewezen: JA / NEE

## Dagplanning (uurblokken)

| Tijd | Owner | Focus | Output |
|---|---|---|---|
| 09:00-09:20 | Lead + allen | Kickoff + scope lock | Bevestigde scope: modules 4/8/14/21 + settings conformance |
| 09:20-10:00 | Lead + BE + FE | Contract matrix quick pass | Endpoint/payload/error/RBAC matrix geüpdatet |
| 10:00-11:30 | BE | Status transition en guard-validatie | Overzicht geldige/ongeldige transities + open defects |
| 10:00-11:30 | FE | Settings UX conformance pass 1 | Uniforme validatie + foutweergave in settings tabs |
| 11:30-12:30 | QA | E2E flow run #1 | Resultaatset flow A/B/C met FAIL-captures |
| 13:00-14:30 | BE + FE | Fixronde op FAILS #1 | 1e defectbatch opgelost en gepusht |
| 14:30-15:30 | QA | E2E flow run #2 | PASS/FAIL trend, regressierisico geactualiseerd |
| 15:30-16:15 | OPS | Observability + request-id check | Logging/trace bewijs op kernflows |
| 16:15-16:45 | Lead + allen | Go/No-Go precheck | GREEN/AMBER/RED voorstel + blockers |
| 16:45-17:00 | Lead | EOD besluit | Dagrapport + morgenplan |

## Workstream board

### WS1 — Contract & RBAC
- Owner: BE-Owner
- Taken:
  - Transition matrix 4/8/14/21 actualiseren
  - 409/401/403 contract consistency controleren
  - RBAC checks receptie/boekhouding/admin vastleggen
- Done-criteria:
  - Geen ongedefinieerde statusovergangen
  - Foutcodes consistent per endpointfamilie

### WS2 — Frontend conformance
- Owner: FE-Owner
- Taken:
  - Settings tabs uniformiseren (validatie, knopstates, foutmeldingen)
  - Integratieforms (Peppol/CarPass/Sepay/DIV/CODA) conformance check
  - “Saving…”/success/error UX consistent maken
- Done-criteria:
  - Zelfde UX-patroon in alle settings-blokken
  - Geen silent failures

### WS3 — E2E regressie
- Owner: QA-Owner
- Taken:
  - Flow A: Werkorder -> Bestelling -> Levering
  - Flow B: Werkorder -> Factuur -> Betaling
  - Flow C: Portaal auth/reset/signature
- Done-criteria:
  - 2 opeenvolgende runs zonder P1 fail

### WS4 — Ops safety
- Owner: OPS-Owner
- Taken:
  - `tools/smoke-env-guard.sh` read-only run test/prod
  - `tools/prod-restore.sh` guard-checks spot-test
  - Request-ID trace sample verzamelen
- Done-criteria:
  - Safety gates bewezen actief
  - Herstelpad bevestigd

## Prioriteit backlog voor morgen

### P1 (must)
1. Settings conformance afgerond voor alle 5 instellingenblokken
2. E2E regressieflows A/B/C minimaal 2x gedraaid
3. Open P1 defects < 3 tegen 17:00

### P2 (should)
1. Frontend helper-unificatie voor save/error patronen
2. Extra portal edge-cases (expired token/reset mismatch)

## Einde-dag rapporttemplate

- Build/Deploy: PASS/FAIL
- Flows A/B/C: PASS/FAIL
- P1 defects open: aantal
- Besluit: GREEN / AMBER / RED
- Blokkers voor dag+1:
  -
  -

## Beslissingsregel

- GREEN: alle P1 gates pass + geen blocker
- AMBER: max 2 P1 defects met workaround
- RED: kernflow fail of security/RBAC regressie

## Vooruitblik (volgende week)

- Week 2 flow: `docs/WEEK2_PREPARATION_FLOW_2026-03-02_2026-03-06.md`
- Week 2 diagram: `docs/phase2-diagrams/week2-preparation-flow-2026-03-02_2026-03-06.mmd`
- Week 3 skeleton: `docs/WEEK3_SKELETON_2026-03-09_2026-03-13.md`
- Week 3 diagram: `docs/phase2-diagrams/week3-skeleton-2026-03-09_2026-03-13.mmd`
- UX benchmark + diagnose: `docs/UX_BENCHMARK_10_APPS_DIAGNOSE_2026-02-27.md`
- Gebruik dit als voorbereiding direct na EOD-besluit van morgen.
