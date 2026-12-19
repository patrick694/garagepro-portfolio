# Belgische wetgeving — backend contract (v39)

Peppol UBL BIS Billing 3.0, wettelijke factuurvermeldingen, Car-Pass
queue/retry en garageregister. Alle responses gebruiken de bestaande
envelop: `{success, data, timestamp}` of
`{success:false, error:{code, message, details}, timestamp}`.

## Configuratie (geen betaald account nodig voor demo)

- Peppol: `PUT /api/v1/peppol/settings` met `access_point: "mock"` +
  `is_active: 1` = Mock Access Point (deterministisch, geen netwerk).
  `access_point: "storecove"` (default) = Storecove-integratie; sinds v41
  ontvangt Storecove de ruwe UBL XML (`rawDocumentData`, base64) in plaats
  van een JSON-factuur. Een echt Access Point blijft vereist voor
  productie-Peppol; er zijn geen credentials in de repo.
- Car-Pass: `PUT /api/v1/carpass/settings` met `mock_mode: 1` +
  `is_active: 1` simuleert observatie + werkbeschrijving.
  `auto_submit: 1` zet bij afronden van een werkbon (COMPLETED)
  automatisch een observatie klaar.

## Factuurnummering: concept vs. definitief (GP-006) ⚖

Een conceptfactuur/-creditnota (handmatig, vanuit werkorder,
contract-auto-factuur) krijgt bij aanmaak alleen een
concept-aanduiding `CONCEPT-<id>` in `invoice_number` en géén
gestructureerde mededeling (OGM). Het definitieve nummer
(`<prefix><jaar>-<volgnummer>`, prefix uit de instellingen) en de
OGM worden pas toegekend bij definitief maken:
`InvoiceService::issueInvoice()` (statusovergang, betaling, CODA)
of `prepareIssue()` vlak vóór het maildocument wordt gebouwd,
zodat nummer + OGM op PDF/mail staan. Toekenning is atomair in de
uitgiftetransactie (rij-lock op `company_settings` serialiseert
gelijktijdige uitgiftes; volgnummer = hoogste bestaande nummer in
de jaarreeks + 1, alle rijen incl. geannuleerd/legacy tellen mee).
Een verwijderd ongenummerd concept verbruikt dus geen nummer en
laat geen gat. Een concept dat al een definitief nummer kreeg
(mail voorbereid, of legacy van vóór deze fix) kan niet meer
verwijderd worden — alleen annuleren, dan blijft het nummer
verklaard in de reeks. Dubbele uitgifte is idempotent (zelfde
nummer/OGM/hash). Een offerte krijgt geen factuurnummer of OGM,
ook niet bij versturen, en verbruikt geen volgnummer. Bestaande
uitgegeven facturen en de demo-seed (F-2026-0101…0103) blijven
ongemoeid; de volgende uitgifte sluit daarop aan. Factuur en
creditnota delen voorlopig één reeks (GP-048, OPEN).

⚖ Te bevestigen door boekhouder/jurist: of opeenvolgende
nummering per jaarreeks met gedeelde factuur/creditnota-reeks
volstaat, of per documenttype een eigen reeks vereist is
(GP-048), en hoe een geannuleerde genummerde factuur in de
boekhouding verantwoord moet worden.

## Peppol

Statuswaarden overal: `queued | sent | delivered | failed`
(legacy `pending`→`queued`, `error`→`failed` worden genormaliseerd).

| Endpoint | Beschrijving |
|---|---|
| `POST /api/v1/peppol/validate/{invoiceId}` | EN16931-validatie zonder verzending → `{valid, errors[], status}` |
| `GET /api/v1/peppol/ubl/{invoiceId}` | `{xml, filename}`; `?format=xml` = download `application/xml` |
| `POST /api/v1/peppol/queue/{invoiceId}` | 202 `{status:"queued", job_id}`; worker verstuurt |
| `POST /api/v1/peppol/retry/{invoiceId}` | Alleen na `failed`, anders 422 |
| `POST /api/v1/peppol/send/{invoiceId}` | Direct versturen (bestaand) |
| `GET /api/v1/peppol/status/{invoiceId}` | `{status, document_id, attempts, error, queued_at, sent_at, delivered_at}` |
| `GET /api/v1/peppol/lookup?vat=BE0123456749` | Peppol-first check |
| `POST /api/v1/peppol/incoming` | Inkomende leveranciers-UBL importeren |
| `GET /api/v1/peppol/incoming` | `{items[], total}` |
| `GET /api/v1/peppol/incoming/{id}` | Detail incl. `ubl_xml` |

UBL: Invoice type 380 / CreditNote type 381, CustomizationID BIS 3.0,
EndpointID `schemeID="0208"` met ondernemingsnummer (buitenlandse
klant: EAS-schema van het btw-nummer per land, bv. NL `9944`),
btw-uitsplitsing per categorie+tarief (`TaxSubtotal`),
gestructureerde mededeling als `cac:PaymentMeans/cbc:PaymentID`
(12 cijfers, BT-83), datum dienst als `InvoicePeriod`, creditnota
verwijst via `BillingReference`. Maximaal één document-`cbc:Note`
(PEPPOL-EN16931-R002): wettelijke vermelding, VIN en notitie staan
samen in die ene Note.

Klantreferentie verplicht (GP-066): `buyer_reference` (BT-10) of
`purchase_order_reference` (BT-13) moet ingevuld zijn, anders faalt
Peppol-validatie met PEPPOL-EN16931-R003 (fatal bij het Access
Point). De referentie komt van de klant en wordt niet verzonnen.
Zetten via POST/PUT `/api/v1/invoices` (alleen concept wijzigbaar)
of in het factuurdetail (Peppol-sectie); een creditnota erft de
referenties van het origineel (migratie v49).

Btw-regime × lijnen (GP-067) ⚖: `standaard` alleen 0/6/12/21%
(categorie S, 0% = Z); `verlegging` (AE + VATEX-EU-AE),
`intracommunautair` (K + VATEX-EU-IC, leverdatum + land van
bestemming in `cac:Delivery`, klant in andere EU-lidstaat),
`vrijgesteld` (E) en `margeregeling` (E + VATEX-EU-F) eisen
0%-lijnen en vermelden geen btw apart. Dat wordt afgedwongen bij
aanmaak, update, lijn-CRUD, uitgifte en UBL-validatie. De
regime-keuze zelf blijft verificatie door de boekhouder ⚖.

Validatieclaim, eerlijk: `POST /peppol/validate` is interne
validatie (verplichte velden, regime, referenties), géén
Schematron en geen Access-Point-controle. De officiële CEN
EN16931 + Peppol BIS 3.0 Schematron en de UBL 2.1 XSD draaien als
CI-gate op gegenereerde sample-UBL's per regime + creditnota
(`tools/peppol_schematron_gate.py`, gepinde artefacten met
SHA-256). Echte verzending blijft geblokkeerd tot er een Access
Point-account is (GP-007).

Fouten: validatie → **422** `VALIDATION_ERROR` met
`details.errors[]` (NL, bv. "Klant heeft geen btw-nummer: Peppol
e-facturatie is alleen voor B2B"); al verstuurd → **409**
`ALREADY_SENT`; Access Point-fout → **502** `PEPPOL_ERROR` en
status wordt `failed` (retry mogelijk). Conceptfacturen kunnen niet
verstuurd worden.

Lookup-response: `{vat_number, format_valid, enterprise_number,
endpoint_scheme:"0208", endpoint_id, registered, source, smp_url,
access_point, errors[]}`. Sinds v41 is dit een echte SML/SMP-lookup
(met cache): `registered:true/false` met `source:"smp"|"cache"`, of
`registered:null` met `source:"unknown"` bij netwerkfout en
`source:"format_check"` bij een ongeldig btw-nummer. Zie
`docs/RESTERENDE_PUNTEN.md`.

Inkomend: body is ruwe XML (`Content-Type: application/xml`) of JSON
`{"xml": "..."}`. Response 201 `{duplicate:false, incoming:{...}}`;
dezelfde leverancier + factuurnummer opnieuw → 200
`{duplicate:true, incoming:{...}}` (idempotent). Ongeldige/XXE-XML →
422 met `details.errors[]`. Incoming-velden: `id, supplier_name,
supplier_vat, invoice_number, type, issue_date, due_date, currency,
payment_reference, iban, subtotal, vat_amount, total, status
("ontvangen"), lines[{description, quantity, unit_price,
vat_percentage, line_amount}], created_at`.

## Factuur wettelijk

Nieuwe factuurvelden (POST/PUT `/api/v1/invoices`, alleen concept
wijzigbaar): `service_date` (datum dienst), `vat_regime`
(`standaard|margeregeling|vrijgesteld|verlegging|intracommunautair`),
`buyer_reference`, `purchase_order_reference` (GP-066, zie Peppol),
`original_invoice_id` (creditnota, server-side). Server zet
`structured_reference` (+++xxx/xxxx/xxxxx+++, mod97) bij aanmaak en
`issued_at` + `archive_hash` bij uitgifte.

- `GET /api/v1/invoices/{id}/legal` → leverancier/klant (naam, adres,
  btw, ondernemingsnummer), lijnen excl. btw, `tax_breakdown[]`
  (`rate, taxable, vat, category`), totalen, `legal_mentions[]`,
  `structured_reference`, `epc_payload` (EPC069-12; geen QR-library in
  composer, frontend rendert de QR uit de payload) + `epc_errors[]`,
  `payment_days`, `immutable`, `peppol_status`,
  `archive{retain_until (10 jaar), archive_hash, issued_at}`.
- Uitgegeven factuur (niet-concept) is **onwijzigbaar**: alleen
  `payment_status`, `notes`, `payment_type` (+ betaaldatum via
  overgang) mogen nog; andere velden → 422 `INVOICE_IMMUTABLE`.
  Correctie via creditnota.
- `POST /api/v1/invoices/{id}/credit-note` → 201 concept-creditnota
  met gekopieerde lijnen en `original_invoice_id`. Alleen op een
  uitgegeven factuur.
- `GET /api/v1/invoices/archive-export?year=2026&format=json|csv`
  (boekhouding/admin) → uitgegeven facturen + `numbering{series,
  count, gaps[], duplicates[]}`; CSV is download met `;` + BOM.
- PDF bevat: datum dienst, maatstaf + btw per tarief, totaal incl.
  btw, gestructureerde mededeling, betaaltermijn, EPC-payload en
  regime-vermeldingen (marge/vrijstelling/verlegging).

## Car-Pass

Statuswaarden: `queued | submitted | processed | issue | failed |
rejected | confirmed` (op werkorder én observatie).

| Endpoint | Beschrijving |
|---|---|
| `GET /api/v1/carpass/standard-terms` | `{activities[{main_activity, sub_activity, label_nl}], templates[]}` |
| `POST /api/v1/carpass/queue/{workorderId}` | 202 klaarzetten; idempotent (`duplicate:true`) |
| `POST /api/v1/carpass/retry/{workorderId}` | Alleen na `failed/issue/rejected` |
| `GET /api/v1/carpass/workorder-status/{workorderId}` | `{status, observation{id, request_guid, vin, license_plate, odometer_reading, attempts, queued_at, last_attempt_at, description_sent, work_description, activities[], error}}` |
| `POST /api/v1/carpass/submit/{id}` | Direct versturen (bestaand; hergebruikt queued-rij) |
| `POST /api/v1/carpass/description/{guid}` | Werkbeschrijving; activiteit wordt gevalideerd tegen standaardtermen |

Klaarzetten bouwt de werkbeschrijving uit werkorder + lijnen en mapt
activiteiten automatisch. VIN heeft voorrang, anders nummerplaat.
Ontbrekende km-stand/VIN+plaat → 422 `VALIDATION_ERROR`.

## Garageregister

- `POST /api/v1/garage-register` — volgnummer is server-side
  doorlopend (client-nummer wordt genegeerd).
- Afgesloten (`is_locked=1`) entries zijn onwijzigbaar: PUT → 403
  `LOCKED`, DELETE → 403 `NOT_ALLOWED` (bestaand).
- `POST /api/v1/garage-register/{id}/correction` met verplichte
  `reason` + te corrigeren velden → 201 tegenboeking
  `{id, sequence_number, correction_of_id, entry_type:"correction"}`
  (zelf meteen afgesloten, audit `correction`).
- `GET /api/v1/garage-register/export?format=json|csv` → JSON met
  `numbering{gaps[], continuous}` of CSV-download.

## GDPR + audit

Bestaand: `GET /api/v1/customers/{id}/gdpr-export` en
`POST /api/v1/customers/{id}/gdpr-erase` (admin). Anonimisering laat
factuurdata staan (10-jaar bewaarplicht, vermeld in de export als
`legal_retention`).

Nieuw: `GET /api/v1/audit-log?source=all|garage_register|peppol|
invoice_email&limit=100` (admin) → genormaliseerde
`{items[{source, id, entity_id, action, actor, created_at}], total}`.

Niet gedaan (bewust): QR-afbeelding vereist een QR-library (payload
is er wel). 2FA TOTP en echte SMP-lookup zijn in v41 gedaan; zie
`docs/RESTERENDE_PUNTEN.md`.

## Werkbon-sync (integratie frontend/backend, v40)

- `POST /api/v1/workorders/{id}/notify-ready` — "auto klaar"-e-mail,
  alleen bij `COMPLETED`/`INVOICED` (anders 422). Via het bestaande
  Gmail-statusmechanisme (`NotificationService`), gelogd in
  `notifications_log`. Zonder klant-e-mail of werkend kanaal:
  200 `{queued:false, sent:false, reason, message}` — geen vals succes.
  Gelukt: `{queued:true, sent:true, channel:"email", message}`.
- `GET /api/v1/workorders/{id}/payment-link` — portaal-loginlink naar
  de laatste factuur van de werkbon:
  `{payment_link, portal_url, invoice_id, invoice_number,
  payment_status, total, portal_visible:true, made_visible,
  requires_login:true}`. Er bestaat geen publiek betaaltoken;
  invite/reset-tokens worden niet hergebruikt. De factuur wordt
  `portal_visible=1` gezet zodat de link werkt. Geen factuur of geen
  actief portaalaccount → 422 met `details.reason`
  (`no_invoice` | `no_portal_account`).
- `POST /api/v1/workorders/{id}/inspection` — multipart `items`
  (JSON-lijst `[{item, result: ok|aandacht|actie}]`), `notes`,
  `photos[]` (jpg/png/webp/gif, max 10 foto's × 10 MB, MIME-check,
  opslag `uploads/inspections/`). JSON-body met items-array mag ook.
  Bewaard in `workorder_inspections` (migratie v40). Extra werk
  (aandacht/actie of notitie) is verplicht en zet de werkbon op
  `WAITING_APPROVAL` als de transitie dat toelaat; response 201 met
  `inspection_id, approval_status:"pending", workorder_status,
  status_changed, message`. Bij COMPLETED/INVOICED/CANCELLED → 422.
- Car-Pass queue/retry aanvaarden nu een optionele body
  `{mileage, work_description}` (werkbon-UI: km uit + werkenbeschrijving);
  zonder body bouwt de service beide uit werkbon + lijnen.
- Audit-log: `per_page` is alias van `limit`.
- Frontend factuurdetail haalt `GET /invoices/{id}/legal` op en merget
  `structured_reference`→`structured_communication`, `epc_payload`,
  `tax_breakdown`→`vat_breakdown`, `legal_mentions` en `archive`;
  Peppol-versturen blijft `POST /peppol/send/{id}` (status `sent`),
  retry is `POST /peppol/retry/{id}` (status `queued`).
