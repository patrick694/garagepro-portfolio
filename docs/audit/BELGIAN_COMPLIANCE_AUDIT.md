# Belgische wetgeving — audit 2026-12-19

Regels en implementatie staan in [../BELGISCHE_WETGEVING.md](../BELGISCHE_WETGEVING.md)
en [../VIN_CHASSIS.md](../VIN_CHASSIS.md). Dit document legt alleen de
auditstatus vast. **Geen enkele wettelijke claim hieronder is juridisch
geverifieerd**; ⚖ = externe verificatie door boekhouder/jurist vereist
vóór commercieel gebruik.

## Geverifieerd geïmplementeerd (technisch)

- Facturen: onveranderbaar na uitgifte, creditnota's, wettelijke
  vermeldingen, OGM-betaling, EPC-QR, btw per tarief, 10-jaar archief-export.
- Peppol BIS 3.0 UBL voor factuur + creditnota met validatie, inkomende
  UBL-verwerking, echte SMP-lookup, Storecove-koppeling (code).
- Car-Pass: standaardtermen + automatische queue, primair op VIN.
- Registerboek: genummerd en onveranderbaar; VIN verplicht in register,
  aankoop en margeregeling-verkoop; chassisnummer op factuur-PDF en UBL.
- CODA-bankimport met reconciliatie en dubbelboeking-bescherming.
- GDPR: export en anonimisering per klant, retentie-opschoning van logs.

## Bevindingen

### GP-006 — Factuurnummering: gaten bij verwijderd concept (P1, OPEN) ⚖
- Module/bestanden: factuurmodule (nummering bij aanmaak).
- Oorzaak: een conceptfactuur krijgt al een nummer; verwijderen van het
  concept laat een gat in de reeks.
- Risico: ⚖ opeenvolgende nummering is een wettelijke vereiste; of een
  gat door een verwijderd concept aanvaardbaar is, moet een boekhouder
  bevestigen.
- Oplossing: nummer pas toekennen bij definitief maken, of concepten
  alleen annuleren (niet verwijderen) met behoud van nummer.

### GP-007 — Peppol-productie onbewezen (P1, BLOCKED) ⚖
- Module/bestanden: Peppol-module, Storecove-koppeling.
- Bevinding: UBL-generatie en validatie zijn getest, maar verzending via
  een echt Access Point, Schematron-validatie tegen de productieregels en
  inkomende AP-ontvangst zijn nooit met echte credentials bewezen.
- Blokker: eigen Peppol/Access-Point-account nodig. ⚖ Productie-eisen
  (registratie, formaatversies) extern verifiëren.

### GP-008 — Car-Pass-productie onbewezen (P1, BLOCKED) ⚖
- Module/bestanden: Car-Pass-module.
- Bevinding: queue en standaardtermen werken; echte Car-Pass-aanmelding
  met productiecredentials is onbewezen (simulatie meldt eerlijk
  "Car-Pass inactief").
- Blokker: Car-Pass-account/overeenkomst nodig. ⚖ Verplichtingen per
  activiteit extern verifiëren.

### GP-011 — Geen DPA, privacyverklaring of voorwaarden (P1, OPEN) ⚖
- Bevinding: er zijn geen verwerkersovereenkomst (DPA), privacyverklaring
  of algemene voorwaarden voor klanten van GaragePro.
- Risico: ⚖ GDPR-verplichtingen bij verwerking van persoonsgegevens van
  garages en hun klanten.
- Oplossing: juridisch laten opstellen vóór pilot met echte persoonsgegevens.

### GP-017 — GDPR-productlaag onvolledig (P2, OPEN) ⚖
- Module/bestanden: GDPR-export/anonimisering, retentie.
- Bevinding: technische export/anonimisering bestaat; productlaag
  (verwerkingsregister, bewaartermijnen per categorie in UI, rechten-
  verzoeken-workflow) ontbreekt.
- Oplossing: aanvullen samen met GP-011; ⚖ termijnen extern verifiëren.

### Externe verificatie-checklist (boekhouder/jurist) ⚖
- Factuurnummering en gaten (GP-006), verplichte vermeldingen, btw-tarieven
  en margeregeling, 10-jaar bewaarplicht en archiefformaat.
- Registerboek: verplichte velden, nummering, onveranderbaarheid.
- Car-Pass: welke activiteiten, termijnen en vermeldingen (GP-008).
- Peppol: registratie- en formaatplichten, e-reporting vanaf 2028
  (nu alleen export; wet nog niet definitief).
