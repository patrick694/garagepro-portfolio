# GaragePro — Week 1 Execution Board (P1)

Periode: Week 1 (5 werkdagen)  
Focus: Stabiliseren van de kernketens en integratiekwaliteit voor modules 4, 8, 14, 21.

## Doel van Week 1

- Productie-zekere kernflow met voorspelbare statusovergangen.
- Uniforme frontend foutafhandeling op kritieke API-calls.
- Meetbare observability op request-id en foutpercentages.
- Dagelijkse GO/NO-GO beslisbaarheid op basis van vaste criteria.

## Scope (P1)

- Module 4: Werkorders
- Module 8: Facturatie
- Module 14: Bestellingen
- Module 21: Klantenportaal
- Cross-cutting: RBAC, error mapping, logging/monitoring

## Operating model (dagelijks ritme)

- 09:00 Standup: risico’s, blockers, targets per dag
- 12:30 Mid-check: status criteria en testdekking
- 17:00 Exit gate: PASS/FAIL per workstream

## Taskboard Week 1

| ID | Workstream | Task | Type | Prio | Owner | Dag | Verwacht resultaat |
|---|---|---|---|---|---|---|---|
| W1-01 | Contract | Contract matrix FE↔BE opstellen voor 4/8/14/21 | Analyse | P1 | Backend + Frontend | D1 | 1 bronbestand met endpoint/payload/errorcodes |
| W1-02 | Contract | Kritieke status transitions expliciet valideren | Test | P1 | Backend | D1 | Geldige/ongeldige overgangsmatrix bevestigd |
| W1-03 | Frontend | Uniforme API error-handler toepassen op kritieke acties | Build | P1 | Frontend | D1-D2 | Eenduidige foutmelding + recovery-actie |
| W1-04 | Frontend | Role-aware menu/actions hardenen (RBAC guards) | Build | P1 | Frontend | D2 | Geen verboden actie zichtbaar/uitvoerbaar |
| W1-05 | Workflow | E2E flow: werkorder -> bestelling -> levering | Test | P1 | QA + Backend | D2-D3 | Volledige keten PASS incl. statuses |
| W1-06 | Workflow | E2E flow: werkorder -> factuur -> betaling | Test | P1 | QA + Backend | D3 | Volledige keten PASS incl. payment events |
| W1-07 | Portal | E2E flow: login/reset/signature/visibility | Test | P1 | QA + Frontend | D3-D4 | Portaal kernscenario’s PASS |
| W1-08 | Observability | Request-id tracing + error ratio dashboard | Ops | P1 | Backend + Ops | D4 | Basis monitoring live voor kernflows |
| W1-09 | Security | Webhook signature + idempotency regressie | Test | P1 | Backend | D4 | Negatieve tests PASS, duplicates safe |
| W1-10 | Release gate | GO/NO-GO dry run + rollback drill | Runbook | P1 | Lead + Ops | D5 | Beslisrapport + rollback tijd gemeten |

## Acceptance criteria per module

### Module 4 — Werkorders
- Alle kritieke statusovergangen geven correcte respons (200/409).
- Geen directe statuswrites buiten service laag.
- History en available-statuses zijn consistent met workflowregels.

### Module 8 — Facturatie
- Aanmaak vanuit werkorder werkt zonder datalek in totals.
- Send/PDF paden geven voorspelbare fouten en duidelijke frontend feedback.
- Payment update veroorzaakt juiste workflow-effect op werkorder.

### Module 14 — Bestellingen
- From-workorder ordercreatie idempotent en traceerbaar.
- Ontvangstflow update voorraad en vervolgstap werkorder correct.
- Statuswijzigingen hebben geldige transition-afdwinging.

### Module 21 — Klantenportaal
- Login/forgot/reset betrouwbaar en veilig (token edge-cases afgevangen).
- Signature/visibility flow werkt end-to-end incl. audit trail.
- 401/403/422 fouten tonen bruikbare portal feedback.

## Exit gate Week 1 (hard)

Week 1 is geslaagd als:
1. W1-01 t/m W1-10 afgerond zijn zonder open P1 defect.
2. Alle 3 E2E kernflows minimaal 2 opeenvolgende runs PASS tonen.
3. RBAC checks voor receptie/boekhouding/admin op kritieke acties PASS zijn.
4. GO/NO-GO dry run een rollback binnen targettijd aantoont.

## Rapportering template (dagafsluiting)

- Dag: D1..D5
- Voltooid: [task IDs]
- Open risico: [kort]
- Blokkers: [kort]
- Besluit: GREEN / AMBER / RED

## Directe next step

Start op D1 met W1-01, W1-02 en W1-03 parallel; geen nieuwe features toelaten tot P1-hardening afgerond is.
