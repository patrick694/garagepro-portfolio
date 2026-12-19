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
