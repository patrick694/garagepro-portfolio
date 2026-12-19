# Commerciële gereedheid — eindoordeel 2026-12-19

## Oordeel

**KLAAR VOOR GECONTROLEERDE PILOT — uitsluitend als aan alle voorwaarden
hieronder is voldaan en dat is geverifieerd.
NIET klaar voor commerciële lancering.**

Motivering: de kern (werkorders, facturatie, register, CODA, auth/RBAC,
DEMO_MODE) is uitgebreid getest (476 PHPUnit + 69 Playwright, CI 8/8) en
backup-restore is in deze eindfase echt geoefend en hersteld
(34/34 PASS, [TEST_RESULTS.md](TEST_RESULTS.md)). Daarmee is een
begeleide pilot met één garage verantwoord. Voor onbegeleide verkoop
ontbreken nog productiezaken die een klant zelf niet kan oplossen:
Peppol/Car-Pass-productie, SMTP-mail, import, juridische documenten,
monitoring en een geoefend update-pad. De seed-vrije
productie-installatie is er sinds GP-001 (VERIFIED 2026-12-19,
`d729af4`, wegwerp-prod-test 18/18).

## Voorwaarden vóór pilot met echte data (allemaal verplicht)

1. **Seed-vrije productie** (GP-001, VERIFIED 2026-12-19): de
   pilotinstallatie start seed-vrij (`database/prod_init.sql`, geen
   demo-data/demo-admin). Operatorstappen blijven: eerste admin via
   `bin/create-admin.php` + must-change, bedrijfsinstellingen
   invullen (checklist in `docs/SECURITY.md`).
2. **Backup-procedure ingericht** (GP-018, GP-035): dagelijkse mysqldump
   + uploads versleuteld en offsite, sleutel apart; restore geoefend met
   `tools/backup_restore_test.py` op de pilotomgeving.
3. **Peppol/Car-Pass** (GP-007, GP-008): echte accounts en productie-
   verzending bewezen, óf expliciet buiten scope van de pilot met
   schriftelijke afspraak hoe de garage dan aan haar plichten voldoet. ⚖
4. **Mail** (GP-009): SMTP-verzending werkend (facturen/herinneringen),
   niet alleen Gmail-koppeling.
5. **Onboarding** (GP-010): klanten/voertuigen-import, óf begeleide
   handmatige invoer met controle.
6. **Juridisch** (GP-011, GP-006): DPA, privacyverklaring, voorwaarden;
   boekhouder/jurist heeft factuurnummering, vermeldingen, register en
   Car-Pass/Peppol-plichten geverifieerd. ⚖
7. **Monitoring/alerting** (GP-012): health-ping bewaakt (db_ok,
   migrations_pending, backup-staleness) met melding bij problemen.
8. **Update/rollback geoefend** (GP-013): update op wegwerp-stack met
   pilot-dump + terugzetten via mysqldump aantoonbaar werkend.

## Waarom nog geen commerciële lancering

- GP-006 t/m GP-013 en GP-018 zijn P1 en vragen werk dat
  verder gaat dan één begeleide installatie (multi-klant provisioning
  GP-027, import GP-010, juridische laag GP-011/GP-017).
- Productie-integraties (Peppol, Car-Pass, SMTP) zijn onbewezen met
  echte accounts; een betalende klant mag dat risico niet dragen.
- Support-/updateproces, handleiding (GP-025) en GDPR-productlaag
  (GP-017) zijn niet op verkoopniveau.

## Wat wél verkoopbaar sterk is

Volledige garageketen (klant → voertuig/VIN → werkorder → inspectie →
factuur → betaling/CODA), Belgische modules (Peppol-UBL, Car-Pass-queue,
register, OGM/EPC), securityhouding (2FA, RBAC-veld-filters, DEMO_MODE,
step-up backup met checksum), bewezen restore, MIT-licentie en een
publieke demo met fictieve data.

## Vervolgprompt B (fase 4 + 7, 2026-12-19) — oordeel ongewijzigd, voorwaarden scherper

Het eindoordeel hierboven blijft staan: gecontroleerde pilot alleen
onder alle voorwaarden, geen commerciële lancering. Fase 4 en 7
voegen geen P0 toe, maar maken twee voorwaarden concreter en zwaarder.

**Peppol/Car-Pass (voorwaarde 3).** Peppol is nu expliciet gesplitst:
(1) generatie niet productiegeschikt (GP-066 ontbrekende
BuyerReference/OrderReference, geen Schematron; GP-067 btw-regime
niet afgedwongen), (2) transactie BLOCKED (GP-007) met GP-070/GP-071,
(3) productie BLOCKED op voorwaarden (Access Point-account van een
juridische entiteit, API-key sandbox→prod, eigen Belgisch nummer,
test-ontvanger met `delivered`-bewijs, Schematron-CI-gate na
GP-066/GP-067, inkomende webhook/polling, DPA ⚖). Car-Pass blijft
BLOCKED (GP-008: overeenkomst per vestiging beta/prod,
ondernemingsnummer, testobservatie in beta, actuele
activiteitencodes, ⚖ plichten) en de auto-flow meldt alleen de
km-stand (GP-068) met duplicaten-risico (GP-069). In een pilot zijn
Peppol en Car-Pass dus óf aantoonbaar werkend, óf schriftelijk buiten
scope met een afgesproken alternatief voor de wettelijke plichten ⚖.
Ook nieuw: boekhoudexport/e-reporting tellen verkeerd (GP-072 ⚖),
inkomende UBL is alleen upload (GP-073), register-vormgaten
(GP-075 ⚖) en GDPR-gaten (GP-011/GP-017 ⚖) blijven pilot-relevant.

**Backup (voorwaarde 2).** Restore is opnieuw geoefend:
34/34 PASS in ~63 s op een wegwerp-stack (zie
[TEST_RESULTS.md](TEST_RESULTS.md)). Daarmee: BACK-UP FUNCTION
AVAILABLE ja; BACK-UP RESTORE VERIFIED ja in smalle scope
(seed/wegwerp) — niet voor uploads, encryptie/offsite,
productieschaal, niet-lege productie, PITR of serververlies met
secrets. GP-002/GP-003/GP-004/GP-034 zijn opnieuw VERIFIED.
Pilot-voorwaarden voor backup, allemaal verplicht:

- GP-018 ingericht én geoefend: versleuteld offsite-doel met aparte
  sleutel, gekozen door de operator; verificatie daarvan is BLOCKED
  tot die keuze er is en een restore ermee is geoefend.
- GP-076 (P1 OPEN): DR-runbook voor serververlies inclusief
  secrets-escrow (`ENCRYPTION_KEY`/`.env.prod`); zonder sleutel
  verliest een dump credentials/2FA.
- GP-012: alerting op backup-staleness en health.
- Restore geoefend op pilot-datavolume, niet alleen seed-schaal.
- Verder OPEN en pilot-relevant: GP-035 (uploads), GP-058
  (auditlog), GP-062 (ENCRYPTION_KEY optioneel), GP-013
  (update/rollback), plus nieuw GP-077 (restore-test dekt
  sidecar/permissies/uploads niet; manifest niet-recursief en
  ongecontroleerd), GP-078 (geen pre-restore snapshot of
  volledigheidscheck; `version`/`row_counts` genegeerd; onbekende
  tabellen overgeslagen met succes; deelbackup-replace slaagt) en
  GP-079 (retentie 30 dagen zonder maand/jaar-archief; cleanup kan
  de laatste goede backup verwijderen als backups 30 dagen falen;
  wringt met de 10-jaar bewaarplicht ⚖).

## Commerciële pilot-checklist (eerste Belgische garage) — stand 2026-12-19

Checklist van Patrick, hier als basisstructuur opgenomen. Bestaande
voorwaarden hierboven blijven leidend; deze sectie vinkt elk item
eerlijk af tegen tracker/code/tests en verwijst naar GP-nummers in
[REMEDIATION_TRACKER.md](REMEDIATION_TRACKER.md). Geen item is
afgevinkt op documentatie alleen.

Legenda: `[x]` aantoonbaar klaar · `[~]` deels klaar (product of
smalle scope bewezen, pilot-/operatorbewijs of restpunt open) ·
`[ ]` open of BLOCKED · `[-]` bewust niet van toepassing voor de
eerste pilot. ⚖ = externe juridische verificatie vereist.

### A. Verplicht vóór productiegebruik (Go/No-Go)

- [~] **Aparte installatie + database per garage** (geen gedeelde
  klantdata). Productkant bewezen: seed-vrije prod-stack met eigen
  DB-/uploads-/backup-volumes (GP-001 VERIFIED, wegwerp-prod-test
  18/18). Open: isolatie is alleen deployment-niveau, gedeeld secret
  maakt tokens uitwisselbaar en er is nog geen per-garage
  provisioning-runbook (GP-063); hardcoded container-namen/poorten
  bemoeilijken meerdere installaties op één host (GP-027). Voor de
  pilotgarage moet de operator unieke secrets per installatie
  aantonen.
- [~] **HTTPS + veilige productieconfiguratie** (debug uit, sterke
  unieke secrets, geen default wachtwoorden). Bewezen:
  `docker-compose.prod.yml` zet `APP_DEBUG=false`, vereiste secrets
  hebben geen defaults, BootGuard weigert zwakke/demo-secrets,
  demo-wachtwoord is in productie geblokkeerd (GP-005 VERIFIED) en
  `APP_ENV` is fail-closed (GP-054 VERIFIED). Open: de app bindt
  alleen `127.0.0.1` en HTTPS/TLS-certificaat is een operatorstap
  (reverse proxy) die nog niet op een pilotomgeving is aangetoond;
  `ENCRYPTION_KEY` is nog optioneel met fallback (GP-062).
- [~] **Backend-autorisatie geverifieerd** voor Administrator,
  Mecanicien, Receptie en Boekhouding. RBAC met veld-filters is
  backend afgedwongen en getest (o.a. HardcoreRbac), niet alleen
  UI-verberging. Open: geen route-permissie-map-test die elke route
  per rol bewijst (GP-014) en search lekt nog klant-PII aan de
  monteur (GP-055). Volledig afvinken kan pas na GP-014 + GP-055.
- [~] **Demo-modus strikt afgeschermd** (geen beheeracties of echte
  exports/mailings). DEMO_MODE is deny-by-default met matrix-test
  (nieuwe routes falen tot geclassificeerd). Open restpunt: demo
  settings-PUT lekt nog volledige IBAN/BIC in de response
  (GP-056).
- [ ] **Factuurnummering, btw en creditnota's foutloos** en beveiligd
  tegen dubbele nummers/betalingen. Open P1-cluster: nummergaten
  bij verwijderd concept (GP-006 ⚖, GP-048 ⚖), NULL-status omzeilt
  trigger/credit-cap (GP-037), offerte zet werkorder op INVOICED
  (GP-038), uitgifte via mail/CODA omzeilt issued_at/hash
  (GP-039), betaalpaden/kasboek inconsistent (GP-040), dubbele
  inkooporders (GP-041) en btw-regime niet afgedwongen op lijnen
  (GP-067 ⚖). Dit is een Go/No-Go-blokkade.
- [ ] **Migrations getest op lege DB én kopie van bestaande
  test-DB.** Deels bewezen: verse init + herhaalde v35–v47 zijn
  idempotent, maar migraties op een echt lege DB falen bij v4 en
  de runner mist lock/checksums (GP-050); update/rollback op een
  kopie van bestaande data is niet geoefend (GP-013).
- [~] **Back-up restore aantoonbaar getest** (BACK-UP RESTORE
  VERIFIED, niet alleen een cronjob). Bewezen in smalle scope:
  `tools/backup_restore_test.py` 34/34 PASS op wegwerp-stack
  (JSON + mysqldump + negatieve checksum-test; GP-002/GP-003/
  GP-004/GP-034 VERIFIED). Niet bewezen voor de pilot: versleutelde
  offsite kopie (GP-018, verificatie BLOCKED op operator-keuze),
  DR-runbook + secrets-escrow (GP-076), uploads-herstel (GP-035,
  GP-077), pre-restore snapshot/volledigheid (GP-078) en retentie
  versus 10-jaar bewaarplicht (GP-079 ⚖).
- [x] **Geen openstaande P0-items** in
  [REMEDIATION_TRACKER.md](REMEDIATION_TRACKER.md): alle P0
  (GP-001, GP-002, GP-003, GP-005) zijn VERIFIED; telling in de
  tracker bevestigt "OPEN P0: geen".

**Go/No-Go-stand A: NO-GO voor productie met echte data** zolang
A5 (facturatie-cluster) en A6 (migraties/update) openstaan en de
`[~]`-items geen pilotbewijs hebben. Dat is consistent met het
oordeel bovenaan: gecontroleerde pilot alleen onder alle
voorwaarden, geen commerciële lancering.

### B. Belangrijk vóór commerciële lancering

- [~] **Peppol/Storecove-status glashelder** (UBL-generatie versus
  echte live-verzending + contracten/accounts). De status zelf is
  glashelder gedocumenteerd en gesplitst in
  [BELGIAN_COMPLIANCE_AUDIT.md](BELGIAN_COMPLIANCE_AUDIT.md):
  (1) generatie niet productiegeschikt (GP-066 BuyerReference,
  GP-067 btw-regime), (2) transactie BLOCKED met codegaten
  (GP-070/GP-071), (3) productie BLOCKED op Access Point-account,
  API-key, test-ontvanger met delivered-bewijs en DPA (GP-007 ⚖).
  Live-verzending is dus expliciet niet klaar.
- [ ] **Car-Pass-koppeling en foutafhandeling/retries getest** met
  duidelijke status voor de garagehouder. Productie BLOCKED op
  overeenkomst/account (GP-008 ⚖); auto-flow stuurt alleen de
  km-stand (GP-068 ⚖) en duplicaten/retry zijn niet idempotent
  (GP-069 ⚖).
- [ ] **GDPR-basis op orde**: privacystatement,
  verwerkersovereenkomst (DPA), bewaartermijnen, export/verwijdering
  ⚖. Export/anonimisering bestaat technisch, maar DPA/privacy/
  voorwaarden ontbreken (GP-011 ⚖), de GDPR-productlaag is
  onvolledig (GP-017 ⚖) en bewaartermijn-meldingen zijn
  inconsistent 7 vs 10 jaar (GP-074 ⚖). Juridisch laten nakijken
  blijft verplicht.
- [ ] **Eenvoudige onboarding**: import van bestaande
  klanten/voertuigen + korte handleiding zonder vakjargon. Import
  ontbreekt (GP-010), handleiding loopt achter (GP-025) en er is
  geen setup-checklist/help in de UI (GP-090); intake voor een
  nieuwe klant is nog een doodlopende weg (GP-081).
- [~] **Monitoring & foutlogging**: health-ping meldt `db_ok`,
  `migrations_pending` en degraded-status (GP-019 VERIFIED) en het
  cron-secret lekt niet meer via de healthcheck (GP-020 VERIFIED).
  Open: geen alerting op backup-staleness, cron- of API-fouten
  (GP-012) en security-auditlog dekt alleen 2FA-events (GP-058).

### C. Gewenst voor verdere professionalisering

- [x] **Geautomatiseerde E2E-rooktest** (nummerplaat → werkorder →
  factuur → betaling) na elke update: `tools/simulate_workflow.py`
  draait als CI-job bij elke push, naast Playwright; CI 8/8 groen
  op HEAD. Restgaten buiten deze rooktest: geen MariaDB-API-
  integratie in CI (GP-093) en restore-test nog niet in CI
  (GP-097).
- [ ] **Update- en rollbackprocedure** veilig terugdraaibaar:
  niet geoefend op wegwerp-stack met pilot-dump (GP-013), mede
  door GP-050 (migratieketen) en GP-078 (geen pre-restore
  snapshot).
- [ ] **Basis SLA / supportkanaal** vastgelegd voor de pilotgarage:
  er is een support-sectie in de handleiding, maar geen vastgelegde
  SLA, reactietijden of supportkanaal-afspraak (GP-101).

### D. Optioneel (niet nodig voor eerste pilot)

- [-] **Multi-tenant SaaS-architectuur**: bewust uitgesteld tot na
  succesvolle losse pilotinstallaties; isolatie loopt via aparte
  installatie + database per garage (zie A1, GP-063).
- [-] **Uitgebreide analytics-dashboards of
  enterprise-integraties**: bewust geen pilotvereiste; bestaande
  statistieken volstaan voor de eerste garage.

### Checklist-conclusie

Afgevinkt: A8 (geen open P0) en C1 (E2E-rooktest in CI); D is
bewust uitgesteld. De rest is `[~]` of `[ ]` met GP-verwijzing
hierboven. Eerstvolgende stappen om A naar GO te brengen:
facturatie-P1-cluster (GP-037…GP-041, GP-006/GP-048 ⚖, GP-067 ⚖),
migraties/update oefenen (GP-050, GP-013), daarna pilotbewijs voor
HTTPS/secrets (GP-062/GP-063), RBAC-afronding (GP-014/GP-055),
demo-IBAN (GP-056) en backup-offsite/DR (GP-018/GP-076).

