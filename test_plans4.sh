#!/bin/bash
RESULT=$(curl -s http://localhost:3500/api/auth/login -X POST \
  -H 'Content-Type: application/json' \
  -d '{"phone":"0712848481","password":"123456"}')

# Show all keys
echo "$RESULT" | python3 -c "import sys,json; d=json.load(sys.stdin); print(list(d.keys()))"

# Try different token field names
JWT=$(echo "$RESULT" | python3 -c "
import sys,json
d=json.load(sys.stdin)
t = d.get('token') or d.get('accessToken') or d.get('access_token') or ''
print(t)
" 2>/dev/null)

echo "JWT length: ${#JWT}"

if [ -z "$JWT" ]; then
  echo "Full response:"
  echo "$RESULT" | python3 -m json.tool 2>/dev/null | head -30
  exit 1
fi

echo ""
echo "=== /plans/available ==="
curl -s http://localhost:3500/api/plans/available \
  -H "Authorization: Bearer $JWT" | python3 -m json.tool 2>/dev/null | head -80

echo ""
echo "=== /plans/calculate (upgrade to plan 9 = 15MB @ 2800) ==="
curl -s http://localhost:3500/api/plans/calculate -X POST \
  -H 'Content-Type: application/json' \
  -H "Authorization: Bearer $JWT" \
  -d '{"newPlanId":9}' | python3 -m json.tool 2>/dev/null
