## Wat en waarom

<!-- Wat verandert er, en welk probleem/wens lost het op? Link een issue als dat er is. -->

## Verificatie

<!-- Concrete resultaten, geen "zou moeten werken". -->
- [ ] `vendor/bin/phpunit --no-coverage` — resultaat:
- [ ] `vendor/bin/phpstan analyse` (level 7) schoon
- [ ] `vendor/bin/phpcs --warning-severity=0` schoon
- [ ] Handmatig gecontroleerd (beschrijf wat):

## Impact

- [ ] Geen API-contractwijziging (of: `API.md` + `openapi.yaml` bijgewerkt)
- [ ] Geen schemawijziging (of: nieuwe `migration_v<N>` + marker + `docker_init.sql`)
- [ ] Geen geheimen/echte gegevens in de diff; alleen fictieve demo-data
- [ ] Commits volgen de conventie in `CONTRIBUTING.md` (type(scope): onderwerp ≤72)
