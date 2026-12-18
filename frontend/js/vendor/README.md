# Gevendorte frontend-bibliotheken

## chart-4.4.4.umd.min.js — Chart.js 4.4.4

- Bron: `https://cdn.jsdelivr.net/npm/chart.js@4.4.4/dist/chart.umd.min.js`
  (dezelfde bytes als eerder via de CDN met SRI werd geladen; alleen de
  door jsdelivr toegevoegde banner-comment is verwijderd, de
  Chart.js MIT-licentie-header staat bovenaan het bestand).
- Licentie: MIT, (c) 2024 Chart.js Contributors — zie de header in het
  bestand zelf.
- Waarom lokaal: de CSP kan daardoor `script-src 'self'` zijn zonder
  externe scriptbron, en het dashboard werkt ook zonder internet/CDN.
- Integriteit: `frontend/js/modules/dashboard.js` laadt dit bestand
  lazy (alleen als de omzetgrafiek rendert) met een SRI-hash;
  `CspInlineHandlersTest::testChartJsVendoredLocallyWithSri`
  verifieert dat hash en bestand bij elkaar horen.
- Caching: de versie zit in de bestandsnaam, dus Apache serveert
  `js/vendor/` met `Cache-Control: public, max-age=31536000, immutable`.
  Een nieuwe versie krijgt een nieuwe bestandsnaam.

Bijwerken: download de nieuwe versie van jsdelivr, verwijder de
banner-comment, plaats ze als `chart-<versie>.umd.min.js`, verwijder
het oude bestand en werk bestandsnaam + SRI-hash in
`frontend/js/modules/dashboard.js` bij
(`openssl dgst -sha384 -binary <bestand> | openssl base64 -A`,
met `sha384-` ervoor).

## qrcode-1.4.4.js — qrcode-generator 1.4.4 + UTF8-addon

- Bron: `https://cdn.jsdelivr.net/npm/qrcode-generator@1.4.4/qrcode.js`
  en `.../qrcode_UTF8.js`, samengevoegd in één bestand met een
  herkomst-banner bovenaan (de MIT-licentieheaders van beide
  bestanden staan ongewijzigd in het bestand).
- Licentie: MIT, (c) 2009/2011 Kazuhiko Arase.
- Waarom lokaal: EPC-betaal-QR (factuurdetail + publieke betaalpagina)
  en de 2FA-otpauth-QR worden in de browser gegenereerd; de payload
  (IBAN/bedrag of 2FA-secret) gaat nooit naar een externe QR-dienst
  en de CSP blijft `script-src 'self'`.
- Integriteit: `frontend/js/qr.js` laadt dit bestand lazy met een
  SRI-hash (sha384), zoals Chart.js.
- Caching: versie in de bestandsnaam, immutable cache-header op
  `js/vendor/` (zie hierboven).

Bijwerken: download de nieuwe versie van jsdelivr (hoofdbestand +
UTF8-addon), voeg ze samen met dezelfde banner, plaats ze als
`qrcode-<versie>.js`, verwijder het oude bestand en werk
bestandsnaam + SRI-hash in `frontend/js/qr.js` bij.
