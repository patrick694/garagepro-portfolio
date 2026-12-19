# Bijdragen aan GaragePro

GaragePro is een portfolio-project (MIT). Bijdragen zijn welkom; deze
afspraken houden de historie leesbaar en de CI groen.

## Commit-conventie

Elke commit volgt [Conventional Commits](https://www.conventionalcommits.org/):

```
type(scope): onderwerp in het Nederlands of Engels, max 72 tekens

Body: wat er verandert en waarom (niet alleen wat de diff al toont).
Verificatie: welke tests/checks gedraaid zijn en het resultaat.
```

- **Types:** `feat`, `fix`, `docs`, `perf`, `refactor`, `test`, `ci`,
  `build`, `chore`, `style`, `revert`.
- **Scope** is optioneel maar aanbevolen: `backend`, `frontend`, `api`,
  `security`, `docker`, `demo`, `readme`, ... (kleine letters, `-`/`_`).
- **Onderwerp:** gebiedende wijs, geen punt aan het einde, max **72 tekens**
  inclusief `type(scope): `.
- **Breaking change:** `feat(api)!: ...` of een `BREAKING CHANGE:`-voetnoot.
- **Body** bij alles wat niet triviaal is: wat/waarom + verificatie
  (bv. `PHPUnit 362 OK, PHPStan level 7 schoon, CI 5 jobs groen`).
- Eén logische wijziging per commit. Backend en frontend in aparte
  commits als ze onafhankelijk te begrijpen zijn; docs/testtelling mag
  mee met de wijziging zelf of als aparte `docs(...)`-commit.
- Geen geheimen, echte klant-/bedrijfsgegevens, dumps of gegenereerde
  rommel in commits (zie `.gitignore`; gitleaks draait in CI).
  `openapi.yaml` en `composer.lock` zijn wél bewust in de repo:
  regenereer ze met `tools/generate_openapi.py` resp. `composer update`
  en commit ze mee met de wijziging die ze veroorzaakt.

Voorbeelden uit de historie:

```
feat(backend): 2FA, SMP-lookup, betaalpagina, online boeken
fix(security): PHP-hardening echt installeren en headers ontdubbelen
docs(readme): resterende punten ronde, testtelling 362+28
```

### Hulpmiddelen

Eenmalig instellen in je clone:

```bash
git config commit.template .gitmessage
git config core.hooksPath .githooks   # optioneel: valideert lokaal
```

- `.gitmessage` — template voor onderwerp + body.
- `.githooks/commit-msg` — weigert lokaal een onderwerp dat niet aan de
  conventie voldoet (merge/revert/fixup-commits zijn vrijgesteld).
- `python3 tools/check_commit_messages.py --range origin/main..HEAD` —
  dezelfde controle handmatig. In CI draait hij **strikt op pull
  requests** (alleen de nieuwe commits van de PR) en als **waarschuwing
  op pushes**, zodat bestaande historie nooit achteraf faalt.
- `python3 tools/generate_changelog.py --from v1.0.9 --to HEAD` —
  changelog-sectie uit conventional commits (zonder `--from`: alles;
  `--output CHANGELOG.md` schrijft naar een bestand).

## Ontwikkelen en testen

```bash
cp .env.example .env
docker compose up -d --build        # app op http://127.0.0.1:8099/app/
composer install                    # of in een php:8.4-container
vendor/bin/phpunit --no-coverage    # unit-tests
vendor/bin/phpstan analyse          # level 7, moet schoon zijn
vendor/bin/phpcs --warning-severity=0
python3 tools/peppol_schematron_gate.py  # officiële CEN/Peppol-
# Schematron + UBL-XSD op gegenereerde samples (GP-066/GP-067);
# vereist: pip install saxonche==13.1.1 lxml==6.2.1
```

- Nieuwe backend-logica krijgt een unit-test in `tests/Unit/`; een
  bugfix krijgt een regressietest die vóór de fix faalt.
- Nieuwe routes: documenteer ze (`python3 tools/generate_openapi.py`,
  `OpenApiCoverageTest` bewaakt de dekking) en werk `API.md` bij.
- Schemawijziging: nieuwe `database/migration_v<N>_*.sql` (nooit een
  bestaande migratie aanpassen), marker in `MigrationRunner::MARKERS`
  en dezelfde wijziging in `database/docker_init.sql`. Daarna
  `python3 tools/build_prod_init.py` draaien zodat de seed-vrije
  `database/prod_init.sql` meeloopt (`ProdInitSeedFreeTest` bewaakt
  dat; demo-seed hoort tussen de GP_DEMO_SEED-markers).
- Alleen fictieve demo-data in de repo; echte gegevens horen nooit in
  code, seed, screenshots of issues.

## Pull requests

Vul het PR-template in: wat/waarom, verificatie (testresultaten),
en of er migraties, API-contractwijzigingen of demo-impact zijn.
Kleine PR's met één onderwerp reviewen het snelst.
