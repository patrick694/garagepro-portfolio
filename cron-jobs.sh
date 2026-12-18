#!/bin/bash
# GaragePro — Async job queue worker
# Draai elke minuut via crontab:
#   * * * * * /var/www/garagepro/cron-jobs.sh >> /var/log/garagepro-jobs.log 2>&1
#
# Verwerkt alle wachtrijen (email, peppol, carpass, default).
# Beveiligd met X-Cron-Key — geen publieke toegang.

LOCK_FILE="/tmp/garagepro-jobs.lock"

# Voorkom parallelle uitvoering als vorige run nog bezig is
if [ -f "$LOCK_FILE" ]; then
  LOCK_AGE=$(( $(date +%s) - $(stat -c %Y "$LOCK_FILE" 2>/dev/null || echo 0) ))
  if [ "$LOCK_AGE" -lt 55 ]; then
    exit 0  # stille skip — vorig run nog actief
  fi
  rm -f "$LOCK_FILE"
fi
touch "$LOCK_FILE"
trap "rm -f $LOCK_FILE" EXIT

API_BASE_OVERRIDE="${API_BASE:-}"
CRON_KEY=$(grep "^CRON_SECRET=" "${GARAGEPRO_ROOT:-/var/www/garagepro}/.env" 2>/dev/null | cut -d= -f2- | tr -d '"' | tr -d "'")
[ -z "$CRON_KEY" ] && CRON_KEY=$({ grep "^CRON_SECRET=" /etc/garagepro-cron.env 2>/dev/null || grep "^CRON_SECRET=" /etc/environment 2>/dev/null; } | cut -d= -f2- | tr -d '"' | tr -d "'")

API_BASE=$(grep "^API_BASE_URL=" "${GARAGEPRO_ROOT:-/var/www/garagepro}/.env" 2>/dev/null | cut -d= -f2- | tr -d '"' | tr -d "'")
[ -z "$API_BASE" ] && API_BASE=$({ grep "^API_BASE_URL=" /etc/garagepro-cron.env 2>/dev/null || grep "^API_BASE_URL=" /etc/environment 2>/dev/null; } | cut -d= -f2- | tr -d '"' | tr -d "'")
API_BASE="${API_BASE_OVERRIDE:-${API_BASE:-https://garagepro.local/garagepro/api/v1}}"

[ -z "$CRON_KEY" ] && { echo "$(date +%Y-%m-%d\ %H:%M:%S) — FOUT: CRON_SECRET ontbreekt"; exit 1; }

RESPONSE=$(curl -s -w "\n%{http_code}" -X POST "${API_BASE}/jobs/work?limit=50" \
  -H "Content-Type: application/json" \
  -H "X-Cron-Key: $CRON_KEY" \
  --connect-timeout 5 \
  --max-time 55)

HTTP_CODE=$(echo "$RESPONSE" | tail -1)
BODY=$(echo "$RESPONSE" | head -n -1)

# Alleen loggen als er iets te melden is (processed > 0 of fout)
if [ "$HTTP_CODE" -ne 200 ]; then
  echo "$(date +%Y-%m-%d\ %H:%M:%S) — FOUT ($HTTP_CODE): $BODY"
else
  PROCESSED=$(echo "$BODY" | python3 -c "import sys,json; d=json.load(sys.stdin); print(d.get('processed',0)+d.get('failed',0))" 2>/dev/null || echo "?")
  [ "$PROCESSED" != "0" ] && [ "$PROCESSED" != "?" ] && \
    echo "$(date +%Y-%m-%d\ %H:%M:%S) — OK: $PROCESSED job(s) verwerkt. $BODY"
fi
