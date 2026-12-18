# GaragePro — Dag+1 Carry-over (2026-03-01)

> **Context:** Alle taken zijn voor de WordPress plugin `garage-system` v1.3.4
> Plugin: `/var/www/wordpress/wp-content/plugins/garage-system/`

Doel: open risico’s gecontroleerd afbouwen na sprintdag, zonder nieuwe scope toe te voegen.

## Scope (bevroren)

- Alleen carry-over uit P1/P2 van 2026-02-28
- Geen nieuwe features tenzij blocker-oplossing
- Focus op stabiliteit, regressiepreventie en releasebesluit

## Pre-kickoff invullen (verplicht)

- C1 owner(s): __________
- C2 owner: __________
- C3 owner: __________
- Besluitnemer 16:00 review: __________
- EOD rapporteur: __________

## Prioritaire carry-over

### C1 — Open P1 defects
- Owner: BE-Owner + FE-Owner
- Input: EOD defectlijst 2026-02-28
- Output: Voor elk defect een status (`Fixed`, `Deferred`, `Blocked`) + eigenaar + ETA
- Done-criteria:
  - Geen defect zonder eigenaar
  - Geen defect zonder reproduceerbare teststap

### C2 — E2E confidence run
- Owner: QA-Owner
- Flows:
  - A: Werkorder -> Bestelling -> Levering
  - B: Werkorder -> Factuur -> Betaling
  - C: Portaal auth/reset/signature
- Done-criteria:
  - 2 consistente runs
  - Geen nieuwe P1 regressie

### C3 — Ops release readiness
- Owner: OPS-Owner
- Taken:
  - Smoke guard dry-run documenteren
  - Restore guard checklist afvinken
  - Request-ID traces voor kernflows valideren
- Done-criteria:
  - Releasechecklist compleet
  - Escalatiepad bevestigd

## Tijdsindeling

| Tijd | Focus | Owner | Verwachte output |
|---|---|---|---|
| 09:00-09:20 | Carry-over triage | Lead + allen | Definitieve C1/C2/C3 volgorde |
| 09:20-11:00 | C1 fixronde | BE + FE | P1 defectstatus geactualiseerd |
| 11:00-12:00 | C2 run #1 | QA | Eerste PASS/FAIL rapport |
| 13:00-14:00 | C1/C2 correcties | BE + FE + QA | Herstel op failcases |
| 14:00-15:00 | C2 run #2 | QA | Confidence verdict |
| 15:00-16:00 | C3 readiness checks | OPS | Ops bewijsset compleet |
| 16:00-16:45 | Besluitreview | Lead + owners | GREEN/AMBER/RED voorstel |
| 16:45-17:00 | Communicatie | Lead | Dagrapport + vervolgstap |

## Beslissing dag+1

- GREEN: alle P1 defects gesloten of geaccepteerd met mitigatie + flows stabiel
- AMBER: beperkte restpunten met gepland herstel binnen 1 dag
- RED: kernflow instabiel of onbeheerd operationeel risico

## Minimaal dagrapport

- Open P1 defects: aantal + lijst
- E2E A/B/C: PASS/FAIL trend
- Ops checklist: % voltooid
- Besluit: GREEN / AMBER / RED
- Acties voor volgende dag (max 5)
