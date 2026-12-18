# GARAGEPRO — Werkprocessen & Statusdiagrammen

> **Procesbeschrijving** — Alle statusflows, werkprocessen en RBAC rollen.
> Architectuur: zie `docs/archive/diagrams/` (historisch) · Database: zie `ERD.md` + migrations

---

## Recent Docs Updates

| Datum (UTC) | Commit | Samenvatting |
|---|---|---|
| 2026-02-27 | `61bef73` | Release note toegevoegd in `COPILOT_MEMO.md` voor docs-publicatie (`b245d64`). |
| 2026-02-27 | `b245d64` | Documentatie-alignment: runbook, masterplans, references, UI schema, training/handleiding docs. |

---

## 1. WERKORDER STATUSFLOW (primaire flow)

De werkorder is het **hart** van GaragePro. Alle ERP-modules draaien rond de werkorder.
Statussen worden beheerd via de `status_definitions` tabel (26 mogelijke waarden).
Statushistorie wordt bijgehouden in `workorder_status_history`.

```
NIEUW
  │
  │ Receptie verwerkt
  ▼
IN_BEHANDELING
  │
  ├── Monteur onderzoekt ──────────► DIAGNOSE
  │                                      │
  │                                      ▼
  │◄───────────────────────────────── resultaat
  │
  ├── Onderdelen nodig ────────────► WACHT_ONDERDELEN
  │                                      │
  │                                      │ order.delivered
  │                                      ▼
  │◄───────────────────────────────── onderdelen binnen
  │
  ├── Klant moet goedkeuren ──────► WACHT_GOEDKEURING
  │                                      │
  │                                      │ revisie.approved
  │                                      ▼
  │◄───────────────────────────────── goedgekeurd
  │
  ▼
IN_UITVOERING
  │
  │ Monteur klaar
  ▼
KWALITEITSCONTROLE
  │
  ▼
KLAAR
  │
  │ Factuur aangemaakt
  ▼
GEFACTUREERD
  │
  │ Voertuig opgehaald
  ▼
AFGELEVERD

--- Alternatief ---
Elke status ──► GEANNULEERD (altijd mogelijk door admin/receptie)
```

### Status toelichtingen
| Status | Wie kan aanpassen | Beschrijving |
|---|---|---|
| NIEUW | receptie, admin | Zojuist aangemaakt |
| IN_BEHANDELING | receptie, admin | Receptie verwerkt |
| DIAGNOSE | monteur, receptie, admin | Monteur onderzoekt probleem |
| WACHT_ONDERDELEN | monteur, receptie, admin | Bestelling geplaatst |
| WACHT_GOEDKEURING | receptie, admin | Klant moet bijkomend werk goedkeuren |
| IN_UITVOERING | monteur, receptie, admin | Monteur actief bezig |
| KWALITEITSCONTROLE | receptie, admin | Werk nakijken |
| KLAAR | receptie, admin | Technisch afgerond |
| GEFACTUREERD | boekhouding, admin | Factuur verstuurd |
| AFGELEVERD | receptie, admin | Voertuig opgehaald |
| GEANNULEERD | admin, receptie | Geannuleerd |

---

## 2. BIDIRECTIONELE WERKORDER REVISIES (v17 — gedeeltelijk kapot)

### Wat is dit?
Wanneer tijdens een reparatie extra werk/schade gevonden wordt, kan een **revisie** worden aangevraagd.
De klant moet dit goedkeuren voordat werk verdergaat.

```
Werkorder: IN_PROGRESS
  |
  | Extra schade gevonden / bijkomend werk nodig
  v
workorder_revisions: pending
  |
  |--- Klant goedkeurt ---> approved
  |                              |
  |                              v
  |                         Werkorder gaat verder
  |
  |--- Klant weigert ----> rejected
  |                              |
  |                              v
  |                         Werkorder: WAITING_APPROVAL of CANCELLED
  |
  |--- Timeout (X uur) --> auto_approved
                                |
                                v
                           Werkorder gaat automatisch verder
```

### Revisie redenen
| Reden | Omschrijving |
|---|---|
| extra_damage_found | Extra schade aangetroffen tijdens reparatie |
| parts_unavailable | Origineel onderdeel niet beschikbaar |
| additional_work_needed | Bijkomend werk noodzakelijk |
| customer_request | Klant vraagt aanpassing |
| estimate_adjustment | Kostenschatting moet omhoog |

### STATUS: Volledig operationeel
- Tabel `workorder_revisions` aanwezig in database (v17 migratie)
- `WorkorderRevisionController` aanwezig en gekoppeld aan routes (`routes/workorders.php`)

---

## 3. BESTELLING STATUSFLOW

```
CONCEPT
  |
  | Bestelling bevestigd en geplaatst bij leverancier
  v
ORDERED
  |
  | Leverancier bevestigt ontvangst
  v
CONFIRMED
  |
  | Verzonden door leverancier
  v
SHIPPED
  |
  | Aangekomen in garage
  v
DELIVERED  <-- Stock wordt hier bijgewerkt
  |
  | (einde flow)

--- Alternatief ---
Elke status --> CANCELLED
```

### Leverancier workflow
```
1. Werkorder aangemaakt (OPEN of IN_PROGRESS)
2. Onderdeel niet op voorraad (stock < minimum)
3. Order aangemaakt (CONCEPT)
4. Leverancier geselecteerd (manueel of automatisch via regels)
5. Bestelling geplaatst via leverancier API adapter
6. Status -> ORDERED, supplier_reference opgeslagen
7. Notificatie verstuurd (klant + intern)
8. Levering ontvangen -> DELIVERED
9. Stock bijgewerkt (stock_movements: type=IN)
10. Werkorder status -> terug naar IN_PROGRESS
```

### Leverancier adapters
Alle externe leveranciers gaan via `SupplierAdapterInterface`:
```
checkAvailability(supplierId, partCode, quantity): array
getPrice(supplierId, partCode, quantity): ?float
placeOrder(supplierId, items): array
getOrderStatus(supplierId, supplierRef): array
cancelOrder(supplierId, supplierRef): bool
```

---

## 4. FACTUUR STATUSFLOW

Factuurstatussen zitten in `invoices.status`. Betaling via Sepay terminal of CODA bankimport.

```
concept         ← Aangemaakt, nog niet verstuurd
  │
  │ Verstuurd naar klant (email + eventueel Peppol)
  ▼
verstuurd       ← Wacht op betaling
  │
  ├── Betaald (Sepay of CODA match) ──► betaald
  │
  ├── Vervaldatum verstreken ──────────► vervallen
  │
  └── Geannuleerd ─────────────────────► geannuleerd
```

### Betalingen via Sepay
```
1. Factuur aangemaakt (status: open)
2. Sepay betaallink gegenereerd via SepayService
3. Link verstuurd naar klant (email of SMS)
4. Klant betaalt via Sepay
5. Sepay stuurt webhook naar /api/v1/payments/webhook
6. PaymentController verwerkt webhook
7. Factuur status -> betaald
8. Werkorder status -> INVOICED
```

### E-facturatie via Peppol
```
1. Factuur aangemaakt (status: open)
2. PeppolService genereert UBL XML
3. XML verstuurd via Peppol netwerk
4. invoices.peppol_sent_at bijgewerkt
5. Ontvangstbevestiging gelogd
```

---

## 5. GOOGLE CALENDAR WORKFLOW

```
1. Werkorder/Afspraak aangemaakt in GaragePro
2. GoogleCalendarService aangemaakt event via OAuth
3. Event ID opgeslagen in planning tabel
4. Sync: wijzigingen in GaragePro -> Google Calendar
5. (Optioneel) Gmail: bevestigingsmail verstuurd aan klant
```

---

## 6. KLANTEN PORTAAL WORKFLOW

```
1. Receptie genereert portaaltoegang voor klant
2. Uniek token aangemaakt in customer_portal_tokens
3. Link verstuurd naar klant via email
4. Klant opent frontend/portaal/index.html
5. Klant kan werkorder status zien
6. Klant kan revisies goedkeuren/afwijzen
7. Token heeft vervaldatum (expires_at)
```

---

## 7. CODA BANK IMPORT WORKFLOW

```
1. Accountant downloadt CODA bestand van bank
2. Upload via /api/v1/coda/import (route ONTBREEKT)
3. CodaService parseert CODA formaat
4. Transacties opgeslagen in coda_transactions
5. Automatisch koppelen aan openstaande facturen
6. Overschot/tekort als gematchte/ongematchte transacties
```

> **STATUS**: CodaController (295 regels) — routes aanwezig in `routes/coda.php`

---

## 8. AUTOMATIONS WORKFLOW

```
Event treedt op (bijv. werkorder status wijziging)
  |
  v
AutomationService checkt alle actieve regels
  |
  v
Matching regel gevonden?
  |--- JA ---> Actie uitvoeren (email, status wijzigen, notificatie)
  |--- NEE --> Geen actie
```

> **STATUS**: AutomationController (368 regels) — routes aanwezig in `routes/automation.php`
> AutomationService is volledig geïmplementeerd (766 regels).

---

## 9. RBAC — ROLLEN EN PERMISSIES

Definitie in `class-gs-capabilities.php` (WordPress plugin).
Format: WP capabilities per custom rol.

### Admin
- Heeft altijd toegang tot alles (implicit)
- Geen restricties

### Monteur
| Toestemming | Beschrijving |
|---|---|
| workorders.read | Werkorders bekijken |
| workorders.update | Werkorder bijwerken (status, notities) |
| timetracking.* | Eigen tijd registreren |
| stock.read | Voorraad bekijken |
| vehicles.read | Voertuigen bekijken |

### Receptie
| Toestemming | Beschrijving |
|---|---|
| customers.* | Klanten volledig beheren |
| vehicles.* | Voertuigen volledig beheren |
| workorders.* | Werkorders volledig beheren |
| appointments.* | Afspraken beheren |
| planning.* | Planning beheren |
| invoices.read | Facturen bekijken |
| notifications.read | Notificaties bekijken |

### Boekhouding
| Toestemming | Beschrijving |
|---|---|
| invoices.* | Facturen volledig beheren |
| payments.* | Betalingen verwerken |
| reports.* | Rapporten genereren |
| coda.* | CODA bank imports |
| peppol.* | Peppol e-facturatie |

---

## 10. NOTIFICATIE WORKFLOW

```
Event in systeem (order.created, invoice.sent, etc.)
  |
  v
NotificationService::send()
  |
  v
Email template ophalen (EmailTemplateController)
  |
  v
PHPMailer verstuurt email
  |
  v
Log opgeslagen in notifications_log
  - status: SENT of FAILED
  - sent_at: timestamp
```

### Event types (meest gebruikt)
| Event | Wanneer | Ontvanger |
|---|---|---|
| workorder.created | Nieuwe werkorder | Admin/receptie |
| workorder.status_changed | Status gewijzigd | Klant + intern |
| order.created | Bestelling geplaatst | Intern |
| order.delivered | Levering ontvangen | Monteur + intern |
| invoice.sent | Factuur verstuurd | Klant |
| invoice.paid | Factuur betaald | Boekhouding |
| revision.requested | Revisie aangevraagd | Klant |
| revision.approved | Revisie goedgekeurd | Monteur |

---

## 11. CARPASS WORKFLOW

```
1. Voertuig ingevoerd met nummerplaat
2. CarPassController roept CarPassService aan
3. CarPassService maakt API call naar Belgische CarPass service
4. Voertuig history teruggestuurd (onderhoud, APK, schade)
5. Informatie getoond in werkorder detail
```

---

## 12. WORDPRESS PLUGIN ARCHITECTUUR

Alle workflows draaien in de WordPress plugin (`garage-system/` v1.3.4).
Plugin locatie: `/var/www/wordpress/wp-content/plugins/garage-system/`

### Implementatie per workflow

| Workflow | Plugin Controller | Plugin Service |
|---|---|---|
| Werkorder statusflow | `class-gs-controller-workorders.php` | `class-gs-service-workorder-status.php` |
| Bestelling flow | `class-gs-controller-orders.php` | `class-gs-service-order.php` |
| Factuur flow | `class-gs-controller-invoices.php` | `class-gs-service-invoice-pdf.php` |
| Revisie flow | `class-gs-controller-workorder-revisions.php` | — |
| CODA import | `class-gs-controller-cashbook.php` | `class-gs-service-coda.php` |
| Automations | `class-gs-controller-automation.php` | `class-gs-service-automation.php` |
| Notificaties | `class-gs-controller-notifications.php` | `class-gs-service-notification.php` |
| Google Calendar | `class-gs-controller-planning.php` | `class-gs-service-google-calendar.php` |
| Klanten portaal | `class-gs-controller-portal.php` | `class-gs-shortcode-portal.php` |
| CarPass | `class-gs-controller-carpass.php` | `class-gs-service-carpass.php` |

### Plugin architectuurlaag
```
React Admin UI (admin/src/)
  → WP REST API (/wp-json/garage/v1/*)
    → Controllers (includes/Controllers/)
      → Services (includes/Services/)
        → GS_Meta_Fields (validatie/sanitize 21 entiteiten)
          → GS_Database (PDO → garagepro DB, 63 tabellen + 7 views)
```

---

**Workflow Documentatie — Februari 2026 · WordPress Plugin garage-system v1.3.4**
