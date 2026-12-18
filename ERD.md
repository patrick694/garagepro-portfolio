# GARAGEPRO — Entity Relationship Diagram

> **Kern-model** — De 14 hoofdtabellen en hun relaties.
> Volledig overzicht (56 tabellen): zie migraties in `database/` + deze ERD
> Visueel diagram: zie `docs/archive/diagrams/` (historische diagrammen)

---

## 1. KERN-ERD

```
CUSTOMERS ─────────────────────────── VEHICLES
    │                                      │
    │ creates                              │ used_in
    ▼                                      ▼
WORKORDERS ◄──────────────────────────────
    │
    ├── WORKORDER_LINES (arbeid + onderdelen)
    ├── WORKORDER_REVISIONS (bijwerk / extra schade)
    ├── WORKORDER_STATUS_HISTORY (audit trail)
    ├── PLANNING_ITEMS → EMPLOYEES
    ├── TIME_ENTRIES → EMPLOYEES
    ├── ORDERS → ORDER_ITEMS → SUPPLIERS → STOCK_ITEMS
    │
    └── INVOICES
            ├── INVOICE_LINES
            ├── CODA_TRANSACTIONS (bankbetaling)
            └── SEPAY_TRANSACTIONS (terminalbetaling)
```

---

## 2. KERN-RELATIES

| Van | → Naar | Type | FK |
|---|---|---|---|
| customers | vehicles | 1:M | vehicles.customer_id |
| customers | workorders | 1:M | workorders.customer_id |
| vehicles | workorders | 1:M | workorders.vehicle_id |
| workorders | workorder_lines | 1:M | workorder_lines.workorder_id |
| workorders | workorder_revisions | 1:M | workorder_revisions.workorder_id |
| workorders | workorder_status_history | 1:M | workorder_status_history.workorder_id |
| workorders | planning_items | 1:M | planning_items.workorder_id |
| workorders | time_entries | 1:M | time_entries.workorder_id |
| workorders | orders | 1:M | orders.workorder_id |
| workorders | invoices | 1:M | invoices.workorder_id |
| employees | planning_items | 1:M | planning_items.employee_id |
| employees | time_entries | 1:M | time_entries.employee_id |
| invoices | invoice_lines | 1:M | invoice_lines.invoice_id |
| invoices | coda_transactions | 1:M | coda_transactions.matched_invoice_id |
| invoices | sepay_transactions | 1:M | sepay_transactions.factuur_id |
| orders | order_items | 1:M | order_items.order_id |
| orders | suppliers | M:1 | orders.supplier_id |
| suppliers | stock_items | 1:M | stock_items.supplier_id |
| stock_items | stock_movements | 1:M | stock_movements.stock_id |

---

## 3. STATUS WAARDEN

### Werkorder statussen (26 mogelijke waarden)
Gedefinieerd in `status_definitions` tabel. Veelgebruikte:

| Status | Omschrijving |
|---|---|
| NIEUW | Zojuist aangemaakt |
| IN_BEHANDELING | Receptie verwerkt |
| DIAGNOSE | Monteur onderzoekt |
| WACHT_ONDERDELEN | Onderdelen besteld |
| WACHT_GOEDKEURING | Klant moet goedkeuren |
| IN_UITVOERING | Monteur bezig |
| KWALITEITSCONTROLE | Werk nakijken |
| KLAAR | Technisch afgerond |
| GEFACTUREERD | Factuur verstuurd |
| AFGELEVERD | Voertuig opgehaald |
| GEANNULEERD | Geannuleerd |

### Factuur statussen
| Status | Omschrijving |
|---|---|
| concept | Opgesteld, niet verstuurd |
| verstuurd | Verstuurd naar klant |
| betaald | Betaling ontvangen |
| vervallen | Vervaldatum overschreden |

### Bestelling statussen
| Status | Omschrijving |
|---|---|
| CONCEPT | Niet bevestigd |
| ORDERED | Geplaatst bij leverancier |
| CONFIRMED | Leverancier bevestigd |
| SHIPPED | Onderweg |
| PARTIALLY_DELIVERED | Deels ontvangen |
| DELIVERED | Volledig ontvangen |
| CANCELLED | Geannuleerd |

---

## 4. TABELLEN PER MODULE (overzicht)

| Module | # Tabellen | Kern-tabellen |
|---|---|---|
| FRONTOFFICE | 8 | customers, vehicles, contracts, customer_portal_accounts |
| OPERATIONS | 11 | workorders, workorder_lines, planning_items, time_entries, employees |
| FINANCE | 8 | invoices, invoice_lines, cashbook_entries, coda_transactions |
| INKOOP | 10 | orders, order_items, suppliers, stock_items |
| INTEGRATIES | 6 | carpass_*, peppol_*, sepay_* |
| SYSTEEM | 10 | users, company_settings, notifications, jobs |
| FLEET | 3 | fleet_vehicles, replacement_vehicles, car_hotel_spots |
| **TOTAAL** | **56** | |
| VIEWS | 7 | v_workorder_pipeline, v_pending_orders, v_low_stock_items, ... |

> Detail per tabel: zie SQL migraties in `database/`

---

## 5. DATABASE TOEGANG

```bash
# Verbinden
mysql -u garagepro_user -p garagepro

# Structuur bekijken
DESCRIBE workorders;
DESCRIBE workorder_lines;

# Relaties bekijken
SELECT table_name, column_name, referenced_table_name
FROM information_schema.key_column_usage
WHERE table_schema='garagepro' AND referenced_table_name IS NOT NULL;
```

---

**ERD — Februari 2026 · Referentie: migrations + historische diagrammen in `docs/archive/diagrams/`**
