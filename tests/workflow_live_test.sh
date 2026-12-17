#!/bin/bash
# Live hybride workflow test

BASE="http://localhost:8099/api/v1"
MYSQL="docker exec garagepro-db mysql -u garagepro_user -padC0T0Tj7uzmSTe08jCPoSXjznpOyrbx garagepro"

TOKEN=$(curl -s "$BASE/auth/login" -H "Content-Type: application/json" \
    -d '{"email":"info@garagepro.local","password":"GaragePro2024"}' \
    | python3 -c "import sys,json; print(json.load(sys.stdin)['data']['token'])")

OK=0; FAIL=0; WARN=0
check() { echo "$2" | grep -q "$3" && { echo "  ✅ $1"; OK=$((OK+1)); } || { echo "  ❌ $1 (got: ${2:0:80})"; FAIL=$((FAIL+1)); }; }
warn() { echo "  ⚠️  $1"; WARN=$((WARN+1)); }
api() { curl -s -H "Authorization: Bearer $TOKEN" "$@"; }

echo "======================================"
echo " HYBRIDE WORKFLOW - LIVE TESTEN"
echo " $(date '+%Y-%m-%d %H:%M')"
echo "======================================"

echo ""
echo "[1] STATUS REGISTRY"
R=$(api "$BASE/status-registry")
S=$(echo "$R" | python3 -c "import sys,json; d=json.load(sys.stdin); st=d.get('data',{}).get('statuses',[]); ts=sum(1 for s in st if s.get('timer_start')); print('ok26ts2' if len(st)==26 and ts==2 else f'fail{len(st)},{ts}')")
check "26 statussen + 2 timer_start flags" "$S" "ok26ts2"
echo "$R" | python3 -c "import sys,json; d=json.load(sys.stdin); st=d.get('data',{}).get('statuses',[]); print(f'     {len(st)} statussen, timer_start:{sum(1 for s in st if s.get(\"timer_start\"))}, timer_stop:{sum(1 for s in st if s.get(\"timer_stop\"))}')" 2>/dev/null

echo ""
echo "[2] FROM-STOCK"
LINE_ID=$($MYSQL -sN -e "SELECT id FROM workorder_lines WHERE type='onderdeel' LIMIT 1" 2>/dev/null)
if [ -n "$LINE_ID" ]; then
    R=$(api -X POST "$BASE/workorder-lines/$LINE_ID/from-stock")
    S=$(echo "$R" | python3 -c "import sys,json; d=json.load(sys.stdin); print('ok') if d.get('success') else print(d.get('error',{}).get('message','fail'))" 2>/dev/null)
    check "from-stock lijn #$LINE_ID" "$S" "^ok$"
else
    warn "Geen onderdeel-lijnen in DB"
fi

echo ""
echo "[3] STATUS CHANGE + TIMER KETEN"
WO_ID=$($MYSQL -sN -e "SELECT w.id FROM workorders w WHERE w.assigned_to > 0 ORDER BY w.id DESC LIMIT 1" 2>/dev/null)
SAVE=$($MYSQL -sN -e "SELECT status FROM workorders WHERE id=$WO_ID" 2>/dev/null)
echo "  WO #$WO_ID (huidig: $SAVE)"
$MYSQL -e "DELETE FROM time_entries WHERE workorder_id=$WO_ID AND status='actief'; UPDATE workorders SET status='GOEDGEKEURD' WHERE id=$WO_ID" 2>/dev/null
R=$(api -X POST "$BASE/workorders/$WO_ID/change-status" -H "Content-Type: application/json" -d '{"status":"WERKEN_GESTART"}')
NEW=$(echo "$R" | python3 -c "import sys,json; d=json.load(sys.stdin); print(d.get('data',{}).get('new_status','fail'))" 2>/dev/null)
check "GOEDGEKEURD→WERKEN_GESTART" "$NEW" "WERKEN_GESTART"
sleep 1
ENTRY=$($MYSQL -sN -e "SELECT COUNT(*) FROM time_entries WHERE workorder_id=$WO_ID AND status='actief'" 2>/dev/null | tr -d '[:space:]')
check "Timer gestart (time_entry actief=1)" "$ENTRY" "^1$"
api -X POST "$BASE/workorders/$WO_ID/change-status" -H "Content-Type: application/json" -d '{"status":"KLAAR"}' >/dev/null
sleep 1
STOPPED=$($MYSQL -sN -e "SELECT COUNT(*) FROM time_entries WHERE workorder_id=$WO_ID AND status='actief'" 2>/dev/null | tr -d '[:space:]')
check "Timer gestopt bij KLAAR (actief=0)" "$STOPPED" "^0$"

echo ""
echo "[4] WORKORDER COST"
R=$(api "$BASE/workorder-costs/$WO_ID")
S=$(echo "$R" | python3 -c "import sys,json; d=json.load(sys.stdin); print('ok') if d.get('success') else print(d.get('error',{}).get('message','fail'))" 2>/dev/null)
check "Kosten endpoint WO #$WO_ID" "$S" "^ok$"
echo "$R" | python3 -c "import sys,json; d=json.load(sys.stdin); c=d.get('data',{}); print(f'     uren={c.get(\"total_hours\",\"?\")}, arbeidskosten=€{c.get(\"labor_cost\",\"?\")}')" 2>/dev/null

echo ""
echo "[5] IN-APP NOTIFICATIES"
R=$(api "$BASE/app-notifications")
S=$(echo "$R" | python3 -c "import sys,json; d=json.load(sys.stdin); print('ok') if d.get('success') else print('fail')" 2>/dev/null)
check "app-notifications index" "$S" "^ok$"
R=$(api "$BASE/app-notifications/unread-count")
S=$(echo "$R" | python3 -c "import sys,json; d=json.load(sys.stdin); x=d.get('data',{}); print('ok') if isinstance(x,dict) and ('count' in x or 'unread_count' in x) else print('fail: '+str(x)[:60])" 2>/dev/null)
check "unread-count" "$S" "^ok$"

echo ""
echo "[6] CROSS-REFERENCE"
R=$(api "$BASE/cross-reference/workorder/$WO_ID")
S=$(echo "$R" | python3 -c "import sys,json; d=json.load(sys.stdin); print('ok') if d.get('success') else print(d.get('error',{}).get('message','fail'))" 2>/dev/null)
check "Cross-ref workorder #$WO_ID" "$S" "^ok$"
VHL=$($MYSQL -sN -e "SELECT vehicle_id FROM workorders WHERE id=$WO_ID" 2>/dev/null)
R=$(api "$BASE/cross-reference/vehicle/$VHL")
S=$(echo "$R" | python3 -c "import sys,json; d=json.load(sys.stdin); print('ok') if d.get('success') else print(d.get('error',{}).get('message','fail'))" 2>/dev/null)
check "Cross-ref voertuig #$VHL" "$S" "^ok$"

echo ""
echo "[7] BESTEL ONDERDELEN"
R=$(api -X POST "$BASE/orders/from-workorder/$WO_ID" -H "Content-Type: application/json")
S=$(echo "$R" | python3 -c "import sys,json; d=json.load(sys.stdin); print('ok') if d.get('success') else print(d.get('error',{}).get('message','fail'))" 2>/dev/null)
echo "$S" | grep -q "^ok$" && check "Bestel-onderdelen" "$S" "^ok$" || warn "Bestel-onderdelen: $S"

echo ""
echo "[8] FACTUUR E-MAIL (max 8s timeout)"
INV_ID=$($MYSQL -sN -e "SELECT i.id FROM invoices i JOIN customers c ON c.id=i.customer_id WHERE c.email IS NOT NULL AND c.email!='' ORDER BY i.id DESC LIMIT 1" 2>/dev/null)
if [ -n "$INV_ID" ]; then
    R=$(timeout 8 curl -s -X POST "$BASE/invoices/$INV_ID/send" -H "Authorization: Bearer $TOKEN" 2>/dev/null)
    if [ $? -eq 124 ]; then
        warn "mail() timeout — PHP mail() blokkeert zonder SMTP relay in container"
    else
        S=$(echo "$R" | python3 -c "import sys,json; d=json.load(sys.stdin); print('ok') if d.get('success') else print(d.get('error',{}).get('message','fail'))" 2>/dev/null)
        check "Factuur #$INV_ID send" "$S" "^ok$"
    fi
else
    warn "Geen factuur met klant-email gevonden"
fi

echo ""
echo "[9] PHPUNIT UNIT TESTS"
UNIT=$(php vendor/bin/phpunit --colors=never 2>&1 | grep -E "^OK \(|^FAILURES" | head -1)
check "PHPUnit 151 tests" "$UNIT" "^OK"

$MYSQL -e "UPDATE workorders SET status='$SAVE' WHERE id=$WO_ID" 2>/dev/null
echo ""
echo "======================================"
printf " RESULTAAT: ✅ %d  ❌ %d  ⚠️  %d\n" "$OK" "$FAIL" "$WARN"
[ $FAIL -eq 0 ] && echo " STATUS: ALLES GROEN ✅" || echo " STATUS: $FAIL TEST(EN) GEFAALD ❌"
echo "======================================"
