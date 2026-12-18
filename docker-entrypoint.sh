#!/bin/bash
set -e

# ── Export env vars for cron ──────────────────────────────────
printenv | grep -E '^(APP_|DB_|JWT_|LOG_|CORS_|CRON_|WEBHOOK_|API_|FRONTEND_|ENCRYPTION_|TRUSTED_|MAIL_)' > /etc/environment

# ── Install cron jobs ─────────────────────────────────────────
cat > /etc/cron.d/garagepro << CRONEOF
SHELL=/bin/bash
PATH=/usr/local/sbin:/usr/local/bin:/usr/sbin:/usr/bin:/sbin:/bin

# Keuring reminders — daily at 08:00
0 8 * * * root /var/www/html/cron-reminders.sh >> /var/www/html/logs/cron.log 2>&1

# Automation tasks — daily at 07:00
0 7 * * * root /var/www/html/cron-automation.sh >> /var/www/html/logs/cron-automation.log 2>&1

CRONEOF

chmod 0644 /etc/cron.d/garagepro

# ── Start cron daemon ────────────────────────────────────────
cron

echo "[entrypoint] Cron daemon started, launching Apache..."

# ── Start Apache (foreground) ─────────────────────────────────
exec apache2-foreground
