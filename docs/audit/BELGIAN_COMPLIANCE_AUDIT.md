# Belgische wetgeving — audit 2026-12-19

Regels en implementatie staan in [../BELGISCHE_WETGEVING.md](../BELGISCHE_WETGEVING.md)
en [../VIN_CHASSIS.md](../VIN_CHASSIS.md). Dit document legt alleen de
auditstatus vast. **Geen enkele wettelijke claim hieronder is juridisch
geverifieerd**; ⚖ = externe verificatie door boekhouder/jurist vereist
vóór commercieel gebruik.

## Geverifieerd geïmplementeerd (technisch)

- Facturen: onveranderbaar na uitgifte, creditnota's, wettelijke
  vermeldingen, OGM-betaling, EPC-QR, btw per tarief, 10-jaar archief-export.
- Factuurnummering (GP-006): concept = `CONCEPT-<id>` zonder OGM;
  definitief nummer + OGM pas atomair bij uitgifte
  (`issueInvoice`/`prepareIssue`), verwijderd concept laat geen
  gat, genummerd concept alleen annuleren, offerte verbruikt geen
  volgnummer. Zie [../BELGISCHE_WETGEVING.md](../BELGISCHE_WETGEVING.md).
- Peppol BIS 3.0 UBL voor factuur + creditnota met validatie, inkomende
  UBL-verwerking, echte SMP-lookup, Storecove-koppeling (code).
- Car-Pass: standaardtermen + automatische queue, primair op VIN.
- Registerboek: genummerd en onveranderbaar; VIN verplicht in register,
  aankoop en margeregeling-verkoop; chassisnummer op factuur-PDF en UBL.
- CODA-bankimport met reconciliatie en dubbelboeking-bescherming.
- GDPR: export en anonimisering per klant, retentie-opschoning van logs.

## Bevindingen

### GP-006 — Factuurnummering: gaten bij verwijderd concept (P1, VERIFIED) ⚖
- Module/bestanden: `InvoiceService::issueInvoice/prepareIssue`
  (allocatie), `CompanySettings::conceptNumber`, aanmaakpaden in
  `InvoiceController`/`InvoiceService`/`AutomationService`.
- Oorzaak was: een conceptfactuur kreeg al bij aanmaak een nummer
  uit het factuur-id; verwijderen van het concept liet een gat.
  Alleen uitstellen volstond niet (id-reeks blijft verbruikt), dus
  het volgnummer wordt nu bij uitgifte uit de bestaande jaarreeks
  toegekend (hoogste + 1, onder lock, idempotent).
- Fix: concept toont `CONCEPT-<id>` zonder OGM (ook legal/PDF/
  betaallink/Peppol verzinnen geen OGM meer voor concepten);
  definitief nummer + OGM bij uitgifte of mail-voorbereiding;
  genummerd concept verwijderen wordt geweigerd (annuleren);
  offerte krijgt geen factuurnummer. Geen migratie nodig
  (placeholder past in bestaande NOT NULL UNIQUE-kolom).
- Bewijs: `Gp006InvoiceNumberingTest` (10 tests, eerst 10/10 rood),
  volledige suite + simulatie + live dev/demo (zie
  CHANGELOG_AUDIT).
- Restrisico: ⚖ gedeelde factuur/creditnota-reeks en
  jaarreeks-start blijven GP-048 (OPEN); boekhouder moet
  bevestigen dat dit volstaat en hoe geannuleerde genummerde
  facturen verantwoord worden.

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

## Vervolgprompt B (fase 4) — verdieping België (2026-12-19)

Alleen documentatie, geen code-fix. Gedraaide tests: BelgianLegislation
20 tests / 141 assertions OK; Remaining/Vin/HardcoreTimeInvoice
40 / 354 OK; AuditV2/Backend/Rbac/Automation/CarPassMapper 59 / 483 OK
(1 warning). Groene tests bewijzen de onderstaande gaten niet weg:
ze dekken deze paden kennelijk niet (zie ook GP-026).

Correctie op de claim hierboven: "Peppol BIS 3.0 UBL met validatie"
was te sterk. Interne validatie is geen Schematron-validatie.
**Update 2026-12-19 (GP-066/GP-067 VERIFIED):** de generatie-gaten
hieronder zijn gefixt en de officiële CEN/Peppol-Schematron +
UBL-XSD draaien als CI-gate op gegenereerde samples. Lees de
Peppol-status gesplitst:

1. **Generatie: gefixt + Schematron-gate** — GP-066 (referenties
   verplicht, één Note, XSD-geldig) en GP-067 (regime × lijnen
   afgedwongen) zijn VERIFIED; 9 samples (elk regime, 21/6/12,
   creditnota) passeren XSD + CEN 1.3.16 + Peppol BIS 3.0.22 met
   0 fatale fouten. Dat is geen Access-Point-acceptatie.
2. **Transactie: BLOCKED + open gaten** — GP-007 (geen echt Access
   Point bewezen), plus GP-070 (geannuleerd/verwijderd verstuurbaar)
   en GP-071 (Storecove-beperkingen).
3. **Productie: BLOCKED op voorwaarden** — zie GP-007 hieronder.

### GP-066 — UBL mist BuyerReference/OrderReference; geen Schematron (P1, VERIFIED 2026-12-19)
- Bevinding: gegenereerde UBL bevat geen `BuyerReference` en geen
  `OrderReference`; dat is een fatale overtreding van
  PEPPOL-EN16931-R003. De interne `validate` voert geen
  Schematron-validatie uit en vangt dit dus niet.
- Risico: facturen worden bij verzending/ontvangst afgekeurd, terwijl
  de interne validatie "ok" meldt — valse zekerheid.
- Oplossing: referentie verplicht maken (of expliciete fallback die
  aan de regel voldoet), officiële Schematron als CI-gate opnemen en
  de claim "Peppol BIS 3.0 met validatie" afzwakken tot dat bewezen is.
- Fix (`b5ca183`, `fd1793f`, `75f1fb1`): `buyer_reference` (BT-10) /
  `purchase_order_reference` (BT-13) als factuurvelden (migratie
  v49), verplicht in UBL-validate/build (geen verzonnen fallback),
  creditnota erft ze, factuurdetail toont/bewerkt ze bij concept.
  Meegefixt wat de officiële gate blootlegde: maximaal één
  document-Note (R002) en de root-`cbc:PaymentReference` verwijderd
  (bestaat niet in UBL 2.1, maakte elke UBL XSD-ongeldig; OGM blijft
  `PaymentMeans/PaymentID`). Gate: `tools/peppol_schematron_gate.py`
  (gepinde artefacten op SHA-256) + CI-job `peppol-schematron`;
  rood gereproduceerd met de officiële regels (R003/R002/BR-AE-05/
  BR-AE-09 + XSD-fout), na de fix 9/9 samples 0 fataal. Claim
  afgezwakt: interne validatie ≠ Schematron/AP-acceptatie.

### GP-067 — Btw-regime niet afgedwongen tegen factuurlijnen (P1, VERIFIED 2026-12-19) ⚖
- Bevinding: het gekozen btw-regime wordt niet afgedwongen met de
  lijnen. Bij verlegging (AE) kan toch 21% in de UBL belanden
  (overtreding van de BR-AE-regels); bij margeregeling staat
  categorie S met het volledige bedrag. `validateUpdate` valideert
  `vat_regime` en `service_date` niet.
- Risico: ⚖ foutieve btw-vermelding op factuur/UBL; boekhouder moet
  regime-keuze en vermelding verifiëren.
- Oplossing: regime × lijnen als één validatie afdwingen bij aanmaak
  én update, met tests per regime (standaard, verlegging, marge).
- Fix (`135d647`): `BelgianInvoice::regimeLineErrors()` afgedwongen
  bij create, regime-wissel op concept, lijn-CRUD, uitgifte
  (`InvoiceService`) en UBL-validate; niet-standaard regimes eisen
  0%-lijnen, standaard alleen 0/6/12/21. Categorieën gecorrigeerd:
  verlegging AE+VATEX-EU-AE, intracommunautair K+VATEX-EU-IC (was
  AE) met `cac:Delivery` (BR-IC-11/12) en klant in andere
  EU-lidstaat, vrijgesteld E, margeregeling E+VATEX-EU-F (was S).
  Breakdown/totalen dwingen 0% af als tweede laag;
  `validateUpdate` valideert nu `vat_regime`/`service_date`.
  Endpoint-EAS per land (9932 was GB). ⚖ De regime-keuze en
  vermelding per dossier blijven boekhouder-verificatie.

### GP-068 — Car-Pass-auto-flow stuurt alleen kilometerstand (P1, VERIFIED) ⚖
- Bevinding: de automatische flow meldt alleen de km-stand aan;
  `submitDescription`/`checkStatus` worden nooit automatisch
  aangeroepen, `description_sent` blijft 0. De mock simuleert geen
  beschrijving, dus tests merken dit niet.
- Risico: ⚖ onvolledige Car-Pass-melding als de beschrijving
  verplicht is voor de activiteit; extern verifiëren (GP-008).
- Oplossing: beschrijving + statuscontrole in de auto-flow opnemen,
  mock uitbreiden zodat het pad echt getest wordt.
- Fix (`e31c200`, 2026-12-19): de verzendflow doet nu observatie →
  statuscontrole → werkbeschrijving (tenzij Car-Pass een probleem
  meldt) → eindstatus. Mock simuleert `ONGOING` met
  beschrijving-gevraagd en daarna `PROCESSED`, zonder netwerk.
  Expliciete `{mileage, work_description}`-body én fallback
  werkbon+lijnen live op dev (mock) geverifieerd:
  `description_sent=1`, status `processed`, Nederlandse
  `status_label`/`description_pending` voor de garagehouder.
  Mislukt alleen de beschrijving, dan hervat opnieuw proberen
  alleen status+beschrijving. ⚖ Live productie blijft onbevestigd
  (GP-008 BLOCKED); geen claim over echte Car-Pass-verwerking.

### GP-069 — Car-Pass-duplicaten en ontbrekende controles (P1, VERIFIED) ⚖
- Bevinding: directe submit omzeilt de queue-idempotentie; een retry
  maakt een nieuwe rij met geresette attempts; de queue heeft geen
  lock/unique tegen races; bij retry worden datum/km herberekend.
  Er is geen controle op werkorder-status, km-sanity of
  ondernemingsnummer (enterprise). `carpass.log` bevat VIN en
  kenteken zonder retentiebeleid.
- Risico: dubbele of afwijkende meldingen; ⚖ persoonsgegevens in een
  log zonder bewaartermijn.
- Oplossing: één idempotent pad (ook voor directe submit), unieke
  sleutel + lock in de queue, retry met oorspronkelijke datum/km,
  invoervalidatie, log-retentie en dataminimalisatie.
- Fix (`e31c200`, 2026-12-19): queue/directe submit/job/retry delen
  één pad; dubbele aanvragen geven `duplicate:true` met dezelfde
  rij/guid terug. Werkbon-lock + sending-claim + unieke actieve
  observatie per werkbon in de database (migratie v50; bestaande
  duplicaten worden `superseded`, niet verwijderd). Retry
  hergebruikt dezelfde rij met oorspronkelijke km/datum/
  beschrijving en behouden `attempts` (expliciete body mag
  corrigeren). Validatie: werkbon `COMPLETED`/`INVOICED`,
  km-sanity (positief, niet lager dan km-in, geen absurde stand),
  geldig ondernemingsnummer (ook in mock), strikte body-validatie.
  `carpass.log` redigeert VIN/plaat/ondernemingsnummer/guid en
  verwijdert entries ouder dan 30 dagen. Live geverifieerd:
  dubbele queue/submit/retry, 8× gelijktijdige queue = 1
  observatie, failed-retry behoudt rij/datum/attempts.

### GP-070 — Geannuleerde/verwijderde factuur via Peppol verstuurbaar (P2, OPEN)
- Bevinding: een geannuleerde of soft-deleted factuur kan nog via
  Peppol worden verstuurd.
- Oplossing: statusguard in het verzendpad + regressietest.

### GP-071 — Storecove-koppeling beperkt en niet idempotent (P2, OPEN)
- Bevinding: land/taal hardgecodeerd `BE:EN`, waardoor een
  buitenlandse klant onmogelijk is; de idempotency-guid bevat
  `updated_at`, zodat een wijziging een dubbele submission kan geven;
  er is geen webhook/polling voor de verzendstatus.
- Oplossing: land/taal uit klantgegevens, stabiele idempotency-sleutel
  per factuurversie, status-terugkoppeling via webhook of polling.

### GP-072 — Boekhoudexport en e-reporting tellen verkeerd (P2, OPEN) ⚖
- Bevinding: het maandrapport telt concept- en geannuleerde facturen
  mee en mist creditnota's en een deleted-filter; e-reporting telt
  geannuleerde facturen positief mee en het archief neemt offertes
  mee. Er is geen btw-aangifte of klantenlisting.
- Risico: ⚖ cijfers voor boekhouder/aangifte kloppen niet; welke
  rapporten verplicht zijn, extern verifiëren.
- Oplossing: één definitie van "uitgereikte factuur" voor alle
  exports, creditnota's correct verwerken, rapportagescope met
  boekhouder vastleggen.

### GP-073 — Inkomende UBL zonder ontvanger-/rekencontrole (P2, OPEN)
- Bevinding: inkomende UBL is alleen een upload; er is geen controle
  dat de ontvanger klopt, dat bedragen rekenkundig kloppen, of dat
  het document verder verwerkt wordt.
- Oplossing: ontvanger- en arithmetiekvalidatie bij import en een
  verwerkingsstatus (ontvangen/geboekt/geweigerd).

### GP-074 — Bewaartermijn-meldingen inconsistent: 7 vs 10 jaar (P3, OPEN) ⚖
- Bevinding: meldingen over bewaartermijn spreken elkaar tegen
  (7 tegenover 10 jaar).
- Oplossing: ⚖ juiste termijn per documentcategorie extern
  bevestigen en overal gelijk trekken.

### GP-075 — Registerboek: geen auto-lock, geen codelijst, gaten onzichtbaar (P2, OPEN) ⚖
- Bevinding: het register vergrendelt niet automatisch; de code is
  een vrij getal 0–127 zonder codelijst; de btw van de aannemer
  (contractor) wordt niet gevalideerd; de export toont gaten pas
  vanaf `min(sequence)`, dus een ontbrekend begin valt niet op; er
  zijn geen FK's naar werkorder/factuur.
- Risico: ⚖ register voldoet mogelijk niet aan vormvereisten;
  onvolledigheid blijft onzichtbaar.
- Oplossing: auto-lock, gevalideerde codelijst, btw-validatie,
  gatendetectie vanaf 1, FK's waar passend; vorm extern verifiëren.

### Bestaand opnieuw bevestigd (fase 4)
- GP-006/GP-048 (factuurnummering, P1/P2 OPEN ⚖) ongewijzigd.
- GP-007 (Peppol, P1 BLOCKED ⚖): productie vereist een Access
  Point-account van een juridische entiteit (afzender), API-key van
  sandbox naar productie, een eigen Belgisch nummer als
  ontvanger/verzender, een test-ontvanger met bewijs van `delivered`,
  een Schematron-CI-gate (gedaan bij GP-066), inkomende webhook/polling
  en een DPA met de boekhouder ⚖.
- GP-008 (Car-Pass, P1 BLOCKED ⚖): productie vereist een
  overeenkomst per vestiging (beta/prod), ondernemingsnummer, een
  testobservatie in beta, actuele activiteitencodes en ⚖ bevestiging
  van de plichten per activiteit. De codekant (GP-068/GP-069) is
  gefixt en in mock geverifieerd; alleen de externe
  productiebevestiging blijft BLOCKED.
- GP-011 (P1 OPEN ⚖): geen DPA/privacyverklaring/voorwaarden.
- GP-017 (P2 OPEN ⚖): GDPR-export onvolledig met hardgecodeerde
  controller; erasure-gaten voor o.a. `peppol_id`, foto's, uploads,
  logs en backups.
- Verder OPEN bevestigd: GP-037…GP-040, GP-049, GP-052, GP-055,
  GP-058, GP-059, GP-061.

Eerlijke samenvatting fase 4 (update 2026-12-19): Peppol-generatie
is gefixt met Schematron/XSD-CI-gate (GP-066/GP-067 VERIFIED),
Peppol-transactie en -productie
zijn BLOCKED (GP-007) met open gaten GP-070/GP-071; Car-Pass-code
is gefixt (GP-068/GP-069 VERIFIED in mock) maar productie blijft
BLOCKED (GP-008);
GDPR blijft onvolledig (GP-011/GP-017); het register heeft
vormgaten (GP-075); e-reporting is export-only met telfouten
(GP-072) tot de wet definitief is ⚖.
