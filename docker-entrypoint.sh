#!/bin/bash
set -e

# ── Cron-omgeving ─────────────────────────────────────────────────
# Cron-jobs erven de container-env niet. Schrijf de app-env naar een
# bestand dat alleen root en www-data kunnen lezen (er staan secrets
# in; Apache draait zelf ook als www-data, dus geen extra blootstelling).
umask 027
# Shell-escaped wegschrijven (%q): cron-reminders.sh source't dit
# bestand, dus een wachtwoord met spaties/$ mag geen code worden.
: > /etc/garagepro-cron.env
for var in $(compgen -e); do
    case "$var" in
        APP_*|DB_*|JWT_*|LOG_*|CORS_*|CRON_*|WEBHOOK_*|API_*|FRONTEND_*|ENCRYPTION_*|TRUSTED_*|TRUST_*|MAIL_*|DEMO_*)
            printf '%s=%q\n' "$var" "${!var}" >> /etc/garagepro-cron.env
            ;;
    esac
done
chown root:www-data /etc/garagepro-cron.env
chmod 640 /etc/garagepro-cron.env

# ── Cron-jobs ─────────────────────────────────────────────────────
# Als www-data, zodat logbestanden van de app-gebruiker blijven.
# API_BASE wijst naar de eigen container: API_BASE_URL uit de compose
# (https://garagepro.local/...) is van binnenuit niet bereikbaar en
# is bedoeld als publieke URL in links/e-mails.
# Named volumes (uploads/backups/logs) kunnen vers of van een
# oudere image zijn: dirs + eigenaar altijd klaarzetten, ook in
# de demo (die hieronder vroeg uitstapt).
mkdir -p /var/www/html/logs /var/www/html/backups \
    /var/www/html/uploads/invoices /var/www/html/uploads/inspections
chown www-data:www-data /var/www/html/logs /var/www/html/backups \
    /var/www/html/uploads /var/www/html/uploads/invoices \
    /var/www/html/uploads/inspections
chmod 750 /var/www/html/backups

# Demo: geen cron (automation/jobs/reminders zijn in DEMO_MODE toch
# geblokkeerd; de daemon zou alleen maar 403s produceren).
if [ "${DEMO_MODE:-}" = "true" ] || [ "${DEMO_MODE:-}" = "1" ]; then
    echo "[entrypoint] DEMO_MODE: cron uitgeschakeld"
    echo "[entrypoint] Start: $*"
    exec "$@"
fi

cat > /etc/cron.d/garagepro << CRONEOF
SHELL=/bin/bash
PATH=/usr/local/sbin:/usr/local/bin:/usr/sbin:/usr/bin:/sbin:/bin

# Keuring reminders — dagelijks om 08:00
0 8 * * * www-data GARAGEPRO_ROOT=/var/www/html /var/www/html/cron-reminders.sh >> /var/www/html/logs/cron.log 2>&1

# Automation taken — dagelijks om 07:00
0 7 * * * www-data GARAGEPRO_ROOT=/var/www/html API_BASE=http://127.0.0.1/api/v1 /var/www/html/cron-automation.sh >> /var/www/html/logs/cron-automation.log 2>&1

# Async job queue — elke minuut
* * * * * www-data GARAGEPRO_ROOT=/var/www/html API_BASE=http://127.0.0.1/api/v1 /var/www/html/cron-jobs.sh >> /var/www/html/logs/cron-jobs.log 2>&1
CRONEOF
chmod 0644 /etc/cron.d/garagepro
mkdir -p /var/www/html/logs
chown www-data:www-data /var/www/html/logs

# Cron is bijzaak: als de daemon niet start, moet de site blijven werken.
if cron; then
    echo "[entrypoint] Cron daemon gestart"
else
    echo "[entrypoint] WAARSCHUWING: cron startte niet, alleen webserver" >&2
fi

echo "[entrypoint] Start: $*"
exec "$@"
