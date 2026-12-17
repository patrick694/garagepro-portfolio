#!/bin/bash
set -euo pipefail

BASE="${BASE_URL:-http://localhost:8099/api/v1}"
PASS=0
FAIL=0

ok() {
  echo "✓ $1"
  PASS=$((PASS+1))
}

ko() {
  echo "✗ $1"
  FAIL=$((FAIL+1))
}

json_get() {
  local expr="$1"
  python3 -c "import sys,json; d=json.load(sys.stdin); print(${expr})" 2>/dev/null || true
}

assert_success() {
  local label="$1"
  local response="$2"
  local success
  success=$(echo "$response" | json_get "d.get('success', False)")
  if [[ "$success" == "True" ]]; then
    ok "$label"
  else
    ko "$label"
    echo "$response"
  fi
}

assert_fail() {
  local label="$1"
  local response="$2"
  local success
  success=$(echo "$response" | json_get "d.get('success', False)")
  if [[ "$success" == "False" ]]; then
    ok "$label"
  else
    ko "$label"
    echo "$response"
  fi
}

echo "== Public sanity =="
R=$(curl -s "$BASE/health/ping")
assert_success "Health ping is public" "$R"

echo "== Unauthorized access =="
R=$(curl -s "$BASE/health")
assert_fail "Health check denied without auth" "$R"

R=$(curl -s "$BASE/customers")
assert_fail "Customers denied without auth" "$R"

R=$(curl -s "$BASE/vehicles")
assert_fail "Vehicles denied without auth" "$R"

R=$(curl -s "$BASE/workorders")
assert_fail "Workorders denied without auth" "$R"

R=$(curl -s "$BASE/invoices")
assert_fail "Invoices denied without auth" "$R"

echo "== Malformed token =="
BAD_AUTH="Authorization: Bearer this.is.not.a.valid.token"

R=$(curl -s "$BASE/customers" -H "$BAD_AUTH")
assert_fail "Customers denied with malformed token" "$R"

R=$(curl -s "$BASE/invoices" -H "$BAD_AUTH")
assert_fail "Invoices denied with malformed token" "$R"

echo "== Cron key abuse =="
R=$(curl -s -X POST "$BASE/automation/run" -H "X-Cron-Key: wrong-key" -H "Content-Type: application/json" -d '{}')
assert_fail "Automation run denied with wrong cron key" "$R"

R=$(curl -s -X POST "$BASE/jobs/work" -H "X-Cron-Key: wrong-key" -H "Content-Type: application/json" -d '{}')
assert_fail "Job worker denied with wrong cron key" "$R"

R=$(curl -s -X POST "$BASE/notifications/process-reminders" -H "X-Cron-Key: wrong-key" -H "Content-Type: application/json" -d '{}')
assert_fail "Notifications cron denied with wrong cron key" "$R"

echo ""
echo "Resultaat: PASS=$PASS FAIL=$FAIL"
[[ $FAIL -eq 0 ]]
