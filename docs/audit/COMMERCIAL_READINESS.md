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
