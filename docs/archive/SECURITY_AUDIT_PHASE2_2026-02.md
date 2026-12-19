> **Historisch document (februari 2026).** Dit auditrapport beschrijft de toenmalige WordPress/legacy-opzet en is gearchiveerd; bevindingen en statussen zijn niet meer actueel. De huidige security-beslissingen staan in [`../SECURITY.md`](../SECURITY.md).

# GaragePro Security Audit — Phase 2

> **Datum:** 23 Februari 2026
> **Auditor:** Patrick + Copilot (automated)
> **Scope:** REST API RBAC (30 controllers, 112+ endpoints, 4 rollen)

---

## EXECUTIVE SUMMARY

### Bevindingen

| Severity | Count | Status |
|----------|-------|--------|
| CRITICAL | 5 | ✅ FIXED |
| HIGH     | 9 | ✅ FIXED |
| MEDIUM   | 2 | ✅ ACCEPTABLE |
| LOW      | 3 | ✅ ACCEPTABLE |

### Conclusie
**PASS** — Alle kritieke en hoge-severity issues zijn opgelost. Het RBAC systeem is nu correct geconfigureerd.

---

## KRITIEKE BEVINDINGEN (FIXED)

### CRIT-01: Missing capabilities for Employees controller
- **Controller:** `class-gs-controller-employees.php`
- **Issue:** `read_cap='gs_read_employees'`, `write_cap='gs_manage_employees'` — capabilities niet aanwezig in ENIGE rol (incl. administrator)
- **Impact:** Employees API endpoint mogelijk onbereikbaar of open afhankelijk van WP fallback
- **Fix:** `gs_read_employees` en `gs_manage_employees` toegevoegd aan caps array + relevante rollen (admin, receptie, monteur=read-only)

### CRIT-02: Missing capabilities for Orders controller
- **Controller:** `class-gs-controller-orders.php`
- **Issue:** `read_cap='gs_read_orders'`, `write_cap='gs_manage_orders'` — capabilities nergens gedefinieerd
- **Impact:** Orders API onbereikbaar voor alle rollen
- **Fix:** Caps toegevoegd aan admin (r+w), receptie (r+w), boekhouding (read-only)

### CRIT-03: Missing `gs_read_planning` capability
- **Controller:** `class-gs-controller-planning.php` (`read_cap='gs_read_planning'`)
- **Issue:** Receptie heeft `gs_manage_planning` maar NIET `gs_read_planning` — kan schrijven maar niet lezen!
- **Impact:** Planning GET endpoints geblokkeerd voor receptie en monteur
- **Fix:** `gs_read_planning` toegevoegd aan receptie en monteur

### CRIT-04: Missing `gs_read_suppliers` capability
- **Controller:** `class-gs-controller-suppliers.php` (`read_cap='gs_read_suppliers'`)
- **Issue:** Alleen `gs_manage_suppliers` bestond — geen read capability
- **Impact:** Suppliers niet leesbaar voor boekhouding (nodig voor factuur-referenties)
- **Fix:** `gs_read_suppliers` toegevoegd aan admin, receptie, boekhouding

### CRIT-05: Time Entries capability mismatch
- **Controller:** `class-gs-controller-time-entries.php` (`read_cap='gs_read_time_entries'`, `write_cap='gs_manage_time_entries'`)
- **Issue:** Monteur had `gs_manage_time` (uit activator), controller verwachtte `gs_manage_time_entries`
- **Impact:** Monteur kon geen tijdregistraties aanmaken/lezen via API
- **Fix:** `gs_manage_time_entries` en `gs_read_time_entries` als aliassen toegevoegd aan monteur-rol

---

## HOGE-SEVERITY BEVINDINGEN (FIXED)

### HIGH-01 t/m HIGH-05: Overly permissive read_cap (`'read'`)
Vijf controllers met gevoelige data gebruikten `'read'` als read_cap, waardoor ELKE ingelogde WordPress-gebruiker (ook subscribers) de data kon lezen.

| Controller | Route | Was | Nu |
|---|---|---|---|
| workorder-costs | `/workorder-costs` | `read` | `gs_read_workorders` |
| workorder-lines | `/workorder-lines` | `read` | `gs_read_workorders` |
| workorder-revisions | `/workorder-revisions` | `read` | `gs_read_workorders` |
| car-hotel | `/car-hotel` | `read` | `gs_read_workorders` |
| garage-register | `/garage-register` | `read` | `gs_read_workorders` |

### HIGH-06 t/m HIGH-08: Domain-specific read restrictions

| Controller | Route | Was | Nu |
|---|---|---|---|
| contracts | `/contracts` | `read` | `gs_read_invoices` |
| fleet | `/fleet` | `read` | `gs_read_vehicles` |
| replacement-vehicles | `/replacement-vehicles` | `read` | `gs_read_vehicles` |

### HIGH-09: Invoice-lines read too strict
| Controller | Route | Was | Nu |
|---|---|---|---|
| invoice-lines | `/invoice-lines` | `gs_manage_invoices` | `gs_read_invoices` |
- Boekhouding met alleen read-rechten kon factuurregels niet zien

---

## MEDIUM BEVINDINGEN (ACCEPTABLE)

### MED-01: Search endpoint uses `'read'`
- **Controller:** `class-gs-controller-search.php`
- **Status:** ACCEPTABLE — Global search is een UI hulpmiddel, resultaten worden gefilterd door module-specifieke API calls

### MED-02: Autocomplete endpoint uses `'read'`
- **Controller:** `class-gs-controller-autocomplete.php`
- **Status:** ACCEPTABLE — Formulier-helper, retourneert alleen id+label paren

---

## LOW BEVINDINGEN (ACCEPTABLE)

### LOW-01: Settings read_cap is `'read'`
- **Status:** ACCEPTABLE — Leesrechten voor bedrijfsinstellingen zijn nodig voor de UI. Write is `manage_options` (admin-only)

### LOW-02: Statuses read_cap is `'read'`
- **Status:** ACCEPTABLE — Referentiedata (status labels/kleuren), geen gevoelige info

### LOW-03: Notifications write_cap is `'read'`
- **Status:** ACCEPTABLE — Gebruikers beheren eigen notificaties. Controller filtert op user_id.

---

## PORTAL SECURITY (SPECIAL CASE)

### Portal Controller (`/portal/*`)
- **Auth:** Token-based (`verify_portal_token`) — onafhankelijk van WP rollen
- **Public endpoints:** Login, register, forgot-password (4 routes met `__return_true`)
- **Authenticated endpoints:** Profile, workorders, invoices (7 routes met token-verificatie)
- **Status:** ✅ CORRECT — Klantenportaal opereert buiten WP RBAC

---

## ROLLEN OVERZICHT (NA FIX)

### administrator (28 gs_* caps)
```
gs_manage_automations, gs_manage_coda, gs_manage_customers, gs_manage_employees,
gs_manage_invoices, gs_manage_orders, gs_manage_payments, gs_manage_peppol,
gs_manage_planning, gs_manage_settings, gs_manage_stock, gs_manage_suppliers,
gs_manage_time, gs_manage_time_entries, gs_manage_vehicles, gs_manage_workorders,
gs_read_customers, gs_read_employees, gs_read_invoices, gs_read_orders,
gs_read_planning, gs_read_stock, gs_read_suppliers, gs_read_time_entries,
gs_read_vehicles, gs_read_workorders, gs_update_workorders, gs_view_reports
```

### gs_receptie (17 gs_* caps)
```
gs_manage_customers, gs_manage_employees, gs_manage_orders, gs_manage_planning,
gs_manage_vehicles, gs_manage_workorders, gs_read_customers, gs_read_employees,
gs_read_invoices, gs_read_orders, gs_read_planning, gs_read_stock,
gs_read_suppliers, gs_read_time_entries, gs_read_vehicles, gs_read_workorders,
gs_update_workorders
```

### gs_monteur (9 gs_* caps)
```
gs_manage_time, gs_manage_time_entries, gs_read_employees, gs_read_planning,
gs_read_stock, gs_read_time_entries, gs_read_vehicles, gs_read_workorders,
gs_update_workorders
```

### gs_boekhouding (10 gs_* caps)
```
gs_manage_coda, gs_manage_invoices, gs_manage_payments, gs_manage_peppol,
gs_read_customers, gs_read_invoices, gs_read_orders, gs_read_stock,
gs_read_suppliers, gs_view_reports
```

---

## BESTANDEN GEWIJZIGD

| Bestand | Wijziging |
|---|---|
| `includes/class-gs-activator.php` | +8 caps in admin array, caps bijgewerkt voor alle 3 rollen, altijd-update patroon |
| `includes/class-gs-capabilities.php` | CAPS constant bijgewerkt (planning, time, employees, orders, suppliers) |
| `includes/Controllers/class-gs-controller-workorder-costs.php` | read_cap: `'read'` → `'gs_read_workorders'` |
| `includes/Controllers/class-gs-controller-workorder-lines.php` | read_cap: `'read'` → `'gs_read_workorders'` |
| `includes/Controllers/class-gs-controller-workorder-revisions.php` | read_cap: `'read'` → `'gs_read_workorders'` |
| `includes/Controllers/class-gs-controller-car-hotel.php` | read_cap: `'read'` → `'gs_read_workorders'` |
| `includes/Controllers/class-gs-controller-garage-register.php` | read_cap: `'read'` → `'gs_read_workorders'` |
| `includes/Controllers/class-gs-controller-contracts.php` | read_cap: `'read'` → `'gs_read_invoices'` |
| `includes/Controllers/class-gs-controller-fleet.php` | read_cap: `'read'` → `'gs_read_vehicles'` |
| `includes/Controllers/class-gs-controller-replacement-vehicles.php` | read_cap: `'read'` → `'gs_read_vehicles'` |
| `includes/Controllers/class-gs-controller-invoice-lines.php` | read_cap: `'gs_manage_invoices'` → `'gs_read_invoices'` |

---

**Security Audit — 23 Februari 2026 · PASS ✅ · 5 CRITICAL + 9 HIGH fixed**
