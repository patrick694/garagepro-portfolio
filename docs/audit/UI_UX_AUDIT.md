# UI/UX audit — 2026-12-19

Frontend: vanilla JS-modules, i18n-pariteit 710 sleutels × NL/FR/EN
(hoofdmodules), Playwright E2E (69 tests). Handleiding:
[../HANDLEIDING.md](../HANDLEIDING.md) (zie GP-025).

## Tijdens deze audit hersteld en geverifieerd

### GP-021 — Betaalpagina eindstatussen en IBAN (P2, VERIFIED)
- Module/bestanden: publieke betaalpagina.
- Bevinding: betaalde/vervallen facturen toonden geen duidelijke eindstatus;
  IBAN-weergave onvolledig. Hersteld in commit `5e0518e`, E2E-gedekt.

### GP-022 — Eindstatus-confirm en deelbetaling-waarschuwing (P2, VERIFIED)
- Module/bestanden: werkorder-/factuur-UI.
- Bevinding: overgang naar eindstatus zonder bevestiging; deelbetaling
  zonder waarschuwing. UI hersteld (`5e0518e`); backend-deelbedrag blijft
  open als GP-016.

### GP-023 — Mobiele logout ontbrak (P3, VERIFIED)
- Module/bestanden: mobiele navigatie. Hersteld in `5e0518e`.

### GP-024 — Must-change-password UI (P2, VERIFIED)
- Module/bestanden: login-/account-UI bij GP-005. Restricted flow toont
  alleen wachtwoord-wijzigen tot het wachtwoord is vervangen.

## Open bevindingen

### GP-016 — Deelbedrag ontbreekt in backend (P2, OPEN)
- Module/bestanden: factuurbetalingen.
- Oorzaak: UI waarschuwt bij deelbetaling (GP-022), maar de backend kent
  geen deelbedrag-registratie per betaling.
- Risico: kasboek/betaalstatus kan afwijken van werkelijk ontvangen bedrag.
- Oplossing: betalingen als aparte regels met bedrag/datum/methode.

### GP-029 — Keten-vervolgacties ontbreken (FE-04) (P2, OPEN)
- Bevinding: na een stap in de keten klant → voertuig → werkorder →
  factuur → betaling biedt de UI geen directe vervolgactie; gebruiker
  moet zelf navigeren en zoeken.
- Oplossing: contextuele vervolgknoppen per detailpagina.

### GP-030 — Rol-afhankelijke knoppen (FE-05) (P2, OPEN)
- Bevinding: knoppen die een rol niet mag gebruiken zijn soms zichtbaar
  en falen pas bij klikken (backend weigert correct; UX is misleidend).
- Oplossing: UI-permissies spiegelen aan `Permissions.php` (zie ook GP-014).

### GP-031 — i18n in detailmodals en portaal (P3, OPEN)
- Bevinding: hoofdmodules hebben volledige NL/FR/EN-pariteit (710×3,
  geverifieerd); diepe detailmodals/toasts en het klantenportaal vallen
  deels terug op Nederlands.
- Oplossing: sleutels aanvullen; pariteitstest uitbreiden naar portaal.

### GP-032 — Toegankelijkheid: contrast (P3, OPEN)
- Bevinding: sommige secundaire teksten/badges halen vermoedelijk geen
  WCAG AA-contrast; niet systematisch gemeten.
- Oplossing: contrast-audit + kleurcorrecties, focus-states controleren.

### GP-033 — Laadarchitectuur en deep-linking (P3, OPEN)
- Bevinding: modules laden niet lui; URL's dragen geen diepe staat
  (geen deelbare links naar klant/werkorder/factuur).
- Oplossing: hash-routing met entity-id's; code-splitting per module.

## Fase 5 verdieping (vervolgprompt C, 2026-12-19) — garagehouder-scenario

Methode: code gelezen van intake tot betaling, e2e-specs als bewijs,
niet-destructief live dev (alleen login + GET's, demo niet gemuteerd).
Telmethode: 1 handeling = 1 klik/tik, 1 veld invullen/selecteren
(typen = 1) of 1 confirm/alert wegklikken; scrollen/lezen/zoeken in
dropdowns niet meegeteld — de balie-ervaring is dus zwaarder.
Scenario: 1 arbeidsregel + 1 onderdeel uit voorraad, factuur uit
werkorder, contant betalen, dossier afsluiten, start ingelogd op
dashboard (login zelf = 3).

| Stap | Bekende plaat/klant | Onbekende plaat, nieuwe klant+voertuig |
|---|---|---|
| Plaat typen → resultaat (live vanaf 3 tekens) → +Werkbon | 2 | 2 (→ "Voertuig aanmaken") |
| Voertuigmodal eist bestaande klant → omweg Klanten, +Nieuwe Klant, naam, opslaan, klant aanklikken, +Voertuig, plaat opnieuw typen, opslaan | — | 11 |
| Werkorder omschrijving + aanmaken (detail opent automatisch) | 2 | 4 |
| Arbeidsregel (aantal/uurtarief/21% vooringevuld) | 3 | 3 |
| Onderdeelregel (type, voorraadartikel exact selecteren, Toevoegen) | 3 | 3 |
| Status → Afgewerkt | 1 | 1 |
| Factureer Werkbon + confirm + alert (landt in facturenlijst) | 3 | 3 |
| Factuurrij openen, betaalmiddel→contant, "Betaald", confirm | 4 | 4 |
| Modal sluiten; afsluiten via Werkorders → kaart → status | 4 | 4 |
| **Totaal minimaal (alleen verplichte velden)** | **22** | **35** |

Praktisch komen daar bij een nieuwe klant ~11 velden bij
(telefoon/e-mail/adres, merk/model/km/VIN, km-in/monteur) →
±46 handelingen, 6 modals. Wie status/afsluiting overslaat doet de
bekende route in 18 — de snelle route is de onvolledige route
(GP-082/GP-083).

Velden per modal (`frontend/index.html`): klant 12–13 velden, 1
verplicht (naam); voertuig 11, 2 verplicht (klant, kenteken);
werkorder 10, 3 verplicht maar voertuig zonder `*` in het label
terwijl `saveNewWO` het eist; werkregel 5 + conditioneel
voorraadveld; handmatige factuur 10, bedrag excl. btw feitelijk
verplicht zonder `*`; betaling 2 + statusknoppen.

Sterk: plaat-first intake op dashboard/werkorders/voertuigen met
live suggesties, deeltreffers en VIN-alternatief; goede
voorinvulling; werkorderstatus vrij corrigeren met waarschuwing;
betaalconfirm met bedrag (GP-022); deelbetaling-waarschuwing eerlijk
(GP-016). Vastlopen gebeurt bij afwijking van het gelukkige pad:
nieuwe klant, typfout, eenmalig onderdeel, verkeerde betaling,
dossier netjes afsluiten. Geen nieuwe P0.

### GP-080 — Correctie onmogelijk in UI (P1, VERIFIED 2026-12-19)
- Werkregel, werkorderkop (klant/voertuig/monteur/km/omschrijving) en
  voertuig zijn niet bewerk- of verwijderbaar (alleen POST op
  `workorder-lines`, `werkorders.js:274`; geen edit-acties in
  klanten/voertuigen/werkorders/facturatie); betaling is eindstation
  (`betaald: []`, `facturatie.js:147`) — verkeerd betaalmiddel/datum
  of per ongeluk betaald is niet terug te draaien.
- Risico: typfout in prijs/aantal = vastlopen of creditnota-omweg.
- Oplossing: bewerken/verwijderen met guards (niet na facturatie),
  betaalcorrectie met auditspoor.

### GP-081 — Intake-doodlopende weg nieuwe klant (P1, VERIFIED 2026-12-19)
- Onbekende plaat → "Voertuig aanmaken", maar de modal eist een
  bestaande klant zonder "+ nieuwe klant" (`index.html:1196-1225`,
  `wetgeving.js:385-387`); de ingetypt plaat gaat verloren bij de
  omweg via Klanten. Na klant/voertuig opslaan geen vervolgactie of
  succesmelding (`klanten.js:268`, `voertuigen.js:149`); factureren
  landt in de lijst met alert i.p.v. detail (`werkorders.js:530-532`).
  Verdiept GP-029.
- Oplossing: inline klant aanmaken vanuit voertuigmodal met
  plaat-behoud; vervolgacties na opslaan/factureren.

### GP-082 — Geen dossier-afsluiting/aflevering (P1, VERIFIED 2026-12-19)
- Geen AFGELEVERD-status in de canonieke select
  (`utils.js:276-284`; handleiding beschrijft die wel, GP-025),
  geen afsluitchecklist (factuur betaald? Car-Pass? register? auto
  klaar?), km-uit alleen via de Car-Pass-knop
  (`werkorders.js:640,684,721`), betaling sluit de werkorder niet.
- Oplossing: afleverstatus + checklist die openstaande wettelijke
  stappen toont vóór afsluiten.

### GP-083 — Factureren vanuit elke status (P1, VERIFIED 2026-12-19)
- "Factureer Werkbon" verschijnt zodra er ≥1 regel is, ongeacht
  status — ook OPEN of GEANNULEERD (`werkorders.js:212`) — met alleen
  een generieke confirm zonder bedrag/status
  (`werkorders.js:516-532`).
- Oplossing: statusguard (backend + UI) en confirm met bedrag,
  status en openstaande punten.

### GP-084 — Onderdeelregel te star (P2, OPEN)
- Onderdeel moet een bestaand voorraadartikel zijn, exact gekozen
  uit een datalist (`werkorders.js:256-260`); geen inline artikel
  aanmaken, vrije/eenmalige regel alleen via onuitgelegd type
  "Extern", geen kortingveld, geen 12%-btw in de regelselect
  (backend kent 12% wel), prijs €0 stil toegestaan en aantal 0 wordt
  via `|| 1` zelfs 1 (`werkorders.js:244-248`); arbeid als
  "aantal × prijs" i.p.v. "uren × uurtarief" nodigt uit tot
  totaalbedrag intypen.
- Oplossing: vrije regel + inline artikel, korting, 12%, €0-waarschuwing,
  labels uren/uurtarief.

### GP-085 — Datakwaliteit te laat afgedwongen (P2, OPEN)
- Geen klant-duplicaatwaarschuwing op naam/e-mail/telefoon
  (`klanten.js:220-268`); "Voornaam" en "Bedrijfsnaam" altijd
  zichtbaar, type schakelt alleen de btw-rij (`klanten.js:215-218`);
  btw/adres niet verplicht maar blokkeren later Peppol (waarschuwing
  pas in factuurdetail, `facturatie.js:464-480`); VIN optioneel bij
  voertuigaanmaak maar verplicht in register/Car-Pass; plaatformaat
  niet gevalideerd (`formatPlateBE` geeft onbekende formaten
  ongewijzigd terug, `utils.js:387-398`) — typfout wordt stil een
  nieuw voertuig.
- Oplossing: duplicaatcheck, contextuele velden, vroege
  volledigheidswaarschuwingen, plaatvalidatie met bevestiging.

### GP-086 — Werkverlies zonder waarschuwing (P2, OPEN)
- ESC/modal sluiten zonder dirty-check, idle-lock na 20 min wist
  alles (`auth.js:17-35`), geen concept/autosave; na elke werkregel
  heropent het detail bovenaan en is de scrollpositie kwijt
  (`werkorders.js:285-290`).
- Oplossing: dirty-confirm, conceptbewaring, scroll behouden.

### GP-087 — Mobiel/tablet (P2, OPEN)
- Breakpoints alleen 900/640/560px. Positief: intake stapelt,
  `.gp-touch` 44px op intake/Peppol/Car-Pass, invoer 16px tegen
  iOS-zoom, e2e bewijst geen horizontale overflow op
  dashboard/intake/nav. Problemen: klantenmodule vast grid
  `300px 1fr` zonder mobiele override (`garagepro.css:194`);
  tabellen (voertuigen 9 kolommen, werkregels 7) en kanban
  (6 × min. 190px) alleen horizontaal scrollbaar met totaal/acties
  buiten beeld; gewone knoppen ~30px hoog, alleen ≤560px min. 38px —
  tablet (561–900px) krijgt geen touch-vergroting. Aanvulling op
  GP-032.
- Oplossing: mobiele klantenlayout, touch-targets ≥44px ook op
  tablet, tabelprioriteiten.

### GP-088 — Schaal: alles ophalen en renderen (P2, OPEN)
- `index.html` 101.459 B (gzip 17.943), CSS 64.618 B (gzip
  12.557), JS 610.028 B raw / 152.402 B gzip, alles statisch
  geïmporteerd incl. i18n 117.680 B (3 talen); alleen Chart.js en
  statistieken laden lui. Geen bundling/minificatie/hash,
  `Cache-Control: no-cache` (gzip aan). `refreshData` haalt bij
  login, modulewissel (throttle 60s) en elke 5 min 16 collecties
  volledig op (`fetchAll` 100/pagina, cap 5.000, `api.js:278-320`)
  en rendert alle modules opnieuw. Live dev kleine data: 18 GET's,
  102.652 B, sequentieel 162 ms — prima nu, schaalt lineair.
  Render-caps inconsistent (klanten 100, voertuigen 200, kanban
  10/kolom, werkorder-/facturenlijst onbegrensd); klantselects
  stoppen bij 500 zonder zoekveld (`voertuigen.js:70`,
  `werkorders.js:306`) — klant 501 onbereikbaar — terwijl
  factuurselects onbegrensd renderen (`facturatie.js:325,329`).
  Aanvulling op GP-033.
- Oplossing: lazy modules, gepagineerde/zoekbare selects, gerichte
  refresh.

### GP-089 — Primaire actie begraven onder jargon (P2, OPEN)
- In factuurdetail staan vóór "Betaalstatus wijzigen" eerst
  voertuig-, Peppol- (4 knoppen + UBL-jargon, ook bij particulieren),
  betaalgegevens-, betaallink-, btw- en wettelijke secties
  (`facturatie.js:211-213,500-605`): betaling registreren zit
  onderaan tussen ±17 knoppen. Werkorderdetail idem met
  Car-Pass/inspectie vóór factureren. Handmatige factuur kan direct
  als "betaald" of "creditnota" zonder origineel-koppeling
  (`index.html:1297-1298`).
- Oplossing: primaire balie-acties bovenaan, wettelijke secties
  inklapbaar/contextueel.

### GP-090 — Geen eerste-keer-begeleiding (P2, OPEN)
- 20 modules in de navigatie (`ui.js:16-37`, mobiel horizontaal
  scrollend zonder zoek/favorieten), geen help-link, onboarding of
  setup-checklist (bedrijfsgegevens, IBAN, uurtarief) vóór de eerste
  factuur.
- Oplossing: setup-checklist + help-verwijzing naar handleiding
  (GP-025).

### GP-091 — Terminologie/statusmodel inconsistent (P3, OPEN)
- Werkorder vs werkbon, kenteken vs nummerplaat, COMPLETED =
  "Afgewerkt" (select) vs "Klaar" (kanban/filter),
  concept/open/verstuurd overlappen (`wetgeving.js:250`,
  `utils.js:261-284`, `index.html:365-372`).
- Oplossing: één begrippenlijst in UI + handleiding.

### GP-092 — Validatiepresentatie (P3, OPEN)
- Verplichte velden inconsistent met `*`, fouten alleen onderaan de
  modal zonder veldkoppeling/focus (uitzonderingen VIN/bedrag/
  voorraad), veel native alert/confirm (facturatie 15×,
  werkorders 11×) (`index.html:1244,1297-1305`).
- Oplossing: veldniveau-fouten met focus, consistente markering.

Bestaand bevestigd: GP-025 (handleiding beschrijft bewerken/
verwijderen en statussen NIEUW/AFGELEVERD die de UI niet heeft),
GP-029 (GP-081 is het concrete geval), GP-030 (monteur ziet
"Factureer Werkbon" zonder facturatie-nav; boekhouding ziet
"+ Werkorder" bij klanten — rolcheck alleen in nav), GP-031
(dashboard-intakelabel en werkorder-/factuurdetail hardcoded NL),
GP-032 (GP-087 nieuw), GP-033 (GP-088 nieuw), GP-016/GP-022.
Eindoordeel garagehouder: bekende-klant-route is balie-vriendelijk
(22 handelingen); pilot-relevante UX-blokkers GP-080/081/082/083
zijn op 2026-12-19 VERIFIED (correctie-UI met guards, intake-
vervolg, DELIVERED + afsluitchecklist incl. register_status op de
WO-response, factuur-statusguard; bewijs in REMEDIATION_TRACKER
en CHANGELOG_AUDIT, CI-run 50454606267 9/9). Geen nieuwe P0.
