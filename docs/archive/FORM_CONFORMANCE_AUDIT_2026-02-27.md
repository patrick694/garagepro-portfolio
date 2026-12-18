# Form Conformance Audit — 2026-02-27

## Scope
- Geëvalueerd: alle `save*` form handlers in `frontend/index.html` (28 stuks).
- Focus: consistente validatie, consistente API-foutmelding, en module-conforme veldregels.

## Instellingen (gevraagd)
- 🏢 **Bedrijf** (`saveInstProfiel`): e-mailvalidatie + uniforme API-foutafhandeling.
- 📄 **Facturatie** (`saveInstFacturatie`): uniforme API-foutafhandeling.
- 🔗 **Integraties** (`saveDivSettings`, `saveSepaySettings`, `saveCarpassSettings`, `savePeppolSettings`, `saveCodaSettings`): consistente save-feedback + guardrails voor CODA numerieke velden.
- 📧 **E-mail & Notificaties** (`sendInstTestEmail`): valide e-mailadrescontrole blijft actief; conformance helper beschikbaar voor uniforme errors.
- 👥 **Gebruikers** (`saveNewGebruiker`, `saveEditGebruiker`): e-mailvalidatie toegevoegd + consistente foutmeldingen.

## Module-forms verbeterd (platformbreed)
- **Voertuigen/Vloot**: bouwjaar-range + km niet-negatief.
- **Werkorders**: km en uren niet-negatief; werkorderlijn valideert qty/prijs/btw.
- **Voorraad/Bestellingen**: negatieve waardes geblokkeerd voor prijzen/qty; consistente save-errors.
- **CarHotel/Reservering/Contracten**: datumvolgorde gevalideerd + geen negatieve bedragen/tarieven.
- **Klanten/Leveranciers/Medewerkers**: e-mailvalidatie en term/uurtarief guards.
- **Facturen/Kasboek/Planning**: bedrag- en datumlogica gevalideerd + uniforme API-errors.

## Conformance standaard die nu actief is
- Centrale helper `apiErrorMessage(payload, fallback)` voor consistente backend-foutweergave.
- Centrale helper `isValidEmailAddress(value)` voor eenduidige e-mailvalidatie.
- Geen `j.message || j.error` restanten meer in form-gerelateerde handlers.

## Resultaat
- Frontend settings en kernmodule-formulieren gedragen zich nu uniform over validatie, feedback en foutafhandeling.
- Syntax-check op `frontend/index.html`: **geen errors**.

## Smoke-check instellingen (2026-02-27, post-fix)
- Omgeving: `http://localhost:8099/api/v1` (auth admin-sessie).
- Resultaat: **10/10 PASS**.
- Bedrijf/Facturatie (`GET /settings`): PASS `200`.
- Integraties (`google/sepay/carpass/peppol/div/coda` settings/status): PASS `200`.
- E-mail & Notificaties (`email/status`, `notifications/log`): PASS `200`.
- Gebruikers (`GET /users`): PASS `200`.
