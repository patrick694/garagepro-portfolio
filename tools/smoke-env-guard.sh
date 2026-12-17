#!/usr/bin/env bash
set -euo pipefail

ENVIRONMENT="${ENVIRONMENT:-test}"
BASE_URL="${BASE_URL:-http://localhost:8099}"
API_PREFIX="${API_PREFIX:-/api/v1}"
AUTH_EMAIL="${AUTH_EMAIL:-}"
AUTH_PASSWORD="${AUTH_PASSWORD:-}"
EXECUTE_MUTATIONS="${EXECUTE_MUTATIONS:-0}"
CONFIRM_PROD="${CONFIRM_PROD:-}"
MUTATION_CONFIRM="${MUTATION_CONFIRM:-}"
WORKORDER_ID="${WORKORDER_ID:-}"

fail() {
  echo "[FAIL] $1" >&2
  exit 1
}

note() {
  echo "[INFO] $1"
}

if [[ -z "$AUTH_EMAIL" || -z "$AUTH_PASSWORD" ]]; then
  fail "AUTH_EMAIL en AUTH_PASSWORD zijn verplicht."
fi

if [[ "$ENVIRONMENT" == "prod" ]]; then
  [[ "$CONFIRM_PROD" == "I_UNDERSTAND_PROD" ]] || fail "PROD run geblokkeerd. Zet CONFIRM_PROD=I_UNDERSTAND_PROD"
  [[ "$BASE_URL" == "https://garagepro.local" ]] || fail "Voor ENVIRONMENT=prod moet BASE_URL exact https://garagepro.local zijn"

  if [[ "$EXECUTE_MUTATIONS" == "1" ]]; then
    [[ "$MUTATION_CONFIRM" == "I_ACCEPT_PROD_MUTATIONS" ]] || fail "PROD mutaties geblokkeerd. Zet MUTATION_CONFIRM=I_ACCEPT_PROD_MUTATIONS"
    [[ -n "$WORKORDER_ID" ]] || fail "WORKORDER_ID is verplicht voor mutatie-run"
  fi
fi

note "Environment: $ENVIRONMENT"
note "Base URL: $BASE_URL"
note "Mutations: $EXECUTE_MUTATIONS"

LOGIN_JSON=$(mktemp)
HTTP_CODE=$(curl -m 12 -sS -o "$LOGIN_JSON" -w "%{http_code}" \
  -H "Content-Type: application/json" \
  -X POST "$BASE_URL$API_PREFIX/auth/login" \
  -d "{\"email\":\"$AUTH_EMAIL\",\"password\":\"$AUTH_PASSWORD\"}") || fail "Login request faalde"

if [[ "$HTTP_CODE" != "200" ]]; then
  head -c 260 "$LOGIN_JSON"; echo
  fail "Login faalde met HTTP $HTTP_CODE"
fi

TOKEN=$(python3 - <<'PY' "$LOGIN_JSON"
import json,sys
p=sys.argv[1]
with open(p,'r',encoding='utf-8') as f:
    d=json.load(f)
print((d.get('data') or {}).get('token',''))
PY
)

[[ -n "$TOKEN" ]] || fail "Geen token ontvangen uit login response"

call_read() {
  local name="$1"
  local path="$2"
  local out
  out=$(mktemp)
  local code
  code=$(curl -m 12 -sS -o "$out" -w "%{http_code}" -H "Authorization: Bearer $TOKEN" "$BASE_URL$API_PREFIX$path") || fail "$name request faalde"
  echo "[CHECK] $name => HTTP $code"
  head -c 180 "$out"; echo
  [[ "$code" == "200" ]] || fail "$name expected 200, got $code"
}

call_read "users" "/users"
call_read "reports.dashboard" "/reports/dashboard"

if [[ "$EXECUTE_MUTATIONS" == "1" ]]; then
  note "Mutatiecheck actief voor workorder $WORKORDER_ID"
  MUT_OUT=$(mktemp)
  MUT_CODE=$(curl -m 12 -sS -o "$MUT_OUT" -w "%{http_code}" \
    -H "Authorization: Bearer $TOKEN" \
    -H "Content-Type: application/json" \
    -X POST "$BASE_URL$API_PREFIX/workorders/$WORKORDER_ID/mark-delivered") || fail "Mutatie request faalde"

  echo "[CHECK] mark-delivered => HTTP $MUT_CODE"
  head -c 220 "$MUT_OUT"; echo
  [[ "$MUT_CODE" == "200" || "$MUT_CODE" == "409" ]] || fail "Mutatie response onverwacht: $MUT_CODE"
fi

echo "[PASS] Smoke guard run geslaagd ($ENVIRONMENT)"
