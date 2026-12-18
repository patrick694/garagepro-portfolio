# GaragePro Phase 2.5 + Phase 3 — Feature Parity Sprint + Polish & Scale

> **⚠️ CONTEXT:** Dit plan betreft de WordPress plugin (`garage-system` v1.3.4). Standalone is uitgeschakeld.

> **Solo + AI Development** — Patrick + Copilot workflow
> **Timeline:** 6 weken (24 februari – 7 april 2026)
> **Baseline:** Phase 1+2 compleet (16 pagina's, 160 tests, security + a11y audit passed, UAT GO)
> **Doel:** Van 30% feature parity → 100% feature parity met klant-beloofde functionaliteit

> **Execution update (2026-02-27):** release runbook stap 1-5 live uitgevoerd, rollout op `:8099` bevestigd, status momenteel **GO**.
> Formele aftekening: `COPILOT_MEMO.md` (sectie Release Readiness + rollout-evidence).
> **Security hardening (2026-02-27 avond):** 5 deep-analysis fixes gecommit (ENUM, frontend, exception leakage, validators, LIKE escaping). Router publicRoutes gefixt, cron jobs geïnstalleerd, Docker test-env rebuilt + healthy. 151 tests, 355 assertions.

---

## EXECUTIVE SUMMARY

### Feature Gap Analyse (24 feb 2026)

Van de 20 beloofde klantfeatures uit het whiteboard/offerte:
- **6/20 (30%) COMPLEET** — Volledig werkend in productie
- **8/20 (40%) GEDEELTELIJK** — Basis aanwezig, cruciale functionaliteit mist
- **6/20 (30%) ONTBREEKT** — Nog niet gebouwd

```mermaid
pie title Feature Parity Status (24 feb 2026)
    "Compleet (6)" : 6
    "Gedeeltelijk (8)" : 8
    "Ontbreekt (6)" : 6
```

### Feature Gap Matrix

| # | Feature | Status | Wat mist | Prioriteit |
|---|---------|--------|----------|------------|
| 1 | Klantenbeheer | ✅ 100% | — | — |
| 2 | Voertuigbeheer | ✅ 100% | — | — |
| 3 | Werkorderbeheer | 🟡 70% | Lines editor, PDF, statusflow buttons | P1 |
| 4 | Planning & Agenda | 🟡 60% | Drag & drop (@dnd-kit), week/dag toggle | P0 |
| 5 | Facturatie | 🟡 70% | PDF generatie, e-mail versturen, credit notes | P1 |
| 6 | Tijdregistratie | ✅ 100% | — | — |
| 7 | Voorraad | 🟡 80% | Bestelpunt alerts, leverancier koppeling | P2 |
| 8 | Leveranciers | ✅ 100% | — | — |
| 9 | Vlootbeheer | ✅ 100% | — | — |
| 10 | Instellingen | ✅ 100% | — | — |
| 11 | **Contracten** | 🔴 NEW | Auto-facturatie, periodes, verlengingen | P0 |
| 12 | **Online Afspraken** | 🔴 NEW | Publiek boekingsformulier, WP shortcode, admin goedkeuring | P0 |
| 13 | **Boekhoudkoppeling** | 🔴 NEW | CSV export (Octopus/Winbooks), Exact Online OAuth | P0 |
| 14 | **Car-Pass** | 🔴 NEW | API integratie, auto-registratie bij werkorder afronding | P0 |
| 15 | **Car Hotel** | 🟡 40% | Parkeerplaats grid (basis aanwezig), check-in/out flow | P1 |
| 16 | **Kasboek** | 🟡 40% | Dagelijkse kas (basis aanwezig), afsluiting, BTW rapport | P1 |
| 17 | **Garageregister** | 🟡 40% | Wettelijk BTW-register (basis aanwezig), audit trail | P1 |
| 18 | **Klantenportaal** | 🔴 NEW | Publieke status-check pagina, login-vrij met token | P2 |
| 19 | Dashboard KPIs | 🟡 80% | Recharts grafieken (geïnstalleerd, niet actief) | P2 |
| 20 | Rapportages | 🔴 NEW | Omzet/BTW/werkorder rapportages, periode filters | P2 |

### Prioriteit Toelichting

```mermaid
quadrantChart
    title Feature Prioriteit — Business Impact vs Effort
    x-axis Lage Effort --> Hoge Effort
    y-axis Lage Impact --> Hoge Impact
    quadrant-1 DO FIRST (P0)
    quadrant-2 PLAN CAREFULLY
    quadrant-3 QUICK WINS
    quadrant-4 SCHEDULE LATER
    Planning Drag Drop: [0.4, 0.9]
    Contracten Auto-Facturatie: [0.5, 0.9]
    Online Afspraken: [0.6, 0.85]
    Boekhoudkoppeling: [0.5, 0.85]
    Car-Pass API: [0.7, 0.8]
    Factuur PDF: [0.3, 0.75]
    Werkorder Lines: [0.4, 0.7]
    Car Hotel: [0.3, 0.5]
    Kasboek: [0.3, 0.5]
    Garageregister: [0.3, 0.5]
    Dashboard Charts: [0.2, 0.4]
    Klantenportaal: [0.8, 0.6]
    Rapportages: [0.6, 0.65]
```

---

## PLAN OVERZICHT

```mermaid
timeline
    title GaragePro Feature Parity Sprint
    section Phase 2.5 — Feature Completion (4 weken)
        Week 5 (24 feb - 28 feb) : Day 21 Contracten auto-facturatie
                                  : Day 22 Online Afspraken publiek form
                                  : Day 23 Boekhoudkoppeling export
                                  : Day 24 Car-Pass API integratie
                                  : Day 25 Planning drag and drop
        Week 6 (3 mrt - 7 mrt)   : Day 26 Car Hotel check-in/out
                                  : Day 27 Kasboek afsluiting + BTW
                                  : Day 28 Garageregister audit
                                  : Day 29 Werkorder lines editor
                                  : Day 30 Factuur PDF + e-mail
        Week 7 (10 mrt - 14 mrt) : Day 31 Dashboard recharts
                                  : Day 32 Klantenportaal
                                  : Day 33 Rapportages basis
                                  : Day 34 Voorraad bestelpunten
                                  : Day 35 Integration tests
        Week 8 (17 mrt - 21 mrt) : Day 36-38 Bug fixes + polish
                                  : Day 39 UAT Round 2
                                  : Day 40 Go/No-Go gate
    section Phase 3 — Polish & Scale (2 weken)
        Week 9 (24 mrt - 28 mrt) : Performance optimization
                                  : Error handling hardening
                                  : Mobile responsive polish
        Week 10 (31 mrt - 4 apr) : SaaS-ready tenant isolation
                                  : Final deploy + monitoring
                                  : Documentation update
```

### Decision Gates

```mermaid
flowchart LR
    G1{Week 6 Einde:\n14 P0/P1 features done?}
    G1 -->|Ja| G2{Week 8 Einde:\nUAT Score >= 4.0?}
    G1 -->|Nee| G1F[Extra week features\nPhase 3 uitstellen]
    G2 -->|Ja| G3{Week 10:\nGo/No-Go Final?}
    G2 -->|Nee| G2F[Fix feedback\nHertest week 9]
    G3 -->|GO| DEPLOY[Production Deploy\n7 april 2026]
    G3 -->|NO-GO| G3F[Hotfix sprint\nDeploy 14 april]
```

---

## GANTT CHART

```mermaid
gantt
    title GaragePro Phase 2.5 + Phase 3 (6 weken)
    dateFormat YYYY-MM-DD
    section WEEK 5: P0 Critical Features
    Day 21 - Contracten auto-facturatie :crit, d21, 2026-02-24, 1d
    Day 22 - Online Afspraken           :crit, d22, 2026-02-25, 1d
    Day 23 - Boekhoudkoppeling          :crit, d23, 2026-02-26, 1d
    Day 24 - Car-Pass API               :crit, d24, 2026-02-27, 1d
    Day 25 - Planning Drag & Drop       :crit, d25, 2026-02-28, 1d
    section WEEK 6: P1 Features
    Day 26 - Car Hotel check-in/out     :d26, 2026-03-03, 1d
    Day 27 - Kasboek afsluiting         :d27, 2026-03-04, 1d
    Day 28 - Garageregister audit       :d28, 2026-03-05, 1d
    Day 29 - Werkorder lines editor     :d29, 2026-03-06, 1d
    Day 30 - Factuur PDF + e-mail       :d30, 2026-03-07, 1d
    section WEEK 7: P2 Features + Polish
    Day 31 - Dashboard recharts         :d31, 2026-03-10, 1d
    Day 32 - Klantenportaal             :d32, 2026-03-11, 1d
    Day 33 - Rapportages                :d33, 2026-03-12, 1d
    Day 34 - Voorraad bestelpunten      :d34, 2026-03-13, 1d
    Day 35 - Integration tests          :d35, 2026-03-14, 1d
    section WEEK 8: Stabilisation + UAT
    Day 36-38 - Bug fixes + polish      :d36, 2026-03-17, 3d
    Day 39 - UAT Round 2                :milestone, d39, 2026-03-20, 0d
    Day 40 - Go/No-Go gate              :crit, milestone, d40, 2026-03-21, 0d
    section WEEK 9: Phase 3 - Performance
    Performance optimization            :d41, 2026-03-24, 2d
    Error handling hardening            :d43, 2026-03-26, 2d
    Mobile responsive polish            :d45, 2026-03-28, 1d
    section WEEK 10: Phase 3 - Launch
    SaaS tenant isolation               :d46, 2026-03-31, 2d
    Final deploy + monitoring           :crit, milestone, d48, 2026-04-02, 1d
    Documentation update                :d49, 2026-04-03, 2d
    Production GO LIVE                  :crit, milestone, d50, 2026-04-07, 0d
```

---

## ARCHITECTUUR OVERZICHT

```mermaid
graph TB
    %% Kleur Definities
    classDef flow fill:#1a2a3a,stroke:#3b82f6,color:#fff
    classDef support fill:#0f172a,stroke:#0ea5e9,color:#fff
    classDef modules fill:#064e3b,stroke:#10b981,color:#fff
    classDef database fill:#451a03,stroke:#f59e0b,color:#fff
    classDef plugin fill:#4c1d95,stroke:#8b5cf6,color:#fff
    classDef event fill:#451a03,stroke:#f59e0b,color:#fff
    classDef new fill:#7f1d1d,stroke:#ef4444,color:#fff,stroke-dasharray: 5 5

    subgraph "1. BEDRIJFSFLOW"
        direction TB
        S1[Strategie] --> S2[Klantinstroom/Intake]
        S2 --> S3[Diagnose & Inspectie]
        S3 --> S4[Offerte & Goedkeuring]
        S4 --> S5[Uitvoering & Planning]
        S5 --> S6[Facturatie & Betaling]
        S6 --> S7[Nazorg & KPI]
    end

    subgraph "2. SUPPORT LAGEN"
        direction LR
        SL1[Magazijn & Stock]
        SL2[HR & Planning]
        SL3[Leveranciers/Inkoop]
        SL4[Rapportages]
        SL5[Boekhoudkoppeling]:::new
        SL6[Car-Pass API]:::new
    end

    subgraph "3. ERP MODULES (Frontend — React 18 + TypeScript)"
        direction TB
        subgraph "FRONT — Publiek"
            F1[Website / Intake]
            F2[Klantenportaal]:::new
            F3[Online Afspraken]:::new
        end
        subgraph "CORE — CRM"
            C1[CRM / Klanten]
            C2[Voertuigen]
            C3[Vlootbeheer]
            C4[Contracten]:::new
        end
        subgraph "OPERATIONS — Werkplaats"
            O1[Werkorders]
            O2[Planning]
            O3[Tijdregistratie]
            O4[Voorraad & Stock]
            O5[Car Hotel]:::new
            O6[Garageregister]:::new
        end
        subgraph "FINANCIEEL"
            M1[KPI Dashboard]
            M2[Facturatie]
            M3[Kasboek]:::new
            M4[Rapportages]:::new
        end
    end

    subgraph "4. WORDPRESS PLUGIN (Logic — PHP 8.1)"
        direction TB
        subgraph "API — REST Namespace gs/v1"
            A1[35+ REST Routes]
            A2[Nonce Auth + RBAC]
            A3[OAuth Exact/Online]:::new
        end
        subgraph "LOGIC"
            L1[31 Controllers]
            L2[16 Services]
            L3[Validation + Sanitize]
        end
        subgraph "WP INTEGRATIE"
            W1[Admin Menu — 19 items]
            W2[WP-Cron — 6 taken]
            W3[Shortcodes — booking/portal]:::new
        end
        A1 --> L1
        L1 --> L2
        L2 --> W2
    end

    subgraph "5. DATABASE (MySQL — 69+ Custom Tables)"
        direction TB
        subgraph "CRM Cluster"
            D1[(customers)] --> D2[(vehicles)]
            D2 --> D3[(workorders)]
        end
        subgraph "Operations Cluster"
            D3 --> D4[(planning_items)]
            D3 --> D6[(time_entries)]
            D3 --> D11[(workorder_lines)]
            D11 -.-> D9[(stock_items)]
        end
        subgraph "Finance Cluster"
            D3 --> D5[(invoices)]
            D5 --> D12[(invoice_lines)]
            D5 --> D7[(coda_transactions)]
            D13[(contracts)]:::new --> D8[(contract_invoices)]:::new
            D8 --> D5
            D14[(cashbook_entries)]:::new
        end
        D9 --> D10[(suppliers)]
    end

    subgraph "6. EVENT-DRIVEN (Async Services)"
        E1[Event Dispatcher] --> E2[InvoiceEmail Service]
        E1 --> E3[JobQueue — Async Processing]
        E1 --> E4[Automation Rules Engine]
        E1 --> E5[Notification Service]
        E1 --> E6[Car-Pass Service]:::new
        E1 --> E7[Accounting Export]:::new
        E1 --> E8[Contract Invoice Service]:::new
    end

    %% ─── Kritieke Data-Flows ──────────────────────
    %% Intake → CRM → Werkplaats
    S2 -.->|"intake"| F1
    F1 -->|"klant aanmaken"| C1
    C1 -->|"werkorder openen"| O1

    %% Werkorder → Backend → DB
    O1 -->|"REST API"| A1
    A1 --> L1
    L2 -->|"events"| E1

    %% Contract auto-facturatie flow
    C4 -.->|"auto-facturatie"| D13
    D13 -.->|"cron trigger"| E8

    %% Werkorder → Stock verbruik
    O1 -.->|"onderdelen"| O4
    O4 -.->|"voorraad aftrek"| D9

    %% Facturatie → Boekhouding
    M2 -.->|"export"| SL5
    SL5 -->|"CSV/OAuth"| L2

    %% Car-Pass bij werkorder afronding
    O1 -.->|"km-stand"| SL6
    SL6 --> E6

    %% Planning → Time entries
    O2 -.->|"uren boeken"| O3

    %% Kasboek → Facturen matchen
    M3 -.->|"betalingen"| M2

    %% Class assignment
    class S1,S2,S3,S4,S5,S6,S7 flow
    class SL1,SL2,SL3,SL4,SL5,SL6 support
    class F1,F2,F3,C1,C2,C3,C4,O1,O2,O3,O4,O5,O6,M1,M2,M3,M4 modules
    class D1,D2,D3,D4,D5,D6,D7,D8,D9,D10,D11,D12,D13,D14 database
    class A1,A2,A3,L1,L2,L3,W1,W2,W3 plugin
    class E1,E2,E3,E4,E5,E6,E7,E8 event
```

> **Legenda:**
> - 🟢 Groene nodes = bestaande modules (Phase 1+2)
> - 🔴 Rode stippelrand (`:::new`) = nieuwe modules Phase 2.5
> - Doorgetrokken pijlen = directe dependencies
> - Gestippelde pijlen = async/event-driven flows

---

## HUIDIGE CODEBASE STATUS (24 feb 2026)

### Phase 2.5 Modules — Al Aangemaakt

| Module | React Page | PHP Controller | DB Tables | Status |
|--------|-----------|----------------|-----------|--------|
| Contracten | `ContractsPage.tsx` (401r) | `class-gs-controller-contracts.php` (250r) | contracts, contract_lines, contract_invoices | Basis CRUD |
| Afspraken | `AppointmentsPage.tsx` (375r) | `class-gs-controller-appointments.php` (455r) | appointments, appointment_settings | Basis CRUD |
| Boekhoudkoppeling | `BoekhoudkoppelingPage.tsx` (360r) | `class-gs-controller-accounting-export.php` (194r) | — (nog geen accounting_exports tabel) | Export UI |
| Car-Pass | `CarPassPage.tsx` (241r) | `class-gs-controller-carpass.php` (211r) | carpass_inspections, carpass_activities, carpass_observations, carpass_settings | Basis form |
| Car Hotel | `CarHotelPage.tsx` (320r) | `class-gs-controller-car-hotel.php` (47r STUB) | car_hotel_spots | Grid UI |
| Kasboek | `KasboekPage.tsx` (353r) | `class-gs-controller-cashbook.php` (109r) | cashbook_entries | Basis lijst |
| Garageregister | `GarageregisterPage.tsx` (370r) | `class-gs-controller-garage-register.php` (110r) | garage_register, garage_register_audit | Basis lijst |

### WordPress Admin Menu (19 items)
Alle 7 nieuwe pagina's geregistreerd in `class-gs-admin.php` met WP submenu items.

### App.tsx Routing (18 routes)
Alle 7 nieuwe pagina's lazy-loaded in `App.tsx` via `WP_PAGE_TO_ROUTE` mapping.

### Database (69 tabellen)
13 nieuwe tabellen aangemaakt via migration_v22.sql.

---

## WEEK 5: P0 CRITICAL FEATURES (24-28 feb)

### DAY 21 (ma 24 feb): Contracten Auto-Facturatie

**Doel:** Contract → automatisch factuur genereren op vervaldatum

**Deliverables:**
1. `class-gs-service-contract-invoice.php` — Service class voor auto-facturatie
   - Zoek contracten waar `next_invoice_date <= NOW()`
   - Genereer factuur + factuurregels uit contract_lines
   - Update `next_invoice_date` (+1 maand/kwartaal/jaar)
   - Logging naar `contract_invoices` koppeltabel
2. WP-Cron daily task — `garagepro_daily_contract_invoicing`
3. ContractsPage polish — detail view, status pills, verleng/stop acties
4. Unit tests — contract invoice generation

**Database:** Tabellen bestaan al (contracts, contract_lines, contract_invoices)

**Controller:** `class-gs-controller-contracts.php` uitbreiden met:
- `POST /contracts/{id}/generate-invoice` — handmatig factuur genereren
- `POST /contracts/{id}/renew` — contract verlengen
- `PATCH /contracts/{id}/status` — actief/gepauzeerd/beëindigd

---

### DAY 22 (di 25 feb): Online Afspraken

**Doel:** Klanten kunnen online een afspraak boeken via publieke pagina

**Deliverables:**
1. Publieke REST endpoints (geen auth vereist):
   - `GET /public/appointments/available-slots` — beschikbare tijdslots
   - `POST /public/appointments/book` — afspraak aanvragen
2. WP Shortcode `[garagepro_booking]` — embedbaar boekingsformulier
3. Admin goedkeuringsflow — AppointmentsPage: goedkeuren/weigeren/herplannen
4. E-mail notificatie — bevestiging naar klant bij goedkeuring
5. Google Calendar sync (optioneel als Instellingen→Integraties actief)

**Controller:** `class-gs-controller-appointments.php` uitbreiden met:
- Publieke endpoints (geen `permission_callback`)
- Slot-berekening op basis van `appointment_settings`
- Status flow: `aangevraagd → bevestigd → afgerond` of `→ geweigerd`

---

### DAY 23 (wo 26 feb): Boekhoudkoppeling

**Doel:** Facturen exporteren in formaat voor boekhoudsoftware

**Deliverables:**
1. CSV export generators:
   - Octopus formaat (Belgische standaard)
   - Winbooks formaat
   - Universeel CSV
2. Exact Online OAuth flow (Instellingen → Integraties)
3. `accounting_exports` database tabel (migration)
4. Export history in BoekhoudkoppelingPage
5. Batch export (periode selectie + download)

**Migration nodig:** `accounting_exports` tabel aanmaken

---

### DAY 24 (do 27 feb): Car-Pass API

**Doel:** Automatische kilometerstand registratie bij Car-Pass.be

**Deliverables:**
1. `class-gs-service-carpass.php` — API client voor Car-Pass.be REST API
   - `submitReading(vin, mileage, date)` — kilometerstand melden
   - `getHistory(vin)` — historiek ophalen
   - `validateVin(vin)` — VIN validatie
2. Auto-submit trigger bij werkorder status → `AFGEWERKT`
3. CarPassPage polish — historiek tabel, handmatige registratie
4. Settings integratie — API key opslaan in `carpass_settings`

---

### DAY 25 (vr 28 feb): Planning Drag & Drop

**Doel:** Werkorders slepen op het planningbord

**Deliverables:**
1. @dnd-kit integratie in PlanningPage:
   - `DndContext` wrapper
   - `useDraggable` op planning items
   - `useDroppable` op dag/medewerker cellen
   - `DragOverlay` voor visuele feedback
2. Optimistic updates (React Query mutation + rollback)
3. Week/dag toggle view
4. Collision detection voor overlapping

**Package:** @dnd-kit reeds geïnstalleerd, nog niet actief

---

## WEEK 6: P1 FEATURES (3-7 mrt)

### DAY 26 (ma 3 mrt): Car Hotel Check-in/Out

**Doel:** Volledige parkeerplaats management met in/uit registratie

**Deliverables:**
1. Car Hotel controller uitbreiden (momenteel 47r STUB):
   - `POST /car-hotel/check-in` — voertuig inchecken
   - `POST /car-hotel/{id}/check-out` — voertuig uitchecken
   - `GET /car-hotel/spots` — alle plekken met status
   - Dagprijs berekening
2. CarHotelPage polish — visuele grid met kleuren, check-in modal, facturatie
3. Koppeling met voertuigen/klanten tabellen

### DAY 27 (di 4 mrt): Kasboek Afsluiting + BTW

**Doel:** Dagelijkse kas afsluiten, BTW-rapport genereren

**Deliverables:**
1. Kas afsluiting endpoint — dagelijkse balans
2. BTW-rapport generatie (kwartaal/maand)
3. KasboekPage polish — dagview, afsluiting button, export
4. Cashbook controller uitbreiden (momenteel 109r)

### DAY 28 (wo 5 mrt): Garageregister Audit Trail

**Doel:** Wettelijk BTW-register met audit trail (Belgische wetgeving)

**Deliverables:**
1. Automatische GTU-nummering (doorlopend, onveranderbaar)
2. Audit trail logging in `garage_register_audit`
3. Export: officieel formaat voor FOD Financiën
4. GarageregisterPage polish — filter op periode, print-friendly view

### DAY 29 (do 6 mrt): Werkorder Lines Editor

**Doel:** Arbeid + onderdelen regels bewerken in werkorder detail

**Deliverables:**
1. Inline editing in WorkorderDetailPage
2. Drag & drop volgorde (@dnd-kit)
3. Auto-berekening: subtotaal, BTW, totaal
4. Voorraad koppeling: stock_items aftrekken bij gebruik
5. Zoeken in voorraad bij toevoegen onderdeel

### DAY 30 (vr 7 mrt): Factuur PDF + E-mail

**Doel:** Facturen als PDF genereren en per e-mail versturen

**Deliverables:**
1. `class-gs-service-invoice-pdf.php` — DomPDF template
2. PDF preview in InvoicesPage (iframe/modal)
3. E-mail verzending met PDF bijlage (wp_mail)
4. Credit note generatie
5. Factuur template met bedrijfsgegevens uit Instellingen

---

## WEEK 7: P2 FEATURES + POLISH (10-14 mrt)

### DAY 31: Dashboard Recharts
- Omzet grafiek (lijn, maandelijks)
- Werkorder status verdeling (pie)
- Planning bezetting (bar, per medewerker)
- KPI trend sparklines

### DAY 32: Klantenportaal
- Publieke pagina met token-based access (geen login)
- Werkorder status checker
- Factuur download (PDF)
- Shortcode `[garagepro_portal]`

### DAY 33: Rapportages
- Omzet per periode (maand/kwartaal/jaar)
- BTW aangifte overzicht
- Werkorder statistieken
- Medewerker productiviteit
- Export naar CSV/PDF

### DAY 34: Voorraad Bestelpunten
- Automatische waarschuwing bij minimum voorraad
- Bestelling aanmaken → leverancier koppeling
- Inkoopprijs/verkoopprijs marge berekening

### DAY 35: Integration Tests
- E2E test suite voor alle 20 modules
- CRUD tests voor nieuwe controllers
- Auto-facturatie test
- Export/import tests
- Performance benchmark

---

## WEEK 8: STABILISATION + UAT (17-21 mrt)

### DAY 36-38: Bug Fixes + Polish
- Alle P0/P1 bugs uit Week 5-7 fixen
- UI consistency check (alle 22+ pagina's)
- Loading states, error states, empty states
- Mobile responsive check

### DAY 39: UAT Round 2
- Receptie medewerker test (alle workflows)
- Monteur test (werkorder + tijdregistratie)
- Boekhouder test (facturatie + export)
- Scoren op 5-puntsschaal per module

### DAY 40: Go/No-Go Gate

**Go criteria:**
- [ ] Alle 20 features op ≥80% completion
- [ ] 0 P0 bugs open
- [ ] <5 P1 bugs open
- [ ] UAT score ≥ 4.0/5.0
- [ ] Lighthouse Performance ≥ 85
- [ ] Lighthouse Accessibility ≥ 90
- [ ] Test coverage ≥ 75%
- [ ] Documentatie bijgewerkt

---

## WEEK 9-10: PHASE 3 — POLISH & SCALE

### Week 9: Performance & Hardening
- Bundle size audit + tree shaking
- Database query optimization (slow query log)
- Redis/object cache voor veelgebruikte queries
- Error boundary coverage 100%
- Retry logic voor API calls
- Offline detection + queue

### Week 10: SaaS Readiness & Launch
- Tenant isolation architecture (database prefix)
- White-label theming (CSS custom properties)
- Automated backup verificatie
- Monitoring + alerting (uptime, errors)
- Final production deploy
- Post-launch monitoring (72 uur)

---

## SUCCESS METRICS

| Metric | Nu (24 feb) | Actueel (27 feb) | Target (7 apr) |
|--------|-------------|------------------|-----------------|
| Feature Parity | 30% (6/20) | 30% (6/20) | 100% (20/20) |
| React Pages | 22 | 22 | 24+ |
| PHP Controllers | 35 | 42 | 42+ |
| DB Tables | 69 | 69+ | 72+ |
| Test Count | 160 | 151 (refactored) | 250+ |
| Test Coverage | ~60% | ~60% | ≥80% |
| Validators | 14 | 21 (+7 new) | 21+ |
| Security Fixes | — | 5 deep fixes | 0 open |
| P0 Bugs | 0 | 0 | 0 |

---

## RISK ASSESSMENT

```mermaid
quadrantChart
    title Phase 2.5+3 Risico's — Impact vs Probability
    x-axis Lage Kans --> Hoge Kans
    y-axis Lage Impact --> Hoge Impact
    quadrant-1 KRITIEK
    quadrant-2 MONITOR
    quadrant-3 ACCEPTEER
    quadrant-4 MITIGEER
    Car-Pass API Outage: [0.4, 0.7]
    Exact Online OAuth Complexity: [0.6, 0.65]
    Feature Creep: [0.7, 0.8]
    Performance Regression: [0.3, 0.6]
    UAT Rejection: [0.2, 0.9]
    DB Migration Errors: [0.3, 0.85]
    Bundle Size Bloat: [0.5, 0.4]
    Solo Developer Burnout: [0.6, 0.75]
```

### Mitigaties

| Risico | Mitigatie |
|--------|----------|
| Car-Pass API Outage | Queue + retry mechanisme, graceful degradation |
| Exact Online OAuth Complexity | Start met CSV-only, OAuth als stretch goal |
| Feature Creep | Strict scope per dag, geen nieuwe features zonder plan |
| Performance Regression | Lighthouse check na elke build |
| UAT Rejection | Weekly demo + snelle feedback loops |
| DB Migration Errors | Altijd backup voor migratie, rollback scripts |
| Bundle Size Bloat | Code splitting per page, vendor chunks apart |
| Solo Developer Burnout | Strict 8-uur dagen, weekenden vrij |

---

## TECHNISCHE RICHTLIJNEN

### Nieuwe Features Bouwen — Checklist

1. **Lees dit masterplan** — specifieke dag-sectie
2. **Check bestaande code** — Page + Controller + DB tabel
3. **Backend eerst** — PHP controller endpoints + validatie
4. **Migration indien nodig** — SQL file in `/database/`
5. **Frontend bouwen** — React page + API calls
6. **Types bijwerken** — `entities.ts` voor nieuwe types
7. **Tests schrijven** — minimaal happy path + error case
8. **Build check** — `npm run build` (0 errors)
9. **Handmatig testen** — in WP admin
10. **COPILOT_MEMO.md bijwerken** — als structuur verandert

### Code Conventies
- **PHP:** WordPress coding standards, prefix `gs_`
- **TypeScript:** Strict mode, geen `any`, interface voor alle entities
- **CSS:** Custom properties in `tokens.css`, BEM-achtige class names
- **API:** RESTful, JSON responses, HTTP status codes
- **DB:** Snake_case tabelnamen, `id` auto-increment, `created_at`/`updated_at`

### Build & Deploy
```bash
# Build
cd /var/www/wordpress/wp-content/plugins/garage-system/admin
npm run build     # tsc -b && vite build

# Type check only
npx tsc --noEmit

# Tests
npx vitest run

# Deploy
# Build output gaat direct naar dist/ → WP plugin laadt automatisch
```

---

**PROJECT_MASTERPLAN_3.md — 24 Februari 2026 · Solo + AI · Phase 2.5 + Phase 3 Feature Parity Sprint**
