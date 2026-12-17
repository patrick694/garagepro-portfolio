# GaragePro — Evaluatie 21 Modules (Backend + Frontend)

Datum: 2026-02-27  
Rol: Senior projectlead review (codebase-driven)

## Scope & methode

Deze evaluatie is gebaseerd op:
- frontend modules in `frontend/index.html` (20 admin modules)
- klantenportaal in `frontend/portaal/index.html` (module 21)
- backend route-dekking in `routes/*.php`
- recente workflow hardening/resultaten in `COPILOT_MEMO.md`

Scoring per module (1-5):
- **Backend contract** (routes + serviceflow)
- **Frontend integratie** (UI + API-koppeling)
- **Operational readiness** (foutenpad, security, onderhoudbaarheid)

## Executive samenvatting

- **Totale set**: 21 modules beoordeeld (20 admin + 1 klantenportaal)
- **Sterk**: workflow-kern (`werkorders`, `bestellingen`, `facturatie`, `betalingen`) staat functioneel sterk na service/event hardening.
- **Middel**: beheer- en ondersteunende modules zijn aanwezig maar missen op sommige punten UX-hardening/observability.
- **Aandacht**: frontend is één grote standalone file; dit verhoogt change-risk en regressiekans.

## Evaluatiematrix (21 modules)

| # | Module | Backend dekking | Frontend dekking | Score (/5) | Risico | Advies (kort) |
|---|---|---|---|---:|---|---|
| 1 | Dashboard | `reports`, aggregates aanwezig | KPI + chart aanwezig | 4.0 | Middel | KPI error states uniformeren |
| 2 | Klanten | `customers` CRUD + GDPR endpoints | Volledige module + search | 4.0 | Laag | Valideer GDPR flow e2e |
| 3 | Voertuigen | `vehicles` CRUD | Module aanwezig | 4.0 | Laag | VIN/nummerplaat validatie aanscherpen |
| 4 | Werkorders | `workorders`, status, history, lines, costs | Sterk uitgewerkt | 4.5 | Middel | Extra integratietests op transitions |
| 5 | Planning | `planning` CRUD | Module aanwezig | 3.8 | Middel | Conflictdetectie en UX-feedback verbeteren |
| 6 | Tijdregistratie | `time-entries` CRUD | Module aanwezig | 3.8 | Middel | Start/stop race-conditions testen |
| 7 | Werkbrug | gekoppeld aan werkorder/tijd statusflow | Module aanwezig | 3.7 | Middel | Live status refresh robuuster maken |
| 8 | Facturatie | `invoices`, `invoice-lines`, send/pdf | Module aanwezig | 4.3 | Middel | Email fallback/queue expliciet maken |
| 9 | Kasboek | `cashbook` CRUD | Module aanwezig | 3.8 | Middel | Reconciliatie-link met CODA expliciteren |
| 10 | Statistieken | `reports/dashboard` + monthly | Module aanwezig | 3.7 | Middel | KPI-definities centraliseren |
| 11 | Garageregister | CRUD + lock + audit | Module aanwezig | 4.1 | Laag | Audit-view UX verfijnen |
| 12 | Voorraad | `stock` CRUD | Module aanwezig | 3.9 | Middel | Stock mutaties met order-ontvangst valideren |
| 13 | Leveranciers | `suppliers` CRUD + contacts/credentials | Module aanwezig | 3.9 | Middel | Credential handling/security review |
| 14 | Bestellingen | `orders` CRUD/status/items/receive/from-workorder | Module aanwezig | 4.4 | Middel | Status SLA en retry-pad documenteren |
| 15 | Personeel | `employees` CRUD | Module aanwezig | 3.7 | Middel | Rollen/rechten per actie extra toetsen |
| 16 | Vervangwagens | `replacement-vehicles` CRUD | Module aanwezig | 3.6 | Middel | Koppeling planning/workorder versterken |
| 17 | Contracten | `contracts` CRUD/search | Module aanwezig | 3.7 | Middel | Expiry workflow automatiseren |
| 18 | Car Hotel | `car-hotel` CRUD | Module aanwezig | 3.5 | Middel | Procesregels (check-in/out) expliciet maken |
| 19 | Vlootbeheer | `fleet` CRUD | Module aanwezig | 3.6 | Middel | Rapportering en lifecyclestates uitwerken |
| 20 | Instellingen | `settings`, `users`, `backup/restore`, integratie settings | Module aanwezig | 4.0 | Middel | Config audit trail uitbreiden |
| 21 | Klantenportaal | `portal/*` + `portal-admin/*` routes | Standalone SPA aanwezig | 4.1 | Middel | Auth/session edge-cases + UX errors |

## Prioriteiten (projectlead view)

### P1 — nu uitvoeren (hoogste waarde)
1. **Workflow regressiepack uitbreiden** voor modules 4/8/14/21 (workorders/facturatie/bestellingen/portaal).
2. **Frontend hardening**: uniforme API error handling en role-aware UI guards in admin SPA.
3. **Observability**: standaard request-id logging en operationele dashboards voor kritieke flows.

### P2 — korte termijn
1. Splits `frontend/index.html` op in module-scripts (of build pipeline) om maintenance risk te verlagen.
2. End-to-end tests voor planning/tijdregistratie/werkbrug (modules 5/6/7).
3. Security sweep op leverancier-credentials + settings mutaties.

### P3 — mid term
1. Process ownership per module vastleggen (RACI).
2. Service-level KPI’s per module meten (latency, foutpercentages, doorlooptijd).
3. Gecontroleerde migratiestappen naar WP-plugin/SaaS target architecture.

## Begeleidingsplan (onder mijn projectlead-begeleiding)

### Sessie 1 — Baseline & risico
- Doel: scorematrix valideren op jouw realiteit
- Output: akkoord op prioriteiten + acceptance criteria per P1 module

### Sessie 2 — Execution sprint P1
- Doel: regressiepack + frontend hardening live zetten
- Output: meetbare verbetering in foutafhandeling en workflow-stabiliteit

### Sessie 3 — Operationele governance
- Doel: release gates, monitoring en incidentflow standaardiseren
- Output: runbook + ownership matrix per module

### Sessie 4 — Roadmap naar target state
- Doel: gefaseerde migratie zonder productierisico
- Output: 4-8 weken implementatieplan met duidelijke milestones

## Conclusie

GaragePro staat functioneel sterk in de kernworkflow en heeft goede backend route-dekking over alle 21 modules.  
De grootste winst zit nu in **frontend maintainability**, **e2e regressie op kritieke ketens** en **operationele governance**.
