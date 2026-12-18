# GaragePro — Deploy Safety Checklist (TEST vs PROD)

Gebruik deze checklist vóór elke run of deployment.

## 1) Omgeving bevestigen
- [ ] `ENVIRONMENT` is expliciet gezet (`test` of `prod`)
- [ ] `BASE_URL` klopt met omgeving
  - test: `http://localhost:8099`
  - prod: `https://garagepro.local`
- [ ] Nooit blind copy/paste tussen test en prod zonder hercontrole

## 2) Credentials & toegang
- [ ] Correcte account voor omgeving
- [ ] JWT login test slaagt
- [ ] RBAC spotcheck op kritieke acties

## 3) Veiligheidsguard uitvoeren
- [ ] Smoke gestart via `tools/smoke-env-guard.sh`
- [ ] Voor prod is `CONFIRM_PROD=I_UNDERSTAND_PROD` gezet
- [ ] Voor prod-mutaties ook `MUTATION_CONFIRM=I_ACCEPT_PROD_MUTATIONS`

## 4) Pre-deploy checks
- [ ] Recente DB backup aanwezig
- [ ] Integriteitscheck (orphans) = 0
- [ ] Webhook fail-closed test (`INVALID_SIGNATURE`) PASS

## 5) Post-deploy checks
- [ ] Auth endpoint PASS
- [ ] Reports/dashboard endpoint PASS
- [ ] Kritieke workflow smoke PASS
- [ ] Incidentvrij of incident gelogd met request-id

## 6) Go/No-Go
- [ ] GO alleen bij volledige PASS op kernchecks
- [ ] NO-GO -> rollback direct volgens runbook

## 7) Controlled restore script
- Script: `tools/prod-restore.sh`
- Verplicht: `CONFIRM_PROD=I_UNDERSTAND_PROD` en `CONFIRM_RESTORE=I_CONFIRM_RESTORE`
- Minimale run:

```bash
cd /var/www/garagepro
WORKORDER_ID="<id>" \
CONFIRM_PROD="I_UNDERSTAND_PROD" \
CONFIRM_RESTORE="I_CONFIRM_RESTORE" \
TOKEN="<jwt-token>" \
./tools/prod-restore.sh
```

### Validated safety guards (2026-02-27)
- [x] Zonder `CONFIRM_PROD` blokkeert script met: `Zet CONFIRM_PROD=I_UNDERSTAND_PROD`
- [x] Met alleen `CONFIRM_PROD` blokkeert script met: `Zet CONFIRM_RESTORE=I_CONFIRM_RESTORE`
- [x] Met beide confirms maar zonder auth-context blokkeert script met: `Geef TOKEN of AUTH_EMAIL/AUTH_PASSWORD`
