#!/bin/bash
echo "=== Login with password ==="
RESULT=$(curl -s http://localhost:3500/api/auth/login -X POST \
  -H 'Content-Type: application/json' \
  -d '{"phone":"0712848481","password":"123456"}')
echo "Login: $(echo $RESULT | head -c 200)"

JWT=$(echo $RESULT | python3 -c "import sys,json; d=json.load(sys.stdin); print(d.get('token',''))" 2>/dev/null)
echo "JWT length: ${#JWT}"

if [ -z "$JWT" ]; then
  echo "Login failed, exiting"
  exit 1
fi

echo ""
echo "=== Test /plans/available ==="
curl -s http://localhost:3500/api/plans/available \
  -H "Authorization: Bearer $JWT" | python3 -m json.tool 2>/dev/null | head -60

echo ""
echo "=== Test /plans/calculate (plan 9 = 15MB) ==="
curl -s http://localhost:3500/api/plans/calculate -X POST \
  -H 'Content-Type: application/json' \
  -H "Authorization: Bearer $JWT" \
  -d '{"newPlanId":9}' | python3 -m json.tool 2>/dev/null

echo ""
echo "=== Test /plans/history ==="
curl -s http://localhost:3500/api/plans/history \
  -H "Authorization: Bearer $JWT" | python3 -m json.tool 2>/dev/null
