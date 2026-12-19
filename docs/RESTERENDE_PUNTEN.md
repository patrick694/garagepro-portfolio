# Resterende punten — backend contract (v41)

2FA TOTP, Peppol SMP-lookup, Storecove raw UBL, anonieme betaalpagina,
online boeken en e-reporting-voorbereiding. Alle responses gebruiken de
bestaande envelop: `{success, data, timestamp}` of
`{success:false, error:{code, message, details}, timestamp}`.
Onbekende velden in een body geven overal **422** `VALIDATION_ERROR`;
foutmeldingen zijn Nederlands. Migratie: `database/migration_v41_remaining_points.sql`
(ook in `docker_init.sql`).

## 1. Tweestapsverificatie (TOTP)

Secret versleuteld at rest (sodium secretbox via `Crypto`, zoals bestaande
credentials). Recovery codes alleen als SHA-256 hash; plaintext wordt één
keer getoond bij `enable`. TOTP-replay wordt geweigerd via
`last_used_counter`.

| Endpoint | Auth | Body → response |
|---|---|---|
| `POST /api/v1/auth/2fa/setup` | JWT + re-auth | `{password}` → `{secret, otpauth_url}`; 401 `REAUTH_REQUIRED` bij fout wachtwoord; 409 als 2FA al actief is |
| `POST /api/v1/auth/2fa/enable` | JWT + re-auth | `{password, code}` → `{enabled:true, recovery_codes[10], token, refresh_token}` (verse tokens); 401 `REAUTH_REQUIRED`; 422 foute code/geen setup |
| `POST /api/v1/auth/2fa/disable` | JWT | `{password, code}` → `{enabled:false}`; code = TOTP of recovery |
| `GET /api/v1/auth/2fa/status` | JWT | `{enabled, recovery_codes_remaining}` |
| `POST /api/v1/users/{id}/2fa/reset` | admin | `{}` → `{enabled:false, user_id}`; audit-log; eigen 2FA resetten via dit pad is verboden (422) |

Login-flow met actieve 2FA:

1. `POST /api/v1/auth/login {email, password}` → 200
   `{two_factor_required:true, challenge_token, expires_in:300}`
   (géén access/refresh token in deze stap).
2. `POST /api/v1/auth/2fa/verify {challenge_token, code}` → normale
   login-response `{token, refresh_token, expires_in, refresh_expires_in,
   user}`. `code` mag een TOTP-code of een recovery code zijn
   (recovery is éénmalig bruikbaar).
   Foute code → 401 `TWO_FACTOR_INVALID_CODE`; verlopen challenge → 401;
   5 foute pogingen → 429 en de challenge wordt ongeldig.
   Rate-limit: verify 10/5min per IP, enable 10/5min per gebruiker,
   disable 5/5min per gebruiker.

`GET /api/v1/auth/me` bevat nu ook `two_factor_enabled: bool`.
Enable/disable/admin-reset staan in `security_audit_log`
(zichtbaar via `GET /api/v1/audit-log?source=security`, admin).

## 2. Peppol SMP-lookup (echt)

`GET /api/v1/peppol/lookup?vat=BE0123456749` en
`GET /api/v1/invoices/{id}/peppol-lookup` (klant van de factuur) doen een
echte SML/SMP-lookup: participant `0208:<ondernemingsnummer>`,
SHA-256/base32 DNS-naam in de OpenPeppol SML-zone
(`participant.sml.prod.tech.peppol.org`, overschrijfbaar met env
`PEPPOL_SML_ZONE`), U-NAPTR → SMP-URL → ServiceGroup-GET (timeout 4s).
Resultaten worden gecached in `peppol_smp_cache` (positief 24u,
negatief 1u).

Response: `{vat_number, format_valid, enterprise_number,
endpoint_scheme:"0208", endpoint_id, registered, source, smp_url,
access_point, errors[]}` (+ `invoice_id`, `invoice_number` bij de
factuur-variant).

- `registered:true, source:"smp"|"cache"` — gevonden in SMP.
- `registered:false, source:"smp"|"cache"` — geen SML-record of SMP 404.
- `registered:null, source:"unknown"` — netwerk/DNS-fout (bv. offline
  demo): eerlijk onbekend, nooit verzonnen.
- `registered:null, source:"format_check"` — btw-nummer ongeldig,
  er is geen lookup gedaan.

## 3. Storecove: ruwe UBL

Met `access_point:"storecove"` stuurt GaragePro nu de gevalideerde
UBL BIS 3.0 XML zelf naar Storecove in plaats van een JSON-factuur:

```json
POST https://api.storecove.com/api/v2/document_submissions
Authorization: Bearer <api_key>
{
  "legalEntityId": 123,
  "idempotencyGuid": "<stabiele uuid per factuurversie>",
  "routing": {"eIdentifiers": [{"scheme": "BE:EN", "id": "0123456749"}]},
  "document": {
    "documentType": "invoice",
    "rawDocumentData": {"document": "<base64 van de UBL XML>"}
  }
}
```

`documentType` is `creditnote` voor creditnota's. Response `guid` wordt
`peppol_document_id`; status via `GET /document_submissions/{guid}`.
In `peppol_log` komt alleen de payload zonder XML (wel `ubl_sha256`).
Zonder echte credentials blijft `access_point:"mock"` de demo-modus;
de Storecove-adapter is met geïnjecteerd transport unit-getest.

## 4. Anonieme betaalpagina

| Endpoint | Auth | Beschrijving |
|---|---|---|
| `POST /api/v1/invoices/{id}/payment-link` | JWT (invoice.update) | `{ttl_days?}` (1–90, default 30) → 201 `{url:"/betaal#token=…", token, token_expires_at}`. Nieuwe link trekt de oude in. Concept- of geannuleerde factuur → 422. |
| `DELETE /api/v1/invoices/{id}/payment-link` | JWT (invoice.update) | → `{revoked:true, revoked_count}` |
| `POST /api/v1/public/payment` | publiek | `{token}` in de body (voorkeur: token niet in URL/logs). Minimale factuurinfo (zie onder). Rate-limit 60/5min per IP. |
| `GET /api/v1/public/payment/{token}` | publiek | Legacy-vorm voor eerder verstuurde links; nieuwe links gebruiken fragment + POST. |

Token: 32 random bytes, alleen de SHA-256 hash in de DB, met expiry en
revoke. Onbekend/verlopen/ingetrokken → 404 (geen onderscheid).
Publieke response bevat **alleen**:
`{invoice_number, amount_due, currency:"EUR", structured_communication,
epc_payload, status, due_date, company_name}` — geen klantnaam, adres of
btw-nummer. `amount_due` is het **restbedrag** (totaal min al betaalde
CODA-/kasboek-deelbetalingen) en is 0 met `epc_payload` null als de
factuur betaald of geannuleerd is; `epc_payload` is null als
IBAN/bedrag geen geldige EPC toelaat. De frontend-route is
`/betaal#token=… (fragment, nooit naar de server); de
betaalpagina haalt de data op via `POST /public/payment {token}`.

## 5. Online boeken

Instellingen op `company_settings` (defaults): `booking_enabled=1`,
`booking_open_time=08:00`, `booking_close_time=17:00`,
`booking_slot_minutes=60`, `booking_capacity_per_slot=2`. Zondag
gesloten, max 90 dagen vooruit, vandaag alleen toekomstige slots.
Bezetting = overlappende `planning_items` (niet geannuleerd) +
`online_bookings` met status pending/confirmed.

| Endpoint | Auth | Beschrijving |
|---|---|---|
| `GET /api/v1/public/booking/slots?date=JJJJ-MM-DD` | publiek | `{date, booking_enabled, slots:[{start:"HH:MM", end, available, remaining}]}` |
| `POST /api/v1/public/booking` | publiek | Zie onder → 201 `{booking_id, status:"pending", date, start, end}` |
| `GET /api/v1/bookings?status=pending` | staff (receptie/admin) | `{items:[{booking_id, date, start, end, name, email, phone, license_plate, service, notes, status, created_at}], total}` |
| `PUT /api/v1/bookings/{id}` | staff (receptie/admin) | `{status:"confirmed"\|"rejected"\|"cancelled"}`; geweigerd/geannuleerd is definitief (409) |

Boeking-body: `{date, start, name, email, phone, license_plate, service,
notes?, website}` — `website` is een honeypot en moet leeg zijn.
Fouten: 422 validatie (incl. honeypot, generieke melding), 409
`BOOKING_FULL` (slot vol), 409 `BOOKING_DUPLICATE` (zelfde e-mail +
slot), 409 `BOOKING_DISABLED`, 429 rate-limit (5/uur per IP,
3/uur per e-mailadres). Capaciteit wordt onder een slot-lock
gecontroleerd (MySQL `GET_LOCK`), dus gelijktijdige boekingen kunnen
het slot niet overboeken. Nieuwe boekingen zijn `pending` tot de
garage ze bevestigt; er wordt geen werkbon/klant automatisch aangemaakt.

## 6. E-reporting 2028 (voorbereiding)

`GET /api/v1/reports/e-reporting?from=JJJJ-MM-DD&to=JJJJ-MM-DD&format=json|csv`
(admin + boekhouding; defaults: 1 januari t/m vandaag).
Exporteert uitgegeven facturen en creditnota's (geen concepten/offertes)
met per factuur o.a. nummer, datums, leverancier/klant btw- en
ondernemingsnummer, bedragen, btw-uitsplitsing per tarief
(`vat_breakdown`), btw-regime, gestructureerde mededeling, betaal- en
Peppol-status/document-id, creditnota-verwijzing en archief-hash.
JSON bevat `totals` (creditnota's negatief) en een `disclaimer`.

**Dit is een voorbereidende export, geen indiening** bij de FOD
Financiën en geen claim dat dit het definitieve 2028-formaat is; de
technische specificaties voor e-reporting zijn nog niet definitief.
