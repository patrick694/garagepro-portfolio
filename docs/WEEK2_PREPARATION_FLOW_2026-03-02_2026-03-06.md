# GaragePro — Week 2 Preparation Flow (P1→P2)

> **Context:** Alle taken zijn voor de WordPress plugin `garage-system` v1.3.4
> Plugin: `/var/www/wordpress/wp-content/plugins/garage-system/`

Periode: 2026-03-02 t/m 2026-03-06
Doel: na P1-stabilisatie gecontroleerd doorstoten naar P2 zonder regressies op kernflows.

## Weekdoelen

- Kernflows uit Week 1 blijven stabiel (geen herintroductie van P1-defects).
- Settings- en integratieconformance volledig afgerond in admin + portal context.
- Runtime/deploy-pad eenduidig gemaakt (bron vs gebundelde frontend).
- Release-beslissing op vrijdag met meetbare criteria i.p.v. gevoel.

## Scope Week 2

- Stabiliteit: modules 4/8/14/21 (blijft verplicht)
- Conformance: Instellingen (Bedrijf, Facturatie, Integraties, E-mail, Gebruikers)
- Integraties: Sepay, CarPass, Peppol, DIV, CODA
- Ops: deploy-pad, smoke/restore, request-id traceability

## Dagritme (vast)

- 09:00 Kickoff: scope + owners + blocker triage
- 12:30 Mid-check: gatescore en regressiestatus
- 16:30 Pre-EOD review: defect burn-down + risico-inschatting
- 17:00 EOD besluit: GREEN / AMBER / RED

## Taskboard Week 2

| ID | Workstream | Task | Type | Prio | Owner | Dag | Verwacht resultaat |
|---|---|---|---|---|---|---|---|
| W2-01 | Runtime | Frontend runtimepad expliciet valideren en documenteren | Ops | P1 | FE + OPS | D1 | Eén waarheid voor actieve frontend-entrypoint |
| W2-02 | Instellingen | Conformance pass op alle 5 settingsblokken | Build | P1 | FE | D1-D2 | Uniforme validatie, foutmelding, save-state |
| W2-03 | Integraties | Statusafhankelijke acties valideren (Verbinden/Instellingen/Test) | Test | P1 | FE + QA | D2 | Correct gedrag voor Sepay/CarPass/Peppol/DIV |
| W2-04 | Backend API | Integratieroutes en payload-contracten opschonen | Build | P1 | BE | D2 | Geen dubbele routes, consistente responsecodes |
| W2-05 | E2E | E2E run A/B/C + integratie settings run #1 | Test | P1 | QA | D3 | Eerste volledige PASS/FAIL matrix |
| W2-06 | Defect burn | Gerichte fixronde op run #1 findings | Build | P1 | BE + FE | D3-D4 | P1 defects richting 0 |
| W2-07 | E2E | E2E run A/B/C + integratie settings run #2 | Test | P1 | QA | D4 | 2e run voor trendbevestiging |
| W2-08 | Ops safety | Smoke/restore drill + request-id bewijsset | Ops | P1 | OPS | D4 | Operationeel bewijs compleet |
| W2-09 | Hardening | Portal edge-cases (expired token/reset mismatch) | Test | P2 | FE + QA | D5 | Geen blocker-impact op kernflows |
| W2-10 | Release gate | Week 2 GO/NO-GO + dag+1 voorbereidingslijst | Runbook | P1 | Lead + OPS | D5 | Beslisrapport + prioriteiten voor volgende week |

## Hard gates Week 2

1. E2E A/B/C elk minimaal 2 opeenvolgende PASS-runs.
2. Integratie-settings flow PASS voor Sepay/CarPass/Peppol/DIV/CODA.
3. Open P1 defects = 0 aan einde D5.
4. Runtime/deploypad ondubbelzinnig vastgelegd en geverifieerd.

## Capaciteitsvoorstel

- Backend: 40% defect burn + 40% contract hardening + 20% support QA
- Frontend: 50% settings/integratie conformance + 30% UX consistency + 20% portal edge-cases
- QA: 70% E2E matrix + 30% regressieherhaling
- Ops: 50% smoke/restore + 50% release evidence

## Risico’s + mitigatie

- Risico: frontend mismatch (oude bundel actief)
  - Mitigatie: runtime-check verplicht in dagstart + D1 gate op entrypoint.
- Risico: regressie op kernflows door P2-werk
  - Mitigatie: feature-freeze op niet-prio werk tot W2-07 pass.
- Risico: onduidelijke ownership
  - Mitigatie: owner/back-up verplicht invullen vóór kickoff.

## EOD template (Week 2)

- W2 taken afgerond vandaag: [IDs]
- E2E status A/B/C: PASS/FAIL
- Integraties status: PASS/FAIL per connector
- Open P1 defects: aantal
- Besluit: GREEN / AMBER / RED

## Start maandag (D1)

Start parallel met W2-01, W2-02 en W2-04.  
Geen scope-uitbreiding toestaan vóór eerste E2E matrix (W2-05).