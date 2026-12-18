# Gevendorte frontend-bibliotheken

## chart.umd.min.js — Chart.js 4.4.4

- Bron: `https://cdn.jsdelivr.net/npm/chart.js@4.4.4/dist/chart.umd.min.js`
  (dezelfde bytes als eerder via de CDN met SRI werd geladen; alleen de
  door jsdelivr toegevoegde banner-comment is verwijderd, de
  Chart.js MIT-licentie-header staat bovenaan het bestand).
- Licentie: MIT, (c) 2024 Chart.js Contributors — zie de header in het
  bestand zelf.
- Waarom lokaal: de CSP kan daardoor `script-src 'self'` zijn zonder
  externe scriptbron, en het dashboard werkt ook zonder internet/CDN.
- Integriteit: `frontend/index.html` verwijst met een SRI-hash naar dit
  bestand; `CspInlineHandlersTest::testChartJsVendoredLocallyWithSri`
  verifieert dat hash en bestand bij elkaar horen.

Bijwerken: download de nieuwe versie van jsdelivr, verwijder de
banner-comment, vervang dit bestand en werk de SRI-hash in
`frontend/index.html` bij (`openssl dgst -sha384 -binary <bestand> |
openssl base64 -A`, met `sha384-` ervoor).
