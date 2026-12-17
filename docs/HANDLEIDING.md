# GaragePro — Gebruikershandleiding

**Versie:** 1.0  
**Datum:** 21 Maart 2026  
**Bedrijf:** GaragePro Demo  
**Systeem:** GaragePro ERP — Garage Management Systeem  
**URL:** https://garagepro.local/wordpress/wp-admin/

---

## Inhoudsopgave

1. [Inleiding](#1-inleiding)
2. [Dashboard](#2-dashboard)
3. [Klantenbeheer](#3-klantenbeheer)
4. [Voertuigbeheer](#4-voertuigbeheer)
5. [Werkorders](#5-werkorders)
6. [Planning](#6-planning)
7. [Tijdregistratie](#7-tijdregistratie)
8. [Facturatie](#8-facturatie)
9. [Voorraad](#9-voorraad)
10. [Instellingen](#10-instellingen)
11. [Veelgestelde Vragen](#11-veelgestelde-vragen)
12. [Support & Contact](#12-support--contact)

---

# 1. Inleiding

## 1.1 Welkom bij GaragePro

GaragePro is het op maat gemaakte ERP-systeem voor GaragePro Demo. Het systeem beheert alle bedrijfsprocessen — van klantenintake tot facturatie — in één centrale applicatie, geïntegreerd in WordPress.

GaragePro vervangt handmatige processen, Excel-bestanden en losse administratie door een modern, gebruiksvriendelijk systeem dat realtime inzicht geeft in werkorders, planning, voertuigen en financiën.

## 1.2 Systeemvereisten

| Vereiste | Minimaal |
|----------|----------|
| Browser | Chrome 90+, Firefox 90+, Edge 90+, Safari 15+ |
| Schermresolutie | 1280x720 (aanbevolen: 1920x1080) |
| Internetverbinding | Vereist (online applicatie) |

> **Tip:** GaragePro werkt ook op tablets (iPad, Android). Gebruik bij voorkeur liggend (landscape) formaat.

## 1.3 Inloggen

1. Open uw browser en ga naar: **https://garagepro.local/wordpress/wp-admin/**
2. Vul uw **gebruikersnaam** en **wachtwoord** in
3. Klik op **Inloggen**
4. U komt op het WordPress dashboard — klik in het linkermenu op **GaragePro**

> **Let op:** Uw inloggegevens worden verstrekt door de administrator. Wijzig uw wachtwoord regelmatig via **WordPress > Profiel > Wachtwoord wijzigen**.

## 1.4 Rollen en Rechten

GaragePro kent vier gebruikersrollen. Elke rol ziet alleen de menuonderdelen en functies waarvoor toestemming is verleend.

| Rol | Toegang | Typisch gebruik |
|-----|---------|-----------------|
| **Administrator** | Volledig — alle modules, instellingen | Eigenaar, bedrijfsleider |
| **Receptie** | Klanten, werkorders, planning, facturen | Balie, planning, klantencontact |
| **Monteur** | Werkorders (lezen), planning, tijdregistratie | Werkplaatsmedewerker |
| **Boekhouding** | Facturen, betalingen, rapportages | Financieel medewerker, accountant |

## 1.5 Navigatie

Na het openen van GaragePro ziet u:
- **Zijbalk (links)**: Hoofdnavigatie met pictogrammen — klik om naar een module te gaan
- **Topbalk (boven)**: Paginatitel + acties (zoals "Nieuwe werkorder")
- **Hoofdgebied (midden)**: De inhoud van de geselecteerde pagina

**Toetsenbordnavigatie:** Druk op **Tab** om door de interface te navigeren. Er verschijnt een blauwe focusrand rond het actieve element. Gebruik **Enter** of **Spatiebalk** om te activeren.

**Snelnavigatie:** Bij het eerste gebruik van Tab verschijnt bovenaan de link *"Spring naar inhoud"* — klik hierop om direct naar de hoofdinhoud te springen.

### Beschikbare menu-items per rol

| Menu-item | Admin | Receptie | Monteur | Boekhouding |
|-----------|:-----:|:--------:|:-------:|:-----------:|
| Dashboard | V | V | V | V |
| Werkorders | V | V | L | — |
| Klanten | V | V | — | — |
| Voertuigen | V | V | V | — |
| Planning | V | V | V | — |
| Facturen | V | V | — | V |
| Voorraad | V | V | — | V |
| Medewerkers | V | — | — | — |
| Vloot | V | — | — | — |
| Leveranciers | V | V | — | V |
| Instellingen | V | — | — | — |

> V = Volledig, L = Alleen lezen

---

# 2. Dashboard

## 2.1 Overzicht

Het Dashboard is uw startpagina na inloggen. Het toont een realtime overzicht van de belangrijkste bedrijfsinformatie, afgestemd op uw rol.

**Titels per rol:**
- Administrator / Receptie: **"Dashboard"**
- Monteur: **"Mijn Werk"**
- Boekhouding: **"Financieel Overzicht"**

## 2.2 KPI-kaarten (bovenaan)

De gekleurde kaarten bovenaan tonen direct de belangrijkste cijfers:

| Kaart | Omschrijving | Klikbaar? |
|-------|-------------|-----------|
| Open werkorders | Totaal aantal niet-afgeronde werkorders | Ja, naar Werkorders |
| In uitvoering | Werkorders die momenteel bewerkt worden | Nee |
| Wacht onderdelen | Werkorders in wachtstatus (geel als > 0) | Nee |
| Omzet deze maand | Totale omzet incl. BTW van de huidige maand | Nee |
| Achterstallig | Facturen met verstreken vervaldatum (rood als > 0) | Ja, naar Facturen |
| Keuring binnenkort | Voertuigen met keuring binnen 30 dagen | Ja, naar Voertuigen |

> **Financiele kaarten** (Omzet, Achterstallig) zijn alleen zichtbaar voor Administrator, Receptie en Boekhouding.

## 2.3 Recente Werkorders

Een tabel met de 7 meest recent gewijzigde werkorders. Per werkorder ziet u:
- **Werkordernummer** (bijv. WO-2026-001)
- **Klant** (naam of bedrijfsnaam)
- **Status** (kleurgecodeerd: Nieuw, In uitvoering, Klaar, etc.)
- **Prioriteit** (Urgent, Hoog, Normaal, Laag)

Klik op een werkorder om deze te openen.

## 2.4 Werkplaats Bezetting

Een visuele balk die toont hoe de werkplaats bezet is:
- **Groen — In uitvoering:** Werkorders waar actief aan gewerkt wordt
- **Geel — Wachtend:** Werkorders die wachten (onderdelen, goedkeuring)
- **Blauw — Overig:** Nieuwe werkorders en diagnose

Daaronder (indien beschikbaar): **Gemiddelde bruto-marge** in percentage. Groen als >= 30%, rood als lager.

## 2.5 Omzet Grafiek (6 maanden)

Een staafdiagram met de omzet van de afgelopen 6 maanden (incl. BTW). Per maand wordt het totale factuurbedrag weergegeven. Alleen zichtbaar voor gebruikers met financiele rechten.

## 2.6 Openstaande Facturen

Een overzicht van de facturen met status "verstuurd" (dus nog niet betaald):
- **Factuurnummer** + **Bedrag** + **Vervaldatum**
- Vervallen facturen worden **rood** gemarkeerd met waarschuwingsicoon
- Klik op een factuur om deze te openen
- Knop "Alles" gaat naar de volledige facturenpagina

## 2.7 Keuring Meldingen

Twee types meldingen:
- **Verlopen keuringen:** Voertuigen waarvan de keuring al verstreken is — onmiddellijke actie vereist
- **Keuringen binnen 30 dagen:** Voertuigen die binnenkort gekeurd moeten worden

Klik op een voertuig om de detailpagina te openen en contact op te nemen met de klant.

---

# 3. Klantenbeheer

## 3.1 Overzicht — Klantenlijst

**Navigatie:** Zijbalk > **Klanten**

De klantenlijst toont alle klanten in een tabel met de volgende kolommen:

| Kolom | Omschrijving |
|-------|-------------|
| Naam | Bedrijfsnaam (met contactpersoon eronder) of persoonsnaam |
| Type | Particulier, Bedrijf, Verzekering, Lease |
| Email | E-mailadres van de klant |
| Telefoon | Telefoonnummer |
| Stad | Woonplaats |
| Voertuigen | Aantal gekoppelde voertuigen |
| Actief | Ja of Nee |

### Zoeken
Typ in het zoekveld bovenaan om te filteren op **naam, email, bedrijf of BTW-nummer**. De resultaten worden automatisch bijgewerkt.

### Filteren
Gebruik het filtermenu om te filteren op:
- **Type:** Particulier, Bedrijf, Verzekering, Leasemaatschappij
- **Status:** Actief / Inactief

### Sorteren
Klik op een kolomkop om te sorteren. Klik nogmaals om de sorteerrichting om te draaien (A-Z / Z-A).

### Paginering
Onderaan de tabel kunt u:
- Navigeren tussen pagina's (vorige/volgende of paginanummer)
- Het aantal resultaten per pagina wijzigen (10, 25, 50, 100)

## 3.2 Nieuwe Klant Aanmaken

1. Klik op de knop **"+ Nieuwe klant"** rechtsboven
2. Vul het formulier in. Velden met een rode ster (*) zijn verplicht.

### Formuliersecties

**Sectie 1 — Contactgegevens:**

| Veld | Type | Verplicht | Opmerking |
|------|------|:---------:|-----------|
| Type klant | Dropdown | Ja | Particulier, Bedrijf, Verzekering, Lease |
| Contactpersoon | Tekst | Ja | Volledige naam |
| Bedrijfsnaam | Tekst | — | Verschijnt alleen bij type niet-Particulier |
| BTW-nummer | Tekst | — | Verschijnt alleen bij type niet-Particulier. Formaat: BE0123.456.789 |

**Sectie 2 — Communicatie:**

| Veld | Type | Verplicht |
|------|------|:---------:|
| E-mailadres | Email | Ja |
| Telefoon | Telefoon | — |
| GSM | Telefoon | — |

**Sectie 3 — Adres:**

| Veld | Type | Verplicht |
|------|------|:---------:|
| Straat + nummer | Tekst | — |
| Postcode | Tekst | — |
| Stad | Tekst | — |
| Land | Dropdown | — |

**Sectie 4 — Opties:**

| Veld | Type | Standaard |
|------|------|-----------|
| Actief | Checkbox | Aan |
| GDPR toestemming | Checkbox | Uit |
| Klantenportaal | Checkbox | Uit |

**Sectie 5 — Notities:**
Vrij tekstveld voor interne opmerkingen over de klant.

3. Klik op **"Opslaan"** om de klant aan te maken
4. U wordt doorgestuurd naar de bewerkpagina

> **Tip:** Het systeem controleert automatisch of verplichte velden zijn ingevuld. Foutmeldingen verschijnen direct onder het betreffende veld.

## 3.3 Klant Bewerken

1. Klik op een klant in de lijst, of klik op het bewerkicoon bij de klant
2. Het formulier opent met de bestaande gegevens ingevuld
3. Wijzig de gewenste velden
4. Klik op **"Opslaan"**

In de **zijbalk** (rechts) ziet u extra informatie:
- **Klant-ID** en aanmaakdatum
- **Gekoppelde voertuigen** — klik om naar het voertuig te gaan
- **Recente werkorders** — klik om de werkorder te openen

## 3.4 Klant Verwijderen

1. Open de klant in de bewerkpagina
2. Klik op **"Verwijderen"** (rode knop)
3. Er verschijnt een bevestigingsdialoog: *"Weet u zeker dat u deze klant wilt verwijderen?"*
4. Klik op **"Verwijderen"** om te bevestigen, of **"Annuleren"** om terug te gaan

> **Waarschuwing:** Een klant verwijderen is definitief. Alle koppelingen met voertuigen en werkorders worden verbroken. Overweeg om de klant **inactief** te zetten in plaats van te verwijderen.

---

# 4. Voertuigbeheer

## 4.1 Overzicht — Voertuigenlijst

**Navigatie:** Zijbalk > **Voertuigen**

| Kolom | Omschrijving |
|-------|-------------|
| Kenteken | Belgisch kenteken in monospace lettertype |
| Merk + Model | Bijv. Volkswagen Golf |
| Bouwjaar | Productiejaar |
| Brandstof | Benzine, Diesel, Elektrisch, Hybride, LPG |
| Eigenaar | Naam van gekoppelde klant |
| Keuring | Datum volgende keuring met kleurcodering |
| Actief | Ja of Nee |

### Keuringskleurcodes
- **Groen (datum):** Keuring is nog geldig (meer dan 30 dagen)
- **Geel (klokicoon):** Keuring vervalt binnen 30 dagen — plan actie
- **Rood (waarschuwing Verlopen):** Keuring is al verstreken — onmiddellijk handelen

### Zoeken
Zoek op **kenteken, VIN-nummer, merk of model**.

### Filteren
- **Brandstof:** Benzine, Diesel, Elektrisch, Hybride, LPG
- **Status:** Actief / Inactief

## 4.2 Nieuw Voertuig Aanmaken

1. Klik op **"+ Nieuw voertuig"**
2. Vul het formulier in:

**Sectie 1 — Voertuiggegevens:**

| Veld | Type | Verplicht | Opmerking |
|------|------|:---------:|-----------|
| Kenteken | Tekst | Ja | Uniek per voertuig |
| VIN | Tekst | — | Chassisnummer (17 tekens) |
| Merk | Tekst | Ja | Bijv. "Volkswagen" |
| Model | Tekst | Ja | Bijv. "Golf" |
| Bouwjaar | Getal | — | |
| Kleur | Tekst | — | |

**Sectie 2 — Technisch:**

| Veld | Type | Verplicht |
|------|------|:---------:|
| Brandstof | Dropdown | — |
| Cilinderinhoud | Getal | — |
| Vermogen (kW) | Getal | — |
| Transmissie | Dropdown | — |

**Sectie 3 — Eigenaar:**

| Veld | Type | Verplicht |
|------|------|:---------:|
| Klant | Dropdown | Ja |

De klantendropdown toont alle actieve klanten. Typ om te zoeken.

**Sectie 4 — Keuring en Verzekering:**

| Veld | Type | Verplicht |
|------|------|:---------:|
| Keuringsdatum | Datum | — |
| Eerste inschrijving | Datum | — |

**Sectie 5 — Notities**

3. Klik op **"Opslaan"**

## 4.3 Voertuig Bewerken

Klik op een voertuig in de lijst. In de **zijbalk** ziet u:
- **Eigenaar** — klik om naar de klant te gaan
- **Voertuiginformatie** (kenteken, VIN, bouwjaar)
- **Gekoppelde werkorders** — historiek van reparaties

## 4.4 Voertuig Verwijderen

Zelfde procedure als bij klanten: open het voertuig, klik **Verwijderen**, bevestig.

> **Tip:** Zet voertuigen liever op inactief als het voertuig is verkocht. Zo behoudt u de werkorderhistoriek.

---

# 5. Werkorders

## 5.1 Overzicht — Werkorderlijst

**Navigatie:** Zijbalk > **Werkorders**

De werkorderlijst is het hart van het systeem. Hier beheert u alle lopende en afgeronde reparaties.

| Kolom | Omschrijving |
|-------|-------------|
| # | Werkordernummer (bijv. WO-2026-001) |
| Klant | Klantnaam of bedrijfsnaam |
| Voertuig | Kenteken |
| Status | Kleurgecodeerde statusbadge |
| Prioriteit | Urgent, Hoog, Normaal, Laag |
| Monteur | Toegewezen medewerker |
| Datum | Aanmaakdatum |

### Statuswaarden Werkorder

| Status | Kleur | Betekenis |
|--------|-------|-----------|
| NIEUW | Blauw | Zojuist aangemaakt, nog niet ingepland |
| INGEPLANT | Lichtblauw | Staat in de planning |
| IN_BEHANDELING | Oranje | Receptie verwerkt de intake |
| DIAGNOSE | Paars | Monteur onderzoekt het probleem |
| WACHT_ONDERDELEN | Geel | Onderdelen besteld, wachtend op levering |
| WACHT_GOEDKEURING | Geel | Offerte verstuurd, wacht op klantakkoord |
| WERKEN_GESTART | Oranje | Monteur is begonnen met werken |
| IN_UITVOERING | Groen | Actieve reparatie |
| KWALITEITSCONTROLE | Paars | Laatste check voor aflevering |
| KLAAR | Groen | Voertuig is klaar voor ophaling |
| GEFACTUREERD | Grijs | Factuur is verstuurd |
| AFGELEVERD | Grijs | Voertuig opgehaald door klant |
| GEANNULEERD | Rood | Werkorder is geannuleerd |

### Prioriteiten

| Prioriteit | Weergave | Gebruik |
|-----------|----------|---------|
| Urgent | Rood | Voertuig niet rijdbaar, onmiddellijke reparatie |
| Hoog | Oranje | Klant heeft voertuig snel nodig |
| Normaal | Standaard | Reguliere reparatie/onderhoud |
| Laag | Grijs | Kan wachten, niet dringend |

### Zoeken en Filteren
- **Zoeken:** Werkordernummer, klantnaam, kenteken
- **Filter op status:** Alle statussen hierboven
- **Filter op prioriteit:** Urgent, Hoog, Normaal, Laag

## 5.2 Nieuwe Werkorder Aanmaken

1. Klik op **"+ Nieuwe werkorder"**
2. Vul het formulier in:

**Sectie 1 — Klant en Voertuig:**

| Veld | Type | Verplicht | Opmerking |
|------|------|:---------:|-----------|
| Klant | Dropdown | Ja | Kies uit bestaande klanten |
| Voertuig | Dropdown | Ja | Toont voertuigen (wordt gefilterd op klant) |

**Sectie 2 — Werkorder-informatie:**

| Veld | Type | Verplicht | Opmerking |
|------|------|:---------:|-----------|
| Werkordernummer | Alleen-lezen | — | Automatisch gegenereerd |
| Status | Dropdown | Ja | Start meestal op NIEUW |
| Prioriteit | Dropdown | Ja | Normaal als standaard |
| Toegewezen aan | Dropdown | — | Kies een monteur |
| Beloofde datum | Datum | — | Wanneer het voertuig klaar moet zijn |

**Sectie 3 — Omschrijving:**

| Veld | Type | Verplicht |
|------|------|:---------:|
| Werkbeschrijving | Tekstvak | — |
| Interne notities | Tekstvak | — |

**Sectie 4 — Kilometerstand:**

| Veld | Type | Verplicht |
|------|------|:---------:|
| Km-stand intake | Getal | — |
| Geschatte uren | Getal | — |

3. Klik op **"Opslaan"**

## 5.3 Werkorder Bewerken

Open een werkorder vanuit de lijst. U ziet:

### Formulier (links)
Alle velden uit sectie 5.2, met de huidige waarden ingevuld. Wijzig wat nodig is.

### Zijbalk (rechts)
- **Status-overzicht:** Huidige status + prioriteit met kleurindicatie
- **Klantinfo:** Naam, telefoon, email — klik voor klantdetail
- **Voertuiginfo:** Kenteken, merk/model — klik voor voertuigdetail
- **Gekoppelde facturen:** Facturen die bij deze werkorder horen — klik om te openen

### Werkorderregels
Onder het formulier vindt u de **Werkorderregels-editor** waarmee u:
- Arbeidsregels toevoegt (uren x uurtarief)
- Onderdelen toevoegt (aantal x prijs)
- Omschrijving, hoeveelheid en prijs per regel instelt
- Regels verwijdert

## 5.4 Werkorder Verwijderen

1. Open de werkorder in de bewerkpagina
2. Klik op **"Verwijderen"** (rode knop)
3. Bevestig in het dialoogvenster

> **Let op:** Gekoppelde facturen worden **niet** automatisch verwijderd. Verwijder eerst de factuur of ontkoppel deze.

## 5.5 Typische Werkflow Receptie

Hieronder de stappen bij een standaard werkorder:

1. Klant belt — Zoek klant op (of maak nieuwe aan)
2. Open "Nieuwe werkorder" — Selecteer klant + voertuig
3. Vul beschrijving in — Stel prioriteit in — Wijs monteur toe
4. Status: NIEUW, klik Opslaan
5. Plan werkorder in via Planning-pagina
6. Status: INGEPLANT
7. Monteur start — Status: WERKEN_GESTART / IN_UITVOERING
8. Monteur klaar — Status: KWALITEITSCONTROLE, dan KLAAR
9. Maak factuur aan — Status: GEFACTUREERD
10. Klant haalt voertuig op — Status: AFGELEVERD

---

# 6. Planning

## 6.1 Overzicht — Weekkalender

**Navigatie:** Zijbalk > **Planning**

De planningspagina toont een weekoverzicht in roostertabel-formaat:
- **Rijen:** Medewerkers (monteurs, receptie)
- **Kolommen:** Werkdagen (maandag t/m vrijdag)
- **Blokken:** Gekleurde items per medewerker per dag

### Week Navigatie
- **Vorige week** — Ga naar de voorgaande week
- **Vandaag** — Spring naar de huidige week
- **Volgende week** — Ga naar de volgende week

De weekaanduiding toont: *"Week 12 — 17 mrt - 21 mrt 2026"*

## 6.2 Planning Items

Elk planningsblock in het rooster toont:
- **Titel** (bijv. werkordernummer of taak)
- **Tijden** (start/eind indien ingevuld)
- **Statuskleur:**
  - Blauw = Gepland
  - Geel = Bezig
  - Groen = Afgerond
  - Grijs = Geannuleerd

Klik op een planningsitem om de **detailmodal** te openen met alle informatie.

## 6.3 Nieuw Planningsitem

1. Klik op de knop **"+ Nieuw item"** of klik op een lege cel in het rooster
2. Vul in:
   - **Medewerker** — wie wordt ingepland
   - **Datum** — welke dag
   - **Start-/eindtijd** (optioneel)
   - **Werkorder** (optioneel) — koppel aan een bestaande werkorder
   - **Titel / omschrijving**
   - **Status:** Gepland (standaard)
3. Klik op **"Opslaan"**

## 6.4 Planningsitem Bewerken

1. Klik op het item in het rooster
2. De detailmodal opent met alle informatie
3. Wijzig de gewenste velden
4. Klik op **"Opslaan"**

> **Tip:** Items zonder gekoppelde werkorder zijn **stand-alone items** — nuttig voor vergaderingen, verlof, of interne taken.

---

# 7. Tijdregistratie

## 7.1 Overzicht — Medewerkers

**Navigatie:** Zijbalk > **Medewerkers**

De medewerkerspagina combineert twee functies:
1. **Medewerkerslijst** — overzicht van alle medewerkers
2. **Tijdregistratie** — start/stop timer voor urenregistratie

### Medewerkerstabel

| Kolom | Omschrijving |
|-------|-------------|
| Naam | Voornaam + achternaam, met functietitel eronder |
| Functie | Functieomschrijving |
| Rol | Admin, Monteur, Receptie, Boekhouding (kleurgecodeerd) |
| Uurtarief | Intern uurtarief in EUR |
| Telefoon | Telefoonnummer |
| Actief | Ja of Nee |

### Filteren
- **Rol:** Admin, Monteur, Receptie, Boekhouding
- **Status:** Actief / Inactief

## 7.2 Timer Gebruiken

De timer staat onderaan de pagina:

1. **Start** — Klik op de groene startknop om een tijdregistratie te beginnen
2. **Live teller**: De timer tikt mee, u ziet de verstreken tijd (uu:mm:ss)
3. **Stop** — Klik op de stopknop om de registratie te beeindigen
4. De uren worden automatisch opgeslagen

### Werkorder Koppeling
Bij het starten/stoppen van de timer kan een werkorder worden geselecteerd, zodat de uren direct aan de juiste werkorder worden gekoppeld.

## 7.3 Recente Uren

Naast de timer toont het **Recente uren-paneel** de laatst geregistreerde uren:
- **Datum** + **Duur** (uu:mm)
- **Medewerker**
- **Werkorder** (indien gekoppeld)

---

# 8. Facturatie

## 8.1 Overzicht — Facturenlijst

**Navigatie:** Zijbalk > **Facturen**

| Kolom | Omschrijving |
|-------|-------------|
| Factuurnr | Uniek factuurnummer |
| Status | Concept, Verstuurd, Betaald, Geannuleerd |
| Klant | Klantnaam |
| Datum | Factuurdatum |
| Vervaldatum | Uiterste betaaldatum (rood als verstreken) |
| Subtotaal | Bedrag excl. BTW |
| BTW | BTW-bedrag |
| Totaal | Bedrag incl. BTW |

### Statusbadges Factuur

| Status | Kleur | Betekenis |
|--------|-------|-----------|
| concept | Grijs | Factuur in voorbereiding, nog niet verstuurd |
| verstuurd | Blauw | Factuur verstuurd naar klant, wacht op betaling |
| betaald | Groen | Factuur volledig betaald |
| deels_betaald | Oranje | Gedeeltelijke betaling ontvangen |
| geannuleerd | Rood | Factuur geannuleerd / gecrediteerd |

### Vervaldatum Waarschuwing
Facturen met een verstreken vervaldatum worden **rood** weergegeven met een waarschuwingsicoon. Dit helpt u snel te zien welke facturen achterstallig zijn.

### Zoeken en Filteren
- **Zoeken:** Factuurnummer, klantnaam
- **Filter op status:** Concept, Verstuurd, Betaald, etc.

## 8.2 Factuur Bekijken / Bewerken

Klik op een factuur in de lijst om de details te zien:
- **Klantgegevens** — naam, adres, BTW-nummer
- **Factuurregels** — omschrijving, hoeveelheid, eenheidsprijs, totaal per regel
- **Subtotaal, BTW (21%), Totaal**
- **Status** — wijzig de status (bijv. van "verstuurd" naar "betaald")

## 8.3 Factuur Verwijderen

1. Open de factuur
2. Klik op **"Verwijderen"**, bevestig

> **Waarschuwing:** Verwijderde facturen kunnen niet worden hersteld. Gebruik bij voorkeur de status "geannuleerd" om een auditspoor te behouden.

## 8.4 Tips voor Facturatie

- **Automatische koppeling:** Facturen worden automatisch gekoppeld aan de werkorder waaruit ze zijn aangemaakt
- **Bedragen:** Alle bedragen worden weergegeven in Euro met Belgisch nummerformaat (komma als decimaalteken)
- **BTW:** Het standaard BTW-tarief is 21%. Dit kan worden ingesteld via Instellingen, tabblad Facturatie

---

# 9. Voorraad

## 9.1 Overzicht — Voorraadlijst

**Navigatie:** Zijbalk > **Voorraad**

De voorraadpagina beheert alle onderdelen en materialen:

| Kolom | Omschrijving |
|-------|-------------|
| Code | Artikelcode (uniek) |
| Artikel | Artikelnaam + artikelnummer + EAN |
| Categorie | Onderdelen, Elektronica, Banden, etc. |
| Voorraad | Huidige hoeveelheid |
| Min. voorraad | Minimum bestelniveau |
| Verkoopprijs | Verkoopprijs in EUR |
| Locatie | Opslaglocatie (magazijn, stelling) |

### Low-Stock Waarschuwing
Artikelen waarvan de **voorraad < minimumvoorraad** worden **rood** gemarkeerd. Dit signaleert dat u moet bijbestellen.

### Zoeken en Filteren
- **Zoeken:** Artikelcode, naam, artikelnummer
- **Filter op categorie:** Onderdelen, Elektronica, Banden, Olie en Vloeistoffen, etc.
- **Filter op status:** Actief / Inactief

## 9.2 Voorraad Beheren

Klik op een artikel om de details te zien en te bewerken:
- Wijzig de **hoeveelheid** na ontvangst van een levering
- Stel de **minimumvoorraad** in om automatische waarschuwingen te krijgen
- Wijzig de **verkoopprijs** indien nodig

## 9.3 Artikel Verwijderen

Open het artikel, klik **Verwijderen**, bevestig.

> **Tip:** Zet artikelen die u niet meer verkoopt op inactief in plaats van verwijderen, zodat historische werkorderregels intact blijven.

---

# 10. Instellingen

**Navigatie:** Zijbalk > **Instellingen** (alleen Administrator)

De instellingenpagina bevat vijf tabbladen:

## 10.1 Bedrijf

Uw bedrijfsgegevens die op facturen en correspondentie verschijnen:

| Veld | Omschrijving |
|------|-------------|
| Bedrijfsnaam | Officiele naam (bijv. "GaragePro Demo") |
| BTW-nummer | Uw BE BTW-nummer |
| Adres | Straat, postcode, stad |
| Telefoon | Bedrijfstelefoon |
| E-mailadres | Algemeen emailadres |
| Website | Bedrijfswebsite |
| KBO-nummer | Kruispuntbank van Ondernemingen |
| IBAN | Bankrekening voor betalingen |

Wijzigingen worden opgeslagen met de knop **"Opslaan"** onderaan.

## 10.2 Facturatie

Instellingen voor het facturatiesysteem:

| Veld | Omschrijving |
|------|-------------|
| Factuurprefix | Prefix voor factuurnummers (bijv. "F-2026-") |
| Volgend nummer | Volgende factuurnummer dat wordt gegenereerd |
| BTW-tarief | Standaard BTW-percentage (21%) |
| Betalingstermijn | Dagen tot vervaldatum (bijv. 30 dagen) |
| Factuurvoet | Tekst onderaan de factuur (bijv. "Netto te betalen binnen 30 dagen") |

## 10.3 Integraties

Koppelingen met externe systemen:

| Integratie | Omschrijving |
|-----------|-------------|
| **CarPass** | Belgisch systeem voor kilometerstand-registratie |
| **PEPPOL** | E-facturatie via het PEPPOL-netwerk |
| **SEPAy** | Betalingsprovider voor online betalingen |
| **DIV** | Dienst voor Inschrijving van Voertuigen |
| **CODA** | Bankafschriftverwerking (Belgisch CODA-formaat) |
| **Google Calendar** | Synchronisatie van planning naar Google Agenda |

Per integratie kunt u de API-sleutel en instellingen configureren.

## 10.4 E-mail en Notificaties

Configuratie voor e-mailnotificaties:
- **SMTP-instellingen** — server, poort, encryptie, gebruikersnaam, wachtwoord
- **Notificatietypes** — welke meldingen automatisch worden verstuurd
- **Sjablonen** — aanpasing van de e-mailteksten

## 10.5 Gebruikers

Beheer van GaragePro-gebruikers:
- Overzicht van alle gebruikers met hun rol
- Roltoewijzing (Administrator, Receptie, Monteur, Boekhouding)
- Gebruiker activeren/deactiveren

> **Belangrijk:** Gebruikers worden beheerd via WordPress. Nieuwe gebruikers aanmaken doet u via **WordPress > Gebruikers > Nieuwe toevoegen**, waarna u hier de GaragePro-rol kunt toewijzen.

---

# 11. Veelgestelde Vragen

## Inloggen en Toegang

**V: Ik ben mijn wachtwoord vergeten.**
A: Klik op "Wachtwoord vergeten?" op de WordPress-inlogpagina. U ontvangt een resetlink per e-mail.

**V: Ik zie niet alle menu-items.**
A: De zichtbare menu-items zijn afhankelijk van uw rol. Neem contact op met de administrator als u extra rechten nodig heeft.

**V: Kan ik vanaf mijn telefoon werken?**
A: Ja, GaragePro werkt in mobiele browsers. Gebruik bij voorkeur een tablet in liggende stand voor het beste resultaat.

## Werkorders

**V: Het werkordernummer wordt niet automatisch ingevuld.**
A: Het werkordernummer wordt gegenereerd bij het opslaan. Sla de werkorder eerst op, dan verschijnt het nummer.

**V: Kan ik een werkorder opnieuw openen nadat deze is afgeleverd?**
A: Ja, wijzig de status terug naar de gewenste stap (bijv. IN_UITVOERING). Het systeem houdt alle statuswijzigingen bij.

**V: Hoe koppel ik een werkorder aan een factuur?**
A: Facturen worden automatisch gekoppeld wanneer ze vanuit een werkorder worden aangemaakt. U kunt de koppeling zien in de werkorder-zijbalk.

## Klanten en Voertuigen

**V: Een klant heeft meerdere voertuigen — moet ik alles apart invullen?**
A: Nee, maak eerst de klant aan en voeg vervolgens de voertuigen toe. Elk voertuig wordt gekoppeld aan de klant via de dropdown "Eigenaar".

**V: Een voertuig is verkocht — wat nu?**
A: Zet het voertuig op **inactief**. De werkorderhistoriek blijft bewaard. U kunt het voertuig desgewenst aan de nieuwe eigenaar (nieuwe klant) koppelen.

**V: Hoe controleer ik of keuringen verlopen zijn?**
A: Het Dashboard toont automatisch voertuigen met een verlopen of binnenkort vervallende keuring. U kunt ook filteren op de Voertuigenpagina.

## Planning

**V: Kan ik een planningsitem verplaatsen naar een andere dag?**
A: Open het item, wijzig de datum en sla op. Drag-and-drop wordt in een toekomstige versie toegevoegd.

**V: Ik wil vakantie/verlof inplannen.**
A: Maak een planningsitem aan zonder werkorder-koppeling. Gebruik de titel voor beschrijving (bijv. "Vakantie Jean").

## Facturatie

**V: Hoe wijzig ik het BTW-tarief?**
A: Ga naar **Instellingen > Facturatie** en pas het standaard BTW-tarief aan.

**V: Kan ik een factuur e-mailen naar de klant?**
A: Ja, indien de e-mailinstellingen correct zijn geconfigureerd in **Instellingen > E-mail en Notificaties**.

**V: Een factuur is foutief — wat nu?**
A: Stel de status in op **"Geannuleerd"** en maak een nieuwe, correcte factuur aan. Verwijder facturen bij voorkeur niet vanwege het auditspoor.

## Voorraad

**V: Wanneer krijg ik een low-stock waarschuwing?**
A: Zodra de **huidige voorraad < minimumvoorraad** wordt het artikel rood gemarkeerd in de voorraadlijst en (indien ingesteld) ontvangt u een notificatie.

**V: Hoe registreer ik een nieuwe levering?**
A: Open het artikel in de voorraadlijst en verhoog de hoeveelheid handmatig.

---

# 12. Support en Contact

## Hulp Nodig?

| Contact | Gegevens |
|---------|---------|
| **Administrator** | Neem contact op met de bedrijfsbeheerder |
| **Technisch probleem** | Neem een screenshot + beschrijf de stappen die u nam |
| **E-mail** | (volgens bedrijfsinstellingen) |

## Foutmeldingen

Als u een foutmelding ziet:
1. **Vernieuw de pagina** (F5 of Ctrl+R)
2. Als de fout aanhoudt: maak een screenshot
3. Noteer wat u deed toen de fout optrad
4. Meld het aan de administrator

Het systeem heeft ingebouwde foutafhandeling:
- **ErrorBoundary:** Bij een onverwachte fout verschijnt een herstelscherm met de knop *"Opnieuw laden"*
- **Offline modus:** Als de internetverbinding wegvalt, verschijnt een melding *"Geen internetverbinding"*. Het systeem probeert automatisch opnieuw te verbinden

## Sneltoetsen

| Toets | Actie |
|-------|-------|
| Tab | Navigeer naar volgend element |
| Shift+Tab | Navigeer naar vorig element |
| Enter | Activeer geselecteerde knop/link |
| Spatiebalk | Activeer geselecteerde knop |
| Escape | Sluit dialoogvenster |

---

## Bijlage A — Leveranciersbeheer

**Navigatie:** Zijbalk > **Leveranciers**

De leveranciersmodule beheert uw onderdelen- en dienstleveranciers (242 leveranciers in het systeem).

| Kolom | Omschrijving |
|-------|-------------|
| # | Leveranciersnummer |
| Leverancier | Naam + contactpersoon |
| Type | Onderdelen, Elektronica, Diensten |
| Categorie | Onderdelen, Banden, Olie en Vloeistoffen, Carrosserie, etc. |
| Telefoon | Telefoonnummer |
| Status | Actief, Inactief, Geblokkeerd |

### Status Leverancier
- **Actief (groen):** Leverancier is beschikbaar voor bestellingen
- **Inactief (grijs):** Leverancier is niet meer actief
- **Geblokkeerd (rood):** Leverancier is geblokkeerd wegens problemen

### Filteren
- **Type:** Onderdelen, Elektronica, Diensten
- **Categorie:** Onderdelen, Elektronica, Banden, Olie en Vloeistoffen, Carrosserie, Gereedschap, Diensten, Overig
- **Status:** Actief, Inactief, Geblokkeerd

---

## Bijlage B — Vlootbeheer

**Navigatie:** Zijbalk > **Vloot** (alleen Administrator)

Het vlootbeheer is voor het beheren van de **bedrijfsvoertuigen** van de garage zelf (niet de voertuigen van klanten).

| Kolom | Omschrijving |
|-------|-------------|
| Kenteken | Monospace weergave |
| Voertuig | Merk + model + bouwjaar |
| Brandstof | Type brandstof |
| Km-stand | Huidige kilometerstand |
| Status | Actief, Onderhoud, Inactief |
| Maandkosten | Totale maandelijkse kosten |

### Maandkosten Opbouw
De maandkosten per bedrijfsvoertuig bestaan uit:
- **Brandstof** — maandelijks brandstofverbruik
- **Onderhoud** — geplande onderhoudskosten
- **Verzekering** — maandelijkse verzekeringspremie
- **Afschrijving** — maandelijkse afschrijving

### Status Bedrijfsvoertuig
- **Actief (groen):** Voertuig is in gebruik
- **Onderhoud (geel):** Voertuig is in onderhoud
- **Inactief (grijs):** Voertuig is uit dienst

---

## Bijlage C — Woordenlijst

| Term | Betekenis |
|------|-----------|
| **BTW** | Belasting over de Toegevoegde Waarde (21% standaard in Belgie) |
| **CODA** | Belgisch gestandaardiseerd bankafschriftformaat |
| **ERP** | Enterprise Resource Planning — geintegreerd bedrijfssysteem |
| **IBAN** | Internationaal bankrekeningnummer |
| **KBO** | Kruispuntbank van Ondernemingen |
| **Kenteken** | Nummerplaat / Belgisch kentekenplaat |
| **KPI** | Key Performance Indicator — prestatie-indicator |
| **PEPPOL** | Pan-European Public Procurement Online — e-facturatie standaard |
| **VIN** | Vehicle Identification Number — 17-teken chassisnummer |
| **Werkorder** | Opdracht voor reparatie, onderhoud of inspectie van een voertuig |

---

*GaragePro Gebruikershandleiding v1.0 — 2026 GaragePro Demo*
*Laatst bijgewerkt: 21 maart 2026*
