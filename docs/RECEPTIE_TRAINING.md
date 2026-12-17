# GaragePro — Receptie Training Sessie

**Versie:** 1.0  
**Datum:** 21 Maart 2026  
**Duur:** 3 uur (hands-on)  
**Deelnemers:** 2 receptiemedewerkers  
**Locatie:** GaragePro Demo — balie  
**Trainer:** Patrick (Administrator)

---

## Sessie-overzicht

| Blok | Tijd | Duur | Onderwerp |
|------|------|------|-----------|
| 1 | 09:00 - 09:30 | 30 min | Introductie + Inloggen + Navigatie |
| 2 | 09:30 - 10:15 | 45 min | Klantenbeheer (zoeken, aanmaken, bewerken) |
| — | 10:15 - 10:30 | 15 min | **Pauze** |
| 3 | 10:30 - 11:30 | 60 min | Werkorders (aanmaken, workflow, werkorderregels) |
| 4 | 11:30 - 12:00 | 30 min | Planning + Facturatie + Afronden |

**Totaal:** 3 uur inclusief pauze (2u45 netto training)

---

## Voorbereiding (trainer)

### Vereisten
- [ ] 2 laptops/werkstations met Chrome browser
- [ ] Beide medewerkers hebben inloggegevens (rol: gs_receptie)
- [ ] GaragePro is bereikbaar via https://garagepro.local/wordpress/wp-admin/
- [ ] Testdata beschikbaar (360 klanten, 329 voertuigen in systeem)
- [ ] Handleiding uitgeprint of digitaal beschikbaar op werkstation
- [ ] Notitieblok + pen per deelnemer

### Testaccounts
| Medewerker | Gebruikersnaam | Rol |
|-----------|---------------|-----|
| Receptie 1 | (via admin aangemaakt) | gs_receptie |
| Receptie 2 | (via admin aangemaakt) | gs_receptie |

### Printer setup
Factuur-PDF generatie getest? Ja / Nee

---

## BLOK 1: Introductie + Navigatie (30 min)

### 1.1 Welkom (5 min)

**Trainer zegt:**
> Welkom bij de GaragePro training. Vandaag gaan we in 3 uur het complete systeem doorlopen. We werken met het echte systeem en echte data, dus alles wat je leert kun je morgen direct toepassen.

> Regels:
> - Stel vragen wanneer je wilt — er zijn geen domme vragen
> - We werken met het echte systeem — fouten zijn niet erg, alles is herstelbaar
> - Neem notities als je iets wilt onthouden
> - De handleiding staat ook digitaal op je werkstation

### 1.2 Inloggen — Hands-on (10 min)

**Oefening 1: Eerste login**

Instructies voor deelnemers:
1. Open Chrome
2. Ga naar: https://garagepro.local/wordpress/wp-admin/
3. Vul je gebruikersnaam en wachtwoord in
4. Klik op "Inloggen"
5. Klik op "GaragePro" in het WordPress-menu

**Checkpunt:** Beide deelnemers zien het GaragePro Dashboard.

### 1.3 Navigatie — Rondleiding (15 min)

**Oefening 2: Ontdek het systeem**

Instructies:
1. Klik op elk menu-item in de zijbalk en bekijk kort wat erachter zit
2. Ga terug naar het Dashboard
3. Bekijk de KPI-kaarten — wat valt je op?
4. Klik op een recente werkorder in het Dashboard — wat zie je?
5. Gebruik de "terug"-functie in de zijbalk om terug te gaan

**Bespreekpunt:** Welke menu-items zien jullie? (Receptie ziet: Dashboard, Werkorders, Klanten, Voertuigen, Planning, Facturen, Voorraad, Leveranciers)

**Checkpunt:** Deelnemers kunnen zelfstandig navigeren.

---

## BLOK 2: Klantenbeheer (45 min)

### 2.1 Klant Opzoeken (10 min)

**Oefening 3: Zoeken en filteren**

Zoek de volgende klanten op:
1. Zoek een klant op achternaam (bijv. typ de eerste 3 letters)
2. Zoek een klant op e-mailadres
3. Filter de lijst op type "Bedrijf"
4. Sorteer op naam (klik op kolomkop)
5. Wijzig het aantal resultaten per pagina naar 50

**Checkpunt:** Beide deelnemers vinden klanten snel.

### 2.2 Nieuwe Klant Aanmaken (20 min)

**Oefening 4: Particuliere klant**

Maak een nieuwe klant aan met de volgende gegevens:
- Type: Particulier
- Naam: "Test Deelnemer 1" (gebruik je eigen naam)
- Email: test1@voorbeeld.be
- Telefoon: +32 9 123 45 67
- Adres: Kerkstraat 1, 9000 Gent
- Land: Belgie
- Actief: Ja

Sla op en controleer of de klant in de lijst verschijnt.

**Oefening 5: Bedrijfsklant**

Maak een bedrijfsklant aan:
- Type: Bedrijf
- Contactpersoon: "Jan Testbedrijf"
- Bedrijfsnaam: "Test BV"
- BTW-nummer: BE0123.456.789
- Email: info@testbv.be

**Vraag aan deelnemers:** Wat gebeurt er als je type "Bedrijf" selecteert? (Antwoord: extra velden verschijnen)

**Checkpunt:** Elke deelnemer heeft 2 klanten aangemaakt.

### 2.3 Klant Bewerken + Voertuig Koppelen (15 min)

**Oefening 6: Bewerken en zijbalk**

1. Open je aangemaakte particuliere klant
2. Voeg een GSM-nummer toe
3. Sla op
4. Bekijk de zijbalk — hoeveel voertuigen staan er? (0)
5. Ga naar Voertuigen en maak een nieuw voertuig aan:
   - Kenteken: 1-ABC-123 (of een verzonnen kenteken)
   - Merk: Volkswagen
   - Model: Golf
   - Eigenaar: selecteer je testklant
   - Keuringsdatum: een datum over 2 weken
6. Ga terug naar je klant — staat het voertuig in de zijbalk?

**Checkpunt:** Klant en voertuig zijn gekoppeld, voertuig zichtbaar in zijbalk.

---

## PAUZE (15 min)

---

## BLOK 3: Werkorders (60 min)

### 3.1 De Werkorder Begrijpen (10 min)

**Trainer presenteert de statusflow:**

```
NIEUW --> INGEPLANT --> WERKEN_GESTART --> IN_UITVOERING
                                               |
                             KWALITEITSCONTROLE --> KLAAR
                                                      |
                                         GEFACTUREERD --> AFGELEVERD
```

**Zijpaden:**
- WACHT_ONDERDELEN (als onderdelen besteld moeten worden)
- WACHT_GOEDKEURING (als klant offerte moet goedkeuren)
- DIAGNOSE (als probleem nog onderzocht wordt)
- GEANNULEERD (als werkorder niet doorgaat)

**Bespreekpunt:** Dit is hoe het bij ons werkt. Herkennen jullie deze stappen?

### 3.2 Werkorder Aanmaken (20 min)

**Oefening 7: Eerste werkorder**

Scenario: Je testklant belt — de remmen piepen.

1. Ga naar Werkorders
2. Klik "+ Nieuwe werkorder"
3. Selecteer je testklant
4. Selecteer het voertuig dat je net hebt aangemaakt
5. Status: NIEUW
6. Prioriteit: Normaal
7. Werkbeschrijving: "Klant meldt piepende remmen bij remmen. Visuele inspectie + eventueel vervangen remblokken."
8. Beloofde datum: overmorgen
9. Klik "Opslaan"

**Checkpunt:** Werkorder is aangemaakt met nummer.

**Oefening 8: Urgente werkorder**

Scenario: Een andere klant (zoek een bestaande op) — motor maakt vreemd geluid.

1. Maak een nieuwe werkorder aan
2. Prioriteit: **Urgent**
3. Wijs toe aan een monteur
4. Sla op

**Bespreekpunt:** Wanneer kies je welke prioriteit? (Urgent = niet rijdbaar, Hoog = snel nodig, Normaal = standaard, Laag = kan wachten)

### 3.3 Statuswijzigingen Doorlopen (15 min)

**Oefening 9: De complete workflow**

Neem je eerste werkorder (piepende remmen) en doorloop de hele workflow:

1. Open de werkorder
2. Wijzig status naar **INGEPLANT** → Opslaan
3. Wijzig status naar **WERKEN_GESTART** → Opslaan
4. Wijzig status naar **IN_UITVOERING** → Opslaan
5. Wijzig status naar **KWALITEITSCONTROLE** → Opslaan
6. Wijzig status naar **KLAAR** → Opslaan
7. Nu zou je normaal een factuur aanmaken
8. Wijzig status naar **GEFACTUREERD** → Opslaan
9. Wijzig status naar **AFGELEVERD** → Opslaan

**Vraag:** Wat als de monteur onderdelen nodig heeft? (Antwoord: status naar WACHT_ONDERDELEN)

**Oefening 10: Probleem-scenario**

Neem je urgente werkorder en stel: de monteur ontdekt dat er een extra probleem is.

1. Status stond op IN_UITVOERING
2. Wijzig naar DIAGNOSE (extra onderzoek)
3. Vervolgens WACHT_GOEDKEURING (klant moet akkoord geven voor extra werk)
4. Dan terug naar IN_UITVOERING

Dit laat zien dat de workflow flexibel is — je kunt altijd terug.

### 3.4 Werkorderregels (15 min)

**Oefening 11: Arbeid en onderdelen toevoegen**

Open je werkorder met piepende remmen:

1. Scroll naar de werkorderregels
2. Voeg een arbeidsregel toe:
   - Omschrijving: "Inspectie remmen"
   - Uren: 0.5
   - Uurtarief: 65.00
3. Voeg een onderdeel toe:
   - Omschrijving: "Remblokken voor (set)"
   - Aantal: 1
   - Prijs: 89.50
4. Voeg nog een arbeidsregel toe:
   - Omschrijving: "Vervangen remblokken"
   - Uren: 1
   - Uurtarief: 65.00

**Checkpunt:** 3 regels toegevoegd, totaal zichtbaar.

---

## BLOK 4: Planning + Facturatie + Afronden (30 min)

### 4.1 Planning (10 min)

**Oefening 12: Item inplannen**

1. Ga naar Planning
2. Bekijk de huidige week — wie is er al ingepland?
3. Klik "+ Nieuw item"
4. Selecteer een monteur
5. Kies een datum deze week
6. Koppel aan je werkorder
7. Omschrijving: "Remmen VW Golf"
8. Sla op

**Checkpunt:** Item zichtbaar in het weekoverzicht.

**Oefening 13: Verlof inplannen**

1. Maak een nieuw item ZONDER werkorder
2. Titel: "Vrije namiddag [je naam]"
3. Datum: vrijdag
4. Sla op

Dit toont dat planning ook voor niet-werkorder items gebruikt kan worden.

### 4.2 Facturen Bekijken (10 min)

**Oefening 14: Facturenlijst verkennen**

1. Ga naar Facturen
2. Bekijk de lijst — welke statussen zie je?
3. Filter op "Verstuurd" — dit zijn openstaande facturen
4. Zoek een factuur met vervallen datum (rood)
5. Open een factuur en bekijk de details (klant, regels, BTW)
6. Wijzig de status naar "Betaald" (oefening) — sla op

**Bespreekpunt:** Wanneer markeer je een factuur als betaald? (Antwoord: na ontvangst betaling op bankrekening)

### 4.3 Voorraad Quick Tour (5 min)

**Oefening 15: Voorraad checken**

1. Ga naar Voorraad
2. Zijn er artikelen met rode voorraadwaarschuwing?
3. Filter op een categorie
4. Open een artikel — bekijk de details

### 4.4 Afsluiting (5 min)

**Samenvatting — Dagelijkse routine:**

> Wanneer je 's ochtends begint:
> 1. Open GaragePro, bekijk het Dashboard
> 2. Check: zijn er verlopen keuringen? Achterstallige facturen?
> 3. Bekijk de planning — wat staat er vandaag gepland?
> 4. Verwerk binnenkomende klanten en werkorders
> 5. Houd werkorderstatus up-to-date

> Wanneer een klant belt:
> 1. Zoek de klant op (of maak een nieuwe aan)
> 2. Check het voertuig
> 3. Maak een werkorder aan
> 4. Plan in en wijs monteur toe
> 5. Geef beloofde datum door aan klant

**Vragenronde:** Zijn er nog vragen? Iets onduidelijk?

**Uitdelen:**
- Quick Reference Card (hieronder)
- Handleiding (digitaal of print)

---

## Quick Reference Card

**Print deze kaart uit en hang bij elke werkplek op.**

```
+----------------------------------------------------------+
|            GARAGEPRO — QUICK REFERENCE                    |
+----------------------------------------------------------+
|                                                          |
| INLOGGEN: garagepro.local/wordpress/wp-admin    |
|                                                          |
| DAGSTART:                                                |
|   1. Check Dashboard (KPI's + meldingen)                 |
|   2. Bekijk Planning (wat staat er vandaag?)             |
|   3. Check keuringswaarschuwingen                        |
|                                                          |
| NIEUWE KLANT:                                            |
|   Klanten > + Nieuwe klant > Vul in > Opslaan            |
|                                                          |
| NIEUWE WERKORDER:                                        |
|   Werkorders > + Nieuwe werkorder                        |
|   1. Selecteer klant + voertuig                          |
|   2. Status: NIEUW, Prioriteit: naar keuze               |
|   3. Beschrijving invullen                               |
|   4. Monteur toewijzen                                   |
|   5. Opslaan                                             |
|                                                          |
| WERKORDER STATUS-FLOW:                                   |
|   NIEUW > INGEPLANT > WERKEN_GESTART >                   |
|   IN_UITVOERING > KWALITEITSCONTROLE >                   |
|   KLAAR > GEFACTUREERD > AFGELEVERD                      |
|                                                          |
| SNELTOETSEN:                                             |
|   Tab = Volgend veld   Enter = Activeren                 |
|   Esc = Dialoog sluiten                                  |
|                                                          |
| PROBLEMEN?                                               |
|   1. Vernieuw pagina (F5)                                |
|   2. Screenshot maken                                    |
|   3. Meld aan administrator                              |
+----------------------------------------------------------+
```

---

## Evaluatieformulier

Na afloop van de training vult elke deelnemer dit in:

| Vraag | Score (1-5) |
|-------|:-----------:|
| Ik begrijp hoe ik moet inloggen en navigeren | _ |
| Ik kan klanten opzoeken en aanmaken | _ |
| Ik kan voertuigen koppelen aan klanten | _ |
| Ik kan werkorders aanmaken en de status wijzigen | _ |
| Ik begrijp de werkorder-statusflow | _ |
| Ik kan de planning bekijken en items toevoegen | _ |
| Ik kan facturen bekijken en de status wijzigen | _ |
| Ik weet waar ik hulp kan vinden | _ |
| **Algemeen: het systeem is gebruiksvriendelijk** | _ |
| **Algemeen: de training was nuttig** | _ |

**Opmerkingen / suggesties:**

_________________________________________________________________

_________________________________________________________________

_________________________________________________________________

**UAT Score berekening:** Tel alle scores op, deel door 10.
- Score >= 3.5: **PASS** — Doorgaan naar Week 4
- Score < 3.5: Extra training + UX verbeteringen nodig

---

*GaragePro Receptie Training Sessie v1.0 — 21 maart 2026*
