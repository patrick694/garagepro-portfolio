# GARAGEPRO — REST API Documentatie

> Standalone PHP API (geen WordPress): 331 routes over 18 route-bestanden
> in `routes/`, allemaal onder `/api/v1/`. Auth: JWT Bearer (1u access +
> roterende refresh tokens), RBAC via `src/Config/Permissions.php`.
> Database: MariaDB, schema + migraties v3–v46 in `database/`
> (bron van waarheid: `database/migration_v*.sql`).
> Machineleesbaar: `openapi.yaml` dekt alle routes (bewaakt door
> `OpenApiCoverageTest`; genereer met `tools/generate_openapi.py`).

---

## Belgische wetgeving + werkbon-sync (v39/v40)

Volledig contract: `docs/BELGISCHE_WETGEVING.md`. Samenvatting:

- Peppol: `POST /peppol/validate|queue|retry|send/{invoiceId}`,
  `GET /peppol/ubl|status/{invoiceId}`, `GET /peppol/lookup?vat=BE…`,
  `POST|GET /peppol/incoming`, `GET /peppol/incoming/{id}`.
  Statussen: `queued | sent | delivered | failed`.
- Factuur wettelijk: `GET /invoices/{id}/legal` (tax_breakdown,
  legal_mentions, structured_reference, epc_payload, archive),
  `POST /invoices/{id}/credit-note`, `GET /invoices/archive-export`.
- Car-Pass: `GET /carpass/standard-terms`,
  `POST /carpass/queue|retry|submit/{workorderId}` (optionele body
  `{mileage, work_description}`; één idempotent pad dat observatie,
  statuscontrole en werkbeschrijving automatisch afrondt, dubbel →
  `duplicate:true`), `GET /carpass/workorder-status/{workorderId}`
  (met `status_label` en `description_pending`). Werkbon moet
  COMPLETED/INVOICED zijn; ongeldige km/ondernemingsnummer → 422.
  Zie `docs/BELGISCHE_WETGEVING.md` (GP-068/GP-069; live productie
  onbevestigd, GP-008 BLOCKED).
- Garageregister: `POST /garage-register/{id}/correction`,
  `GET /garage-register/export`.
- Audit: `GET /audit-log?limit=100` (admin; `per_page` is alias van `limit`).
- Correctie/afsluiting (GP-080/GP-082/GP-083): werkorderkop en
  werkregels bewerkbaar tot facturatie (daarna alleen notities);
  `POST /invoices/{id}/reverse-payment` `{reason}` draait een
  (deel)betaling terug met kasboek-correctie + audit (idempotent,
  CODA-afgestemd → 422); factureren alleen vanuit COMPLETED/
  DELIVERED (anders 422); `GET /workorders/{id}/closure-checklist`
  toont openstaande punten (factuur/betaling/Car-Pass/register/
  km-uit/revisies) en `POST /workorders/{id}/deliver`
  `{km_out?, acknowledge_open_items?}` zet status DELIVERED
  (migratie v51, `delivered_at`); PUT `{status:'DELIVERED',km_out}`
  is het bevestigde afleverpad.
- Werkbon-sync: `POST /workorders/{id}/notify-ready` (alleen
  COMPLETED/INVOICED; zonder e-mailkanaal `queued:false` + reden,
  poging wordt gelogd), `GET /workorders/{id}/payment-link`
  (portaal-loginlink naar laatste factuur; 422 zonder factuur of
  actief portaalaccount), `POST /workorders/{id}/inspection`
  (multipart `items` JSON, `notes`, `photos[]`; extra werk zet de
  werkbon op WAITING_APPROVAL, migratie v40).

---

## Online boeken: instellingen (booking, v41)

De booking-instellingen leven in `company_settings` en lopen mee
met de algemene instellingen-endpoints:

- `GET /settings` (permissie `settings/index`) → `data` bevat
  altijd alle settings-keys, ook zonder seed-rij. Booking-keys:
  `booking_enabled` (int `0|1`, default `1`),
  `booking_open_time` / `booking_close_time` (`"HH:MM"`, defaults
  `"08:00"` / `"17:00"`), `booking_slot_minutes` (int, default
  `60`), `booking_capacity_per_slot` (int, default `2`).
- `PUT /settings` (alleen admin), partiële payload; alleen
  bekende keys (onbekend → 422). `booking_enabled` accepteert
  `0|1`, `"0"|"1"` en `true|false`; slot 15–480 minuten,
  capaciteit 1–50, tijden `"HH:MM"` (seconden worden afgekapt).
  Openingstijd moet vóór de sluitingstijd liggen en het slot moet
  in dat venster passen, ook ten opzichte van opgeslagen waarden.
  Validatiefouten: `422` met `error.code = "VALIDATION_ERROR"` en
  `error.details` als map `veld → Nederlandstalige melding` met
  alle foute velden. Succes: `200` met de volledige, genormaliseerde
  settings in `data`.
- Publiek: `GET /public/booking/slots?date=JJJJ-MM-DD` →
  `{date, booking_enabled, slots:[{start,end,available,remaining}]}`;
  `POST /public/booking` → `201 {booking_id, status:"pending",...}`,
  `409` bij vol/dubbel/uitgeschakeld, `422` validatie, `429`
  rate-limit. Zondag gesloten; maximaal 90 dagen vooruit.
- Staff: `GET /bookings?status=pending|confirmed|rejected|cancelled`,
  `PUT /bookings/{id}` met `{status}`.

---

## Kasboek / CODA: geen dubbelboeking

Handmatig een factuur op `betaald` zetten boekt de ontvangst in het
kasboek (categorie `factuur_betaling`, referentie = factuurnummer), maar
alleen het restbedrag dat nog niet via CODA of een eerdere boeking
binnenkwam. Komt dezelfde betaling later via een CODA-import binnen en
wordt ze aan die factuur gematcht, dan koppelt de reconciliatie de
banktransactie aan de bestaande handmatige boeking (exacte bedragmatch,
nog niet aan een andere transactie gekoppeld) in plaats van een tweede
`bank_import`-boeking te maken. Ontkoppelen (unreconcile/unmatch) van zo'n
transactie laat de handmatige boeking en de status `betaald` staan; bij
een gewone CODA-boeking volgt een tegenboeking en wordt de factuurstatus
herberekend uit CODA + handmatige boekingen samen. Eén kasboekboeking
kan structureel aan hooguit één CODA-transactie hangen
(`uq_coda_cashbook_entry`, migratie v36).

---

## Recent Docs Updates

| Datum (UTC) | Commit | Samenvatting |
|---|---|---|
| 2026-02-27 | `61bef73` | Release note toegevoegd in `COPILOT_MEMO.md` voor docs-publicatie (`b245d64`). |
| 2026-02-27 | `b245d64` | Documentatie-alignment: runbook, masterplans, references, UI schema, training/handleiding docs. |

---

## OVERZICHT ALLE ROUTE-BESTANDEN

| Bestand | Module | # Routes |
|---|---|---|
| `routes/auth.php` | Authenticatie | 13 |
| `routes/customers.php` | Klanten | 9 |
| `routes/vehicles.php` | Voertuigen | 12 |
| `routes/workorders.php` | Werkorders + Revisies | 32 |
| `routes/invoices.php` | Facturatie | 20 |
| `routes/suppliers.php` | Leveranciers | 26 |
| `routes/stock.php` | Voorraad | 7 |
| `routes/employees.php` | Personeel + Tijdregistratie | 22 |
| `routes/fleet.php` | Fleet + Car Hotel | 30 |
| `routes/integrations.php` | Google Calendar, Sepay, Peppol | 68 |
| `routes/coda.php` | CODA bankimport | 16 |
| `routes/automation.php` | Automatiseringsregels | 16 |
| `routes/portal.php` | Klantenportaal | 19 |
| `routes/import.php` | Data import | 7 |
| `routes/users.php` | Gebruikersbeheer | 11 |
| `routes/status.php` | Status definities | 13 |
| `routes/migrations.php` | Schema migraties | 3 |
| `routes/reports.php` | Rapporten | 3 |

## Base URL

```
Lokaal (Docker): http://127.0.0.1:8099/api/v1
Demo:            https://garagepro-demo.tail3e2d7c.ts.net/api/v1
```

## Authentication

Alle endpoints (behalve publieke booking/payment en login) vereisen
een JWT Bearer-token:

```
Authorization: Bearer <token>
```

Access token 1 uur; refresh tokens roteren met reuse-detectie.
Publieke betaallinks dragen het token in het URL-fragment
(`/betaal#token=…) zodat het niet in serverlogs of Referer belandt;
de betaalpagina stuurt het token daarna in een POST-body
(`POST /public/payment {token}`), zodat het ook uit de API-request
line blijft. Oude query/pad-vormen blijven werken voor eerder
verstuurde links.

Backup-export en restore zijn step-up acties (admin + huidig
wachtwoord): `POST /backup {current_password}` en
`POST /restore {…, current_password}`. De export bevat een
SHA-256 `checksum` + `row_counts`; restore verifieert de checksum
(als aanwezig) vóór er iets wijzigt (`422 CHECKSUM_MISMATCH`).

In demo-modus (`DEMO_MODE=true`, alleen de publieke demo-stack)
is de server deny-by-default: elke mutatie is geblokkeerd met
`403` + code `DEMO_MODE` tenzij het route-template expliciet als
veilige garageflow is geclassificeerd; gevoelige GETs
(backup/credentials/exports/audit) zijn eveneens geblokkeerd en
cron draait niet in de demo-container. `GET /auth/me` en
`GET /health/ping` geven `demo_mode: bool` terug. Zie
`docs/SECURITY.md`.

Chassisnummer (VIN, 17 tekens): `vehicles.vin` (uniek onder actieve
voertuigen), `invoices.vin` (verplicht bij margeregeling, automatisch
van het werkorder-voertuig), `fleet_vehicles.vin` en in het
registerboek als `chassis_number` met `vin`-alias in responses/CSV.
Inspectiefoto's: `GET /workorders/{id}/inspection/photos/{filename}`
(geauthenticeerd, ownership-check; `photo_urls` in de
inspectie-response). Legacy import-endpoints
(`/import/incoming`, `/import/backup-files`, `/import/batch-parse`,
`/import/parse-file`, `/import/legacy-*`) zijn opt-in via
`IMPORT_INCOMING_DIR`/`LEGACY_IMPORT_SCRIPT` en geven anders
`501 NOT_IMPLEMENTED`; `/import/upload` werkt altijd.

---

## 1. Authentication Endpoints

### 1.1 Login
**POST** `/auth/login`

Request:
```json
{
  "email": "user@example.com",
  "password": "password123"
}
```

Response (200 OK):
```json
{
  "success": true,
  "data": {
    "token": "<jwt-token>",
    "user": {
      "user_id": 1,
      "email": "user@example.com",
      "role": "user"
    }
  },
  "timestamp": "2026-02-12T10:30:00Z"
}
```

Error (401 Unauthorized):
```json
{
  "success": false,
  "error": {
    "code": "AUTH_ERROR",
    "message": "Authentication failed"
  },
  "timestamp": "2026-02-12T10:30:00Z"
}
```

### 1.2 Refresh Token
**POST** `/auth/refresh`

Request Headers:
```
Authorization: Bearer <expired_token>
```

Response (200 OK):
```json
{
  "success": true,
  "data": {
    "token": "<jwt-token>"
  },
  "timestamp": "2026-02-12T10:30:00Z"
}
```

### 1.3 Logout
**POST** `/auth/logout`

Response (200 OK):
```json
{
  "success": true,
  "data": {
    "message": "Logged out successfully"
  },
  "timestamp": "2026-02-12T10:30:00Z"
}
```

---

## 2. Suppliers Endpoints

### 2.1 List Suppliers
**GET** `/suppliers?page=1&per_page=50`

Response (200 OK):
```json
{
  "success": true,
  "data": {
    "items": [
      {
        "id": 1,
        "name": "ACE Auto Parts",
        "email": "contact@aceparts.com",
        "phone": "+31612345678",
        "type": "parts",
        "contact_person": "John Smith",
        "city": "Amsterdam",
        "avg_delivery_days": 3.5,
        "is_active": true,
        "created_at": "2026-02-01T08:00:00Z"
      }
    ],
    "total": 10,
    "page": 1,
    "per_page": 50,
    "pages": 1
  },
  "timestamp": "2026-02-12T10:30:00Z"
}
```

### 2.2 Get Supplier
**GET** `/suppliers/{id}`

Response (200 OK):
```json
{
  "success": true,
  "data": {
    "id": 1,
    "name": "ACE Auto Parts",
    "email": "contact@aceparts.com",
    "type": "parts",
    "contact_person": "John Smith",
    "address": "Industrieweg 42",
    "city": "Amsterdam",
    "postal_code": "1000 AA",
    "country": "Netherlands",
    "website": "https://aceparts.com",
    "avg_delivery_days": 3.5,
    "is_active": true,
    "created_at": "2026-02-01T08:00:00Z",
    "updated_at": "2026-02-01T08:00:00Z"
  },
  "timestamp": "2026-02-12T10:30:00Z"
}
```

### 2.3 Create Supplier
**POST** `/suppliers`

Request:
```json
{
  "name": "New Supplier",
  "email": "contact@newsupplier.com",
  "phone": "+31612345678",
  "type": "parts",
  "contact_person": "John Doe",
  "address": "Street 123",
  "city": "Amsterdam",
  "postal_code": "1000 AA",
  "country": "Netherlands",
  "website": "https://newsupplier.com",
  "avg_delivery_days": 3.5
}
```

Response (201 Created):
```json
{
  "success": true,
  "data": {
    "id": 5
  },
  "timestamp": "2026-02-12T10:30:00Z"
}
```

### 2.4 Update Supplier
**PUT** `/suppliers/{id}`

Request:
```json
{
  "name": "Updated Supplier Name",
  "avg_delivery_days": 4.0,
  "is_active": true
}
```

Response (200 OK):
```json
{
  "success": true,
  "data": {
    "id": 1,
    "message": "Updated successfully"
  },
  "timestamp": "2026-02-12T10:30:00Z"
}
```

### 2.5 Delete Supplier
**DELETE** `/suppliers/{id}`

Response (200 OK):
```json
{
  "success": true,
  "data": {
    "message": "Deleted successfully"
  },
  "timestamp": "2026-02-12T10:30:00Z"
}
```

### 2.6 Get Supplier Credentials
**GET** `/suppliers/{id}/credentials`

Response (200 OK):
```json
{
  "success": true,
  "data": {
    "id": 1,
    "supplier_id": 1,
    "api_endpoint": "https://api.aceparts.com",
    "username": "garage_user",
    "token_expires_at": "2026-03-12T10:30:00Z"
  },
  "timestamp": "2026-02-12T10:30:00Z"
}
```

### 2.7 Save Supplier Credentials
**PUT** `/suppliers/{id}/credentials`

Request:
```json
{
  "api_key": "secret-key-123",
  "api_endpoint": "https://api.aceparts.com",
  "username": "garage_user",
  "password": "hashed_password"
}
```

Response (200 OK):
```json
{
  "success": true,
  "data": {
    "message": "Credentials saved"
  },
  "timestamp": "2026-02-12T10:30:00Z"
}
```

---

## 3. Orders Endpoints

### 3.1 List Orders
**GET** `/orders?page=1&per_page=50&status=PENDING`

Response (200 OK):
```json
{
  "success": true,
  "data": {
    "items": [
      {
        "id": 1,
        "supplier_id": 1,
        "workorder_id": 5,
        "supplier_reference": "ACE-20260212-001",
        "status": "PENDING",
        "total_price": 250.50,
        "currency": "EUR",
        "expected_delivery": "2026-02-15",
        "created_at": "2026-02-12T08:00:00Z"
      }
    ],
    "total": 15,
    "page": 1,
    "per_page": 50
  },
  "timestamp": "2026-02-12T10:30:00Z"
}
```

### 3.2 Get Order
**GET** `/orders/{id}`

Response (200 OK):
```json
{
  "success": true,
  "data": {
    "id": 1,
    "supplier_id": 1,
    "workorder_id": 5,
    "supplier_reference": "ACE-20260212-001",
    "status": "ORDERED",
    "total_price": 250.50,
    "currency": "EUR",
    "expected_delivery": "2026-02-15",
    "tracking_number": "TRACK123456",
    "created_at": "2026-02-12T08:00:00Z",
    "updated_at": "2026-02-12T09:30:00Z",
    "items": [
      {
        "id": 1,
        "order_id": 1,
        "part_code": "OIL-001",
        "part_name": "Engine Oil 5L",
        "quantity": 2,
        "unit_price": 25.00,
        "total_price": 50.00
      }
    ]
  },
  "timestamp": "2026-02-12T10:30:00Z"
}
```

### 3.3 Create Order
**POST** `/orders`

Request:
```json
{
  "supplier_id": 1,
  "workorder_id": 5,
  "items": [
    {
      "part_code": "OIL-001",
      "part_name": "Engine Oil 5L",
      "quantity": 2,
      "unit_price": 25.00
    },
    {
      "part_code": "BATT-001",
      "part_name": "Car Battery",
      "quantity": 1,
      "unit_price": 120.00
    }
  ]
}
```

Response (201 Created):
```json
{
  "success": true,
  "data": {
    "id": 2,
    "message": "Order created successfully"
  },
  "timestamp": "2026-02-12T10:30:00Z"
}
```

**POST** trigger geeft OrderCreatedEvent:
- NotificationService verstuurt email naar klant
- StockService tracking markeren
- IntegrationService contact met leverancier

### 3.4 Update Order
**PUT** `/orders/{id}`

Request:
```json
{
  "notes": "Priority delivery requested"
}
```

Response (200 OK):
```json
{
  "success": true,
  "data": {
    "id": 1,
    "message": "Updated"
  },
  "timestamp": "2026-02-12T10:30:00Z"
}
```

### 3.5 Update Order Status
**PATCH** `/orders/{id}/status`

Request:
```json
{
  "status": "DELIVERED"
}
```

Response (200 OK):
```json
{
  "success": true,
  "data": {
    "id": 1,
    "status": "DELIVERED"
  },
  "timestamp": "2026-02-12T10:30:00Z"
}
```

Status values: `PENDING`, `ORDERED`, `CONFIRMED`, `SHIPPED`, `DELIVERED`, `CANCELLED`

### 3.6 Delete Order
**DELETE** `/orders/{id}`

Response (200 OK):
```json
{
  "success": true,
  "data": {
    "message": "Deleted"
  },
  "timestamp": "2026-02-12T10:30:00Z"
}
```

### 3.7 Get Order Items
**GET** `/orders/{id}/items`

Response (200 OK):
```json
{
  "success": true,
  "data": {
    "items": [
      {
        "id": 1,
        "order_id": 1,
        "part_code": "OIL-001",
        "part_name": "Engine Oil",
        "quantity": 2,
        "unit_price": 25.00,
        "total_price": 50.00
      }
    ]
  },
  "timestamp": "2026-02-12T10:30:00Z"
}
```

### 3.8 Add Order Item
**POST** `/orders/{id}/items`

Request:
```json
{
  "part_code": "FILT-001",
  "part_name": "Air Filter",
  "quantity": 3,
  "unit_price": 12.50
}
```

Response (201 Created):
```json
{
  "success": true,
  "data": {
    "id": 5
  },
  "timestamp": "2026-02-12T10:30:00Z"
}
```

### 3.9 Remove Order Item
**DELETE** `/orders/{orderId}/items/{itemId}`

Response (200 OK):
```json
{
  "success": true,
  "data": {
    "message": "Item removed"
  },
  "timestamp": "2026-02-12T10:30:00Z"
}
```

### 3.10 Mark Workorder Delivered (vehicle collected)
**POST** `/workorders/{id}/mark-delivered`

Handmatige trigger voor receptie zodra voertuig is opgehaald.
Deze endpoint zoekt een betaalde factuur op de werkorder en triggert de event-flow:

`payment.received` → werkorder status naar `AFGELEVERD`

Request:
```json
{}
```

Response (200 OK):
```json
{
  "success": true,
  "data": {
    "workorder_id": 123,
    "invoice_id": 456,
    "message": "Vehicle collection trigger verwerkt"
  },
  "timestamp": "2026-02-27T14:30:00Z"
}
```

Error (422 Unprocessable Entity):
```json
{
  "success": false,
  "error": {
    "code": "INVOICE_NOT_PAID",
    "message": "Geen betaalde factuur gevonden voor deze werkorder"
  },
  "timestamp": "2026-02-27T14:30:00Z"
}
```

---

## 4. Webhooks

### 4.1 Supplier Webhook
**POST** `/webhooks/supplier/{supplierId}`

Supplier-initiated webhook voor status updates.

Request (from supplier):
```json
{
  "event_type": "order_delivered",
  "order_reference": "ACE-20260212-001",
  "timestamp": "2026-02-15T14:30:00Z",
  "signature": "sha256_hmac_signature"
}
```

Response (200 OK):
```json
{
  "success": true,
  "data": {
    "message": "Order marked as delivered"
  },
  "timestamp": "2026-02-12T10:30:00Z"
}
```

Webhook Event Types:
- `order_status_changed`: Status update
- `order_delivered`: Package arrived
- `order_cancelled`: Cancelled by supplier
- `order_delayed`: Delivery delay

---

## 5. Error Responses

### Validation Error (422 Unprocessable Entity)

Alle validatiefouten geven 422 (ook lege updates en array-queryparameters).
Foutmeldingen zijn Nederlandstalig; `error.details` bevat per veld de melding.
Alleen ongeldige JSON in de request-body geeft 400 (`INVALID_JSON`).

```json
{
  "success": false,
  "error": {
    "code": "VALIDATION_ERROR",
    "message": "Validatie mislukt",
    "details": {
      "email": ["Ongeldig emailadres"],
      "name": ["Moet minstens 2 tekens bevatten"]
    }
  },
  "timestamp": "2026-02-12T10:30:00Z"
}
```

### Unauthorized (401)
```json
{
  "success": false,
  "error": {
    "code": "UNAUTHORIZED",
    "message": "Niet ingelogd of sessie verlopen"
  },
  "timestamp": "2026-02-12T10:30:00Z"
}
```

### Forbidden (403)
```json
{
  "success": false,
  "error": {
    "code": "FORBIDDEN",
    "message": "Geen toegang tot deze actie"
  },
  "timestamp": "2026-02-12T10:30:00Z"
}
```

### Not Found (404)
```json
{
  "success": false,
  "error": {
    "code": "NOT_FOUND",
    "message": "Niet gevonden"
  },
  "timestamp": "2026-02-12T10:30:00Z"
}
```

### Internal Error (500)
```json
{
  "success": false,
  "error": {
    "code": "INTERNAL_ERROR",
    "message": "An error occurred"
  },
  "timestamp": "2026-02-12T10:30:00Z"
}
```

---

## 6. HTTP Status Codes

| Code | Meaning |
|------|---------|
| 200 | OK - Successful request |
| 201 | Created - Resource created |
| 400 | Bad Request - Ongeldige JSON (`INVALID_JSON`) of domeinfout (bv. `INVALID_TRANSITION`) |
| 401 | Unauthorized - Niet ingelogd of sessie verlopen |
| 403 | Forbidden - Geen toegang tot deze actie |
| 404 | Not Found - Resource bestaat niet |
| 405 | Method Not Allowed - Pad bestaat, methode niet (met `Allow`-header) |
| 409 | Conflict - Bv. dubbel e-mailadres of al ondertekende offerte |
| 413 | Payload Too Large - Upload/handtekening te groot |
| 422 | Unprocessable Entity - Validatiefout (details per veld in `error.details`) |
| 500 | Internal Error - Server error |

---

## 7. React/TypeScript Integration Examples

### 7.1 Login
```typescript
interface LoginRequest {
  email: string;
  password: string;
}

interface LoginResponse {
  token: string;
  user: {
    user_id: number;
    email: string;
    role: string;
  };
}

const login = async (credentials: LoginRequest): Promise<LoginResponse> => {
  const response = await fetch('/api/v1/auth/login', {
    method: 'POST',
    headers: { 'Content-Type': 'application/json' },
    body: JSON.stringify(credentials),
  });

  const data = await response.json();
  if (data.success) {
    localStorage.setItem('token', data.data.token);
    return data.data;
  }
  throw new Error(data.error.message);
};
```

### 7.2 Get Suppliers
```typescript
interface Supplier {
  id: number;
  name: string;
  email: string;
  type: string;
  is_active: boolean;
}

const getSuppliers = async (page = 1): Promise<Supplier[]> => {
  const token = localStorage.getItem('token');
  const response = await fetch(`/api/v1/suppliers?page=${page}`, {
    headers: {
      'Authorization': `Bearer ${token}`,
      'Content-Type': 'application/json',
    },
  });

  const data = await response.json();
  if (data.success) {
    return data.data.items;
  }
  throw new Error(data.error.message);
};
```

### 7.3 Create Order
```typescript
interface OrderRequest {
  supplier_id: number;
  workorder_id: number;
  items: Array<{
    part_code: string;
    part_name: string;
    quantity: number;
    unit_price: number;
  }>;
}

const createOrder = async (order: OrderRequest): Promise<void> => {
  const token = localStorage.getItem('token');
  const response = await fetch('/api/v1/orders', {
    method: 'POST',
    headers: {
      'Authorization': `Bearer ${token}`,
      'Content-Type': 'application/json',
    },
    body: JSON.stringify(order),
  });

  const data = await response.json();
  if (!data.success) {
    throw new Error(data.error.message);
  }
};
```

---

**API Documentatie — standalone PHP API onder `/api/v1/`; machineleesbaar contract in `openapi.yaml`**
**Referentie: historische diagrammen in `docs/archive/diagrams/` + ERD.md + migrations**
