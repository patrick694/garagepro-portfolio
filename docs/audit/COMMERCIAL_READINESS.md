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
