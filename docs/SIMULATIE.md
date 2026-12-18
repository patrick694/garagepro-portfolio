# End-to-end simulatie

`tools/simulate_workflow.py` doorloopt de volledige garageflow via de
echte REST API (alleen Python-stdlib, geen extra packages) en
controleert elke stap met een duidelijke `PASS`/`WARN`/`FAIL`-regel
plus een JSON-samenvatting aan het einde. Exitcode is `1` zodra een
stap `FAIL` is; `WARN` betekent een eerlijke weigering van de API
(bijvoorbeeld Car-Pass die niet actief is), geen nep-succes.

## Draaien

Het wachtwoord komt uit een omgevingsvariabele of argument — nooit
uit de repo:

```bash
GARAGEPRO_EMAIL=admin@garagepro.local \
GARAGEPRO_PASSWORD='…' \
python3 tools/simulate_workflow.py
```

Standaard tegen de lokale dev-omgeving (`http://127.0.0.1:8099/api/v1`).
Opties:

| Optie | Betekenis |
|---|---|
| `--base-url URL` | API-basis (of `GARAGEPRO_BASE_URL`) |
| `--email` / `--password` | Login (of `GARAGEPRO_EMAIL` / `GARAGEPRO_PASSWORD`) |
| `--keep-data` | SIM-data niet opruimen |
| `--marker SIM-…` | Vaste marker in plaats van een unieke per run |
| `--skip-seed-check` | Seed-baselinecontrole overslaan (andere omgeving) |

Draai dit tegen dev/test, niet tegen de publieke demo of productie:
de simulatie maakt echte records aan (zie Cleanup hieronder).

## Wat er gecontroleerd wordt

Alle testdata krijgt een unieke `SIM-<tijdstempel>`-marker.

1. Login + baseline-snapshot (aantallen klanten/voertuigen/
   werkorders/facturen).
2. Zakelijke klant met een geldig Belgisch btw-nummer (mod97 wordt
   in het script zelf nagerekend).
3. Voertuig met nummerplaat, VIN en kilometerstand.
4. Leverancier + stockitem.
5. Werkorder (`OPEN`) en planning voor een medewerker op een
   toekomstige datum, zonder overlap (het script zoekt zelf een
   vrij tijdslot).
6. Werkbrug: status `IN_PROGRESS`, tijdregistratie van 1,5 uur,
   tijdsync (`actual_hours`/`actual_cost`) en kostprijscontrole.
7. Werkorderlijnen: arbeid 1,5 × € 60 aan 21% btw en onderdeel
   2 × € 50 aan 6% btw.
8. Status `WAITING_PARTS`, bestelling via
   `POST /orders/from-workorder/{id}`, status `ORDERED`, ontvangst
   van alle items, bestelling `DELIVERED` en voorraad exact
   opgeboekt (geen dubbeltelling).
9. Werkorder afronden (`COMPLETED`) en factuur via
   `POST /invoices/from-workorder/{id}`; lijnen, subtotaal
   (€ 190,00), btw (€ 24,90) en totaal (€ 214,90) worden exact
   geverifieerd, net als de werkorderstatus `INVOICED`.
10. Factuur uitgeven (`open`) en `GET /invoices/{id}/legal`:
    btw per tarief (21%: € 90,00/€ 18,90; 6%: € 100,00/€ 6,00),
    gestructureerde mededeling (OGM, mod97), EPC-betaalpayload met
    bedrag en OGM, wettelijke vermeldingen en 10-jaar archief
    (`retain_until`, hash, `issued_at`).
11. Peppol: `validate` moet geldig zijn, de UBL-download
    (`?format=xml`) bevat factuurnummer, klant-btw en totaal,
    daarna `queue` en `status`. Zonder geconfigureerd Access Point
    blijft de status eerlijk `queued`/`failed`; er wordt niets als
    verzonden voorgesteld dat niet verzonden is.
12. Betaallink aanmaken en de publieke betaalpagina anoniem ophalen:
    `amount_due` en OGM kloppen en er lekt geen klant-PII
    (naam/e-mail/btw/marker) in de publieke payload.
13. Betaling registreren (`betaald` + `payment_type:
    overschrijving`): precies één kasboekboeking
    (`factuur_betaling`, referentie = factuurnummer) van exact het
    restbedrag, en herhalen van de betaald-status maakt geen
    tweede boeking.
14. Car-Pass: standaardtermen, `queue` en `workorder-status`. Als
    de integratie niet actief is, is een eerlijke 422 een `WARN`.
15. Garageregister: nieuwe entry krijgt een server-side volgnummer,
    daarna `lock` (wijzigen geeft daarna 403) en de export bevat de
    entry met nummeringscontrole.
16. Audit-log bevat de registeracties (en Peppol-acties als de queue
    gelogd is).
17. Archief-export (`/invoices/archive-export`) bevat de factuur.
18. CODA: alleen lezen — settings/stats/transactions bereikbaar en
    de kasboekreferentie + OGM zijn matchbaar. Er wordt bewust geen
    nep-CODA-bestand geïmporteerd.
19. Cleanup en seed-verificatie (zie hieronder).

## Cleanup en wat bewust blijft staan

Standaard ruimt het script op in veilige volgorde via de API:
betaallink intrekken, planning, tijdregistratie, bestelling,
stockitem, leverancier, werkorder, voertuig, klant.

Wat de API terecht weigert, blijft staan en wordt gerapporteerd —
er wordt nooit rechtstreeks in de database gerommeld:

- **Wettelijk/onwijzigbaar:** de uitgegeven en betaalde factuur
  (SIM-gemarkeerd in de notities), de vergrendelde
  garageregister-entry, de kasboekboeking en de audit-sporen.
- **Guard-beschermd:** de geleverde bestelling (alleen concepten
  mogen weg), de leverancier met bestellingen, het werkorder met
  status `INVOICED` en klant/voertuig met relaties.

Elke run laat dus een kleine, duidelijk SIM-gemarkeerde restant
achter in dev. Dat is bewust: zo blijft de wettelijke keten
(factuur → kasboek → register → audit) controleerbaar.

Na de cleanup verifieert het script de seed-baseline: de 6
seed-klanten, 7 seed-voertuigen, 6 seed-werkorders en 3
seed-facturen zijn nog aanwezig en alle vooraf bestaande records
bestaan nog. De totalen mogen door SIM-restanten hoger zijn; de
exacte aantallen voor/na staan in de uitvoer en de JSON.

## Bevindingen van de eerste run (2026-12-18)

De eerste simulatierun legde drie echte bugs bloot, die meteen
gefixt zijn met tests (`tests/Unit/SimulationFindingsTest.php`):

1. **Garageregister gaf 500** bij een tekstuele `code` (tinyint-
   kolom) in plaats van 422. Het register valideert nu alle velden
   (`GarageRegisterController::validateEntry`).
2. **Leverancier met bestellingen verwijderen gaf 500** (FK-fout)
   in plaats van 422. Er is nu een expliciete guard in
   `SupplierService::deleteSupplier`.
3. **Voorraadontvangst telde dubbel** in `quantity_in_stock`
   (2 ontvangen → 4). MySQL evalueert `SET`-toewijzingen van links
   naar rechts; de SQL hoogt `quantity_in_stock` nu vanaf zichzelf
   op in plaats van vanaf de al bijgewerkte `quantity`.
