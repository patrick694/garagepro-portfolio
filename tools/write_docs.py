#!/usr/bin/env python3
"""Script om de 4 documentatiebestanden te herschrijven als AI crash-recovery leidraad."""

import os

BASE = '/var/www/garagepro'

# ============================================================
# README.md
# ============================================================
README = r"""# GARAGEPRO - Backend

> **AI CRASH-RECOVERY LEIDRAAD** — Dit bestand is het startpunt voor elke nieuwe AI-sessie na een crash of herstart.
> Lees ook: ERD.md (database structuur), SETUP.md (installatietips + tools), WORKFLOW.md (statussen + processen).

---

## PROJECT IDENTITEIT

| Eigenschap | Waarde |
|---|---|
| Project | GaragePro — Garage Management Systeem |
| Productie URL | https://garagepro.local |
| Root directory | /var/www/garagepro/ |
| Backend entry point | /var/www/garagepro/public/index.php |
| Frontend (gebouwd) | /var/www/garagepro/frontend/assets/ |
| Klanten portaal | /var/www/garagepro/frontend/portaal/ |
| Database | MySQL/MariaDB, database naam: garagepro |
| Taal | PHP 8.x — custom MVC, GEEN Laravel/Symfony |
| Auth | JWT tokens, custom AuthMiddleware |
| RBAC | 4 rollen: admin, monteur, receptie, boekhouding |
| Migraties | 17 (v1→v17), laatste: migration_v17_bidirectional_workflow.sql |

---

## ARCHITECTUUR OVERZICHT

```
public/index.php          ← Enige entry point. ALLE 400+ routes staan hier in setupRoutes()
src/Config/              ← Config.php, Permissions.php (RBAC matrix)
src/Controllers/         ← HTTP handlers. ~45 controllers. Meeste extenden ResourceController
src/Services/            ← Business logic (CarPass, Peppol, Sepay, Google Calendar, etc.)
src/Repositories/        ← Data access via PDO, GenericRepository als basis
src/Models/              ← DTOs/Entities
src/Validators/          ← Input validatie
src/Adapters/            ← Externe API koppelingen (leveranciers)
src/Events/              ← Event systeem
src/Middleware/          ← Auth, CORS, etc.
database/                ← 17 migratie SQL bestanden
frontend/                ← Vite-gebouwde frontend (niet bewerken, is gecompileerd)
tools/                   ← Hulpscripts, Python importtools (writable directory 777)
```

### Kernprincipe: ResourceController
`src/Controllers/ResourceController.php` is de abstracte basisklasse die automatisch CRUD
biedt via `GenericRepository`. Properties die je instelt:
- `$table` — tabelnaam
- `$allowedColumns` — welke kolommen mogen worden ingesteld
- `$searchColumns` — zoekkolommen
- `$filterableColumns` — filterbare kolommen

~80% van de controllers erven hier van. Dit is de reden dat de codebase zo compact is.

---

## HUIDIGE STATUS (productieanalyse februari 2026)

### WERKENDE MODULES (32+)

| # | Module | Controller | Opmerking |
|---|---|---|---|
| 1 | Authenticatie | AuthController | login/refresh/logout/profiel |
| 2 | Klanten | CustomerController | volledige CRUD + zoeken |
| 3 | Voertuigen | VehicleController | + koppeling aan klant |
| 4 | Werkorders | WorkorderController | CRUD + statusbeheer |
| 5 | Bestellingen | OrderController | + order items |
| 6 | Leveranciers | SupplierController | + credentials |
| 7 | Facturen | InvoiceController | + PDF generatie |
| 8 | Factuurregel | InvoiceItemController | |
| 9 | Planning | PlanningController | agenda items |
| 10 | Voorraad | StockController | stock items + movements |
| 11 | Google Agenda | GoogleCalendarController | OAuth + sync |
| 12 | Gmail | GmailController | OAuth + versturen |
| 13 | Notificaties | NotificationController | email logs |
| 14 | Klanten portaal | CustomerPortalController | extern toegangsportaal |
| 15 | CarPass | CarPassController | voertuig history API |
| 16 | Peppol | PeppolController | e-facturatie netwerk |
| 17 | Sepay | SepayController | betaallink integratie |
| 18 | Rapportage | ReportController | statistieken + exports |
| 19 | Instellingen | SettingsController | bedrijfsinstellingen |
| 20 | Gebruikers | UserController | RBAC gebruikersbeheer |
| 21 | Rollen | RoleController | roldefinities |
| 22 | Merken | BrandController | voertuigmerken |
| 23 | Modellen | ModelController | voertuigmodellen |
| 24 | Categorieën | CategoryController | onderdelen categorieën |
| 25 | Documenten | DocumentController | uploads + beheer |
| 26 | Afspraken | AppointmentController | klantenafspraken |
| 27 | Tijdregistratie | TimeTrackingController | monteur tijdschrijven |
| 28 | Activiteitenlog | ActivityLogController | audit trail |
| 29 | Email templates | EmailTemplateController | aanpasbare mails |
| 30 | Webhook | WebhookController | leverancier callbacks |
| 31 | Betaling | PaymentController | Sepay betalingen |
| 32 | Dashboard | DashboardController | statistieken widget |

---

### KAPOT — ONTBREKENDE CONTROLLERS (**routes bestaan, PHP-bestand NIET**)

> **KRITIEK**: Deze ontbrekende controllers veroorzaken 500-errors op alle bijbehorende routes.

| Controller | Route prefix | Impact |
|---|---|---|
| `AutocompleteController` | /api/v1/autocomplete/* | **ALLE dropdown-velden in de UI zijn kapot** |
| `StatusController` | /api/v1/statuses/* | **Statusbeheer via API werkt niet** |
| `WorkorderRevisionController` | /api/v1/workorder-revisions/* | **Bidirectionele workflow (v17) werkt niet** |

**Oplossing** (prioriteit): Maak deze 3 bestanden aan in `src/Controllers/`.
- `AutocompleteController`: zoek klanten, voertuigen, onderdelen voor autocomplete endpoints
- `StatusController`: retourneer beschikbare statussen per entiteit (werkorder, factuur, bestelling)
- `WorkorderRevisionController`: CRUD op `workorder_revisions` tabel (v17 DB al klaar)

---

### DOOD CODE — CONTROLLERS ZONDER ROUTES (code bestaat, maar niet bereikbaar)

| Controller | Grootte | Functie |
|---|---|---|
| `ImportController` | 701 regels | Bulk import van klanten/voertuigen/werkorders |
| `LinkController` | 513 regels | QR/links voor werkorders |
| `CrossReferenceController` | 497 regels | Onderdelen kruisreferentie |
| `AutomationController` | 368 regels | Automatiseringsregels |
| `CodaController` | 295 regels | CODA bankbestand import |
| `InAppNotificationController` | 137 regels | In-app notificaties |
| `WorkorderCostController` | 93 regels | Kostenregistratie per werkorder |
| `DivController` | 92 regels | Diversen |

**Oplossing**: Routes toevoegen in `public/index.php` in de `setupRoutes()` functie.

---

### ONTBREKENDE VALIDATOR

- `WerkorderValidator` bestaat NIET — werkorders worden niet server-side gevalideerd voor opslaan

---

## SERVICES (allemaal geimplementeerd, productierijp)

| Service | Grootte | Functie |
|---|---|---|
| CarPassService | 928 regels | Belgische voertuig history API |
| SepayService | 800 regels | Betaallinks + betalingsverificatie |
| AutomationService | 766 regels | Automatiseringsregels engine |
| NotificationService | 737 regels | Email + notificaties versturen |
| CodaService | 619 regels | CODA banktransactie parsing |
| InvoiceEmailService | 598 regels | Facturen per email + PDF |
| PeppolService | 585 regels | Peppol e-facturatie netwerk |
| GoogleCalendarService | 509 regels | Google Calendar OAuth + sync |

---

## ARCHITECTUURPROBLEMEN (bekende technische schuld)

| Probleem | Bestand | Gevolg |
|---|---|---|
| Alle 400+ routes in 1 bestand | public/index.php | Onbeheersbaar, moeilijk te debuggen |
| Business logic in controller | WorkorderController.php (368 regels) | Testen + uitbreiden moeilijk |
| Ontbrekende WerkorderValidator | — | Geen serverside validatie werkorders |
| Geen async/message queue | — | Lange sync operaties (Peppol, CarPass) |

### Prioriteit verbeteringen (roadmap)
1. **Nu (kritiek)**: Maak 3 ontbrekende controllers aan
2. **Korte termijn**: Routes splitsen in meerdere bestanden per module
3. **Middellange termijn**: WorkorderController refactoren + WerkorderValidator aanmaken
4. **Lange termijn**: Message queue voor async operaties (Peppol/CarPass/email)

---

## DATABASE MIGRATIES STATUS

| Bestand | Inhoud | Status |
|---|---|---|
| docker_init.sql | Basis tabellen | OK |
| schema_v2.sql | Herziene basis | OK |
| migration_v3.sql | Extra velden | OK |
| migration_v4_google_calendar.sql | Google Calendar oauth | OK |
| migration_v10_data_integrity.sql | FK constraints | OK |
| migration_v11_company_settings.sql | Bedrijfsinstellingen | OK |
| migration_v12_gdpr_columns.sql | GDPR velden | OK |
| migration_v13_customer_portal.sql | Klanten portaal | OK |
| migration_v14_coda_bank_import.sql | CODA import | OK |
| migration_v15_foreign_keys.sql | Extra FK constraints | OK |
| migration_v16_notifications_email.sql | Email notifications | OK |
| migration_v17_bidirectional_workflow.sql | Revisie workflow | DB klaar, controller ONTBREEKT |

---

## RBAC — ROLLEN EN RECHTEN

Gedefinieerd in `src/Config/Permissions.php`.

| Rol | Toegang |
|---|---|
| **admin** | Alles (implicit, geen restricties) |
| **monteur** | Werkorders lezen/uitvoeren, tijdschrijven |
| **receptie** | Klanten, werkorders aanmaken/bewerken, planning, afspraken |
| **boekhouding** | Facturen, betalingen, rapporten, CODA import |

Patroon in permissions: `'resource.action' => ['rol1', 'rol2']`

---

## OMGEVING EN CONFIGURATIE

```
/var/www/garagepro/.env          <- Niet in git, bevat echte credentials
APP_ENV=production
DB_HOST=localhost
DB_NAME=garagepro
DB_USER=garagepro_user
DB_PASSWORD=***
JWT_SECRET=***
FRONTEND_URL=https://garagepro.local
MAIL_*=smtp instellingen
GOOGLE_CLIENT_ID=***
GOOGLE_CLIENT_SECRET=***
SEPAY_*=betaal API credentials
CARPASS_*=CarPass API credentials
PEPPOL_*=Peppol netwerk credentials
```

---

## SNELLE REFERENTIE VOOR AI-SESSIES

### Als je niet weet wat er kapot is:
1. Controleer de 3 ontbrekende controllers: `AutocompleteController`, `StatusController`, `WorkorderRevisionController`
2. Check `public/index.php` — alle routes staan hier (setupRoutes functie)
3. Check `src/Controllers/` voor beschikbare controllers
4. Database: `SHOW TABLES;` + controleer `workorder_revisions` tabel (v17)

### Als je een nieuwe feature wilt toevoegen:
1. Maak Controller aan in `src/Controllers/` — extend `ResourceController` voor CRUD
2. Voeg routes toe in `public/index.php` in `setupRoutes()`
3. Voeg permissions toe in `src/Config/Permissions.php`
4. Voeg validator toe in `src/Validators/` (optioneel maar aanbevolen)

### Nuttige debug commando's:
```bash
# Alle routes bekijken
grep "addRoute\|addProtectedRoute" /var/www/garagepro/public/index.php | head -50

# Database tabellen
mysql -u garagepro_user -p garagepro -e "SHOW TABLES;"

# Logs bekijken
tail -f /var/www/garagepro/logs/app.log
tail -f /var/log/apache2/error.log

# Controllers oplijsten
ls /var/www/garagepro/src/Controllers/
```

---

## BEKENDE PROBLEMEN EN OPLOSSINGEN

| Probleem | Oorzaak | Oplossing |
|---|---|---|
| 500 op /api/v1/autocomplete/* | AutocompleteController ontbreekt | Maak controller aan |
| 500 op /api/v1/statuses/* | StatusController ontbreekt | Maak controller aan |
| 500 op /api/v1/workorder-revisions/* | WorkorderRevisionController ontbreekt | Maak controller aan |
| 404 op alle API calls | mod_rewrite niet actief | `sudo a2enmod rewrite && sudo systemctl restart apache2` |
| DB connectie mislukt | .env credentials fout | Check .env, check MySQL service |
| Permission denied logs/ | www-data eigenaarschap | `sudo chown -R www-data:www-data /var/www/garagepro/logs` |
| mmdc kan .mmd niet lezen | Snap-beperking op /var/www | Kopieer .mmd naar ~/ en run mmdc daar |
| PDF export leeg | mmdc PDF bug | Gebruik LibreOffice: `libreoffice --headless --convert-to pdf ~/file.png --outdir ~/` |

---

**GaragePro Backend — Laatste analyse: Februari 2026**
**Geschreven als crash-recovery leidraad voor AI-sessies na VS Code herstart**
"""

# ============================================================
# ERD.md
# ============================================================
ERD = r"""# GARAGEPRO - Entity Relationship Diagram (ERD)

> **AI CRASH-RECOVERY LEIDRAAD** — Volledige database structuur na 17 migraties.
> Database naam: `garagepro`. Basis schema: `database/schema_v2.sql`.
> Laatste migratie: `migration_v17_bidirectional_workflow.sql`.

---

## 1. ALLE TABELLEN OVERZICHT

| Tabel | Functie | Sleutelkolommen |
|---|---|---|
| customers | Klanten | id, name, email, phone, is_active |
| vehicles | Voertuigen | id, customer_id, license_plate, make, model, vin |
| workorders | Werkorders | id, customer_id, vehicle_id, status, assigned_to |
| workorder_revisions | Revisies bidirectioneel (v17) | id, workorder_id, status, reason, requested_by |
| orders | Bestellingen bij leveranciers | id, workorder_id, supplier_id, status |
| order_items | Bestelregels | id, order_id, part_code, quantity, unit_price |
| invoices | Facturen | id, workorder_id, customer_id, status, total_amount |
| invoice_items | Factuurregels | id, invoice_id, description, quantity, unit_price |
| suppliers | Leveranciers | id, name, email, type, is_active |
| supplier_credentials | API credentials | id, supplier_id, api_key, api_endpoint, token_expires_at |
| stock_items | Voorraad | id, part_code, part_name, quantity, minimum_quantity |
| stock_movements | Voorraad mutaties | id, stock_id, type, quantity, reference_type, reference_id |
| users | Gebruikers | id, name, email, role, is_active |
| planning | Planningsitems | id, workorder_id, user_id, start_time, end_time |
| appointments | Klantafspraken | id, customer_id, vehicle_id, scheduled_at |
| notifications_log | Notificatielog | id, event_type, channel, status, reference_type, reference_id |
| email_templates | Email templates | id, name, subject, body, variables |
| company_settings | Bedrijfsinstellingen (v11) | id, key, value |
| google_calendar_tokens | Google OAuth tokens (v4) | id, user_id, access_token, refresh_token, expires_at |
| coda_imports | CODA bankimport (v14) | id, filename, imported_at, transaction_count |
| coda_transactions | CODA transacties (v14) | id, import_id, amount, date, description, matched_invoice_id |
| customer_portal_tokens | Portaal tokens (v13) | id, customer_id, token, expires_at |
| activity_log | Audit trail | id, user_id, action, entity_type, entity_id, created_at |
| time_tracking | Tijdregistratie | id, workorder_id, user_id, started_at, ended_at, minutes |

---

## 2. ENTITEIT RELATIES

```
customers (1) ──────────────────── (M) workorders
                                         │
                                         ├── (M) workorder_revisions  [v17]
                                         │
                                         ├── (M) orders
                                         │         └── (M) order_items
                                         │
                                         ├── (M) invoices
                                         │         └── (M) invoice_items
                                         │
                                         └── (M) planning
                                                   └── (1) users (assigned_to)

customers (1) ──────────────────── (M) vehicles
customers (1) ──────────────────── (M) appointments
customers (1) ──────────────────── (M) customer_portal_tokens  [v13]

suppliers (1) ──────────────────── (1) supplier_credentials
suppliers (1) ──────────────────── (M) orders

stock_items (1) ─────────────────── (M) stock_movements

users (1) ───────────────────────── (M) time_tracking
users (1) ───────────────────────── (M) google_calendar_tokens  [v4]

coda_imports (1) ────────────────── (M) coda_transactions  [v14]
```

---

## 3. STATUS WAARDEN PER ENTITEIT

### Werkorder statussen
```
OPEN            ← Nieuw aangemeld
IN_PROGRESS     ← Monteur begonnen
WAITING_PARTS   ← Wachten op onderdelen
WAITING_APPROVAL ← Wacht op goedkeuring klant
COMPLETED       ← Werk klaar
INVOICED        ← Gefactureerd
CANCELLED       ← Geannuleerd
```

### Factuur statussen (Belgisch patroon)
```
concept         ← Opgesteld, nog niet verstuurd
open            ← Verstuurd, niet betaald
betaald         ← Betaald (Sepay of manueel)
vervallen       ← Vervaldatum overschreden
geannuleerd     ← Geannuleerd
```

### Bestelling statussen
```
CONCEPT         ← Aangemaakt maar niet bevestigd
ORDERED         ← Geplaatst bij leverancier
CONFIRMED       ← Leverancier bevestigd
SHIPPED         ← Onderweg
DELIVERED       ← Ontvangen
CANCELLED       ← Geannuleerd
```

### Revisie statussen (v17 — workorder_revisions)
```
pending         ← Revisie aangevraagd, wacht goedkeuring
approved        ← Goedgekeurd door klant/receptie
rejected        ← Afgewezen
auto_approved   ← Automatisch goedgekeurd (timeout)
```

### Revisie redenen (v17)
```
extra_damage_found      ← Extra schade gevonden
parts_unavailable       ← Onderdeel niet beschikbaar
additional_work_needed  ← Extra werk nodig
customer_request        ← Klantverzoek
estimate_adjustment     ← Aanpassing schatting
```

### Notificatie statussen
```
PENDING     ← Wacht op verwerking
SENT        ← Verstuurd
DELIVERED   ← Bevestigd ontvangen
FAILED      ← Mislukt
```

### Notificatie kanalen
```
EMAIL
SMS (toekomst)
IN_APP
```

---

## 4. DETAIL PER HOOFDTABEL

### customers
```sql
id              INT AUTO_INCREMENT PRIMARY KEY
name            VARCHAR(255) NOT NULL
email           VARCHAR(255) UNIQUE
phone           VARCHAR(50)
address         TEXT
city            VARCHAR(100)
postal_code     VARCHAR(20)
vat_number      VARCHAR(50)       -- BTW nummer (GDPR v12)
is_active       TINYINT DEFAULT 1
gdpr_consent    TINYINT DEFAULT 0  -- GDPR (v12)
gdpr_consent_at TIMESTAMP NULL    -- GDPR (v12)
created_at      TIMESTAMP DEFAULT CURRENT_TIMESTAMP
updated_at      TIMESTAMP
```

### vehicles
```sql
id              INT AUTO_INCREMENT PRIMARY KEY
customer_id     INT NOT NULL (FK -> customers.id CASCADE)
license_plate   VARCHAR(20) UNIQUE
make            VARCHAR(100)
model           VARCHAR(100)
year            INT
vin             VARCHAR(50)
mileage         INT
fuel_type       ENUM('benzine','diesel','elektrisch','hybride','lpg')
color           VARCHAR(50)
created_at      TIMESTAMP
updated_at      TIMESTAMP
```

### workorders
```sql
id              INT AUTO_INCREMENT PRIMARY KEY
customer_id     INT NOT NULL (FK -> customers.id)
vehicle_id      INT NOT NULL (FK -> vehicles.id)
status          ENUM('OPEN','IN_PROGRESS','WAITING_PARTS','WAITING_APPROVAL','COMPLETED','INVOICED','CANCELLED')
priority        ENUM('LOW','NORMAL','HIGH','URGENT') DEFAULT 'NORMAL'
assigned_to     INT NULL (FK -> users.id)
description     LONGTEXT
diagnosis       LONGTEXT
work_performed  LONGTEXT
estimated_hours DECIMAL(8,2)
actual_hours    DECIMAL(8,2)
estimated_cost  DECIMAL(10,2)
total_cost      DECIMAL(10,2)
supplier_order_count INT DEFAULT 0
expected_completion DATE
completed_at    TIMESTAMP NULL
created_at      TIMESTAMP
updated_at      TIMESTAMP
```

### workorder_revisions (v17 — bidirectionele workflow)
```sql
id              INT AUTO_INCREMENT PRIMARY KEY
workorder_id    INT NOT NULL (FK -> workorders.id CASCADE)
status          ENUM('pending','approved','rejected','auto_approved') DEFAULT 'pending'
reason          ENUM('extra_damage_found','parts_unavailable','additional_work_needed','customer_request','estimate_adjustment')
description     TEXT
requested_by    INT (FK -> users.id)
approved_by     INT NULL (FK -> users.id)
original_estimate DECIMAL(10,2)
revised_estimate  DECIMAL(10,2)
auto_approve_at TIMESTAMP NULL   -- automatisch goedkeuren na X uur
created_at      TIMESTAMP
updated_at      TIMESTAMP
```
> **NOTA**: Tabel bestaat (v17 migratie uitgevoerd), maar `WorkorderRevisionController` ontbreekt!

### orders
```sql
id              INT AUTO_INCREMENT PRIMARY KEY
workorder_id    INT NOT NULL (FK -> workorders.id CASCADE)
supplier_id     INT NOT NULL (FK -> suppliers.id RESTRICT)
status          ENUM('CONCEPT','ORDERED','CONFIRMED','SHIPPED','DELIVERED','CANCELLED')
total_price     DECIMAL(10,2)
expected_delivery DATE
supplier_reference VARCHAR(100)
tracking_number VARCHAR(100)
notes           TEXT
created_at      TIMESTAMP
updated_at      TIMESTAMP
```

### order_items
```sql
id              INT AUTO_INCREMENT PRIMARY KEY
order_id        INT NOT NULL (FK -> orders.id CASCADE)
part_code       VARCHAR(100)
part_name       VARCHAR(255)
quantity        INT NOT NULL
unit_price      DECIMAL(10,2)
total_price     DECIMAL(10,2)
created_at      TIMESTAMP
```

### invoices
```sql
id              INT AUTO_INCREMENT PRIMARY KEY
workorder_id    INT NULL (FK -> workorders.id)
customer_id     INT NOT NULL (FK -> customers.id)
invoice_number  VARCHAR(50) UNIQUE
status          ENUM('concept','open','betaald','vervallen','geannuleerd')
subtotal        DECIMAL(10,2)
vat_amount      DECIMAL(10,2)
total_amount    DECIMAL(10,2)
vat_rate        DECIMAL(5,2) DEFAULT 21.00
due_date        DATE
paid_at         TIMESTAMP NULL
payment_method  VARCHAR(50)
sepay_payment_id VARCHAR(100) NULL    -- Sepay koppeling
peppol_sent_at  TIMESTAMP NULL        -- Peppol e-facturatie
notes           TEXT
created_at      TIMESTAMP
updated_at      TIMESTAMP
```

### suppliers
```sql
id              INT AUTO_INCREMENT PRIMARY KEY
name            VARCHAR(255) UNIQUE NOT NULL
email           VARCHAR(255)
phone           VARCHAR(50)
contact_person  VARCHAR(100)
address         TEXT
type            VARCHAR(50)
avg_delivery_days INT DEFAULT 3
is_active       TINYINT DEFAULT 1
created_at      TIMESTAMP
updated_at      TIMESTAMP
```

### supplier_credentials
```sql
id              INT AUTO_INCREMENT PRIMARY KEY
supplier_id     INT NOT NULL UNIQUE (FK -> suppliers.id CASCADE)
api_key         TEXT
api_endpoint    VARCHAR(500)
auth_token      TEXT
token_expires_at TIMESTAMP NULL
username        VARCHAR(100)
password_encrypted TEXT
is_active       TINYINT DEFAULT 1
updated_at      TIMESTAMP
```

### stock_items
```sql
id              INT AUTO_INCREMENT PRIMARY KEY
part_code       VARCHAR(100) UNIQUE NOT NULL
part_name       VARCHAR(255) NOT NULL
category        VARCHAR(100)
quantity        INT DEFAULT 0
minimum_quantity INT DEFAULT 0
unit_cost       DECIMAL(10,2)
location        VARCHAR(100)
supplier_id     INT NULL (FK -> suppliers.id SET NULL)
last_updated    TIMESTAMP
created_at      TIMESTAMP
```

### stock_movements
```sql
id              INT AUTO_INCREMENT PRIMARY KEY
stock_id        INT NOT NULL (FK -> stock_items.id CASCADE)
quantity        INT NOT NULL
type            ENUM('IN','OUT','ADJUSTMENT')
reference_type  VARCHAR(50)   -- 'order', 'workorder', 'manual'
reference_id    INT NULL
created_by      INT (FK -> users.id)
notes           TEXT
created_at      TIMESTAMP
```

### users
```sql
id              INT AUTO_INCREMENT PRIMARY KEY
name            VARCHAR(255) NOT NULL
email           VARCHAR(255) UNIQUE NOT NULL
password        VARCHAR(255) NOT NULL  -- bcrypt
role            ENUM('admin','monteur','receptie','boekhouding')
is_active       TINYINT DEFAULT 1
last_login      TIMESTAMP NULL
created_at      TIMESTAMP
updated_at      TIMESTAMP
```

### notifications_log (v16)
```sql
id              INT AUTO_INCREMENT PRIMARY KEY
recipient_email VARCHAR(255)
recipient_phone VARCHAR(50) NULL
event_type      VARCHAR(100)   -- 'order.created', 'invoice.sent', etc.
subject         VARCHAR(500)
body            LONGTEXT
channel         ENUM('EMAIL','SMS','IN_APP') DEFAULT 'EMAIL'
status          ENUM('PENDING','SENT','DELIVERED','FAILED') DEFAULT 'PENDING'
reference_type  VARCHAR(50)
reference_id    INT NULL
error_message   TEXT NULL
sent_at         TIMESTAMP NULL
created_at      TIMESTAMP
```

### company_settings (v11)
```sql
id              INT AUTO_INCREMENT PRIMARY KEY
key             VARCHAR(100) UNIQUE NOT NULL
value           LONGTEXT
type            VARCHAR(20) DEFAULT 'string'
updated_at      TIMESTAMP
```
> Slaat bedrijfsnaam, logo, BTW-nummer, bankrekeningnummer, Peppol-ID, etc. op.

---

## 5. RELATIE OVERVIEW (Cardinality)

| Relatie | Type | FK | Cascade |
|---|---|---|---|
| customers → workorders | 1:M | workorders.customer_id | CASCADE |
| customers → vehicles | 1:M | vehicles.customer_id | CASCADE |
| customers → invoices | 1:M | invoices.customer_id | RESTRICT |
| vehicles → workorders | 1:M | workorders.vehicle_id | RESTRICT |
| workorders → workorder_revisions | 1:M | workorder_revisions.workorder_id | CASCADE |
| workorders → orders | 1:M | orders.workorder_id | CASCADE |
| workorders → invoices | 1:1 | invoices.workorder_id | SET NULL |
| orders → order_items | 1:M | order_items.order_id | CASCADE |
| invoices → invoice_items | 1:M | invoice_items.invoice_id | CASCADE |
| suppliers → orders | 1:M | orders.supplier_id | RESTRICT |
| suppliers → supplier_credentials | 1:1 | supplier_credentials.supplier_id | CASCADE |
| suppliers → stock_items | 1:M | stock_items.supplier_id | SET NULL |
| stock_items → stock_movements | 1:M | stock_movements.stock_id | CASCADE |
| users → workorders | 1:M | workorders.assigned_to | SET NULL |

---

## 6. NORMALISATIE

- **1NF**: Atomaire attributen, geen multivalued kolommen
- **2NF**: Alle niet-sleutelattributen volledig afhankelijk van PK
- **3NF**: Geen transitieve afhankelijkheden
- Uitzonderingen: `company_settings` is EAV patroon (key-value), bewust gekozen voor flexibiliteit

---

## 7. DATABASE TOEGANG

```bash
# Verbinden
mysql -u garagepro_user -p garagepro

# Tabellen bekijken
SHOW TABLES;

# Kolommen bekijken
DESCRIBE workorders;

# Migraties handmatig uitvoeren
mysql -u garagepro_user -p garagepro < /var/www/garagepro/database/migration_v17_bidirectional_workflow.sql
```

---

**ERD Documentatie — Bijgewerkt februari 2026 na 17 migraties**
"""

# ============================================================
# SETUP.md
# ============================================================
SETUP = r"""# GARAGEPRO - Setup & Installatiegids

> **AI CRASH-RECOVERY LEIDRAAD** — Installatieinfo, bekende toolproblemen en omgevingsdetails.

---

## OMGEVING SPECIFICATIES

| Onderdeel | Versie/Detail |
|---|---|
| OS | Zorin OS 18 (Ubuntu 22.04 basis) |
| Webserver | Apache2 |
| PHP | 8.x met OPcache |
| Database | MySQL/MariaDB |
| Composer | 2.x |
| Frontend build | Vite (gebouwde output in frontend/assets/) |
| Diagram tool | mmdc via snap (mermaid-cli v11.10.1) |
| PDF conversie | LibreOffice headless |

---

## 1. PRODUCTIE SERVER SETUP (huidige configuratie)

### Locatie
- Root: `/var/www/garagepro/`
- Web root (Apache DocumentRoot): `/var/www/garagepro/public/`
- Productie URL: https://garagepro.local

### Bestandseigenaarschap
```bash
# Bestanden zijn eigendom van www-data (webserver)
# Let op: /var/www/garagepro is NIET volledig schrijfbaar voor normale gebruiker
# Enkel tools/ directory is writable (chmod 777)

# Als je iets moet schrijven in /var/www/garagepro:
sudo chown -R www-data:www-data /var/www/garagepro
# Of tijdelijk voor jou:
sudo chown -R $USER:$USER /var/www/garagepro
```

---

## 2. NIEUWE INSTALLATIE (verse server)

### 2.1 Systeem packages
```bash
sudo apt update && sudo apt upgrade -y
sudo apt install -y apache2

# Apache modules activeren
sudo a2enmod rewrite headers deflate expires
sudo systemctl restart apache2
```

### 2.2 PHP 8.x
```bash
sudo apt install -y php8.2-fpm php8.2-cli php8.2-common
sudo apt install -y php8.2-mysql php8.2-pdo php8.2-curl
sudo apt install -y php8.2-json php8.2-xml php8.2-mbstring
sudo apt install -y libapache2-mod-php8.2
sudo a2enmod php8.2
sudo systemctl restart apache2
```

### 2.3 MariaDB
```bash
sudo apt install -y mariadb-server mariadb-client
sudo mysql_secure_installation
sudo systemctl enable mariadb
```

### 2.4 Database aanmaken
```bash
sudo mysql -u root -e "
CREATE DATABASE garagepro CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'garagepro_user'@'localhost' IDENTIFIED BY 'STERK_WACHTWOORD';
GRANT ALL PRIVILEGES ON garagepro.* TO 'garagepro_user'@'localhost';
FLUSH PRIVILEGES;
"
```

### 2.5 Schema importeren (in volgorde!)
```bash
cd /var/www/garagepro

# Basis schema
mysql -u garagepro_user -p garagepro < database/schema_v2.sql

# Dan alle migraties IN VOLGORDE
mysql -u garagepro_user -p garagepro < database/migration_v3.sql
mysql -u garagepro_user -p garagepro < database/migration_v4_google_calendar.sql
mysql -u garagepro_user -p garagepro < database/migration_v10_data_integrity.sql
mysql -u garagepro_user -p garagepro < database/migration_v11_company_settings.sql
mysql -u garagepro_user -p garagepro < database/migration_v12_gdpr_columns.sql
mysql -u garagepro_user -p garagepro < database/migration_v13_customer_portal.sql
mysql -u garagepro_user -p garagepro < database/migration_v14_coda_bank_import.sql
mysql -u garagepro_user -p garagepro < database/migration_v15_foreign_keys.sql
mysql -u garagepro_user -p garagepro < database/migration_v16_notifications_email.sql
mysql -u garagepro_user -p garagepro < database/migration_v17_bidirectional_workflow.sql

# Admin gebruiker aanmaken
mysql -u garagepro_user -p garagepro < database/seed_admin.sql
```

### 2.6 Composer
```bash
cd /var/www/garagepro
composer install --no-dev --optimize-autoloader
```

### 2.7 .env bestand
```bash
cp /var/www/garagepro/.env.example /var/www/garagepro/.env
# Bewerk met je credentials
nano /var/www/garagepro/.env
```

### 2.8 Apache VirtualHost
```bash
sudo cp /var/www/garagepro/config/garagepro.conf /etc/apache2/sites-available/
sudo a2ensite garagepro.conf
sudo apache2ctl configtest   # moet "Syntax OK" zeggen
sudo systemctl restart apache2
```

---

## 3. DOCKER SETUP (alternatief)

```bash
# docker-compose.yml staat in root
cd /var/www/garagepro
docker-compose up -d

# Database initialiseren in container
docker exec -i garagepro-db mysql -u root -proot garagepro < database/docker_init.sql
```

---

## 4. VERIFICATIE INSTALLATIE

### API health check
```bash
curl -s http://localhost/api/v1/health
# of
curl -X POST http://localhost/api/v1/auth/login \
  -H "Content-Type: application/json" \
  -d '{"email":"admin@garage.be","password":"admin123"}'
```

### Database check
```bash
mysql -u garagepro_user -p garagepro -e "SHOW TABLES;" | wc -l
# Verwacht: 20+ tabellen
```

### PHP check
```bash
php -m | grep -E "pdo|mysql|json|curl|mbstring|xml"
```

---

## 5. DIAGRAMMEN GENEREREN (Mermaid / mmdc)

### Installatie mmdc (snap)
```bash
sudo snap install mermaid-js
# of als het niet werkt:
sudo snap install node --channel=18/stable
npm install -g @mermaid-js/mermaid-cli
```

### KRITIEKE BEPERKING: Snap kan niet lezen van /var/www
mmdc is geinstalleerd via snap en heeft GEEN toegang tot `/var/www/` door snap sandbox.

**Werkwijze:**
```bash
# 1. Schrijf .mmd bestand naar home directory (of /tmp)
cp /var/www/garagepro/tools/mijndiagram.mmd ~/mijndiagram.mmd
# OF schrijf direct naar ~/

# 2. Genereer PNG vanuit home directory
mmdc -i ~/mijndiagram.mmd -o ~/mijndiagram.png -w 5120 -H 3840 --backgroundColor white

# 3. Resultaat staat in ~/
ls ~/mijndiagram.png
```

### PNG naar PDF converteren (LibreOffice methode)
```bash
# mmdc heeft een bug met PDF (eerste pagina leeg)
# Gebruik LibreOffice als oplossing:
libreoffice --headless --convert-to pdf ~/mijndiagram.png --outdir ~/
# Resultaat: ~/mijndiagram.pdf
```

### tools/ directory als schrijflocatie
```bash
# tools/ heeft chmod 777 — schrijf hier als je iets wil bewaren in het project
ls -la /var/www/garagepro/tools/
# drwxrwxrwx — volledig schrijfbaar
```

---

## 6. PHP CONFIGURATIE

### Aanpassen (productie)
```bash
sudo cp /var/www/garagepro/config/php.ini /etc/php/8.2/apache2/php.ini
sudo systemctl restart apache2
```

### Belangrijke PHP settings (productie)
```ini
display_errors = Off
log_errors = On
error_log = /var/www/garagepro/logs/php-errors.log
memory_limit = 256M
max_execution_time = 60
upload_max_filesize = 20M
post_max_size = 25M
```

---

## 7. LOGGING EN MONITORING

```bash
# Applicatielog
tail -f /var/www/garagepro/logs/app.log

# Apache error log
tail -f /var/log/apache2/error.log

# Apache access log
tail -f /var/log/apache2/access.log

# MySQL slow queries
tail -f /var/log/mysql/slow-query.log
```

---

## 8. BACKUP EN HERSTEL

### Database backup
```bash
# Volledige backup
mysqldump -u garagepro_user -p garagepro > ~/garagepro_backup_$(date +%Y%m%d).sql

# Alleen structuur (geen data)
mysqldump -u garagepro_user -p --no-data garagepro > ~/garagepro_schema.sql
```

### Database herstel
```bash
mysql -u garagepro_user -p garagepro < ~/garagepro_backup_20260216.sql
```

### Uploads backup
```bash
tar -czf ~/uploads_backup_$(date +%Y%m%d).tar.gz /var/www/garagepro/uploads/
```

---

## 9. PRODUCTIE CHECKLIST

- [ ] `.env` bestand bestaat en is correct geconfigureerd
- [ ] `JWT_SECRET` is random gegenereerd (32+ tekens)
- [ ] Database user heeft sterk wachtwoord
- [ ] HTTPS/SSL is actief (Let's Encrypt of eigen certificaat)
- [ ] CORS is geconfigureerd voor juiste frontend domain
- [ ] Email (SMTP) is geconfigureerd en getest
- [ ] Google OAuth credentials zijn ingesteld (Calendar + Gmail)
- [ ] Sepay credentials zijn ingesteld
- [ ] CarPass API key is ingesteld
- [ ] Peppol credentials zijn ingesteld
- [ ] Logs directory is schrijfbaar door www-data
- [ ] Uploads directory is schrijfbaar door www-data
- [ ] Alle 17 migraties zijn uitgevoerd
- [ ] Admin gebruiker is aangemaakt (seed_admin.sql)
- [ ] Apache mod_rewrite is actief

---

## 10. TROUBLESHOOTING

### 404 op API calls
```bash
sudo a2enmod rewrite
sudo systemctl restart apache2
# Check: is AllowOverride All ingesteld in VirtualHost?
```

### Database connectie mislukt
```bash
sudo systemctl status mysql
sudo netstat -an | grep 3306
# Check .env: DB_HOST, DB_NAME, DB_USER, DB_PASSWORD
```

### Permission denied
```bash
sudo chown -R www-data:www-data /var/www/garagepro/logs
sudo chown -R www-data:www-data /var/www/garagepro/uploads
chmod 755 /var/www/garagepro/logs
chmod 755 /var/www/garagepro/uploads
```

### PHP extensie ontbreekt
```bash
php -m | grep -E "pdo|mysql|json|curl"
sudo apt install -y php8.2-mysql php8.2-curl
sudo systemctl restart apache2
```

### mmdc werkt niet op /var/www bestanden
```bash
# Snap sandbox-beperking! Kopieer naar ~/ eerst:
cp /var/www/garagepro/tools/bestand.mmd ~/bestand.mmd
mmdc -i ~/bestand.mmd -o ~/bestand.png
```

### Composer autoload verouderd
```bash
cd /var/www/garagepro
composer dump-autoload --optimize
```

---

**Setup Guide — Bijgewerkt februari 2026**
"""

# ============================================================
# WORKFLOW.md
# ============================================================
WORKFLOW = r"""# GARAGEPRO - Werkprocessen & Statusdiagrammen

> **AI CRASH-RECOVERY LEIDRAAD** — Alle statusflows, werkprocessen en RBAC rollen.
> Lees ook README.md voor ontbrekende controllers die sommige flows onderbreken.

---

## 1. WERKORDER STATUSFLOW (primaire flow)

```
OPEN
  |
  | Monteur begint werk
  v
IN_PROGRESS
  |
  |--- Onderdelen nodig ---> WAITING_PARTS
  |                               |
  |                               | Onderdelen ontvangen
  |                               v
  |<----- Onderdelen klaar ------
  |
  |--- Klant goedkeuring nodig --> WAITING_APPROVAL
  |                                      |
  |                                      | Goedgekeurd
  |                                      v
  |<--------- Goedgekeurd --------------
  |
  v
COMPLETED
  |
  | Factuur aangemaakt + verstuurd
  v
INVOICED
  |
  | (einde normale flow)

--- Alternatief ---
Elke status --> CANCELLED (altijd mogelijk door admin/receptie)
```

### Status toelichtingen
| Status | Wie kan aanpassen | Beschrijving |
|---|---|---|
| OPEN | receptie, admin | Nieuw aangemelde werkorder |
| IN_PROGRESS | monteur, receptie, admin | Monteur actief bezig |
| WAITING_PARTS | monteur, receptie, admin | Bestelling geplaatst, wacht op levering |
| WAITING_APPROVAL | receptie, admin | Klant moet bijkomend werk goedkeuren |
| COMPLETED | monteur, receptie, admin | Technisch werk afgerond |
| INVOICED | boekhouding, admin | Factuur verstuurd |
| CANCELLED | admin, receptie | Geannuleerd |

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

### STATUS: Gedeeltelijk kapot
- Tabel `workorder_revisions` bestaat in database (v17 migratie uitgevoerd)
- `WorkorderRevisionController` ONTBREEKT — routes geven 500-error
- Oplossing: `src/Controllers/WorkorderRevisionController.php` aanmaken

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

```
concept         <- Aangemaakt, nog niet verstuurd
  |
  | Verstuurd naar klant (email + eventueel Peppol)
  v
open            <- Verstuurd, wacht op betaling
  |
  |--- Betaald (Sepay of manueel) ---> betaald
  |
  |--- Vervaldatum verstreken -------> vervallen
  |
  |--- Geannuleerd -----------------> geannuleerd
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

> **STATUS**: CodaController (295 regels) bestaat maar heeft GEEN routes!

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

> **STATUS**: AutomationController (368 regels) bestaat maar heeft GEEN routes!
> AutomationService is wel volledig geimplementeerd (766 regels).

---

## 9. RBAC — ROLLEN EN PERMISSIES

Definitie in `src/Config/Permissions.php`.
Format: `'resource.action' => ['toegelaten_rollen']`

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

## 12. ONTBREKENDE CONTROLLERS (WORKFLOW ONDERBROKEN)

| Controller | Onderbreekt | Prioriteit |
|---|---|---|
| `AutocompleteController` | Alle dropdown velden in UI | KRITIEK |
| `StatusController` | Statusoverzichten via API | HOOG |
| `WorkorderRevisionController` | Bidirectionele revisie flow (v17) | HOOG |
| `CodaController` | Bank import workflow | GEMIDDELD |
| `AutomationController` | Automatiseringsregels | GEMIDDELD |
| `ImportController` | Bulk data import | LAAG |

---

## 13. TECHNISCHE SCHULD EN VERBETERPLAN

### Huidig probleem: Monolithische routes
```
public/index.php bevat setupRoutes() met 400+ routes
→ Moeilijk onderhoudbaar
→ Conflicten bij teamwerk
```

### Aanbevolen aanpak: Route bestanden per module
```
src/Routes/
├── auth.php
├── customers.php
├── workorders.php
├── orders.php
├── invoices.php
├── suppliers.php
└── ...
```

### Huidig probleem: Logica in WorkorderController
```
WorkorderController.php (368 regels) bevat:
- Status transitions
- Email triggers
- Logging
→ Alles zou in WorkorderService moeten zitten
```

### Aanbevolen refactoring
```
WorkorderController → alleen HTTP handling (50-100 regels)
WorkorderService    → alle business logica
WorkorderValidator  → validatie (aanmaken!)
WorkorderRepository → data access
```

---

**Workflow Documentatie — Bijgewerkt februari 2026**
**Crashherstelgids voor AI-sessies na VS Code herstart**
"""

# Bestanden schrijven
files = {
    'README.md': README,
    'ERD.md': ERD,
    'SETUP.md': SETUP,
    'WORKFLOW.md': WORKFLOW,
}

for filename, content in files.items():
    filepath = os.path.join(BASE, filename)
    with open(filepath, 'w', encoding='utf-8') as f:
        f.write(content)
    lines = content.count('\n')
    print(f"OK: {filename} geschreven ({lines} regels)")

print("\nAlle 4 bestanden bijgewerkt!")
