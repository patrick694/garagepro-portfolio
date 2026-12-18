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
