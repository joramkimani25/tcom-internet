#!/bin/bash
RESULT=$(curl -s http://localhost:3500/api/auth/login -X POST \
  -H 'Content-Type: application/json' \
  -d '{"phone":"0712848481","password":"123456"}')
JWT=$(echo "$RESULT" | python3 -c "import sys,json; print(json.load(sys.stdin).get('accessToken',''))" 2>/dev/null)

echo "=== Calculate: same-router upgrade to Main2 10MB (plan 50, KES 2400) ==="
curl -s http://localhost:3500/api/plans/calculate -X POST \
  -H 'Content-Type: application/json' \
  -H "Authorization: Bearer $JWT" \
  -d '{"newPlanId":50}' | python3 -m json.tool 2>/dev/null

echo ""
echo "=== Calculate: downgrade to Main2 5MB (plan 45, KES 1500) ==="
curl -s http://localhost:3500/api/plans/calculate -X POST \
  -H 'Content-Type: application/json' \
  -H "Authorization: Bearer $JWT" \
  -d '{"newPlanId":45}' | python3 -m json.tool 2>/dev/null

echo ""
echo "=== Plan change history ==="
curl -s http://localhost:3500/api/plans/history \
  -H "Authorization: Bearer $JWT" | python3 -m json.tool 2>/dev/null

echo ""
echo "=== M-Pesa health check (token test) ==="
curl -s http://localhost:3500/api/mpesa/status/test123 \
  -H "Authorization: Bearer $JWT" | python3 -m json.tool 2>/dev/null
