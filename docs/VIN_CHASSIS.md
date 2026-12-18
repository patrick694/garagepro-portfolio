# Chassisnummer (VIN) als kernveld — backend-contract (v42)

Het chassisnummer is het kernveld waarmee een voertuig door de hele
garageflow identificeerbaar blijft: onderdelen opzoeken, Car-Pass,
factuurinformatie, het wettelijke registerboek en aankoop/verkoop.
Veldnaam overal: **`vin`** (registerboek: canonieke kolom
`chassis_number`, `vin` wordt als alias geaccepteerd en teruggegeven).

## Validatie (ISO 3779)

- Exact 17 tekens, `A-Z`/`0-9`, **zonder I, O en Q**.
- Invoer wordt genormaliseerd: spaties/koppeltekens eruit, uppercase.
- Ongeldig formaat → `422 VALIDATION_ERROR`, NL-melding, veld `vin`
  (registerboek: velden `chassis_number` én `vin`).
- Controlecijfer (positie 9) wordt **nooit hard geweigerd**: EU-VINs
  hebben vaak geen geldig Noord-Amerikaans controlecijfer.
  Voertuig-/vloot-/register-responsen bevatten daarom
  `vin_check_digit_valid` (`bool|null`) en `vin_warning`
  (`string|null`, NL-waarschuwing als het controlecijfer afwijkt).

## Voertuigen

- `vin` is uniek onder **actieve** voertuigen (DB:
  `uk_vehicles_vin_active` op gegenereerde kolom `vin_active`,
  migratie v42). Duplicaat → `409 VIN_DUPLICATE` met NL-melding.
  Een inactief voertuig blokkeert hergebruik niet.
- Zoeken op VIN-deelstring: `GET /vehicles?search=`,
  `GET /vehicles/search?q=`, globaal `GET /search` +
  quick-search (voertuigen, werkorders en facturen matchen ook op
  het VIN van het gekoppelde voertuig) en
  `GET /autocomplete/vehicles?q=`.

## Onderdelen opzoeken

`GET /stock?vin=<deelstring>[&search=...]` en
`GET /stock/search?q=...&vin=<deelstring>` (min. 4 tekens; een
volledig 17-teken VIN wordt formaat-gevalideerd).

Eerlijke grens: **er is geen OEM-compatibiliteitscatalogus** in
GaragePro. De respons bevat `vin_context` met
`compatibility_source: "workorder_history"`: onderdelen die eerder
op werkorders van dat voertuig gebruikt zijn staan bovenaan
(`used_for_vin: true`, `used_for_vehicle_count`), de rest is gewone
voorraad. Geen of meerdere voertuig-matches →
`found: false` resp. `ambiguous: true` met uitleg, geen gokwerk.

## Car-Pass

- Identificatie is **VIN-primair**: payload bevat `vin` zodra het
  voertuig er een heeft; `licensePlate` alleen zonder VIN.
- Zonder VIN én zonder plaat → eerlijke `422`-fout
  ("Voertuig heeft geen chassisnummer (VIN) of nummerplaat…").
- Een ingevuld maar ongeldig VIN wordt geweigerd met de melding het
  chassisnummer te corrigeren of te verwijderen — geen stille
  terugval op de plaat en geen ongeldig nummer naar Car-Pass.
- Queue-respons bevat `vin`, `license_plate`, `identification`
  (`vin`|`license_plate`) en `vin_check_digit_valid`; de payload
  wordt al bij het klaarzetten in `request_data` vastgelegd.

## Registerboek

- `chassis_number` (alias `vin`) is verplicht en moet een geldig
  ISO 3779-VIN zijn; zonder/ongeldig → 422. Dat geldt ook voor
  update (samengevoegde rij) en correctie via tegenboeking.
- Lijst/detail/export (JSON én CSV) bevatten `vin` naast
  `chassis_number`, plus `vin_check_digit_valid`/`vin_warning`.

## Factuur

- `invoices.vin` (v42) wordt automatisch overgenomen van het
  werkorder-voertuig (aanmaken handmatig én vanuit werkorder;
  creditnota neemt het over). Handmatig meegeven mag ook.
- `GET /invoices/{id}/legal` geeft `vin` en
  `vehicle: {id, license_plate, vin, make, model,
  vin_check_digit_valid, vin_warning}`.
- De PDF toont een voertuigblok met plaat en
  "Chassisnummer (VIN): …".
- Peppol UBL (BIS Billing 3.0) zet het als
  `cbc:Note` "Chassisnummer (VIN): …" (BT-22). Bewust géén
  `AdditionalDocumentReference`: die is in BIS bedoeld voor
  bijlagen met een `DocumentTypeCode` en een VIN daarin riskeert
  schematron-afkeuring. Inkomende UBL leest die Note terug naar
  `vin`. Een ongeldig VIN blokkeert UBL-validatie met NL-melding.

## Aankoop / verkoop

- **Aankoop** (vloot, `fleet_vehicles.vin` v42): zodra
  `purchase_price > 0` is een geldig VIN verplicht (422, veld
  `vin`), bij aanmaken én bij updates die maar één van beide
  velden raken.
- **Verkoop** (margeregeling, gebruikte goederen): een factuur met
  `vat_regime: "margeregeling"` vereist een VIN — bij aanmaken
  (auto-fill uit het werkorder-voertuig telt) en bij uitgifte van
  een concept. Zo blijft de verkoop aan het voertuig gekoppeld
  voor registerboek en Car-Pass.

## CODA / kasboek — eerlijk

CODA is een **bankafschrift**, geen voertuigregister; er wordt geen
nep-koppeling gelegd. De enige VIN-uitbreiding zit in de bestaande
referentie-matching: staat er een exact, formaat-geldig
chassisnummer in de vrije mededeling van een inkomende transactie
én hoort daar precies één openstaande factuur bij (eigen
`invoices.vin` of via het werkorder-voertuig), dan matcht die als
`reference`-match met 90% vertrouwen (na OGM 100% en
factuurnummer-referentie 95%, vóór bedrag-matching). Bij nul of
meerdere kandidaten gebeurt er niets. In het kasboek is een VIN in
omschrijving/referentie gewoon doorzoekbaar; meer wordt niet
gesuggereerd.

## Migratie v42

`database/migration_v42_vin_chassis.sql` (ook in `docker_init.sql`):
normaliseert bestaande VINs, maakt latere actieve dubbels leeg
(oudste record behoudt het nummer), voegt de unique index en de
`vin`-kolommen op `fleet_vehicles`/`invoices` toe, backfillt
fictieve demo-VINs en zet de register-seed recht. Bestaande
installaties draaien hem via `POST /api/v1/migrations/run`.
Migratie v43 herstelt de register-backfill collation-veilig voor
installaties waar v42 daarop faalde.
