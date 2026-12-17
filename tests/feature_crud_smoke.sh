#!/bin/bash
set -euo pipefail

BASE="${BASE_URL:-http://localhost:8099/api/v1}"
EMAIL="${TEST_EMAIL:-info@garagepro.local}"
PASSWORD="${TEST_PASSWORD:-GaragePro2024}"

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

cleanup() {
  [[ -n "${INVOICE_ID:-}" ]] && curl -s -X DELETE "$BASE/invoices/$INVOICE_ID" -H "$AUTH" >/dev/null || true
  [[ -n "${WORKORDER_ID:-}" ]] && curl -s -X DELETE "$BASE/workorders/$WORKORDER_ID" -H "$AUTH" >/dev/null || true
  [[ -n "${VEHICLE_ID:-}" ]] && curl -s -X DELETE "$BASE/vehicles/$VEHICLE_ID" -H "$AUTH" >/dev/null || true
  [[ -n "${CUSTOMER_ID:-}" ]] && curl -s -X DELETE "$BASE/customers/$CUSTOMER_ID" -H "$AUTH" >/dev/null || true
}
trap cleanup EXIT

echo "== Unauthorized checks =="
R=$(curl -s "$BASE/customers")
assert_fail "Customers index without auth" "$R"

R=$(curl -s "$BASE/vehicles")
assert_fail "Vehicles index without auth" "$R"

R=$(curl -s "$BASE/workorders")
assert_fail "Workorders index without auth" "$R"

R=$(curl -s "$BASE/invoices")
assert_fail "Invoices index without auth" "$R"

echo "== Login =="
LOGIN=$(curl -s "$BASE/auth/login" -H "Content-Type: application/json" -d "{\"email\":\"$EMAIL\",\"password\":\"$PASSWORD\"}")
assert_success "Login" "$LOGIN"
TOKEN=$(echo "$LOGIN" | json_get "d.get('data',{}).get('token','')")
if [[ -z "$TOKEN" ]]; then
  echo "Geen token ontvangen, stop."
  exit 1
fi
AUTH="Authorization: Bearer $TOKEN"

echo "== Customers CRUD =="
R=$(curl -s "$BASE/customers" -H "$AUTH")
assert_success "Customers index" "$R"

R=$(curl -s "$BASE/customers" -H "$AUTH" -H "Content-Type: application/json" -d '{"name":"Smoke Customer","email":"smoke.customer@example.com","phone":"0612345678"}')
assert_success "Customers create" "$R"
CUSTOMER_ID=$(echo "$R" | json_get "d.get('data',{}).get('id','')")

if [[ -n "$CUSTOMER_ID" ]]; then
  R=$(curl -s -X PUT "$BASE/customers/$CUSTOMER_ID" -H "$AUTH" -H "Content-Type: application/json" -d '{"name":"Smoke Customer Updated"}')
  assert_success "Customers update" "$R"
fi

R=$(curl -s "$BASE/customers" -H "$AUTH" -H "Content-Type: application/json" -d '{"email":"invalid.only@example.com"}')
assert_fail "Customers invalid create (missing name)" "$R"

echo "== Vehicles CRUD =="
R=$(curl -s "$BASE/vehicles" -H "$AUTH")
assert_success "Vehicles index" "$R"

if [[ -n "$CUSTOMER_ID" ]]; then
  R=$(curl -s "$BASE/vehicles" -H "$AUTH" -H "Content-Type: application/json" -d "{\"customer_id\":$CUSTOMER_ID,\"license_plate\":\"SMK-001\",\"make\":\"Toyota\",\"model\":\"Yaris\"}")
  assert_success "Vehicles create" "$R"
  VEHICLE_ID=$(echo "$R" | json_get "d.get('data',{}).get('id','')")

  if [[ -n "$VEHICLE_ID" ]]; then
    R=$(curl -s -X PUT "$BASE/vehicles/$VEHICLE_ID" -H "$AUTH" -H "Content-Type: application/json" -d '{"color":"Blue"}')
    assert_success "Vehicles update" "$R"
  fi

  R=$(curl -s "$BASE/vehicles" -H "$AUTH" -H "Content-Type: application/json" -d "{\"customer_id\":$CUSTOMER_ID,\"make\":\"NoPlate\"}")
  assert_fail "Vehicles invalid create (missing license_plate)" "$R"
fi

echo "== Workorders CRUD =="
R=$(curl -s "$BASE/workorders" -H "$AUTH")
assert_success "Workorders index" "$R"

if [[ -n "${CUSTOMER_ID:-}" && -n "${VEHICLE_ID:-}" ]]; then
  R=$(curl -s "$BASE/workorders" -H "$AUTH" -H "Content-Type: application/json" -d "{\"customer_id\":$CUSTOMER_ID,\"vehicle_id\":$VEHICLE_ID,\"description\":\"Smoke test werkorder\",\"status\":\"nieuw\"}")
  assert_success "Workorders create" "$R"
  WORKORDER_ID=$(echo "$R" | json_get "d.get('data',{}).get('id','')")

  if [[ -n "$WORKORDER_ID" ]]; then
    R=$(curl -s -X PUT "$BASE/workorders/$WORKORDER_ID" -H "$AUTH" -H "Content-Type: application/json" -d '{"priority":"normaal"}')
    assert_success "Workorders update" "$R"
  fi

  R=$(curl -s "$BASE/workorders" -H "$AUTH" -H "Content-Type: application/json" -d "{\"customer_id\":$CUSTOMER_ID,\"vehicle_id\":$VEHICLE_ID}")
  assert_fail "Workorders invalid create (missing description)" "$R"
fi

echo "== Invoices CRUD =="
R=$(curl -s "$BASE/invoices" -H "$AUTH")
assert_success "Invoices index" "$R"

if [[ -n "${CUSTOMER_ID:-}" ]]; then
  PAYLOAD="{\"customer_id\":$CUSTOMER_ID,\"customer_name\":\"Smoke Customer Updated\",\"payment_status\":\"concept\",\"subtotal\":100,\"vat_amount\":21,\"total_amount\":121}"
  if [[ -n "${WORKORDER_ID:-}" ]]; then
    PAYLOAD="{\"customer_id\":$CUSTOMER_ID,\"customer_name\":\"Smoke Customer Updated\",\"workorder_id\":$WORKORDER_ID,\"payment_status\":\"concept\",\"subtotal\":100,\"vat_amount\":21,\"total_amount\":121}"
  fi

  R=$(curl -s "$BASE/invoices" -H "$AUTH" -H "Content-Type: application/json" -d "$PAYLOAD")
  assert_success "Invoices create" "$R"
  INVOICE_ID=$(echo "$R" | json_get "d.get('data',{}).get('id','')")

  if [[ -n "$INVOICE_ID" ]]; then
    R=$(curl -s -X PUT "$BASE/invoices/$INVOICE_ID" -H "$AUTH" -H "Content-Type: application/json" -d '{"notes":"Smoke update"}')
    assert_success "Invoices update" "$R"
  fi

  R=$(curl -s "$BASE/invoices" -H "$AUTH" -H "Content-Type: application/json" -d '{"subtotal":100,"vat_amount":21,"total_amount":121}')
  assert_fail "Invoices invalid create (missing customer_id)" "$R"
fi

[[ -n "${INVOICE_ID:-}" ]] && assert_success "Invoices delete" "$(curl -s -X DELETE "$BASE/invoices/$INVOICE_ID" -H "$AUTH")" && INVOICE_ID=""
[[ -n "${WORKORDER_ID:-}" ]] && assert_success "Workorders delete" "$(curl -s -X DELETE "$BASE/workorders/$WORKORDER_ID" -H "$AUTH")" && WORKORDER_ID=""
[[ -n "${VEHICLE_ID:-}" ]] && assert_success "Vehicles delete" "$(curl -s -X DELETE "$BASE/vehicles/$VEHICLE_ID" -H "$AUTH")" && VEHICLE_ID=""
[[ -n "${CUSTOMER_ID:-}" ]] && assert_success "Customers delete" "$(curl -s -X DELETE "$BASE/customers/$CUSTOMER_ID" -H "$AUTH")" && CUSTOMER_ID=""

echo ""
echo "Resultaat: PASS=$PASS FAIL=$FAIL"
[[ $FAIL -eq 0 ]]
