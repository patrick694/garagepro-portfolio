#!/bin/bash
# ══════════════════════════════════════════════════════════════════════════════
# GaragePro Docker API Test Suite — Level 6 Security Edition
# Comprehensive: CRUD + status mapping + authentication + security hardening
# ══════════════════════════════════════════════════════════════════════════════
set -o pipefail

# Load DB credentials from .env
ENV_FILE="$(dirname "$(realpath "$0")")/../../.env"
[ -f "$ENV_FILE" ] || ENV_FILE="/var/www/garagepro/.env"
if [ -f "$ENV_FILE" ]; then
    DB_USER=$(grep '^DB_USER=' "$ENV_FILE" | cut -d= -f2)
    DB_PASSWORD=$(grep '^DB_PASSWORD=' "$ENV_FILE" | cut -d= -f2)
    DB_NAME=$(grep '^DB_NAME=' "$ENV_FILE" | cut -d= -f2)
fi
DB_USER=${DB_USER:-garagepro_user}
DB_NAME=${DB_NAME:-garagepro}

BASE="http://localhost:8099/api/v1"
PASS=0; FAIL=0; WARN=0; SKIP=0
GREEN="\033[0;32m"; RED="\033[0;31m"; YELLOW="\033[1;33m"; CYAN="\033[0;36m"; NC="\033[0m"

# Clean old rate-limit files
docker exec garagepro-app find /tmp -maxdepth 1 -name "gp_*" -delete 2>/dev/null

# ── Helper functions ──────────────────────────────────────────────────────────
assert_success() {
    local label="$1" response="$2"
    local success=$(echo "$response" | python3 -c "import sys,json; d=json.load(sys.stdin); print(d.get('success',False))" 2>/dev/null)
    if [ "$success" = "True" ]; then
        echo -e "  ${GREEN}✓${NC} $label"
        PASS=$((PASS+1))
    else
        local msg=$(echo "$response" | python3 -c "import sys,json; d=json.load(sys.stdin); print(d.get('error',{}).get('message','unknown'))" 2>/dev/null)
        echo -e "  ${RED}✗${NC} $label — $msg"
        FAIL=$((FAIL+1))
    fi
}

assert_fail() {
    local label="$1" response="$2"
    local success=$(echo "$response" | python3 -c "import sys,json; d=json.load(sys.stdin); print(d.get('success',False))" 2>/dev/null)
    if [ "$success" = "False" ]; then
        echo -e "  ${GREEN}✓${NC} $label (correctly rejected)"
        PASS=$((PASS+1))
    else
        echo -e "  ${RED}✗${NC} $label — expected failure but got success"
        FAIL=$((FAIL+1))
    fi
}

assert_http_status() {
    local label="$1" expected="$2" actual="$3"
    if [ "$actual" = "$expected" ]; then
        echo -e "  ${GREEN}✓${NC} $label (HTTP $actual)"
        PASS=$((PASS+1))
    else
        echo -e "  ${RED}✗${NC} $label — expected HTTP $expected, got HTTP $actual"
        FAIL=$((FAIL+1))
    fi
}

assert_db() {
    local label="$1" query="$2" expected="$3"
    local actual=$(docker exec garagepro-db mysql -u "$DB_USER" -p"$DB_PASSWORD" "$DB_NAME" -sN -e "$query" 2>/dev/null | tr -d "[:space:]")
    if [ "$actual" = "$expected" ]; then
        echo -e "  ${GREEN}✓${NC} $label (DB: $actual)"
        PASS=$((PASS+1))
    else
        echo -e "  ${RED}✗${NC} $label — expected '$expected', got '$actual'"
        FAIL=$((FAIL+1))
    fi
}

assert_contains() {
    local label="$1" haystack="$2" needle="$3"
    if echo "$haystack" | grep -qi "$needle"; then
        echo -e "  ${GREEN}✓${NC} $label"
        PASS=$((PASS+1))
    else
        echo -e "  ${RED}✗${NC} $label — '$needle' not found"
        FAIL=$((FAIL+1))
    fi
}

assert_not_contains() {
    local label="$1" haystack="$2" needle="$3"
    if echo "$haystack" | grep -qi "$needle"; then
        echo -e "  ${RED}✗${NC} $label — forbidden text '$needle' found!"
        FAIL=$((FAIL+1))
    else
        echo -e "  ${GREEN}✓${NC} $label"
        PASS=$((PASS+1))
    fi
}

echo ""
echo "══════════════════════════════════════════════════════════════"
echo " GaragePro Level-6 Security Test Suite"
echo " $(date '+%Y-%m-%d %H:%M:%S')"
echo "══════════════════════════════════════════════════════════════"

# ═══════════════════════════════════════
# SECTION 1: AUTHENTICATION
# ═══════════════════════════════════════
echo ""
echo -e "${CYAN}── 1. Authentication ──${NC}"

R=$(curl -s "$BASE/auth/login" -H "Content-Type: application/json" \
    -d '{"email":"info@garagepro.local","password":"GaragePro2024"}')
assert_success "Login with valid credentials" "$R"
TOKEN=$(echo "$R" | python3 -c "import sys,json; print(json.load(sys.stdin)['data']['token'])" 2>/dev/null)
[ -z "$TOKEN" ] && echo -e "${RED}FATAL: No token — cannot continue${NC}" && exit 1
AUTH="Authorization: Bearer $TOKEN"

R=$(curl -s "$BASE/auth/login" -H "Content-Type: application/json" \
    -d '{"email":"info@garagepro.local","password":"wrongpassword"}')
assert_fail "Reject wrong password" "$R"

R=$(curl -s "$BASE/auth/login" -H "Content-Type: application/json" \
    -d '{"email":"nobody@example.com","password":"test"}')
assert_fail "Reject non-existent email" "$R"

R=$(curl -s "$BASE/auth/login" -H "Content-Type: application/json" -d '{}')
assert_fail "Reject empty login body" "$R"

R=$(curl -s -X POST "$BASE/auth/refresh" -H "$AUTH")
assert_success "Refresh token" "$R"
REFRESHED_TOKEN=$(echo "$R" | python3 -c "import sys,json; print(json.load(sys.stdin)['data']['token'])" 2>/dev/null)
if [ -n "$REFRESHED_TOKEN" ]; then
    TOKEN="$REFRESHED_TOKEN"
    AUTH="Authorization: Bearer $TOKEN"
fi

# ═══════════════════════════════════════
# SECTION 2: CUSTOMERS CRUD
# ═══════════════════════════════════════
echo ""
echo -e "${CYAN}── 2. Customers CRUD ──${NC}"
R=$(curl -s "$BASE/customers" -H "$AUTH"); assert_success "List customers" "$R"
R=$(curl -s "$BASE/customers/1" -H "$AUTH"); assert_success "Get customer 1" "$R"
R=$(curl -s "$BASE/customers" -H "$AUTH" -H "Content-Type: application/json" \
    -d '{"name":"TestKlant L6","email":"l6test@test.nl","phone":"0600000000"}')
CID=$(echo "$R" | python3 -c "import sys,json; print(json.load(sys.stdin).get('data',{}).get('id',''))" 2>/dev/null)
assert_success "Create customer" "$R"
[ -n "$CID" ] && {
    R=$(curl -s -X PUT "$BASE/customers/$CID" -H "$AUTH" -H "Content-Type: application/json" \
        -d '{"name":"Updated L6"}')
    assert_success "Update customer" "$R"
    R=$(curl -s -X DELETE "$BASE/customers/$CID" -H "$AUTH")
    assert_success "Delete customer" "$R"
}

# ═══════════════════════════════════════
# SECTION 3: VEHICLES
# ═══════════════════════════════════════
echo ""
echo -e "${CYAN}── 3. Vehicles ──${NC}"
R=$(curl -s "$BASE/vehicles" -H "$AUTH"); assert_success "List vehicles" "$R"

# ═══════════════════════════════════════
# SECTION 4: WORKORDERS + STATUS MAPPING
# ═══════════════════════════════════════
echo ""
echo -e "${CYAN}── 4. Workorders + Status Mapping ──${NC}"
R=$(curl -s "$BASE/workorders" -H "$AUTH"); assert_success "List workorders" "$R"
EXISTING_WO=$(echo "$R" | python3 -c "import sys,json; d=json.load(sys.stdin); items=d.get('data',{}).get('data',d.get('data',[])); print(items[0]['id'] if isinstance(items,list) and len(items)>0 else '')" 2>/dev/null)
[ -n "$EXISTING_WO" ] && {
    R=$(curl -s "$BASE/workorders/$EXISTING_WO" -H "$AUTH")
    assert_success "Get workorder $EXISTING_WO" "$R"
}
R=$(curl -s "$BASE/workorders" -H "$AUTH" -H "Content-Type: application/json" \
    -d '{"customer_id":1,"vehicle_id":1,"status":"nieuw","priority":"normaal","description":"L6 Test"}')
WID=$(echo "$R" | python3 -c "import sys,json; print(json.load(sys.stdin).get('data',{}).get('id',''))" 2>/dev/null)
assert_success "Create workorder (nieuw)" "$R"
[ -n "$WID" ] && {
    assert_db "nieuw→OPEN" "SELECT status FROM workorders WHERE id=$WID" "OPEN"
    assert_db "normaal→MEDIUM" "SELECT priority FROM workorders WHERE id=$WID" "MEDIUM"
    R=$(curl -s -X PUT "$BASE/workorders/$WID" -H "$AUTH" -H "Content-Type: application/json" \
        -d '{"status":"in_behandeling"}')
    assert_success "Update status=in_behandeling" "$R"
    assert_db "in_behandeling→IN_PROGRESS" "SELECT status FROM workorders WHERE id=$WID" "IN_PROGRESS"
    R=$(curl -s -X PUT "$BASE/workorders/$WID" -H "$AUTH" -H "Content-Type: application/json" \
        -d '{"status":"afgerond"}')
    assert_success "Update status=afgerond" "$R"
    assert_db "afgerond→COMPLETED" "SELECT status FROM workorders WHERE id=$WID" "COMPLETED"
    R=$(curl -s -X DELETE "$BASE/workorders/$WID" -H "$AUTH")
    assert_success "Delete workorder" "$R"
}

# ═══════════════════════════════════════
# SECTION 5: INVOICES
# ═══════════════════════════════════════
echo ""
echo -e "${CYAN}── 5. Invoices ──${NC}"
R=$(curl -s "$BASE/invoices" -H "$AUTH"); assert_success "List invoices" "$R"

# ═══════════════════════════════════════
# SECTION 6: STOCK
# ═══════════════════════════════════════
echo ""
echo -e "${CYAN}── 6. Stock ──${NC}"
R=$(curl -s "$BASE/stock" -H "$AUTH"); assert_success "List stock" "$R"

# ═══════════════════════════════════════
# SECTION 7: EMPLOYEES
# ═══════════════════════════════════════
echo ""
echo -e "${CYAN}── 7. Employees ──${NC}"
R=$(curl -s "$BASE/employees" -H "$AUTH"); assert_success "List employees" "$R"

# ═══════════════════════════════════════
# SECTION 8: PLANNING
# ═══════════════════════════════════════
echo ""
echo -e "${CYAN}── 8. Planning ──${NC}"
R=$(curl -s "$BASE/planning" -H "$AUTH"); assert_success "List planning" "$R"

# ═══════════════════════════════════════
# SECTION 9: SUPPLIERS
# ═══════════════════════════════════════
echo ""
echo -e "${CYAN}── 9. Suppliers ──${NC}"
R=$(curl -s "$BASE/suppliers" -H "$AUTH"); assert_success "List suppliers" "$R"
R=$(curl -s "$BASE/suppliers/1" -H "$AUTH"); assert_success "Get supplier 1" "$R"

# ═══════════════════════════════════════
# SECTION 10: ORDERS + STATUS MAPPING
# ═══════════════════════════════════════
echo ""
echo -e "${CYAN}── 10. Orders + Status Mapping ──${NC}"
R=$(curl -s "$BASE/orders?all=1" -H "$AUTH"); assert_success "List orders" "$R"
R=$(curl -s "$BASE/orders" -H "$AUTH" -H "Content-Type: application/json" \
    -d '{"supplier_id":1,"status":"DRAFT","notes":"L6 TestDRAFT"}')
OID=$(echo "$R" | python3 -c "import sys,json; print(json.load(sys.stdin).get('data',{}).get('id',''))" 2>/dev/null)
assert_success "Create order (DRAFT)" "$R"
[ -n "$OID" ] && {
    assert_db "DRAFT→CONCEPT" "SELECT status FROM orders WHERE id=$OID" "CONCEPT"
    R=$(curl -s "$BASE/orders/$OID" -H "$AUTH"); assert_success "Get order $OID" "$R"
    R=$(curl -s -X PATCH "$BASE/orders/$OID/status" -H "$AUTH" -H "Content-Type: application/json" \
        -d '{"status":"besteld"}')
    assert_success "besteld→ORDERED" "$R"
    assert_db "besteld→ORDERED" "SELECT status FROM orders WHERE id=$OID" "ORDERED"
    R=$(curl -s -X PATCH "$BASE/orders/$OID/status" -H "$AUTH" -H "Content-Type: application/json" \
        -d '{"status":"geleverd"}')
    assert_success "geleverd→DELIVERED" "$R"
    assert_db "geleverd→DELIVERED" "SELECT status FROM orders WHERE id=$OID" "DELIVERED"
    R=$(curl -s -X PATCH "$BASE/orders/$OID/status" -H "$AUTH" -H "Content-Type: application/json" \
        -d '{"status":"besteld"}')
    assert_fail "DELIVERED→ORDERED invalid" "$R"
    docker exec garagepro-db mysql -u "$DB_USER" -p"$DB_PASSWORD" "$DB_NAME" \
        -e "DELETE FROM order_status_history WHERE order_id=$OID; DELETE FROM order_items WHERE order_id=$OID; DELETE FROM orders WHERE id=$OID;" 2>/dev/null
}
R=$(curl -s "$BASE/orders" -H "$AUTH" -H "Content-Type: application/json" \
    -d '{"supplier_id":1,"status":"concept","notes":"L6 TestConcept"}')
OID2=$(echo "$R" | python3 -c "import sys,json; print(json.load(sys.stdin).get('data',{}).get('id',''))" 2>/dev/null)
assert_success "Create order (concept)" "$R"
[ -n "$OID2" ] && {
    assert_db "concept→CONCEPT" "SELECT status FROM orders WHERE id=$OID2" "CONCEPT"
    docker exec garagepro-db mysql -u "$DB_USER" -p"$DB_PASSWORD" "$DB_NAME" \
        -e "DELETE FROM order_status_history WHERE order_id=$OID2; DELETE FROM order_items WHERE order_id=$OID2; DELETE FROM orders WHERE id=$OID2;" 2>/dev/null
}

# ═══════════════════════════════════════
# SECTIONS 11-20: REMAINING MODULES
# ═══════════════════════════════════════
echo ""
echo -e "${CYAN}── 11. Replacement Vehicles ──${NC}"
R=$(curl -s "$BASE/replacement-vehicles" -H "$AUTH"); assert_success "List replacement vehicles" "$R"

echo ""
echo -e "${CYAN}── 12. Contracts ──${NC}"
R=$(curl -s "$BASE/contracts" -H "$AUTH"); assert_success "List contracts" "$R"

echo ""
echo -e "${CYAN}── 13. Time Entries ──${NC}"
R=$(curl -s "$BASE/time-entries" -H "$AUTH"); assert_success "List time entries" "$R"

echo ""
echo -e "${CYAN}── 14. Car Hotel ──${NC}"
R=$(curl -s "$BASE/car-hotel" -H "$AUTH"); assert_success "List car hotel" "$R"

echo ""
echo -e "${CYAN}── 15. Garage Register ──${NC}"
R=$(curl -s "$BASE/garage-register" -H "$AUTH"); assert_success "List garage register" "$R"

echo ""
echo -e "${CYAN}── 16. Cashbook ──${NC}"
R=$(curl -s "$BASE/cashbook" -H "$AUTH"); assert_success "List cashbook" "$R"

echo ""
echo -e "${CYAN}── 17. Fleet ──${NC}"
R=$(curl -s "$BASE/fleet" -H "$AUTH"); assert_success "List fleet" "$R"

echo ""
echo -e "${CYAN}── 18. Workorder Lines ──${NC}"
R=$(curl -s "$BASE/workorder-lines" -H "$AUTH"); assert_success "List workorder lines" "$R"

echo ""
echo -e "${CYAN}── 19. Users (Admin) ──${NC}"
R=$(curl -s "$BASE/users" -H "$AUTH"); assert_success "List users" "$R"

echo ""
echo -e "${CYAN}── 20. Invoice Lines ──${NC}"
R=$(curl -s "$BASE/invoice-lines" -H "$AUTH"); assert_success "List invoice lines" "$R"

# ═══════════════════════════════════════
# SECTION 21: AUTH SECURITY
# ═══════════════════════════════════════
echo ""
echo -e "${CYAN}── 21. Authentication Security ──${NC}"
R=$(curl -s "$BASE/customers" -H "Authorization: Bearer invalid_token_abc123")
assert_fail "Reject invalid token" "$R"
R=$(curl -s "$BASE/customers")
assert_fail "Reject missing token" "$R"
R=$(curl -s "$BASE/customers" -H "Authorization: Bearer eyJ0eXAiOiJKV1QiLCJhbGciOiJIUzI1NiJ9.eyJzdWIiOiIxIiwiZXhwIjoxNTE2MjM5MDIyfQ.invalidsig")
assert_fail "Reject forged JWT" "$R"
R=$(curl -s "$BASE/customers" -H "Authorization: Bearer ")
assert_fail "Reject empty bearer" "$R"

# ═══════════════════════════════════════
# SECTION 22: TOKEN REVOCATION
# ═══════════════════════════════════════
echo ""
echo -e "${CYAN}── 22. Token Revocation ──${NC}"
R=$(curl -s "$BASE/auth/login" -H "Content-Type: application/json" \
    -d '{"email":"info@garagepro.local","password":"GaragePro2024"}')
REVOKE_TOKEN=$(echo "$R" | python3 -c "import sys,json; print(json.load(sys.stdin)['data']['token'])" 2>/dev/null)
assert_success "Login for revocation test" "$R"
R=$(curl -s "$BASE/customers" -H "Authorization: Bearer $REVOKE_TOKEN")
assert_success "Token valid before logout" "$R"
R=$(curl -s -X POST "$BASE/auth/logout" -H "Authorization: Bearer $REVOKE_TOKEN")
assert_success "Logout (revoke token)" "$R"
R=$(curl -s "$BASE/customers" -H "Authorization: Bearer $REVOKE_TOKEN")
assert_fail "Revoked token rejected" "$R"

# ═══════════════════════════════════════
# SECTION 23: SQL INJECTION
# ═══════════════════════════════════════
echo ""
echo -e "${CYAN}── 23. SQL Injection Prevention ──${NC}"
R=$(curl -s "$BASE/auth/login" -H "Content-Type: application/json" \
    -d '{"email":"admin@t.com\" OR 1=1 --","password":"x"}')
assert_fail "SQLi in login email" "$R"

R=$(curl -s "$BASE/customers" -H "$AUTH" -H "Content-Type: application/json" \
    -d "{\"name\":\"Robert'; DROP TABLE customers;--\",\"email\":\"sqli@test.nl\",\"phone\":\"0600000000\"}")
CUST_COUNT=$(docker exec garagepro-db mysql -u "$DB_USER" -p"$DB_PASSWORD" "$DB_NAME" -sN -e "SELECT COUNT(*) FROM customers" 2>/dev/null)
if [ -n "$CUST_COUNT" ] && [ "$CUST_COUNT" -gt 0 ]; then
    echo -e "  ${GREEN}✓${NC} SQLi in customer name — table intact ($CUST_COUNT rows)"
    PASS=$((PASS+1))
else
    echo -e "  ${RED}✗${NC} SQLi in customer name — table damaged!"
    FAIL=$((FAIL+1))
fi
docker exec garagepro-db mysql -u "$DB_USER" -p"$DB_PASSWORD" "$DB_NAME" \
    -e "DELETE FROM customers WHERE email='sqli@test.nl'" 2>/dev/null

R=$(curl -s "$BASE/customers/search?q=test%27%20OR%201%3D1%20--" -H "$AUTH")
assert_not_contains "SQLi in search — no SQL syntax leak" "$R" "SQL syntax"

R=$(curl -s "$BASE/customers/1%20OR%201%3D1" -H "$AUTH")
assert_not_contains "SQLi in URL path — no error leak" "$R" "SQL syntax"

# ═══════════════════════════════════════
# SECTION 24: XSS PREVENTION
# ═══════════════════════════════════════
echo ""
echo -e "${CYAN}── 24. XSS Prevention ──${NC}"
R=$(curl -s "$BASE/customers" -H "$AUTH" -H "Content-Type: application/json" \
    -d '{"name":"<script>alert(1)</script>","email":"xss@test.nl","phone":"0600000000"}')
XSS_CID=$(echo "$R" | python3 -c "import sys,json; print(json.load(sys.stdin).get('data',{}).get('id',''))" 2>/dev/null)
if [ -n "$XSS_CID" ]; then
    R2=$(curl -s "$BASE/customers/$XSS_CID" -H "$AUTH")
    assert_not_contains "XSS script tag stripped" "$R2" "<script>"
    curl -s -X DELETE "$BASE/customers/$XSS_CID" -H "$AUTH" >/dev/null 2>&1
else
    echo -e "  ${GREEN}✓${NC} XSS input rejected at validation"
    PASS=$((PASS+1))
fi

R=$(curl -s "$BASE/workorders" -H "$AUTH" -H "Content-Type: application/json" \
    -d '{"customer_id":1,"vehicle_id":1,"status":"nieuw","priority":"normaal","description":"<img src=x onerror=alert(1)>"}')
XSS_WID=$(echo "$R" | python3 -c "import sys,json; print(json.load(sys.stdin).get('data',{}).get('id',''))" 2>/dev/null)
if [ -n "$XSS_WID" ]; then
    R2=$(curl -s "$BASE/workorders/$XSS_WID" -H "$AUTH")
    assert_not_contains "XSS onerror stripped in workorder" "$R2" "onerror"
    curl -s -X DELETE "$BASE/workorders/$XSS_WID" -H "$AUTH" >/dev/null 2>&1
else
    echo -e "  ${GREEN}✓${NC} XSS in workorder rejected"
    PASS=$((PASS+1))
fi

# ═══════════════════════════════════════
# SECTION 25: SECURITY HEADERS
# ═══════════════════════════════════════
echo ""
echo -e "${CYAN}── 25. Security Headers ──${NC}"
HEADERS=$(curl -sI "$BASE/customers" -H "$AUTH")
assert_contains "X-Content-Type-Options present" "$HEADERS" "X-Content-Type-Options"
assert_contains "X-Frame-Options present" "$HEADERS" "X-Frame-Options"
assert_contains "Permissions-Policy present" "$HEADERS" "Permissions-Policy"
assert_contains "Cache-Control no-store" "$HEADERS" "no-store"
assert_not_contains "X-XSS-Protection removed" "$HEADERS" "X-XSS-Protection"
assert_not_contains "PHP version hidden" "$HEADERS" "PHP/"
assert_not_contains "X-Powered-By hidden" "$HEADERS" "X-Powered-By"

# ═══════════════════════════════════════
# SECTION 26: ERROR MESSAGE OPACITY
# ═══════════════════════════════════════
echo ""
echo -e "${CYAN}── 26. Error Message Opacity ──${NC}"
R=$(curl -s "$BASE/customers" -H "$AUTH" -H "Content-Type: application/json" -d '{bad json}')
assert_not_contains "No stack trace in invalid JSON" "$R" "Stack trace"
assert_not_contains "No file path in invalid JSON" "$R" "\.php"
assert_not_contains "No PDO in invalid JSON" "$R" "PDOException"

R=$(curl -s "$BASE/nonexistent/endpoint/here" -H "$AUTH")
assert_not_contains "No file path in 404" "$R" "/var/www"

R=$(curl -s "$BASE/customers/99999999" -H "$AUTH")
assert_not_contains "No SQL in missing resource" "$R" "SELECT"

# ═══════════════════════════════════════
# SECTION 27: REQUEST BODY SIZE LIMIT
# ═══════════════════════════════════════
echo ""
echo -e "${CYAN}── 27. Request Body Size Limit ──${NC}"
# Write large payload to temp file to avoid shell argument length limit
LARGE_TMP=$(mktemp /tmp/gp_large_XXXXXX.json)
python3 -c "import json; f=open('$LARGE_TMP','w'); json.dump({'name': 'A' * (5*1024*1024 + 100)}, f); f.close()"
HTTP_CODE=$(curl -s -o /dev/null -w '%{http_code}' "$BASE/customers" \
    -H "$AUTH" -H "Content-Type: application/json" \
    -d @"$LARGE_TMP" --max-time 15)
rm -f "$LARGE_TMP"
assert_http_status "Reject >5MB payload (413)" "413" "$HTTP_CODE"

HTTP_CODE=$(curl -s -o /dev/null -w '%{http_code}' "$BASE/customers" \
    -H "$AUTH" -H "Content-Type: application/json" \
    -d '{"name":"SmallPayload","email":"small@test.nl","phone":"0600000000"}' --max-time 10)
if [ "$HTTP_CODE" != "413" ]; then
    echo -e "  ${GREEN}✓${NC} Normal payload accepted (HTTP $HTTP_CODE)"
    PASS=$((PASS+1))
else
    echo -e "  ${RED}✗${NC} Normal payload incorrectly rejected"
    FAIL=$((FAIL+1))
fi
docker exec garagepro-db mysql -u "$DB_USER" -p"$DB_PASSWORD" "$DB_NAME" \
    -e "DELETE FROM customers WHERE email='small@test.nl'" 2>/dev/null

# ═══════════════════════════════════════
# SECTION 28: PATH TRAVERSAL
# ═══════════════════════════════════════
echo ""
echo -e "${CYAN}── 28. Path Traversal Prevention ──${NC}"
R=$(curl -s "$BASE/../../../etc/passwd" -H "$AUTH")
assert_not_contains "No /etc/passwd in traversal" "$R" "root:"
R=$(curl -s "$BASE/customers/..%2F..%2F..%2Fetc%2Fpasswd" -H "$AUTH")
assert_not_contains "No encoded traversal" "$R" "root:"

# ═══════════════════════════════════════
# SECTION 29: CORS VALIDATION
# ═══════════════════════════════════════
echo ""
echo -e "${CYAN}── 29. CORS Validation ──${NC}"
# Use an origin that is actually in the Docker CORS_ALLOWED_ORIGINS env
CORS_HEADERS=$(curl -sI -X OPTIONS "$BASE/customers" \
    -H "Origin: http://localhost:8099" \
    -H "Access-Control-Request-Method: GET" \
    -H "Access-Control-Request-Headers: Authorization")
assert_contains "CORS Allow-Origin present" "$CORS_HEADERS" "Access-Control-Allow-Origin"
assert_contains "CORS Allow-Methods present" "$CORS_HEADERS" "Access-Control-Allow-Methods"

# ═══════════════════════════════════════
# SECTION 30: RATE LIMITING
# ═══════════════════════════════════════
echo ""
echo -e "${CYAN}── 30. Rate Limiting ──${NC}"
docker exec garagepro-app find /tmp -maxdepth 1 -name "gp_*" -delete 2>/dev/null
GOT_429=false
for i in $(seq 1 15); do
    HTTP_CODE=$(curl -s -o /dev/null -w '%{http_code}' "$BASE/auth/login" \
        -H "Content-Type: application/json" \
        -d '{"email":"brute@force.test","password":"wrong"}' --max-time 5)
    if [ "$HTTP_CODE" = "429" ]; then
        GOT_429=true
        break
    fi
done
if [ "$GOT_429" = true ]; then
    echo -e "  ${GREEN}✓${NC} Rate limiting triggered (429 at attempt $i)"
    PASS=$((PASS+1))
else
    echo -e "  ${YELLOW}!${NC} Rate limiting did not trigger in 15 attempts"
    WARN=$((WARN+1))
fi
docker exec garagepro-app find /tmp -maxdepth 1 -name "gp_*" -delete 2>/dev/null

# ═══════════════════════════════════════
# SECTION 31: HTTP METHOD VALIDATION
# ═══════════════════════════════════════
echo ""
echo -e "${CYAN}── 31. HTTP Method Validation ──${NC}"
HTTP_CODE=$(curl -s -o /dev/null -w '%{http_code}' -X PUT "$BASE/auth/login" \
    -H "Content-Type: application/json" -d '{}')
if [ "$HTTP_CODE" != "200" ]; then
    echo -e "  ${GREEN}✓${NC} PUT on POST-only login rejected (HTTP $HTTP_CODE)"
    PASS=$((PASS+1))
else
    echo -e "  ${RED}✗${NC} PUT on POST-only login accepted"
    FAIL=$((FAIL+1))
fi
HTTP_CODE=$(curl -s -o /dev/null -w '%{http_code}' -X DELETE "$BASE/customers" -H "$AUTH")
if [ "$HTTP_CODE" != "200" ]; then
    echo -e "  ${GREEN}✓${NC} DELETE on list endpoint rejected (HTTP $HTTP_CODE)"
    PASS=$((PASS+1))
else
    echo -e "  ${RED}✗${NC} DELETE on list endpoint accepted"
    FAIL=$((FAIL+1))
fi

# ═══════════════════════════════════════
# SECTION 32: CONTENT-TYPE CHECKS
# ═══════════════════════════════════════
echo ""
echo -e "${CYAN}── 32. Content-Type Checks ──${NC}"
R=$(curl -s "$BASE/auth/login" -d 'email=test@test.nl&password=test')
assert_not_contains "No crash on form-encoded" "$R" "Stack trace"

# ═══════════════════════════════════════
# SECTION 33: TOKEN BLACKLIST DB
# ═══════════════════════════════════════
echo ""
echo -e "${CYAN}── 33. Token Blacklist DB ──${NC}"
TABLE_EXISTS=$(docker exec garagepro-db mysql -u "$DB_USER" -p"$DB_PASSWORD" "$DB_NAME" -sN \
    -e "SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA='garagepro' AND TABLE_NAME='token_blacklist'" 2>/dev/null)
if [ "$TABLE_EXISTS" = "1" ]; then
    echo -e "  ${GREEN}✓${NC} token_blacklist table exists"
    PASS=$((PASS+1))
else
    echo -e "  ${RED}✗${NC} token_blacklist table missing"
    FAIL=$((FAIL+1))
fi
BLACKLIST_COUNT=$(docker exec garagepro-db mysql -u "$DB_USER" -p"$DB_PASSWORD" "$DB_NAME" -sN \
    -e "SELECT COUNT(*) FROM token_blacklist" 2>/dev/null)
if [ -n "$BLACKLIST_COUNT" ] && [ "$BLACKLIST_COUNT" -gt 0 ]; then
    echo -e "  ${GREEN}✓${NC} Revoked tokens in blacklist ($BLACKLIST_COUNT entries)"
    PASS=$((PASS+1))
else
    echo -e "  ${RED}✗${NC} No revoked tokens in blacklist"
    FAIL=$((FAIL+1))
fi

# ═══════════════════════════════════════
# SECTION 34: AUTOMATION STATUS
# ═══════════════════════════════════════
echo ""
echo -e "${CYAN}── 34. Automation Status ──${NC}"
R=$(curl -s "$BASE/automation/status" -H "$AUTH")
assert_success "Automation status endpoint" "$R"

# ═══════════════════════════════════════
# SECTION 35: WORKORDER COST SUMMARY
# ═══════════════════════════════════════
echo ""
echo -e "${CYAN}── 35. Workorder Cost ──${NC}"
R=$(curl -s "$BASE/workorders/cost-summary" -H "$AUTH")
assert_success "Cost summary endpoint" "$R"

# ═══════════════════════════════════════
# RESULTS
# ═══════════════════════════════════════
echo ""
echo "══════════════════════════════════════════════════════════════"
TOTAL=$((PASS+FAIL+WARN+SKIP))
echo -e " Results: ${GREEN}${PASS} pass${NC} / ${RED}${FAIL} fail${NC} / ${YELLOW}${WARN} warn${NC} (${TOTAL} total)"
if [ $FAIL -eq 0 ] && [ $WARN -eq 0 ]; then
    echo -e " ${GREEN}★ ALL TESTS PASSED — Level 6 Security Certified ★${NC}"
elif [ $FAIL -eq 0 ]; then
    echo -e " ${YELLOW}⚠ All critical tests passed (${WARN} warnings)${NC}"
else
    echo -e " ${RED}✗ ${FAIL} TESTS FAILED — fix required${NC}"
fi
echo "══════════════════════════════════════════════════════════════"
exit $FAIL
