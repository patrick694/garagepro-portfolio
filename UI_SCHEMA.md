# GARAGEPRO — UI Schema & Wireframe Document
> **Stap 7** — Admin UI wireframe & componentarchitectuur
> Dit is een ONTWERPDOCUMENT — geen React code. Dient als blauwdruk voor de frontend build.
> Referenties: `WORKFLOW.md` (statusflows), `ERD.md` (datamodel), `API.md` (endpoints)

---

## 1. NAVIGATIE & RBAC

### Hoofdmenu (WordPress Admin Sidebar)
```
GaragePro (top-level)
  ├── Dashboard           ← landing page per rol
  ├── Werkorders          ← lijst + detail + create
  ├── Planning            ← weekoverzicht drag & drop
  ├── Klanten             ← lijst + detail
  ├── Voertuigen          ← lijst + detail
  ├── Facturatie           ← lijst + detail + PDF
  │     ├── Facturen
  │     ├── Kasboek
  │     └── CODA Import
  ├── Voorraad            ← stock + bestellingen
  │     ├── Stock Items
  │     ├── Bestellingen
  │     └── Leveranciers
  ├── Medewerkers         ← lijst + roosters
  ├── Fleet               ← wagenparkbeheer
  ├── Rapporten           ← omzet, productiviteit, etc.
  └── Instellingen        ← bedrijf, templates, automations
        ├── Bedrijfsgegevens
        ├── Email Templates
        ├── Automations
        ├── Statusconfiguratie
        ├── Klantenportaal
        └── Integraties (Sepay, Google, CarPass, Peppol)
```

### RBAC Menu Zichtbaarheid
| Menu-item | admin | gs_receptie | gs_monteur | gs_boekhouding |
|---|---|---|---|---|
| Dashboard | ✅ | ✅ | ✅ | ✅ |
| Werkorders | ✅ | ✅ | ✅ (readonly) | ❌ |
| Planning | ✅ | ✅ | ✅ (eigen) | ❌ |
| Klanten | ✅ | ✅ | ❌ | ❌ |
| Voertuigen | ✅ | ✅ | ✅ (readonly) | ❌ |
| Facturatie | ✅ | ✅ (readonly) | ❌ | ✅ |
| Voorraad | ✅ | ✅ | ✅ (readonly) | ❌ |
| Medewerkers | ✅ | ❌ | ❌ | ❌ |
| Fleet | ✅ | ✅ | ❌ | ❌ |
| Rapporten | ✅ | ❌ | ❌ | ✅ |
| Instellingen | ✅ | ❌ | ❌ | ❌ |

---

## 2. PAGINATYPES

Drie basistypes voor alle modules:

### 2a. LIJST PAGINA (ListPage)
```
┌──────────────────────────────────────────────────────┐
│ [Module Titel]                        [+ Nieuw] btn  │
├──────────────────────────────────────────────────────┤
│ 🔍 Zoekbalk    [Status ▾] [Datum ▾] [Meer filters]  │
├──────────────────────────────────────────────────────┤
│ ☐ │ #   │ Naam/Ref     │ Status  │ Datum   │ Acties │
│ ☐ │ 001 │ Van Damme    │ 🟢 Klaar │ 22 feb │ ⋮      │
│ ☐ │ 002 │ Peeters      │ 🟠 Bezig │ 22 feb │ ⋮      │
│ ☐ │ 003 │ Janssen      │ 🔴 Wacht │ 21 feb │ ⋮      │
│   │ ... │              │         │        │        │
├──────────────────────────────────────────────────────┤
│ ◀ 1 2 3 … 12 ▶          Toont 1-25 van 293         │
└──────────────────────────────────────────────────────┘
```

**Kenmerken:**
- Server-side paginatie (25/50/100 per pagina)
- Kolom-gebaseerd sorteren (klik op header)
- Bulk acties via checkboxes (status wijzigen, exporteren, verwijderen)
- Quick-filters bovenaan (status, datum range, medewerker)
- Fulltext search via `search` controller endpoint
- Exporteer naar CSV/Excel

### 2b. DETAIL PAGINA (DetailPage)
```
┌──────────────────────────────────────────────────────┐
│ ← Terug    Werkorder #WO-2026-0142    [Bewerken] btn │
├──────────────────────────┬───────────────────────────┤
│                          │ STATUS                    │
│  Hoofdcontent            │ ┌───────────────────────┐ │
│  (tabs + formulieren)    │ │ 🟢 IN_UITVOERING      │ │
│                          │ │ [Volgende status ▾]   │ │
│                          │ └───────────────────────┘ │
│                          │                           │
│                          │ SAMENVATTING              │
│                          │ ┌───────────────────────┐ │
│                          │ │ Klant: Van Damme      │ │
│                          │ │ Voertuig: 1-ABC-234   │ │
│                          │ │ Aangemaakt: 20 feb    │ │
│                          │ │ Monteur: Jan P.       │ │
│                          │ └───────────────────────┘ │
├──────────────────────────┴───────────────────────────┤
│ [Algemeen] [Werklijnen] [Revisies] [Tijdsreg] [Log] │
│                                                      │
│  Tab-content hier                                    │
└──────────────────────────────────────────────────────┘
```

**Kenmerken:**
- Sidebar rechts: status card + samenvatting
- Tabs onderaan: specifiek per module
- Breadcrumb navigatie
- Actie-knoppen afhankelijk van RBAC rol

### 2c. MODAL / DRAWER (ModalForm)
```
┌─────────────────────────────────────┐
│ Nieuwe Klant Aanmaken          [✕]  │
├─────────────────────────────────────┤
│                                     │
│ Bedrijfsnaam *  [________________]  │
│ BTW Nummer      [________________]  │
│ Contactpersoon  [________________]  │
│ Email *         [________________]  │
│ Telefoon        [________________]  │
│ Adres           [________________]  │
│                 [________________]  │
│ Postcode        [____] Stad [____]  │
│                                     │
├─────────────────────────────────────┤
│           [Annuleren]  [Opslaan]    │
└─────────────────────────────────────┘
```

**Kenmerken:**
- Gebruikt voor snelle create/edit acties
- Schema-driven form (zie §8)
- Validatie client-side + server-side
- Auto-close na succesvolle save

---

## 3. WERKORDER DETAIL (kernpagina)

De werkorder is het complexste scherm. Hier het volledige wireframe:

### Tabs
| Tab | Inhoud | Controller |
|---|---|---|
| Algemeen | Klant, voertuig, omschrijving, monteur toewijzing | workorders |
| Werklijnen | Arbeid + onderdelen regels, subtotalen | workorder-lines |
| Revisies | Extra werk/schade, goedkeuring door klant | workorder-revisions |
| Kosten | Kostenoverzicht, marge berekening | workorder-costs |
| Planning | Ingeplande items, tijdslots | planning |
| Tijdsregistratie | Timer + handmatige invoer per monteur | time-entries |
| Bestellingen | Orders bij leveranciers, status tracking | orders |
| Documenten | Foto's, bijlagen, offertes | (file upload) |
| Geschiedenis | Statuswijzigingen, audit trail | statuses |

### Sidebar Cards
```
┌─────────────────────┐
│ STATUS              │
│ ● IN_UITVOERING     │
│                     │
│ Volgende:           │
│ [KWALITEITSCONTROLE]│ ← alleen toegestane transities
│ [WACHT_ONDERDELEN]  │
│ [GEANNULEERD]       │
└─────────────────────┘

┌─────────────────────┐
│ KLANT               │
│ Van Damme Patrick   │
│ 📞 0476 12 34 56   │
│ 📧 patrick@mail.be │
│ [Bekijk klant →]    │
└─────────────────────┘

┌─────────────────────┐
│ VOERTUIG            │
│ BMW 320d (2019)     │
│ 1-ABC-234           │
│ VIN: WBA...         │
│ KM: 87.432          │
│ APK tot: 14/06/2026 │
│ [Bekijk voertuig →] │
└─────────────────────┘

┌─────────────────────┐
│ FINANCIEEL          │
│ Arbeid:    € 450,00 │
│ Onderdelen:€ 312,50 │
│ BTW:       € 160,13 │
│ ──────────────────  │
│ TOTAAL:    € 922,63 │
│                     │
│ [Factuur aanmaken]  │
└─────────────────────┘

┌─────────────────────┐
│ ACTIVITEIT          │
│ 13:42 Status → BEZIG│
│ 11:20 Lijn toegev.  │
│ 09:15 Aangemaakt    │
│ [Alle activiteit →] │
└─────────────────────┘
```

### Status Transitie Regels
De frontend haalt toegestane transities op via `GET /garage/v1/statuses/transitions`.
Knoppen worden dynamisch getoond op basis van:
1. Huidige werkorder status
2. Rol van ingelogde gebruiker (RBAC)
3. Bedrijfsinstellingen (verplichte validaties)

Statusflow referentie: zie `WORKFLOW.md` §1

---

## 3b. VOERTUIG DETAIL (VehicleDetail)

Voertuig detail pagina met prominente VIN, Car-Pass integratie, en werkorderhistorie.

### Header
```
┌──────────────────────────────────────────────────────────────────┐
│ ← Terug naar voertuigen                        [Bewerken] [🗑]  │
│                                                                  │
│ BMW 320d (2019)                                                  │
│ 1-ABC-234  ·  Diesel  ·  Grijs metallic                         │
│                                                                  │
│ ┌─────────────────────────────────────────────────────────────┐  │
│ │  VIN: WBAPH5C55BA123456                    [📋 Kopieer]    │  │
│ └─────────────────────────────────────────────────────────────┘  │
└──────────────────────────────────────────────────────────────────┘
```

### Layout (2 kolommen)
```
┌───────────────────────────────────┬──────────────────────────────┐
│                                   │ KLANTINFO                    │
│  HOOFDCONTENT (tabs)              │ ┌──────────────────────────┐ │
│                                   │ │ 👤 Van Damme Patrick     │ │
│                                   │ │ Carrosserie BV           │ │
│                                   │ │ BTW: BE0123.456.789      │ │
│                                   │ │ 📞 0476 12 34 56        │ │
│                                   │ │ 📧 patrick@vandamme.be  │ │
│                                   │ │ [Bekijk klant →]         │ │
│                                   │ └──────────────────────────┘ │
│                                   │                              │
│                                   │ KM-STAND                     │
│                                   │ ┌──────────────────────────┐ │
│                                   │ │ Huidig: 87.432 km        │ │
│                                   │ │ Car-Pass: 86.900 km      │ │
│                                   │ │   (reg. 15/01/2026)      │ │
│                                   │ │                          │ │
│                                   │ │ Historie:                │ │
│                                   │ │ 15/01/26  86.900 CP      │ │
│                                   │ │ 03/11/25  82.150 WO      │ │
│                                   │ │ 12/08/25  78.300 WO      │ │
│                                   │ │ 20/05/25  74.100 CP      │ │
│                                   │ │ [Car-Pass opvragen →]    │ │
│                                   │ └──────────────────────────┘ │
│                                   │                              │
│                                   │ TECHNISCHE KEURING           │
│                                   │ ┌──────────────────────────┐ │
│                                   │ │ 🟢 Geldig tot 14/06/26  │ │
│                                   │ │   nog 112 dagen          │ │
│                                   │ │                          │ │
│                                   │ │ ⚠ <90 dagen = oranje    │ │
│                                   │ │ 🔴 <30 dagen = rood     │ │
│                                   │ │ 🔴 Verlopen = ALERT     │ │
│                                   │ └──────────────────────────┘ │
│                                   │                              │
│                                   │ VERZEKERING                  │
│                                   │ ┌──────────────────────────┐ │
│                                   │ │ AXA Polis 12345678       │ │
│                                   │ │ Omnium                   │ │
│                                   │ └──────────────────────────┘ │
│                                   │                              │
│                                   │ SNELLE ACTIES                │
│                                   │ ┌──────────────────────────┐ │
│                                   │ │ [+ Nieuwe werkorder]     │ │
│                                   │ │ [Car-Pass opvragen]      │ │
│                                   │ │ [Keuring inplannen]      │ │
│                                   │ └──────────────────────────┘ │
├───────────────────────────────────┴──────────────────────────────┤
│ [Gegevens] [Werkorders] [KM-Historie] [Documenten] [Notities]   │
│                                                                  │
│  Tab-content hier                                                │
└──────────────────────────────────────────────────────────────────┘
```

### Tabs

| Tab | Inhoud | Bron |
|---|---|---|
| Gegevens | Voertuigformulier (merk, model, bouwjaar, kleur, brandstof, VIN, nummerplaat, eerste inschrijving) | `vehicles` tabel |
| Werkorders | Werkorderhistorie DataTable (alle WO's voor dit voertuig, status, datum, bedrag) | `workorders WHERE vehicle_id` |
| KM-Historie | Chronologische KM-stand grafiek + tabel (bron: Car-Pass / werkorder intake) | `vehicles.mileage` + Car-Pass API |
| Documenten | Foto's, keuring-attesten, verzekeringspolissen, Car-Pass PDF | file uploads |
| Notities | Vrije tekst notities, interne opmerkingen per voertuig | `vehicles.notes` |

### Tab: Gegevens
```
┌──────────────────────────────────────────────────────────┐
│ VOERTUIG GEGEVENS                          [Bewerken]    │
├──────────────────────────────────────────────────────────┤
│                                                          │
│  Merk *           [BMW_____________]                     │
│  Model *          [320d____________]                     │
│  Bouwjaar         [2019]                                 │
│  Kleur            [Grijs metallic__]                     │
│  Brandstof        [Diesel ▾]                             │
│                                                          │
│  ─── Identificatie ───────────────────────────────────   │
│                                                          │
│  Nummerplaat *    [1-ABC-234_______]  🔍 uniek check    │
│  VIN              [WBAPH5C55BA12345]  🔍 decode (17ch)  │
│  Eerste inschrijving [15/03/2019___]                     │
│                                                          │
│  ─── Klant Koppeling ─────────────────────────────────   │
│                                                          │
│  Eigenaar         [Van Damme Patrick ▾]  (autocomplete)  │
│                                                          │
│  ─── Keuring & Verzekering ───────────────────────────   │
│                                                          │
│  Keuringsdatum    [14/06/2026______]  📅               │
│  Verzekering      [AXA Polis 12345678]                   │
│                                                          │
│  ─── Car-Pass ────────────────────────────────────────   │
│                                                          │
│  Car-Pass ID      [CP-2019-ABC1234_]                     │
│  Laatste km       86.900 km  (15/01/2026)                │
│  [🔄 Car-Pass opvragen]                                 │
│                                                          │
│                   [Annuleren]  [Opslaan]                 │
└──────────────────────────────────────────────────────────┘
```

### Tab: Werkorders (werkorderhistorie)
```
┌──────────────────────────────────────────────────────────┐
│ WERKORDERHISTORIE                    [+ Nieuwe werkorder] │
├──────────────────────────────────────────────────────────┤
│ Zoeken [________________] Status [Alle ▾] Jaar [2026 ▾]  │
├──────┬────────────┬─────────────────┬────────┬──────────┤
│ #    │ Datum      │ Omschrijving    │ Status │ Bedrag   │
├──────┼────────────┼─────────────────┼────────┼──────────┤
│ 142  │ 20/02/2026 │ Carrosserie     │ 🟢 Bezig│ €922   │
│ 128  │ 03/11/2025 │ Keuring + remmen│ ✅ Klaar│ €680   │
│ 109  │ 12/08/2025 │ Onderhoud 80k   │ ✅ Klaar│ €445   │
│ 087  │ 20/05/2025 │ Diagnose sensor │ ✅ Klaar│ €180   │
│ 063  │ 14/02/2025 │ Winterbanden    │ ✅ Klaar│ €320   │
├──────┴────────────┴─────────────────┴────────┴──────────┤
│ 5 werkorders • Totaal gefactureerd: €2.547              │
│                                  [1] [2] Volgende →     │
└──────────────────────────────────────────────────────────┘
```

### Tab: KM-Historie
```
┌──────────────────────────────────────────────────────────┐
│ KILOMETERSTAND HISTORIE                                  │
├──────────────────────────────────────────────────────────┤
│                                                          │
│  90k ┤                                          ●       │
│  85k ┤                                    ●             │
│  80k ┤                              ●                   │
│  75k ┤                        ●                         │
│  70k ┤                  ●                               │
│  65k ┤            ●                                     │
│  60k ┤      ●                                           │
│       ├──────┬──────┬──────┬──────┬──────┬──────┬──── │
│       feb25  mei25  aug25  nov25  jan26  feb26          │
│                                                          │
│  ── = werkorder intake   ●● = Car-Pass registratie      │
│                                                          │
├──────────────┬────────────┬────────────┬────────────────┤
│ Datum        │ KM-stand   │ Bron       │ Referentie     │
├──────────────┼────────────┼────────────┼────────────────┤
│ 20/02/2026   │ 87.432 km  │ Werkorder  │ WO-142         │
│ 15/01/2026   │ 86.900 km  │ Car-Pass   │ CP-2019-ABC    │
│ 03/11/2025   │ 82.150 km  │ Werkorder  │ WO-128         │
│ 12/08/2025   │ 78.300 km  │ Werkorder  │ WO-109         │
│ 20/05/2025   │ 74.100 km  │ Car-Pass   │ CP-2019-ABC    │
└──────────────┴────────────┴────────────┴────────────────┘
```

### Sidebar: Keuringsdatum Herinneringsmarkering

Visuele indicatie in sidebar card op basis van resterende dagen:

| Resterende dagen | Kleur | Icoon | Actie |
|---|---|---|---|
| > 90 dagen | `--gs-status-active` (groen) | 🟢 | Geen |
| 30 - 90 dagen | `--gs-status-waiting` (oranje) | ⚠️ | Toon waarschuwing |
| < 30 dagen | `--gs-status-error` (rood) | 🔴 | Toon urgent alert |
| Verlopen | `--gs-status-error` (rood, pulsing) | 🔴❗ | Toon VERLOPEN badge + notificatie |
| Niet ingevuld | `--gs-text-muted` (grijs) | ⚪ | Toon "Onbekend" + invulknop |

```typescript
// Implementatie hint
function getKeuringStatus(datum: string | null): KeuringIndicator {
  if (!datum) return { color: 'muted', label: 'Onbekend', urgent: false };
  const days = differenceInDays(parseISO(datum), new Date());
  if (days < 0)  return { color: 'error', label: `VERLOPEN (${Math.abs(days)}d)`, urgent: true };
  if (days < 30) return { color: 'error', label: `${days} dagen`, urgent: true };
  if (days < 90) return { color: 'warning', label: `${days} dagen`, urgent: false };
  return { color: 'success', label: `${days} dagen`, urgent: false };
}
```

### Kenmerken VehicleDetail pagina

- **VIN prominent** — Grote, kopieerbare VIN in header, 17-karakter validatie
- **Car-Pass integratie** — Knop om actuele km-stand op te halen via Car-Pass API (Belgisch wettelijk vereist)
- **KM-stand historie** — Grafiek + tabel, bronvermelding (Car-Pass vs werkorder intake)
- **Keuringsdatum herinnering** — Visueel kleur-gecodeerd (groen/oranje/rood/pulsing), automatische notificatie bij <30 dagen
- **Werkorderhistorie tab** — Alle werkorders voor dit voertuig, filterable, direct klikbaar
- **Klantinfo sidebar** — Eigenaar met link naar klant detail, bedrijfsinfo, contactgegevens
- **Nummerplaat uniek check** — Client-side check bij invoer/bewerken (API call `GET /vehicles/search?plate=`)
- **VIN decode** — Optioneel: parse merk/model/bouwjaar uit VIN prefix (toekomstige feature)
- **RBAC:** gs_receptie + admin = volledige CRUD, gs_monteur = alleen lezen + KM bijwerken


---

## 4. DASHBOARD

### Layout per rol

#### Admin Dashboard
```
┌────────────────────────────────────────────────────────────┐
│ DASHBOARD — GaragePro Demo          23 feb 2026   │
├──────────┬──────────┬──────────┬──────────┬───────────────┤
│ VANDAAG  │ OPEN WO  │ WACHT    │ OMZET    │ ACHTERSTAL    │
│  7 wo's  │   34     │  5 delen │ €4.230   │  3 facturen   │
├──────────┴──────────┴──────────┴──────────┴───────────────┤
│                                                            │
│ WERKORDERS VANDAAG              │ PLANNING VANDAAG         │
│ ┌────────────────────────────┐  │ ┌──────────────────────┐ │
│ │ WO-142 Van Damme  🟢 Bezig│  │ │ 08:00 Jan — WO-142  │ │
│ │ WO-143 Peeters    🟠 Wacht│  │ │ 09:30 Piet — WO-143 │ │
│ │ WO-144 Janssen    🔵 Nieuw│  │ │ 13:00 Jan — WO-145  │ │
│ │ WO-145 De Smedt   🔵 Nieuw│  │ │ 14:30 Vrij          │ │
│ └────────────────────────────┘  │ └──────────────────────┘ │
│                                                            │
│ RECENTE ACTIVITEIT              │ HERINNERINGEN            │
│ ┌────────────────────────────┐  │ ┌──────────────────────┐ │
│ │ 13:42 WO-142 status→Bezig │  │ │ ⚠ 3 APK verlopen    │ │
│ │ 11:20 Factuur F-2026-089  │  │ │ ⚠ 2 facturen >30d   │ │
│ │ 09:15 Klant Van Damme tel  │  │ │ 📦 Bestelling ETA   │ │
│ └────────────────────────────┘  │ └──────────────────────┘ │
└────────────────────────────────────────────────────────────┘
```

#### Monteur Dashboard
```
┌────────────────────────────────────────────────────────┐
│ MIJN WERK — Jan Peeters                  23 feb 2026  │
├──────────┬──────────┬──────────┬─────────────────────┤
│ VANDAAG  │ TIMER    │ UREN     │ WACHT ONDERDELEN    │
│  3 wo's  │ ⏱ 01:23 │  5:45u   │  1 bestelling       │
├──────────┴──────────┴──────────┴─────────────────────┤
│                                                       │
│ MIJN WERKORDERS                                       │
│ ┌───────────────────────────────────────────────────┐ │
│ │ 🟢 WO-142 BMW 320d — Carrosserie herstel         │ │
│ │    ⏱ Timer actief: 01:23:45  [Stop] [Pauze]      │ │
│ │ 🟠 WO-145 Audi A3 — Keuring + remmen             │ │
│ │    Volgende: starten                              │ │
│ │ 🔵 WO-148 VW Golf — Diagnose airbag              │ │
│ │    Gepland: 14:00                                 │ │
│ └───────────────────────────────────────────────────┘ │
│                                                       │
│ MIJN PLANNING DEZE WEEK                               │
│ ┌───────────────────────────────────────────────────┐ │
│ │ Ma │ Di │ Wo │ Do │ Vr │                          │ │
│ │ 3  │ 2  │ 4  │ 1  │ —  │ werkorders per dag      │ │
│ └───────────────────────────────────────────────────┘ │
└───────────────────────────────────────────────────────┘
```

#### Boekhouding Dashboard
```
┌────────────────────────────────────────────────────────┐
│ FINANCIEEL — Februari 2026                             │
├──────────┬──────────┬──────────┬──────────────────────┤
│ OMZET    │ OPENST.  │ VERVALLEN│ CODA IMPORT          │
│ €38.420  │ €12.300  │ €3.200   │ 14 onverwerkt       │
├──────────┴──────────┴──────────┴──────────────────────┤
│                                                       │
│ OPENSTAANDE FACTUREN          │ OMZET GRAFIEK (6m)   │
│ ┌───────────────────────────┐ │ ┌──────────────────┐ │
│ │ F-089 Van Damme  €922    │ │ │ █ █ █ ▄ █ ▆      │ │
│ │ F-087 Peeters    €1.430  │ │ │ Sep Okt Nov...   │ │
│ │ F-082 Janssen    €680    │ │ └──────────────────┘ │
│ └───────────────────────────┘ │                      │
└───────────────────────────────────────────────────────┘
```

---

## 5. PLANNING BOARD

### Week-overzicht (drag & drop)
```
┌──────────────────────────────────────────────────────────┐
│ PLANNING   ◀ Week 8 — 17-21 feb 2026 ▶   [+ Afspraak]  │
├────────┬─────────┬─────────┬─────────┬─────────┬────────┤
│  Uur   │ Maandag │ Dinsdag │Woensdag │Donderdag│ Vrijdag│
├────────┼─────────┼─────────┼─────────┼─────────┼────────┤
│  08:00 │░░░░░░░░░│ WO-142  │░░░░░░░░░│ WO-150  │        │
│  08:30 │ WO-140  │ BMW 320d│░░░░░░░░░│ Audi A3 │        │
│  09:00 │ Opel    │ Jan P.  │ WO-145  │ Piet V. │        │
│  09:30 │ Corsa   │         │ VW Golf │         │ WO-155 │
│  10:00 │ Jan P.  │ WO-143  │ Piet V. │ WO-151  │ MB C   │
│  ...   │         │ ...     │         │ ...     │ Jan P. │
├────────┼─────────┼─────────┼─────────┼─────────┼────────┤
│  17:00 │         │         │         │         │        │
└────────┴─────────┴─────────┴─────────┴─────────┴────────┘

MEDEWERKERS FILTER:
[✓ Jan P.] [✓ Piet V.] [✓ Tom D.] [□ Stagiair]

DRAG & DROP:
- Sleep werkorder blok naar ander tijdslot
- Resize blok = duur aanpassen
- Klik blok = open werkorder detail
- Rechtermuisklik = context menu (annuleren, verplaatsen, toewijzen)
```

**API Endpoints:**
- `GET /garage/v1/planning?week=2026-W08&employee_id=*`
- `POST /garage/v1/planning` (nieuw item)
- `PUT /garage/v1/planning/{id}` (verplaatsen/resizen)
- `DELETE /garage/v1/planning/{id}` (annuleren)

---

## 6. REACT COMPONENT ARCHITECTUUR

### Folder structuur
```
garage-system/
  admin/
    src/
      ├── index.tsx                     ← WP admin entry point
      ├── App.tsx                       ← Router + layout
      ├── api/
      │     ├── client.ts              ← apiFetch wrapper
      │     ├── hooks/
      │     │     ├── useWorkorders.ts
      │     │     ├── useCustomers.ts
      │     │     ├── useVehicles.ts
      │     │     ├── useInvoices.ts
      │     │     ├── usePlanning.ts
      │     │     ├── useStock.ts
      │     │     ├── useEmployees.ts
      │     │     └── useSettings.ts
      │     └── mutations/
      │           ├── useCreateWorkorder.ts
      │           ├── useUpdateStatus.ts
      │           └── ...
      ├── components/
      │     ├── layout/
      │     │     ├── AdminLayout.tsx
      │     │     ├── Sidebar.tsx
      │     │     ├── TopBar.tsx
      │     │     └── Breadcrumbs.tsx
      │     ├── common/
      │     │     ├── DataTable.tsx      ← herbruikbare lijsttabel
      │     │     ├── FormBuilder.tsx    ← schema-driven forms
      │     │     ├── StatusBadge.tsx
      │     │     ├── SearchInput.tsx
      │     │     ├── Modal.tsx
      │     │     ├── Drawer.tsx
      │     │     ├── FileUpload.tsx
      │     │     ├── Timer.tsx          ← tijdsregistratie timer
      │     │     ├── Autocomplete.tsx   ← klant/voertuig zoeken
      │     │     └── ConfirmDialog.tsx
      │     ├── workorders/
      │     │     ├── WorkorderList.tsx
      │     │     ├── WorkorderDetail.tsx
      │     │     ├── WorkorderForm.tsx
      │     │     ├── WorkorderLines.tsx
      │     │     ├── WorkorderRevisions.tsx
      │     │     ├── WorkorderCosts.tsx
      │     │     ├── WorkorderHistory.tsx
      │     │     ├── StatusTransition.tsx
      │     │     └── WorkorderSidebar.tsx
      │     ├── customers/
      │     │     ├── CustomerList.tsx
      │     │     ├── CustomerDetail.tsx
      │     │     └── CustomerForm.tsx
      │     ├── vehicles/
      │     │     ├── VehicleList.tsx
      │     │     ├── VehicleDetail.tsx
      │     │     └── VehicleForm.tsx
      │     ├── invoices/
      │     │     ├── InvoiceList.tsx
      │     │     ├── InvoiceDetail.tsx
      │     │     ├── InvoiceForm.tsx
      │     │     └── InvoicePdfPreview.tsx
      │     ├── planning/
      │     │     ├── PlanningBoard.tsx  ← drag & drop weekoverzicht
      │     │     ├── PlanningSlot.tsx
      │     │     └── PlanningFilters.tsx
      │     ├── stock/
      │     │     ├── StockList.tsx
      │     │     ├── OrderList.tsx
      │     │     └── SupplierList.tsx
      │     ├── employees/
      │     │     ├── EmployeeList.tsx
      │     │     └── EmployeeDetail.tsx
      │     ├── fleet/
      │     │     ├── FleetList.tsx
      │     │     └── FleetDetail.tsx
      │     ├── reports/
      │     │     ├── ReportsDashboard.tsx
      │     │     ├── RevenueReport.tsx
      │     │     └── ProductivityReport.tsx
      │     ├── settings/
      │     │     ├── SettingsPage.tsx
      │     │     ├── CompanySettings.tsx
      │     │     ├── EmailTemplates.tsx
      │     │     ├── AutomationRules.tsx
      │     │     ├── StatusConfig.tsx
      │     │     └── IntegrationSettings.tsx
      │     └── dashboard/
      │           ├── AdminDashboard.tsx
      │           ├── MechanicDashboard.tsx
      │           ├── AccountingDashboard.tsx
      │           └── DashboardWidgets.tsx
      ├── hooks/
      │     ├── useAuth.ts             ← WP user + capabilities
      │     ├── useRBAC.ts            ← permission checks
      │     ├── useDebounce.ts
      │     ├── useLocalStorage.ts
      │     └── useToast.ts
      ├── utils/
      │     ├── formatters.ts          ← datums, bedragen, nummers
      │     ├── validators.ts          ← client-side validatie
      │     ├── constants.ts           ← statussen, kleuren, etc.
      │     └── rbac.ts               ← capability mapping
      ├── types/
      │     ├── workorder.ts
      │     ├── customer.ts
      │     ├── vehicle.ts
      │     ├── invoice.ts
      │     ├── planning.ts
      │     ├── employee.ts
      │     ├── stock.ts
      │     └── common.ts
      └── styles/
            ├── variables.css          ← design tokens
            ├── components.css
            └── pages.css
```

### Key Libraries
| Library | Doel | Versie |
|---|---|---|
| `@wordpress/element` | React wrapper | WP bundled |
| `@wordpress/api-fetch` | REST API client | WP bundled |
| `@wordpress/components` | UI componenten basis | WP bundled |
| `@tanstack/react-query` | Data fetching + caching | ^5 |
| `@dnd-kit/core` | Drag & drop (planning board) | ^6 |
| `recharts` | Grafieken (dashboard, rapporten) | ^2 |
| `react-hook-form` | Formulier state management | ^7 |
| `zod` | Schema validatie | ^3 |
| `date-fns` | Datum utilities (NL locale) | ^3 |
| `react-router-dom` | Client-side routing | ^6 |

---

## 7. SCHEMA-DRIVEN FORMS

Alle formulieren worden gegenereerd vanuit JSON schema's. Dit voorkomt duplicatie en houdt frontend + backend in sync.

### FormBuilder Pattern
```typescript
// Voorbeeld: Klant formulier schema
const customerFormSchema: FormSchema = {
  title: 'Klant',
  sections: [
    {
      title: 'Bedrijfsgegevens',
      fields: [
        { name: 'company_name', label: 'Bedrijfsnaam', type: 'text', required: true },
        { name: 'vat_number', label: 'BTW Nummer', type: 'text',
          pattern: /^BE\d{10}$/, placeholder: 'BE0123456789' },
        { name: 'contact_name', label: 'Contactpersoon', type: 'text' },
      ]
    },
    {
      title: 'Contactgegevens',
      fields: [
        { name: 'email', label: 'Email', type: 'email', required: true },
        { name: 'phone', label: 'Telefoon', type: 'tel' },
        { name: 'mobile', label: 'GSM', type: 'tel' },
      ]
    },
    {
      title: 'Adres',
      fields: [
        { name: 'street', label: 'Straat + Nr', type: 'text' },
        { name: 'postal_code', label: 'Postcode', type: 'text', width: '30%' },
        { name: 'city', label: 'Stad', type: 'text', width: '70%' },
        { name: 'country', label: 'Land', type: 'select',
          options: ['België', 'Nederland', 'Luxemburg', 'Frankrijk', 'Duitsland'],
          default: 'België' },
      ]
    }
  ]
};
```

### Veld Types
| Type | Component | Validatie |
|---|---|---|
| `text` | `<input type="text">` | pattern, minLength, maxLength |
| `email` | `<input type="email">` | email format |
| `tel` | `<input type="tel">` | phone pattern |
| `number` | `<input type="number">` | min, max, step |
| `currency` | Custom currency input | €, 2 decimals |
| `date` | Datepicker | min/max date |
| `datetime` | DateTimepicker | timezone: Europe/Brussels |
| `select` | Dropdown | options array of enum |
| `multiselect` | Multi-select tags | options array |
| `autocomplete` | Async search dropdown | endpoint, displayField |
| `textarea` | `<textarea>` | maxLength |
| `checkbox` | Toggle switch | boolean |
| `file` | FileUpload component | accept, maxSize |
| `hidden` | Hidden field | — |

### Autocomplete Velden
```typescript
// Voorbeeld: Voertuig selectie in werkorder
{
  name: 'vehicle_id',
  label: 'Voertuig',
  type: 'autocomplete',
  endpoint: '/garage/v1/autocomplete/vehicles',
  displayField: 'label',  // "1-ABC-234 — BMW 320d (2019)"
  valueField: 'id',
  minChars: 2,
  dependsOn: 'customer_id',  // filter op klant
}
```

---

## 8. API INTEGRATIE PATTERNS

### REST Client Setup
```typescript
// api/client.ts
import apiFetch from '@wordpress/api-fetch';

const BASE = '/garage/v1';

export const api = {
  get:    <T>(path: string, params?: Record<string, any>) =>
            apiFetch<T>({ path: `${BASE}${path}`, method: 'GET', data: params }),
  post:   <T>(path: string, data: any) =>
            apiFetch<T>({ path: `${BASE}${path}`, method: 'POST', data }),
  put:    <T>(path: string, data: any) =>
            apiFetch<T>({ path: `${BASE}${path}`, method: 'PUT', data }),
  delete: (path: string) =>
            apiFetch({ path: `${BASE}${path}`, method: 'DELETE' }),
};
```

### React Query Hooks
```typescript
// api/hooks/useWorkorders.ts
export function useWorkorders(params: WorkorderListParams) {
  return useQuery({
    queryKey: ['workorders', params],
    queryFn: () => api.get<PaginatedResponse<Workorder>>('/workorders', params),
    staleTime: 30_000,
  });
}

export function useWorkorder(id: number) {
  return useQuery({
    queryKey: ['workorder', id],
    queryFn: () => api.get<Workorder>(`/workorders/${id}`),
    enabled: !!id,
  });
}
```

### Mutations
```typescript
// api/mutations/useUpdateStatus.ts
export function useUpdateStatus() {
  const queryClient = useQueryClient();
  return useMutation({
    mutationFn: ({ id, status, note }: StatusUpdate) =>
      api.put(`/workorders/${id}/status`, { status, note }),
    onSuccess: (_, { id }) => {
      queryClient.invalidateQueries({ queryKey: ['workorder', id] });
      queryClient.invalidateQueries({ queryKey: ['workorders'] });
    },
  });
}
```

### Timer Component Pattern
```typescript
// Tijdsregistratie voor monteurs
// GET  /garage/v1/time-entries?workorder_id={id}&employee_id={me}&active=true
// POST /garage/v1/time-entries          → start timer
// PUT  /garage/v1/time-entries/{id}     → stop timer (end_time set)

// Timer component: pollt elke seconde lokaal, synct elke 60s naar server
// Bij page close: beforeunload event → POST stop
```

---

## 9. RBAC FRONTEND

### Capability Mapping
```typescript
// utils/rbac.ts
export const CAPABILITIES = {
  admin:         { all: true },
  gs_receptie:   {
    customers: ['read', 'create', 'update', 'delete'],
    vehicles:  ['read', 'create', 'update', 'delete'],
    workorders:['read', 'create', 'update', 'delete'],
    planning:  ['read', 'create', 'update', 'delete'],
    invoices:  ['read'],
    stock:     ['read', 'create'],
    fleet:     ['read', 'update'],
    reports:   [],
  },
  gs_monteur:    {
    customers: [],
    vehicles:  ['read'],
    workorders:['read', 'update'],
    planning:  ['read'],       // eigen items
    invoices:  [],
    stock:     ['read'],
    fleet:     [],
    time_entries: ['read', 'create', 'update'],
  },
  gs_boekhouding: {
    customers: [],
    vehicles:  [],
    workorders:[],
    planning:  [],
    invoices:  ['read', 'create', 'update', 'delete'],
    stock:     [],
    fleet:     [],
    reports:   ['read'],
    coda:      ['read', 'create'],
    cashbook:  ['read', 'create', 'update'],
  },
} as const;

// Hook
export function useRBAC() {
  const user = useSelect(select => select('core').getCurrentUser());
  const role = user?.roles?.[0] ?? 'subscriber';

  const can = (resource: string, action: string): boolean => {
    if (role === 'administrator') return true;
    const perms = CAPABILITIES[role as keyof typeof CAPABILITIES];
    if (!perms || 'all' in perms) return true;
    return perms[resource]?.includes(action) ?? false;
  };

  return { role, can };
}
```

### Conditioneel renderen
```tsx
function WorkorderActions({ workorder }: Props) {
  const { can } = useRBAC();

  return (
    <div>
      {can('workorders', 'update') && (
        <StatusTransition workorder={workorder} />
      )}
      {can('invoices', 'create') && workorder.status === 'KLAAR' && (
        <Button onClick={createInvoice}>Factuur aanmaken</Button>
      )}
    </div>
  );
}
```

---

## 10. DESIGN TOKENS

### Kleuren
```css
:root {
  /* Brand */
  --gs-primary:        #1e40af;   /* blauw — knoppen, links */
  --gs-primary-hover:  #1e3a8a;
  --gs-secondary:      #64748b;   /* grijs — secondary actions */

  /* Status kleuren (werkorder/factuur) */
  --gs-status-new:     #3b82f6;   /* blauw */
  --gs-status-active:  #22c55e;   /* groen */
  --gs-status-waiting: #f59e0b;   /* oranje */
  --gs-status-done:    #10b981;   /* emerald */
  --gs-status-error:   #ef4444;   /* rood */
  --gs-status-cancel:  #6b7280;   /* grijs */

  /* Surfaces */
  --gs-bg:             #f8fafc;
  --gs-card:           #ffffff;
  --gs-border:         #e2e8f0;
  --gs-shadow:         0 1px 3px rgba(0,0,0,0.1);

  /* Text */
  --gs-text:           #1e293b;
  --gs-text-muted:     #64748b;
  --gs-text-inverse:   #ffffff;
}
```

### Typografie
```css
:root {
  --gs-font-family:    -apple-system, BlinkMacSystemFont, 'Segoe UI', sans-serif;
  --gs-font-size-xs:   0.75rem;   /* 12px — labels */
  --gs-font-size-sm:   0.875rem;  /* 14px — tabel cellen */
  --gs-font-size-base: 1rem;      /* 16px — body */
  --gs-font-size-lg:   1.125rem;  /* 18px — subtitels */
  --gs-font-size-xl:   1.5rem;    /* 24px — pagina titels */
  --gs-font-size-2xl:  2rem;      /* 32px — dashboard cijfers */
}
```

### Spacing
```css
:root {
  --gs-space-1: 0.25rem;  /* 4px */
  --gs-space-2: 0.5rem;   /* 8px */
  --gs-space-3: 0.75rem;  /* 12px */
  --gs-space-4: 1rem;     /* 16px */
  --gs-space-5: 1.5rem;   /* 24px */
  --gs-space-6: 2rem;     /* 32px */
  --gs-space-8: 3rem;     /* 48px */
}
```

### Responsive Breakpoints
```css
/* Mobile first */
--gs-bp-sm:  640px;    /* telefoon landscape */
--gs-bp-md:  768px;    /* tablet */
--gs-bp-lg:  1024px;   /* laptop */
--gs-bp-xl:  1280px;   /* desktop */
--gs-bp-2xl: 1536px;   /* wide screen */
```

> **Noot**: Admin UI is primair desktop (≥1024px). Monteur dashboard moet werken op tablet (≥768px).

---

## 11. LEGACY VERGELIJKING CHECKLIST

Legacy LEGACY systeem features vs. nieuwe UI:

| Feature | LEGACY Legacy | GaragePro UI | Status |
|---|---|---|---|
| Werkorder overzicht | ✅ Lijstpagina | ✅ DataTable + filters | Ontwerp klaar |
| Werkorder detail | ✅ Enkel formulier | ✅ Tabs + sidebar | Ontwerp klaar |
| Status transitions | ✅ Dropdown | ✅ Smart buttons + RBAC | Ontwerp klaar |
| Klantenbeheer | ✅ CRUD | ✅ List + Detail + Modal | Ontwerp klaar |
| Voertuighistorie | ✅ Lijst | ✅ Voertuig detail tab | Ontwerp klaar |
| Facturatie | ✅ Genereren + PDF | ✅ Detail + PDF preview | Ontwerp klaar |
| Planning | ❌ Geen | ✅ Drag & drop weekboard | NIEUW — ontwerp klaar |
| Dashboard | ❌ Beperkt | ✅ Rol-specifiek dashboard | NIEUW — ontwerp klaar |
| Tijdsregistratie | ❌ Manueel Excel | ✅ Live timer + overzicht | NIEUW — ontwerp klaar |
| CODA Import | ✅ Upload | ✅ Upload + auto-match | Ontwerp klaar |
| Rapporten | ❌ Geen | ✅ Omzet + productiviteit | NIEUW — ontwerp klaar |
| Automations | ❌ Geen | ✅ Rule builder UI | NIEUW — ontwerp klaar |
| Klantenportaal | ✅ Basic | ✅ Token-based portal | Ontwerp klaar |
| Multi-monteur | ❌ Geen | ✅ Per-medewerker views | NIEUW — ontwerp klaar |
| CarPass integratie | ✅ Manueel | ✅ Auto-lookup | Ontwerp klaar |
| Mobile monteur | ❌ Geen | ⏳ Tablet-ready | Toekomst |

---

**UI Schema Document — Februari 2026 · Stap 7 van 8**
**Referenties:** `WORKFLOW.md` · `ERD.md` · `API.md` · `COPILOT_MEMO.md`
