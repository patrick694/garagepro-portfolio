#!/bin/bash
# GaragePro — Daily automation tasks
# Runs at 07:00 every morning
#
# Tasks:
#   1. Mark overdue invoices (vervallen)
#   2. Send invoice payment reminders (7 days overdue)
#   3. Process contract expiry + warnings
#   4. Low stock email alerts
#   5. Database backup (mysqldump, 30 dagen rotatie)
#   6. Clean up old logs (>1 year)

LOCK_FILE="/tmp/garagepro-automation.lock"

# Voorkom dubbele uitvoering
if [ -f "$LOCK_FILE" ]; then
  LOCK_AGE=$(( $(date +%s) - $(stat -c %Y "$LOCK_FILE" 2>/dev/null || echo 0) ))
  if [ "$LOCK_AGE" -lt 300 ]; then
    echo "$(date +%Y-%m-%d\ %H:%M:%S) — SKIP: al actief (lock file ${LOCK_AGE}s oud)"
    exit 0
  fi
  rm -f "$LOCK_FILE"
fi
touch "$LOCK_FILE"
trap "rm -f $LOCK_FILE" EXIT

API_BASE_OVERRIDE="${API_BASE:-}"
CRON_KEY=$(grep "^CRON_SECRET=" "${GARAGEPRO_ROOT:-/var/www/garagepro}/.env" 2>/dev/null | cut -d= -f2- | tr -d '"' | tr -d "'")
# Docker fallback: read from /etc/environment
if [ -z "$CRON_KEY" ]; then
  CRON_KEY=$({ grep "^CRON_SECRET=" /etc/garagepro-cron.env 2>/dev/null || grep "^CRON_SECRET=" /etc/environment 2>/dev/null; } | cut -d= -f2- | tr -d '"' | tr -d "'")
fi

# Lees API_BASE_URL uit .env (geen hardcoded URL)
API_BASE=$(grep "^API_BASE_URL=" "${GARAGEPRO_ROOT:-/var/www/garagepro}/.env" 2>/dev/null | cut -d= -f2- | tr -d '"' | tr -d "'")
# Docker fallback
if [ -z "$API_BASE" ]; then
  API_BASE=$({ grep "^API_BASE_URL=" /etc/garagepro-cron.env 2>/dev/null || grep "^API_BASE_URL=" /etc/environment 2>/dev/null; } | cut -d= -f2- | tr -d '"' | tr -d "'")
fi
API_BASE="${API_BASE_OVERRIDE:-${API_BASE:-https://garagepro.local/garagepro/api/v1}}"

if [ -z "$CRON_KEY" ]; then
  echo "$(date +%Y-%m-%d\ %H:%M:%S) — FOUT: CRON_SECRET niet gevonden"
  exit 1
fi

echo "$(date +%Y-%m-%d\ %H:%M:%S) — Starting daily automation..."

# Run all automation tasks via a single API call
RESPONSE=$(curl -s -w "\n%{http_code}" -X POST "${API_BASE}/automation/run" \
  -H "Content-Type: application/json" \
  -H "X-Cron-Key: $CRON_KEY" \
  --connect-timeout 10 \
  --max-time 360)

HTTP_CODE=$(echo "$RESPONSE" | tail -1)
BODY=$(echo "$RESPONSE" | head -n -1)

if [ "$HTTP_CODE" -eq 200 ]; then
  echo "$(date +%Y-%m-%d\ %H:%M:%S) — OK ($HTTP_CODE): $BODY"
else
  echo "$(date +%Y-%m-%d\ %H:%M:%S) — FOUT ($HTTP_CODE): $BODY"
fi

echo "---"

# ── Async job queue: verwerk eventuele achterstallige jobs ───────────────────
echo "$(date +%Y-%m-%d\ %H:%M:%S) — Processing async job queue..."

JOB_RESPONSE=$(curl -s -w "\n%{http_code}" -X POST "${API_BASE}/jobs/work?limit=100" \
  -H "Content-Type: application/json" \
  -H "X-Cron-Key: $CRON_KEY" \
  --connect-timeout 10 \
  --max-time 120)

JOB_CODE=$(echo "$JOB_RESPONSE" | tail -1)
JOB_BODY=$(echo "$JOB_RESPONSE" | head -n -1)

if [ "$JOB_CODE" -eq 200 ]; then
  echo "$(date +%Y-%m-%d\ %H:%M:%S) — Queue OK ($JOB_CODE): $JOB_BODY"
else
  echo "$(date +%Y-%m-%d\ %H:%M:%S) — Queue FOUT ($JOB_CODE): $JOB_BODY"
fi

echo "---"
